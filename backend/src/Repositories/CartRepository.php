<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class CartRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string, mixed>|null */
    public function findByUserId(int $userId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM carts WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<string, mixed>|null */
    public function findByGuestTokenHash(string $tokenHash): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM carts WHERE guest_token_hash = ? LIMIT 1');
        $stmt->execute([$tokenHash]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createForUser(int $userId, string $currency = 'EUR'): array
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $this->pdo->prepare('INSERT INTO carts (user_id, currency_code, created_at, updated_at) VALUES (?, ?, ?, ?)')
            ->execute([$userId, $currency, $now, $now]);
        return $this->findByUserId($userId) ?? [];
    }

    public function createForGuest(string $tokenHash, string $currency = 'EUR'): array
    {
        $now = gmdate('Y-m-d\TH:i:s\Z');
        $this->pdo->prepare('INSERT INTO carts (guest_token_hash, currency_code, created_at, updated_at) VALUES (?, ?, ?, ?)')
            ->execute([$tokenHash, $currency, $now, $now]);
        return $this->findByGuestTokenHash($tokenHash) ?? [];
    }

    /** @return list<array<string, mixed>> */
    public function getItemsDetailed(int $cartId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                ci.id,
                ci.cart_id,
                ci.offer_id,
                ci.quantity,
                ci.unit_price_snapshot_cents,
                ci.added_at,
                o.price_cents AS live_price_cents,
                o.original_price_cents,
                o.delivery_type,
                o.is_active AS offer_active,
                p.id AS product_id,
                p.slug AS product_slug,
                p.title AS product_title,
                p.cover_image_url,
                pe.name AS edition_name,
                pl.id AS platform_id,
                pl.slug AS platform_slug,
                pl.name AS platform_name,
                pl.color_hex AS platform_color,
                r.id AS region_id,
                r.code AS region_code,
                r.name AS region_name,
                s.id AS seller_id,
                s.slug AS seller_slug,
                s.name AS seller_name,
                s.avg_rating AS seller_rating,
                (SELECT COUNT(*) FROM offer_keys k WHERE k.offer_id = o.id AND k.status = 'available') AS stock_count
             FROM cart_items ci
             INNER JOIN offers o ON o.id = ci.offer_id
             INNER JOIN products p ON p.id = o.product_id
             LEFT JOIN product_editions pe ON pe.id = o.edition_id
             INNER JOIN platforms pl ON pl.id = o.platform_id
             INNER JOIN regions r ON r.id = o.region_id
             INNER JOIN sellers s ON s.id = o.seller_id
             WHERE ci.cart_id = ?
             ORDER BY ci.added_at DESC, ci.id DESC"
        );
        $stmt->execute([$cartId]);
        return $stmt->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function findCouponByCode(string $code): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM coupons WHERE code = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([strtoupper(trim($code))]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function clearCart(int $cartId): void
    {
        $this->pdo->prepare('DELETE FROM cart_items WHERE cart_id = ?')->execute([$cartId]);
        $this->pdo->prepare('UPDATE carts SET updated_at = ? WHERE id = ?')->execute([gmdate('Y-m-d\TH:i:s\Z'), $cartId]);
    }
}
