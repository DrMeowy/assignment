<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class SellerRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM sellers WHERE slug = ? LIMIT 1');
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return list<array<string, mixed>> */
    public function findReviews(int $sellerId, int $limit = 20): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT r.id, r.rating, r.comment, r.created_at, u.display_name AS buyer_name,
                    oi.product_title_snapshot AS product_title, oi.platform_name_snapshot AS platform_name
             FROM seller_reviews r
             INNER JOIN users u ON u.id = r.user_id
             INNER JOIN order_items oi ON oi.id = r.order_item_id
             WHERE r.seller_id = :sid
             ORDER BY r.created_at DESC
             LIMIT :lim"
        );
        $stmt->bindValue(':sid', $sellerId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** @return list<array<string, mixed>> */
    public function findActiveOffers(int $sellerId, int $limit = 24): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT o.id, o.price_cents, o.original_price_cents, o.delivery_type,
                    p.slug AS product_slug, p.title AS product_title, p.cover_image_url,
                    pl.slug AS platform_slug, pl.name AS platform_name, pl.color_hex AS platform_color,
                    r.code AS region_code, r.name AS region_name,
                    (SELECT COUNT(*) FROM offer_keys k WHERE k.offer_id = o.id AND k.status = 'available') AS stock_count
             FROM offers o
             INNER JOIN products p ON p.id = o.product_id
             INNER JOIN platforms pl ON pl.id = o.platform_id
             INNER JOIN regions r ON r.id = o.region_id
             WHERE o.seller_id = :sid AND o.is_active = 1 AND p.is_active = 1
             ORDER BY p.popularity_score DESC, o.price_cents ASC
             LIMIT :lim"
        );
        $stmt->bindValue(':sid', $sellerId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $price = (int) $row['price_cents'];
            $orig = (int) ($row['original_price_cents'] ?? $price);
            $out[] = [
                'id' => (int) $row['id'],
                'price_cents' => $price,
                'original_price_cents' => $orig,
                'discount_percent' => ($orig > $price && $orig > 0) ? (int) round((($orig - $price) / $orig) * 100) : 0,
                'delivery_type' => $row['delivery_type'],
                'stock_count' => (int) $row['stock_count'],
                'product' => [
                    'slug' => $row['product_slug'],
                    'title' => $row['product_title'],
                    'cover_image_url' => $row['cover_image_url'],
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
            ];
        }
        return $out;
    }

    public function recalculateRating(int $sellerId, ?int $newRating = null): void
    {
        if ($newRating !== null) {
            $curStmt = $this->pdo->prepare('SELECT avg_rating, rating_count FROM sellers WHERE id = ? LIMIT 1');
            $curStmt->execute([$sellerId]);
            $cur = $curStmt->fetch();
            if ($cur) {
                $oldCount = max(0, (int) $cur['rating_count']);
                $oldAvg = (float) $cur['avg_rating'];
                $nextCount = $oldCount + 1;
                $nextAvg = round((($oldAvg * $oldCount) + $newRating) / $nextCount, 2);
                $this->pdo->prepare('UPDATE sellers SET avg_rating = ?, rating_count = ? WHERE id = ?')
                    ->execute([$nextAvg, $nextCount, $sellerId]);
                return;
            }
        }

        $stmt = $this->pdo->prepare('SELECT COUNT(*) AS cnt, COALESCE(AVG(rating), 0) AS avg_r FROM seller_reviews WHERE seller_id = ?');
        $stmt->execute([$sellerId]);
        $stats = $stmt->fetch();
        $cnt = (int) ($stats['cnt'] ?? 0);
        if ($cnt === 0) {
            return;
        }
        $avg = round((float) $stats['avg_r'], 2);
        $this->pdo->prepare('UPDATE sellers SET avg_rating = ?, rating_count = ? WHERE id = ?')
            ->execute([$avg, $cnt, $sellerId]);
    }
}
