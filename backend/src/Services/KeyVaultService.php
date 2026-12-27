<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Crypto;
use App\Core\HttpException;
use PDO;

final class KeyVaultService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Crypto $crypto,
    ) {
    }

    /**
     * Lazy sweep releasing expired reservations back to available stock.
     */
    public function releaseExpiredReservations(): int
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');

        $expiredOrders = $this->pdo->prepare(
            "SELECT DISTINCT oi.order_id
             FROM offer_keys k
             INNER JOIN order_items oi ON oi.id = k.order_item_id
             INNER JOIN orders o ON o.id = oi.order_id
             WHERE k.status = 'reserved'
               AND k.reserved_until IS NOT NULL
               AND k.reserved_until < :now
               AND o.status IN ('pending_payment', 'processing')"
        );
        $expiredOrders->execute([':now' => $now]);
        $orderIds = array_map(static fn (array $r): int => (int) $r['order_id'], $expiredOrders->fetchAll());

        $stmt = $this->pdo->prepare(
            "UPDATE offer_keys
             SET status = 'available', reserved_until = NULL, order_item_id = NULL
             WHERE status = 'reserved' AND reserved_until IS NOT NULL AND reserved_until < :now"
        );
        $stmt->execute([':now' => $now]);
        $released = $stmt->rowCount();

        if ($orderIds !== []) {
            $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
            $upd = $this->pdo->prepare(
                "UPDATE orders SET status = 'cancelled', updated_at = ?
                 WHERE id IN ({$placeholders}) AND status IN ('pending_payment', 'processing')"
            );
            $upd->execute(array_merge([$now], $orderIds));

            $ev = $this->pdo->prepare("INSERT INTO order_events (order_id, event_type, message, created_at) VALUES (?, 'reservation_expired', 'Payment window expired; reserved keys returned to inventory.', ?)");
            foreach ($orderIds as $oid) {
                $ev->execute([$oid, $now]);
            }
        }

        return $released;
    }

    /**
     * Reserve N available keys for an order item inside an active BEGIN IMMEDIATE transaction.
     *
     * @return list<int> Reserved key IDs
     */
    public function reserveKeysForOrderItem(int $offerId, int $orderItemId, int $quantity, int $ttlSeconds): array
    {
        $select = $this->pdo->prepare(
            "SELECT id FROM offer_keys WHERE offer_id = :oid AND status = 'available' ORDER BY id ASC LIMIT :qty"
        );
        $select->bindValue(':oid', $offerId, PDO::PARAM_INT);
        $select->bindValue(':qty', $quantity, PDO::PARAM_INT);
        $select->execute();
        $ids = array_map(static fn (array $r): int => (int) $r['id'], $select->fetchAll());

        if (count($ids) < $quantity) {
            throw HttpException::conflict(
                'Not enough digital keys remain in stock for one of your selected offers.',
                'INSUFFICIENT_STOCK',
                ['offer_id' => $offerId, 'requested' => $quantity, 'available' => count($ids)]
            );
        }

        $until = gmdate('Y-m-d\TH:i:s\Z', time() + $ttlSeconds);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $update = $this->pdo->prepare(
            "UPDATE offer_keys
             SET status = 'reserved', reserved_until = ?, order_item_id = ?
             WHERE id IN ({$placeholders}) AND status = 'available'"
        );
        $update->execute(array_merge([$until, $orderItemId], $ids));

        if ($update->rowCount() !== $quantity) {
            throw HttpException::conflict('Stock changed concurrently. Please try again.', 'STOCK_CONFLICT');
        }

        return $ids;
    }

    public function markOrderKeysSold(int $orderId): int
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $stmt = $this->pdo->prepare(
            "UPDATE offer_keys
             SET status = 'sold', reserved_until = NULL, sold_at = :now
             WHERE status = 'reserved'
               AND order_item_id IN (SELECT id FROM order_items WHERE order_id = :oid)"
        );
        $stmt->execute([':now' => $now, ':oid' => $orderId]);
        return $stmt->rowCount();
    }

    public function releaseOrderKeys(int $orderId): int
    {
        $stmt = $this->pdo->prepare(
            "UPDATE offer_keys
             SET status = 'available', reserved_until = NULL, order_item_id = NULL
             WHERE status = 'reserved'
               AND order_item_id IN (SELECT id FROM order_items WHERE order_id = :oid)"
        );
        $stmt->execute([':oid' => $orderId]);
        return $stmt->rowCount();
    }

    /** @return list<array{id: int, masked_key: string, status: string, sold_at: ?string, revealed_count: int}> */
    public function getMaskedKeysForOrderItem(int $orderItemId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT k.id, k.key_last4, k.status, k.sold_at,
                    (SELECT COUNT(*) FROM key_reveal_logs l WHERE l.offer_key_id = k.id) AS revealed_count
             FROM offer_keys k
             WHERE k.order_item_id = ? AND k.status = 'sold'
             ORDER BY k.id ASC"
        );
        $stmt->execute([$orderItemId]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'masked_key' => Crypto::maskKey((string) $row['key_last4']),
                'status' => $row['status'],
                'sold_at' => $row['sold_at'],
                'revealed_count' => (int) $row['revealed_count'],
            ];
        }
        return $out;
    }

    /** @return list<array{id: int, key: string, masked_key: string, sold_at: ?string}> */
    public function revealKeysForOrderItem(int $orderItemId, int $userId, string $ipAddress): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, key_encrypted, key_iv, key_tag, key_last4, sold_at
             FROM offer_keys
             WHERE order_item_id = ? AND status = 'sold'
             ORDER BY id ASC"
        );
        $stmt->execute([$orderItemId]);
        $rows = $stmt->fetchAll();

        if ($rows === []) {
            throw HttpException::notFound('No fulfilled digital keys found for this item.', 'KEYS_NOT_FOUND');
        }

        $now = gmdate('Y-m-d\TH:i:s\Z');
        $logStmt = $this->pdo->prepare('INSERT INTO key_reveal_logs (offer_key_id, user_id, revealed_at, ip_address) VALUES (?, ?, ?, ?)');
        $out = [];
        foreach ($rows as $row) {
            $plain = $this->crypto->decryptKey(
                (string) $row['key_encrypted'],
                (string) $row['key_iv'],
                (string) $row['key_tag']
            );
            $logStmt->execute([(int) $row['id'], $userId, $now, $ipAddress]);
            $out[] = [
                'id' => (int) $row['id'],
                'key' => $plain,
                'masked_key' => Crypto::maskKey((string) $row['key_last4']),
                'sold_at' => $row['sold_at'],
            ];
        }

        return $out;
    }
}
