<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class OrderRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string, mixed>|null */
    public function findByOrderNumber(string $orderNumber): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT o.*, pm.code AS payment_method_code, pm.name AS payment_method_name,
                    c.code AS coupon_code
             FROM orders o
             INNER JOIN payment_methods pm ON pm.id = o.payment_method_id
             LEFT JOIN coupons c ON c.id = o.coupon_id
             WHERE o.order_number = ?
             LIMIT 1"
        );
        $stmt->execute([$orderNumber]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<string, mixed>|null */
    public function findByIdempotencyKey(string $key, int $userId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT order_number FROM orders WHERE idempotency_key = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$key, $userId]);
        $row = $stmt->fetch();
        return $row ? $this->findByOrderNumber((string) $row['order_number']) : null;
    }

    /** @return list<array<string, mixed>> */
    public function findItems(int $orderId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT oi.*,
                    EXISTS(SELECT 1 FROM seller_reviews sr WHERE sr.order_item_id = oi.id) AS has_review
             FROM order_items oi
             WHERE oi.order_id = ?
             ORDER BY oi.id ASC"
        );
        $stmt->execute([$orderId]);
        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function findPayments(int $orderId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC');
        $stmt->execute([$orderId]);
        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function findEvents(int $orderId): array
    {
        $stmt = $this->pdo->prepare('SELECT id, event_type, message, created_at FROM order_events WHERE order_id = ? ORDER BY id ASC');
        $stmt->execute([$orderId]);
        return $stmt->fetchAll();
    }

    public function addEvent(int $orderId, string $eventType, string $message): void
    {
        $stmt = $this->pdo->prepare('INSERT INTO order_events (order_id, event_type, message, created_at) VALUES (?, ?, ?, ?)');
        $stmt->execute([$orderId, $eventType, $message, gmdate('Y-m-d\TH:i:s\Z')]);
    }

    /** @return array{items: list<array<string, mixed>>, total: int} */
    public function findForUser(int $userId, int $page = 1, int $perPage = 10): array
    {
        $countStmt = $this->pdo->prepare('SELECT COUNT(*) FROM orders WHERE user_id = ?');
        $countStmt->execute([$userId]);
        $total = (int) $countStmt->fetchColumn();

        $offset = max(0, ($page - 1) * $perPage);
        $stmt = $this->pdo->prepare(
            "SELECT o.*, pm.name AS payment_method_name, pm.code AS payment_method_code,
                    (SELECT SUM(quantity) FROM order_items oi WHERE oi.order_id = o.id) AS item_count,
                    (SELECT COUNT(*) FROM offer_keys k INNER JOIN order_items oi ON oi.id = k.order_item_id WHERE oi.order_id = o.id AND k.status = 'sold') AS key_count
             FROM orders o
             INNER JOIN payment_methods pm ON pm.id = o.payment_method_id
             WHERE o.user_id = :uid
             ORDER BY o.created_at DESC, o.id DESC
             LIMIT :lim OFFSET :off"
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return ['items' => $stmt->fetchAll(), 'total' => $total];
    }
}
