<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Repositories\CartRepository;
use App\Repositories\OrderRepository;
use PDO;

final class CheckoutService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly CartService $cartService,
        private readonly CartRepository $cartRepo,
        private readonly OrderRepository $orderRepo,
        private readonly KeyVaultService $keyVault,
        private readonly PaymentSimulatorService $paymentSim,
        private readonly int $reservationTtlSeconds = 900,
    ) {
    }

    /** @return array<string, mixed> */
    public function getPaymentMethods(): array
    {
        $rows = $this->pdo->query('SELECT id, code, name, description, icon_key, fee_percent, fee_fixed_cents FROM payment_methods WHERE is_active = 1 ORDER BY sort_order ASC')->fetchAll();
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'code' => $r['code'],
            'name' => $r['name'],
            'description' => $r['description'],
            'icon_key' => $r['icon_key'],
            'fee_percent' => (float) $r['fee_percent'],
            'fee_fixed_cents' => (int) $r['fee_fixed_cents'],
        ], $rows);
    }

    /** @return array<string, mixed> */
    public function preview(Request $request, string $paymentMethodCode, ?string $couponCode = null): array
    {
        $this->keyVault->releaseExpiredReservations();
        $cart = $this->cartService->getCartPayload($request);
        if ($cart['items'] === []) {
            throw HttpException::unprocessable('Your cart is empty.', 'CART_EMPTY');
        }

        $pm = $this->findPaymentMethod($paymentMethodCode);
        $subtotal = (int) $cart['subtotal_cents'];
        $discount = 0;
        $couponInfo = null;

        if ($couponCode !== null && trim($couponCode) !== '') {
            $evaluated = $this->cartService->evaluateCoupon($couponCode, $subtotal);
            $couponInfo = $evaluated['coupon'];
            $discount = $evaluated['discount_cents'];
        }

        $afterDiscount = max(0, $subtotal - $discount);
        $fee = $this->calculateServiceFee($pm, $afterDiscount);
        $total = $afterDiscount + $fee;

        return [
            'currency_code' => $cart['currency_code'],
            'items' => $cart['items'],
            'has_issues' => $cart['has_issues'],
            'warnings' => $cart['warnings'],
            'payment_method' => [
                'code' => $pm['code'],
                'name' => $pm['name'],
                'fee_percent' => (float) $pm['fee_percent'],
                'fee_fixed_cents' => (int) $pm['fee_fixed_cents'],
            ],
            'coupon' => $couponInfo,
            'subtotal_cents' => $subtotal,
            'discount_cents' => $discount,
            'service_fee_cents' => $fee,
            'total_cents' => $total,
        ];
    }

    /** @return array<string, mixed> */
    public function createOrder(
        Request $request,
        array $user,
        string $paymentMethodCode,
        ?string $couponCode,
        ?string $billingEmail,
        ?string $idempotencyKey,
    ): array {
        $this->keyVault->releaseExpiredReservations();
        $userId = (int) $user['id'];

        if ($idempotencyKey !== null && $idempotencyKey !== '') {
            $existing = $this->orderRepo->findByIdempotencyKey($idempotencyKey, $userId);
            if ($existing !== null) {
                return $this->hydrateOrder($existing);
            }
        }

        $pm = $this->findPaymentMethod($paymentMethodCode);
        $email = $billingEmail !== null && filter_var($billingEmail, FILTER_VALIDATE_EMAIL)
            ? strtolower(trim($billingEmail))
            : (string) $user['email'];

        return Database::immediateTransaction($this->pdo, function (PDO $pdo) use ($userId, $pm, $couponCode, $email, $idempotencyKey): array {
            $cart = $this->cartRepo->findByUserId($userId);
            if ($cart === null) {
                throw HttpException::unprocessable('Your cart is empty.', 'CART_EMPTY');
            }

            $cartItems = $this->cartRepo->getItemsDetailed((int) $cart['id']);
            if ($cartItems === []) {
                throw HttpException::unprocessable('Your cart is empty.', 'CART_EMPTY');
            }

            $subtotal = 0;
            foreach ($cartItems as $ci) {
                if (!(bool) $ci['offer_active']) {
                    throw HttpException::conflict("Offer for {$ci['product_title']} is no longer active.", 'OFFER_INACTIVE');
                }
                if ((int) $ci['stock_count'] < (int) $ci['quantity']) {
                    throw HttpException::conflict(
                        "Insufficient keys for {$ci['product_title']} ({$ci['seller_name']}).",
                        'INSUFFICIENT_STOCK'
                    );
                }
                $subtotal += (int) $ci['live_price_cents'] * (int) $ci['quantity'];
            }

            $discount = 0;
            $couponId = null;
            if ($couponCode !== null && trim($couponCode) !== '') {
                $eval = $this->cartService->evaluateCoupon($couponCode, $subtotal);
                $couponId = (int) $eval['coupon']['id'];
                $discount = (int) $eval['discount_cents'];
            }

            $afterDiscount = max(0, $subtotal - $discount);
            $fee = $this->calculateServiceFee($pm, $afterDiscount);
            $total = $afterDiscount + $fee;
            $now = gmdate('Y-m-d\TH:i:s\Z');
            $orderNumber = 'ENB-' . gmdate('Ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));

            $pdo->prepare(
                "INSERT INTO orders (
                    order_number, user_id, status, currency_code, subtotal_cents,
                    service_fee_cents, discount_cents, total_cents, coupon_id,
                    payment_method_id, idempotency_key, billing_email, created_at, updated_at
                ) VALUES (?, ?, 'pending_payment', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([
                $orderNumber, $userId, $cart['currency_code'], $subtotal,
                $fee, $discount, $total, $couponId,
                (int) $pm['id'], $idempotencyKey ?: null, $email, $now, $now,
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $insItem = $pdo->prepare(
                "INSERT INTO order_items (
                    order_id, offer_id, product_id, seller_id, platform_id, region_id,
                    edition_name, product_title_snapshot, product_slug_snapshot, product_cover_snapshot,
                    seller_name_snapshot, seller_slug_snapshot, platform_name_snapshot, region_name_snapshot,
                    unit_price_cents, quantity, line_total_cents, status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')"
            );

            $reservedTotal = 0;
            foreach ($cartItems as $ci) {
                $unitPrice = (int) $ci['live_price_cents'];
                $qty = (int) $ci['quantity'];
                $insItem->execute([
                    $orderId, (int) $ci['offer_id'], (int) $ci['product_id'], (int) $ci['seller_id'],
                    (int) $ci['platform_id'], (int) $ci['region_id'], $ci['edition_name'],
                    $ci['product_title'], $ci['product_slug'], $ci['cover_image_url'],
                    $ci['seller_name'], $ci['seller_slug'], $ci['platform_name'], $ci['region_name'],
                    $unitPrice, $qty, $unitPrice * $qty,
                ]);
                $orderItemId = (int) $pdo->lastInsertId();
                $this->keyVault->reserveKeysForOrderItem((int) $ci['offer_id'], $orderItemId, $qty, $this->reservationTtlSeconds);
                $reservedTotal += $qty;
            }

            $ref = 'INIT-' . strtoupper(bin2hex(random_bytes(5)));
            $pdo->prepare(
                "INSERT INTO payments (
                    order_id, payment_method_id, provider_reference, amount_cents,
                    currency_code, status, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, 'initiated', ?, ?)"
            )->execute([$orderId, (int) $pm['id'], $ref, $total, $cart['currency_code'], $now, $now]);

            $this->orderRepo->addEvent($orderId, 'order_created', "Order created and {$reservedTotal} digital key(s) reserved for 15 minutes.");
            $this->cartRepo->clearCart((int) $cart['id']);

            $order = $this->orderRepo->findByOrderNumber($orderNumber);
            return $this->hydrateOrder($order ?? []);
        });
    }

    /** @return array<string, mixed> */
    public function processPayment(
        string $orderNumber,
        int $userId,
        string $outcome,
        ?string $threeDsAction = null,
    ): array {
        $this->keyVault->releaseExpiredReservations();

        return Database::immediateTransaction($this->pdo, function (PDO $pdo) use ($orderNumber, $userId, $outcome, $threeDsAction): array {
            $order = $this->orderRepo->findByOrderNumber($orderNumber);
            if ($order === null) {
                throw HttpException::notFound('Order not found.', 'ORDER_NOT_FOUND');
            }
            if ((int) $order['user_id'] !== $userId) {
                throw HttpException::forbidden('You do not have permission to pay for this order.');
            }
            if ($order['status'] === 'fulfilled') {
                return [
                    'order' => $this->hydrateOrder($order),
                    'payment_result' => ['status' => 'succeeded', 'message' => 'Order is already fulfilled.'],
                ];
            }
            if (!in_array($order['status'], ['pending_payment', 'processing'], true)) {
                throw HttpException::conflict("Order cannot be paid in status '{$order['status']}'.", 'ORDER_NOT_PAYABLE');
            }

            $allowedOutcomes = ['approve', 'decline', 'timeout', '3ds_required'];
            if (!in_array($outcome, $allowedOutcomes, true)) {
                throw HttpException::unprocessable(
                    "Invalid simulation_outcome '{$outcome}'. Allowed: " . implode(', ', $allowedOutcomes) . '.',
                    'INVALID_SIMULATION_OUTCOME'
                );
            }
            if ($threeDsAction !== null && $threeDsAction !== '' && !in_array($threeDsAction, ['complete', 'fail'], true)) {
                throw HttpException::unprocessable(
                    "Invalid three_ds_action '{$threeDsAction}'. Allowed: complete, fail.",
                    'INVALID_3DS_ACTION'
                );
            }

            $sim = $this->paymentSim->execute($outcome, $threeDsAction);
            $orderId = (int) $order['id'];
            $now = gmdate('Y-m-d\TH:i:s\Z');

            $pdo->prepare(
                "INSERT INTO payments (
                    order_id, payment_method_id, provider_reference, amount_cents,
                    currency_code, status, simulation_outcome, failure_reason, payload_json, created_at, updated_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([
                $orderId, (int) $order['payment_method_id'], $sim['provider_reference'],
                (int) $order['total_cents'], $order['currency_code'], $sim['status'],
                $outcome, $sim['failure_reason'],
                json_encode(['three_ds_action' => $threeDsAction, 'message' => $sim['message']]),
                $now, $now,
            ]);

            if ($sim['status'] === 'requires_action') {
                $pdo->prepare("UPDATE orders SET status = 'processing', updated_at = ? WHERE id = ?")->execute([$now, $orderId]);
                $this->orderRepo->addEvent($orderId, '3ds_challenge', 'Simulated 3D Secure verification requested.');
            } elseif ($sim['status'] === 'succeeded') {
                // Re-check coupon usage cap inside BEGIN IMMEDIATE before fulfilling
                if ($order['coupon_id'] !== null) {
                    $couponUpd = $pdo->prepare(
                        'UPDATE coupons SET uses_count = uses_count + 1
                         WHERE id = ? AND (max_uses IS NULL OR uses_count < max_uses)'
                    );
                    $couponUpd->execute([(int) $order['coupon_id']]);
                    if ($couponUpd->rowCount() === 0) {
                        $pdo->prepare("UPDATE orders SET status = 'payment_failed', updated_at = ? WHERE id = ?")->execute([$now, $orderId]);
                        $released = $this->keyVault->releaseOrderKeys($orderId);
                        $this->orderRepo->addEvent($orderId, 'payment_failed', "Coupon usage limit reached. Released {$released} reserved key(s).");
                        throw HttpException::conflict('Promo code reached its usage limit before payment completed.', 'COUPON_EXHAUSTED');
                    }
                }

                $soldCount = $this->keyVault->markOrderKeysSold($orderId);
                if ($soldCount === 0) {
                    throw HttpException::conflict('Reserved keys are no longer available. Please recreate your order.', 'RESERVATION_LOST');
                }

                $pdo->prepare("UPDATE orders SET status = 'fulfilled', paid_at = ?, updated_at = ? WHERE id = ?")
                    ->execute([$now, $now, $orderId]);
                $pdo->prepare("UPDATE order_items SET status = 'fulfilled' WHERE order_id = ?")->execute([$orderId]);

                // Update product & seller sales counters
                $items = $this->orderRepo->findItems($orderId);
                $updProd = $pdo->prepare('UPDATE products SET sales_count = sales_count + ?, popularity_score = popularity_score + 0.2 WHERE id = ?');
                $updSeller = $pdo->prepare('UPDATE sellers SET total_sales = total_sales + ? WHERE id = ?');
                foreach ($items as $it) {
                    $updProd->execute([(int) $it['quantity'], (int) $it['product_id']]);
                    $updSeller->execute([(int) $it['quantity'], (int) $it['seller_id']]);
                }

                $this->orderRepo->addEvent($orderId, 'payment_succeeded', $sim['message']);
                $this->orderRepo->addEvent($orderId, 'keys_fulfilled', 'Encrypted digital keys delivered to your Key Vault.');
            } else {
                $pdo->prepare("UPDATE orders SET status = 'payment_failed', updated_at = ? WHERE id = ?")->execute([$now, $orderId]);
                $released = $this->keyVault->releaseOrderKeys($orderId);
                $this->orderRepo->addEvent($orderId, 'payment_failed', "{$sim['failure_reason']} Released {$released} reserved key(s).");
            }

            $fresh = $this->orderRepo->findByOrderNumber($orderNumber);
            return [
                'order' => $this->hydrateOrder($fresh ?? []),
                'payment_result' => $sim,
            ];
        });
    }

    /** @return array<string, mixed> */
    public function cancelOrder(string $orderNumber, int $userId): array
    {
        return Database::immediateTransaction($this->pdo, function (PDO $pdo) use ($orderNumber, $userId): array {
            $order = $this->orderRepo->findByOrderNumber($orderNumber);
            if ($order === null) {
                throw HttpException::notFound('Order not found.', 'ORDER_NOT_FOUND');
            }
            if ((int) $order['user_id'] !== $userId) {
                throw HttpException::forbidden();
            }
            if (!in_array($order['status'], ['pending_payment', 'processing'], true)) {
                throw HttpException::conflict('Only pending orders can be cancelled.', 'CANNOT_CANCEL');
            }

            $orderId = (int) $order['id'];
            $now = gmdate('Y-m-d\TH:i:s\Z');
            $pdo->prepare("UPDATE orders SET status = 'cancelled', updated_at = ? WHERE id = ?")->execute([$now, $orderId]);
            $released = $this->keyVault->releaseOrderKeys($orderId);
            $this->orderRepo->addEvent($orderId, 'order_cancelled', "Order cancelled by buyer. Released {$released} reserved key(s).");

            return $this->hydrateOrder($this->orderRepo->findByOrderNumber($orderNumber) ?? []);
        });
    }

    /** @return array<string, mixed> */
    public function restoreOrderToCart(Request $request, string $orderNumber, int $userId): array
    {
        $order = $this->orderRepo->findByOrderNumber($orderNumber);
        if ($order === null) {
            throw HttpException::notFound('Order not found.', 'ORDER_NOT_FOUND');
        }
        if ((int) $order['user_id'] !== $userId) {
            throw HttpException::forbidden();
        }
        if (!in_array($order['status'], ['payment_failed', 'cancelled'], true)) {
            throw HttpException::conflict('Only failed or cancelled orders can be restored to cart.', 'CANNOT_RESTORE');
        }

        $items = $this->orderRepo->findItems((int) $order['id']);
        $restored = 0;
        foreach ($items as $it) {
            try {
                $this->cartService->addItem($request, (int) $it['offer_id'], (int) $it['quantity']);
                $restored++;
            } catch (HttpException) {
                // Skip out-of-stock items gracefully
            }
        }

        return [
            'restored_count' => $restored,
            'cart' => $this->cartService->getCartPayload($request),
        ];
    }

    /** @return array<string, mixed> */
    public function hydrateOrder(array $order): array
    {
        $orderId = (int) $order['id'];
        $items = $this->orderRepo->findItems($orderId);
        foreach ($items as &$it) {
            $it['id'] = (int) $it['id'];
            $it['unit_price_cents'] = (int) $it['unit_price_cents'];
            $it['quantity'] = (int) $it['quantity'];
            $it['line_total_cents'] = (int) $it['line_total_cents'];
            $it['has_review'] = (bool) $it['has_review'];
            $it['keys'] = $it['status'] === 'fulfilled'
                ? $this->keyVault->getMaskedKeysForOrderItem((int) $it['id'])
                : [];
        }
        unset($it);

        return [
            'id' => $orderId,
            'order_number' => $order['order_number'],
            'status' => $order['status'],
            'currency_code' => $order['currency_code'],
            'subtotal_cents' => (int) $order['subtotal_cents'],
            'service_fee_cents' => (int) $order['service_fee_cents'],
            'discount_cents' => (int) $order['discount_cents'],
            'total_cents' => (int) $order['total_cents'],
            'coupon_code' => $order['coupon_code'] ?? null,
            'payment_method_code' => $order['payment_method_code'],
            'payment_method_name' => $order['payment_method_name'],
            'billing_email' => $order['billing_email'],
            'created_at' => $order['created_at'],
            'updated_at' => $order['updated_at'],
            'paid_at' => $order['paid_at'],
            'items' => $items,
            'payments' => $this->orderRepo->findPayments($orderId),
            'events' => $this->orderRepo->findEvents($orderId),
        ];
    }

    /** @return array<string, mixed> */
    private function findPaymentMethod(string $code): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM payment_methods WHERE code = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([trim($code)]);
        $pm = $stmt->fetch();
        if (!$pm) {
            throw HttpException::unprocessable('Please select a valid payment method.', 'INVALID_PAYMENT_METHOD');
        }
        return $pm;
    }

    private function calculateServiceFee(array $pm, int $amountCents): int
    {
        $percentFee = (int) round($amountCents * ((float) $pm['fee_percent'] / 100));
        return $percentFee + (int) $pm['fee_fixed_cents'];
    }
}
