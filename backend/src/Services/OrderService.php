<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use App\Core\Validator;
use App\Repositories\OrderRepository;
use App\Repositories\SellerRepository;
use PDO;

final class OrderService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly OrderRepository $orderRepo,
        private readonly CheckoutService $checkoutService,
        private readonly KeyVaultService $keyVault,
        private readonly SellerRepository $sellerRepo,
    ) {
    }

    /** @return array<string, mixed> */
    public function listForUser(int $userId, int $page = 1, int $perPage = 10): array
    {
        $res = $this->orderRepo->findForUser($userId, $page, $perPage);
        $items = array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'order_number' => $r['order_number'],
            'status' => $r['status'],
            'currency_code' => $r['currency_code'],
            'total_cents' => (int) $r['total_cents'],
            'payment_method_name' => $r['payment_method_name'],
            'payment_method_code' => $r['payment_method_code'],
            'item_count' => (int) ($r['item_count'] ?? 0),
            'key_count' => (int) ($r['key_count'] ?? 0),
            'created_at' => $r['created_at'],
            'paid_at' => $r['paid_at'],
        ], $res['items']);

        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $res['total'],
                'total_pages' => $res['total'] > 0 ? (int) ceil($res['total'] / $perPage) : 0,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function getDetail(string $orderNumber, int $userId): array
    {
        $order = $this->orderRepo->findByOrderNumber($orderNumber);
        if ($order === null) {
            throw HttpException::notFound('Order not found.', 'ORDER_NOT_FOUND');
        }
        if ((int) $order['user_id'] !== $userId) {
            throw HttpException::forbidden('You do not have access to this order.');
        }

        return $this->checkoutService->hydrateOrder($order);
    }

    /** @return list<array<string, mixed>> */
    public function revealItemKeys(string $orderNumber, int $itemId, int $userId, string $ipAddress): array
    {
        $order = $this->orderRepo->findByOrderNumber($orderNumber);
        if ($order === null) {
            throw HttpException::notFound('Order not found.', 'ORDER_NOT_FOUND');
        }
        if ((int) $order['user_id'] !== $userId) {
            throw HttpException::forbidden();
        }
        if ($order['status'] !== 'fulfilled') {
            throw HttpException::conflict('Keys are only available once payment is completed.', 'ORDER_NOT_FULFILLED');
        }

        $stmt = $this->pdo->prepare('SELECT id, status FROM order_items WHERE id = ? AND order_id = ? LIMIT 1');
        $stmt->execute([$itemId, (int) $order['id']]);
        $item = $stmt->fetch();
        if (!$item) {
            throw HttpException::notFound('Order item not found.', 'ORDER_ITEM_NOT_FOUND');
        }

        return $this->keyVault->revealKeysForOrderItem($itemId, $userId, $ipAddress);
    }

    /** @return array<string, mixed> */
    public function submitReview(string $orderNumber, int $itemId, int $userId, int $rating, string $comment): array
    {
        $order = $this->orderRepo->findByOrderNumber($orderNumber);
        if ($order === null) {
            throw HttpException::notFound('Order not found.', 'ORDER_NOT_FOUND');
        }
        if ((int) $order['user_id'] !== $userId) {
            throw HttpException::forbidden();
        }
        if ($order['status'] !== 'fulfilled') {
            throw HttpException::conflict('You can only review sellers for fulfilled orders.', 'ORDER_NOT_FULFILLED');
        }

        $validRating = Validator::intRange($rating, 'Rating', 1, 5);
        $cleanComment = trim(substr($comment, 0, 1000));

        $stmt = $this->pdo->prepare('SELECT id, seller_id FROM order_items WHERE id = ? AND order_id = ? LIMIT 1');
        $stmt->execute([$itemId, (int) $order['id']]);
        $item = $stmt->fetch();
        if (!$item) {
            throw HttpException::notFound('Order item not found.', 'ORDER_ITEM_NOT_FOUND');
        }

        $existsStmt = $this->pdo->prepare('SELECT id FROM seller_reviews WHERE order_item_id = ? LIMIT 1');
        $existsStmt->execute([$itemId]);
        if ($existsStmt->fetch()) {
            throw HttpException::conflict('You have already reviewed this purchase.', 'ALREADY_REVIEWED');
        }

        $now = gmdate('Y-m-d\TH:i:s\Z');
        $this->pdo->prepare(
            'INSERT INTO seller_reviews (seller_id, user_id, order_item_id, rating, comment, created_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([(int) $item['seller_id'], $userId, $itemId, $validRating, $cleanComment, $now]);

        $this->sellerRepo->recalculateRating((int) $item['seller_id'], $validRating);

        return [
            'seller_id' => (int) $item['seller_id'],
            'order_item_id' => $itemId,
            'rating' => $validRating,
            'comment' => $cleanComment,
            'created_at' => $now,
        ];
    }
}
