<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Repositories\CartRepository;
use PDO;

final class CartService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Auth $auth,
        private readonly CartRepository $cartRepo,
        private readonly KeyVaultService $keyVault,
        private readonly string $defaultCurrency = 'EUR',
    ) {
    }

    /** @return array<string, mixed>|null */
    public function findActiveCart(Request $request, bool $createIfMissing = false): ?array
    {
        $user = $request->user ?? $this->auth->resolveUser($request);
        if ($user !== null) {
            $cart = $this->cartRepo->findByUserId((int) $user['id']);
            if ($cart === null && $createIfMissing) {
                return $this->cartRepo->createForUser((int) $user['id'], $this->defaultCurrency);
            }
            return $cart;
        }

        if ($createIfMissing) {
            $guestHash = $this->auth->ensureGuestTokenHash($request);
            return $this->cartRepo->findByGuestTokenHash($guestHash)
                ?? $this->cartRepo->createForGuest($guestHash, $this->defaultCurrency);
        }

        $guestHash = $this->auth->getGuestTokenHash($request);
        if ($guestHash === null) {
            return null;
        }
        return $this->cartRepo->findByGuestTokenHash($guestHash);
    }

    /** @return array<string, mixed> */
    public function getCartPayload(Request $request): array
    {
        $this->keyVault->releaseExpiredReservations();
        $cart = $this->findActiveCart($request, false);
        if ($cart === null) {
            return [
                'id' => null,
                'currency_code' => $this->defaultCurrency,
                'items' => [],
                'item_count' => 0,
                'subtotal_cents' => 0,
                'has_issues' => false,
                'warnings' => [],
            ];
        }

        return $this->hydrateCart($cart);
    }

    /** @return array<string, mixed> */
    public function hydrateCart(array $cart): array
    {
        $rows = $this->cartRepo->getItemsDetailed((int) $cart['id']);
        $items = [];
        $subtotal = 0;
        $totalQty = 0;
        $warnings = [];

        foreach ($rows as $row) {
            $livePrice = (int) $row['live_price_cents'];
            $snapshotPrice = (int) $row['unit_price_snapshot_cents'];
            $stock = (int) $row['stock_count'];
            $qty = (int) $row['quantity'];
            $active = (bool) $row['offer_active'];
            $lineTotal = $livePrice * $qty;
            $priceChanged = $livePrice !== $snapshotPrice;
            $stockIssue = !$active || $stock < $qty;

            if (!$active || $stock === 0) {
                $warnings[] = "{$row['product_title']} from {$row['seller_name']} is currently out of stock.";
            } elseif ($stock < $qty) {
                $warnings[] = "Only {$stock} key(s) left for {$row['product_title']} ({$row['seller_name']}).";
            }
            if ($priceChanged) {
                $warnings[] = "Price updated for {$row['product_title']} since you added it.";
            }

            if ($active && $stock > 0) {
                $subtotal += $lineTotal;
            }
            $totalQty += $qty;

            $items[] = [
                'id' => (int) $row['id'],
                'offer_id' => (int) $row['offer_id'],
                'quantity' => $qty,
                'unit_price_cents' => $livePrice,
                'unit_price_snapshot_cents' => $snapshotPrice,
                'original_price_cents' => (int) ($row['original_price_cents'] ?? $livePrice),
                'line_total_cents' => $lineTotal,
                'delivery_type' => $row['delivery_type'],
                'stock_count' => $stock,
                'is_available' => $active && $stock >= $qty,
                'price_changed' => $priceChanged,
                'stock_issue' => $stockIssue,
                'product' => [
                    'id' => (int) $row['product_id'],
                    'slug' => $row['product_slug'],
                    'title' => $row['product_title'],
                    'cover_image_url' => $row['cover_image_url'],
                    'edition_name' => $row['edition_name'],
                ],
                'platform' => [
                    'slug' => $row['platform_slug'],
                    'name' => $row['platform_name'],
                    'color_hex' => $row['platform_color'],
                ],
                'region' => [
                    'code' => $row['region_code'],
                    'name' => $row['region_name'],
                ],
                'seller' => [
                    'id' => (int) $row['seller_id'],
                    'slug' => $row['seller_slug'],
                    'name' => $row['seller_name'],
                    'avg_rating' => (float) $row['seller_rating'],
                ],
            ];
        }

        return [
            'id' => (int) $cart['id'],
            'currency_code' => $cart['currency_code'],
            'items' => $items,
            'item_count' => $totalQty,
            'subtotal_cents' => $subtotal,
            'has_issues' => $warnings !== [],
            'warnings' => $warnings,
        ];
    }

    /** @return array<string, mixed> */
    public function addItem(Request $request, int $offerId, int $quantity): array
    {
        $this->keyVault->releaseExpiredReservations();
        if ($quantity < 1 || $quantity > 10) {
            throw HttpException::unprocessable('Quantity must be between 1 and 10.', 'INVALID_QUANTITY');
        }

        $offerStmt = $this->pdo->prepare(
            "SELECT o.id, o.price_cents, o.is_active,
                    (SELECT COUNT(*) FROM offer_keys k WHERE k.offer_id = o.id AND k.status = 'available') AS stock_count
             FROM offers o
             WHERE o.id = ? LIMIT 1"
        );
        $offerStmt->execute([$offerId]);
        $offer = $offerStmt->fetch();
        if (!$offer || !(bool) $offer['is_active']) {
            throw HttpException::notFound('Selected seller offer is no longer available.', 'OFFER_NOT_FOUND');
        }

        $stock = (int) $offer['stock_count'];
        if ($stock <= 0) {
            throw HttpException::conflict('This offer is currently out of stock.', 'OUT_OF_STOCK');
        }

        $cart = $this->findActiveCart($request, true);
        $cartId = (int) $cart['id'];
        $now = gmdate('Y-m-d\TH:i:s\Z');

        $existingStmt = $this->pdo->prepare('SELECT id, quantity FROM cart_items WHERE cart_id = ? AND offer_id = ? LIMIT 1');
        $existingStmt->execute([$cartId, $offerId]);
        $existing = $existingStmt->fetch();

        if ($existing) {
            $newQty = (int) $existing['quantity'] + $quantity;
            if ($newQty > $stock) {
                throw HttpException::conflict("Only {$stock} key(s) available for this offer.", 'INSUFFICIENT_STOCK', ['available' => $stock]);
            }
            $this->pdo->prepare('UPDATE cart_items SET quantity = ?, unit_price_snapshot_cents = ? WHERE id = ?')
                ->execute([$newQty, (int) $offer['price_cents'], (int) $existing['id']]);
        } else {
            if ($quantity > $stock) {
                throw HttpException::conflict("Only {$stock} key(s) available for this offer.", 'INSUFFICIENT_STOCK', ['available' => $stock]);
            }
            $this->pdo->prepare(
                'INSERT INTO cart_items (cart_id, offer_id, quantity, unit_price_snapshot_cents, added_at)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$cartId, $offerId, $quantity, (int) $offer['price_cents'], $now]);
        }

        $this->pdo->prepare('UPDATE carts SET updated_at = ? WHERE id = ?')->execute([$now, $cartId]);

        return $this->hydrateCart($cart);
    }

    /** @return array<string, mixed> */
    public function updateItemQuantity(Request $request, int $itemId, int $quantity): array
    {
        $cart = $this->findActiveCart($request, false);
        if ($cart === null) {
            throw HttpException::notFound('Cart item not found.', 'CART_ITEM_NOT_FOUND');
        }
        if ($quantity < 0 || $quantity > 10) {
            throw HttpException::unprocessable('Quantity must be between 0 and 10.', 'INVALID_QUANTITY');
        }
        if ($quantity === 0) {
            return $this->removeItem($request, $itemId);
        }

        $stmt = $this->pdo->prepare(
            "SELECT ci.id, ci.offer_id,
                    (SELECT COUNT(*) FROM offer_keys k WHERE k.offer_id = ci.offer_id AND k.status = 'available') AS stock_count,
                    o.price_cents, o.is_active
             FROM cart_items ci
             INNER JOIN offers o ON o.id = ci.offer_id
             WHERE ci.id = ? AND ci.cart_id = ? LIMIT 1"
        );
        $stmt->execute([$itemId, (int) $cart['id']]);
        $row = $stmt->fetch();
        if (!$row) {
            throw HttpException::notFound('Cart item not found.', 'CART_ITEM_NOT_FOUND');
        }
        if (!(bool) $row['is_active']) {
            throw HttpException::conflict('Selected offer is no longer active.', 'OFFER_INACTIVE');
        }

        $stock = (int) $row['stock_count'];
        if ($quantity > $stock) {
            throw HttpException::conflict("Only {$stock} key(s) available in stock.", 'INSUFFICIENT_STOCK', ['available' => $stock]);
        }

        $this->pdo->prepare('UPDATE cart_items SET quantity = ?, unit_price_snapshot_cents = ? WHERE id = ?')
            ->execute([$quantity, (int) $row['price_cents'], $itemId]);
        $this->pdo->prepare('UPDATE carts SET updated_at = ? WHERE id = ?')
            ->execute([gmdate('Y-m-d\TH:i:s\Z'), (int) $cart['id']]);

        return $this->hydrateCart($cart);
    }

    /** @return array<string, mixed> */
    public function removeItem(Request $request, int $itemId): array
    {
        $cart = $this->findActiveCart($request, false);
        if ($cart === null) {
            return $this->getCartPayload($request);
        }
        $this->pdo->prepare('DELETE FROM cart_items WHERE id = ? AND cart_id = ?')->execute([$itemId, (int) $cart['id']]);
        $this->pdo->prepare('UPDATE carts SET updated_at = ? WHERE id = ?')
            ->execute([gmdate('Y-m-d\TH:i:s\Z'), (int) $cart['id']]);

        return $this->hydrateCart($cart);
    }

    /** @return array<string, mixed> */
    public function clear(Request $request): array
    {
        $cart = $this->findActiveCart($request, false);
        if ($cart !== null) {
            $this->cartRepo->clearCart((int) $cart['id']);
        }
        return $this->getCartPayload($request);
    }

    /**
     * Merge a guest cart into an authenticated user's cart upon login/registration.
     */
    public function mergeGuestCartIntoUser(Request $request, int $userId): void
    {
        $guestHash = $this->auth->getGuestTokenHash($request);
        if ($guestHash === null) {
            return;
        }

        $guestCart = $this->cartRepo->findByGuestTokenHash($guestHash);
        if ($guestCart === null) {
            $this->auth->clearGuestCookie();
            return;
        }

        $userCart = $this->cartRepo->findByUserId($userId) ?? $this->cartRepo->createForUser($userId, $this->defaultCurrency);
        $guestItems = $this->cartRepo->getItemsDetailed((int) $guestCart['id']);

        foreach ($guestItems as $gi) {
            $offerId = (int) $gi['offer_id'];
            $stock = (int) $gi['stock_count'];
            if ($stock <= 0 || !(bool) $gi['offer_active']) {
                continue;
            }

            $existingStmt = $this->pdo->prepare('SELECT id, quantity FROM cart_items WHERE cart_id = ? AND offer_id = ? LIMIT 1');
            $existingStmt->execute([(int) $userCart['id'], $offerId]);
            $existing = $existingStmt->fetch();

            if ($existing) {
                $mergedQty = min($stock, 10, (int) $existing['quantity'] + (int) $gi['quantity']);
                $this->pdo->prepare('UPDATE cart_items SET quantity = ?, unit_price_snapshot_cents = ? WHERE id = ?')
                    ->execute([$mergedQty, (int) $gi['live_price_cents'], (int) $existing['id']]);
            } else {
                $qty = min($stock, 10, (int) $gi['quantity']);
                $this->pdo->prepare(
                    'INSERT INTO cart_items (cart_id, offer_id, quantity, unit_price_snapshot_cents, added_at)
                     VALUES (?, ?, ?, ?, ?)'
                )->execute([(int) $userCart['id'], $offerId, $qty, (int) $gi['live_price_cents'], gmdate('Y-m-d\TH:i:s\Z')]);
            }
        }

        $this->pdo->prepare('DELETE FROM carts WHERE id = ?')->execute([(int) $guestCart['id']]);
        $this->auth->clearGuestCookie();
    }

    /**
     * Validate a coupon code and calculate discount cents against subtotal.
     *
     * @return array{coupon: array<string, mixed>, discount_cents: int}
     */
    public function evaluateCoupon(string $code, int $subtotalCents): array
    {
        $coupon = $this->cartRepo->findCouponByCode($code);
        if ($coupon === null) {
            throw HttpException::notFound('Promo code not found or inactive.', 'INVALID_COUPON');
        }

        $now = gmdate('Y-m-d\TH:i:s\Z');
        if (!empty($coupon['starts_at']) && $coupon['starts_at'] > $now) {
            throw HttpException::unprocessable('This promo code is not active yet.', 'COUPON_NOT_STARTED');
        }
        if (!empty($coupon['ends_at']) && $coupon['ends_at'] < $now) {
            throw HttpException::unprocessable('This promo code has expired.', 'COUPON_EXPIRED');
        }
        if ($coupon['max_uses'] !== null && (int) $coupon['uses_count'] >= (int) $coupon['max_uses']) {
            throw HttpException::unprocessable('This promo code has reached its usage limit.', 'COUPON_EXHAUSTED');
        }

        $minSubtotal = (int) $coupon['min_subtotal_cents'];
        if ($subtotalCents < $minSubtotal) {
            $minEur = number_format($minSubtotal / 100, 2);
            throw HttpException::unprocessable("Add at least €{$minEur} to use code {$coupon['code']}.", 'COUPON_MIN_NOT_MET');
        }

        $discount = $coupon['discount_type'] === 'percent'
            ? (int) round($subtotalCents * ((int) $coupon['discount_value'] / 100))
            : (int) $coupon['discount_value'];

        $discount = min($discount, $subtotalCents);

        return [
            'coupon' => [
                'id' => (int) $coupon['id'],
                'code' => $coupon['code'],
                'description' => $coupon['description'],
                'discount_type' => $coupon['discount_type'],
                'discount_value' => (int) $coupon['discount_value'],
            ],
            'discount_cents' => $discount,
        ];
    }
}
