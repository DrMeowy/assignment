<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class ProductRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Hydrate normalized product card summaries for a list of product IDs, preserving order.
     * When $offerFilters are passed (platform/region/seller/delivery_type/price bounds),
     * the displayed best_offer, price, and discount reflect the matching offer(s).
     *
     * @param list<int> $productIds
     * @param array<string, mixed> $offerFilters
     * @return list<array<string, mixed>>
     */
    public function findCardSummariesByIds(array $productIds, array $offerFilters = []): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));
        if ($productIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($productIds), '?'));
        $sql = "
            SELECT
                p.id,
                p.slug,
                p.title,
                p.subtitle,
                p.short_description,
                p.release_date,
                p.metacritic_score,
                p.msrp_cents,
                p.cover_image_url,
                p.hero_image_url,
                p.popularity_score,
                p.sales_count,
                pt.slug AS product_type_slug,
                pt.name AS product_type_name,
                (
                    SELECT COUNT(*)
                    FROM offers o2
                    WHERE o2.product_id = p.id
                      AND o2.is_active = 1
                      AND EXISTS (SELECT 1 FROM offer_keys k2 WHERE k2.offer_id = o2.id AND k2.status = 'available')
                ) AS offer_count,
                (
                    SELECT COALESCE(COUNT(*), 0)
                    FROM offer_keys k3
                    INNER JOIN offers o3 ON o3.id = k3.offer_id
                    WHERE o3.product_id = p.id AND o3.is_active = 1 AND k3.status = 'available'
                ) AS total_stock
            FROM products p
            INNER JOIN product_types pt ON pt.id = p.product_type_id
            WHERE p.id IN ({$placeholders}) AND p.is_active = 1
        ";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($productIds);
        $rows = $stmt->fetchAll();

        // Fetch lowest in-stock offer per product (respecting active offer filters when supplied)
        $offerWhere = [
            "o.product_id IN ({$placeholders})",
            'o.is_active = 1',
            "EXISTS (SELECT 1 FROM offer_keys k WHERE k.offer_id = o.id AND k.status = 'available')",
        ];
        $offerParams = $productIds;

        if (!empty($offerFilters['platforms'])) {
            $plats = array_map('strtolower', (array) $offerFilters['platforms']);
            $offerWhere[] = 'LOWER(pl.slug) IN (' . implode(',', array_fill(0, count($plats), '?')) . ')';
            array_push($offerParams, ...$plats);
        }
        if (!empty($offerFilters['regions'])) {
            $regs = array_map('strtoupper', (array) $offerFilters['regions']);
            $offerWhere[] = 'UPPER(r.code) IN (' . implode(',', array_fill(0, count($regs), '?')) . ')';
            array_push($offerParams, ...$regs);
        }
        if (!empty($offerFilters['seller'])) {
            $offerWhere[] = 'LOWER(s.slug) = ?';
            $offerParams[] = strtolower((string) $offerFilters['seller']);
        }
        if (!empty($offerFilters['delivery_type'])) {
            $offerWhere[] = 'o.delivery_type = ?';
            $offerParams[] = (string) $offerFilters['delivery_type'];
        }
        if (isset($offerFilters['price_min_cents']) && $offerFilters['price_min_cents'] !== null) {
            $offerWhere[] = 'o.price_cents >= ?';
            $offerParams[] = (int) $offerFilters['price_min_cents'];
        }
        if (isset($offerFilters['price_max_cents']) && $offerFilters['price_max_cents'] !== null) {
            $offerWhere[] = 'o.price_cents <= ?';
            $offerParams[] = (int) $offerFilters['price_max_cents'];
        }
        if (!empty($offerFilters['discount_min'])) {
            $offerWhere[] = "(CASE WHEN COALESCE(NULLIF(o.original_price_cents, 0), p_ref.msrp_cents) > o.price_cents AND COALESCE(NULLIF(o.original_price_cents, 0), p_ref.msrp_cents) > 0 THEN ROUND(((COALESCE(NULLIF(o.original_price_cents, 0), p_ref.msrp_cents) - o.price_cents) * 100.0) / COALESCE(NULLIF(o.original_price_cents, 0), p_ref.msrp_cents)) ELSE 0 END) >= CAST(? AS REAL)";
            $offerParams[] = (int) $offerFilters['discount_min'];
        }

        $sortMode = (string) ($offerFilters['sort'] ?? 'price_asc');
        $offerOrderBy = $sortMode === 'discount_desc'
            ? "(CASE WHEN COALESCE(NULLIF(o.original_price_cents, 0), p_ref.msrp_cents) > o.price_cents AND COALESCE(NULLIF(o.original_price_cents, 0), p_ref.msrp_cents) > 0 THEN ROUND(((COALESCE(NULLIF(o.original_price_cents, 0), p_ref.msrp_cents) - o.price_cents) * 100.0) / COALESCE(NULLIF(o.original_price_cents, 0), p_ref.msrp_cents)) ELSE 0 END) DESC, o.price_cents ASC"
            : 'o.price_cents ASC, o.id ASC';

        $offerSql = "
            SELECT
                o.id AS offer_id,
                o.product_id,
                o.price_cents,
                o.original_price_cents,
                o.delivery_type,
                pl.slug AS platform_slug,
                pl.name AS platform_name,
                pl.color_hex AS platform_color,
                r.code AS region_code,
                r.name AS region_name,
                r.is_global AS region_is_global,
                s.slug AS seller_slug,
                s.name AS seller_name,
                s.avg_rating AS seller_rating,
                (SELECT COUNT(*) FROM offer_keys k WHERE k.offer_id = o.id AND k.status = 'available') AS stock_count
            FROM offers o
            INNER JOIN products p_ref ON p_ref.id = o.product_id
            INNER JOIN platforms pl ON pl.id = o.platform_id
            INNER JOIN regions r ON r.id = o.region_id
            INNER JOIN sellers s ON s.id = o.seller_id
            WHERE " . implode(' AND ', $offerWhere) . "
            ORDER BY {$offerOrderBy}
        ";
        $offerStmt = $this->pdo->prepare($offerSql);
        foreach (array_values($offerParams) as $idx => $val) {
            $offerStmt->bindValue($idx + 1, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $offerStmt->execute();
        $bestOffers = [];
        $productPlatforms = [];
        foreach ($offerStmt->fetchAll() as $of) {
            $pid = (int) $of['product_id'];
            if (!isset($bestOffers[$pid])) {
                $bestOffers[$pid] = $of;
            }
            $pslug = (string) $of['platform_slug'];
            if (!isset($productPlatforms[$pid][$pslug])) {
                $productPlatforms[$pid][$pslug] = [
                    'slug' => $pslug,
                    'name' => $of['platform_name'],
                    'color_hex' => $of['platform_color'],
                ];
            }
        }

        // Fetch genres
        $genreStmt = $this->pdo->prepare(
            "SELECT pg.product_id, g.slug, g.name
             FROM product_genres pg
             INNER JOIN genres g ON g.id = pg.genre_id
             WHERE pg.product_id IN ({$placeholders})
             ORDER BY g.sort_order ASC"
        );
        $genreStmt->execute($productIds);
        $productGenres = [];
        foreach ($genreStmt->fetchAll() as $gr) {
            $productGenres[(int) $gr['product_id']][] = ['slug' => $gr['slug'], 'name' => $gr['name']];
        }

        $byId = [];
        foreach ($rows as $row) {
            $pid = (int) $row['id'];
            $best = $bestOffers[$pid] ?? null;
            $priceCents = $best !== null ? (int) $best['price_cents'] : null;
            $origCents = $best !== null ? (int) ($best['original_price_cents'] ?? $row['msrp_cents']) : (int) $row['msrp_cents'];
            if ($origCents < ($priceCents ?? 0)) {
                $origCents = (int) $row['msrp_cents'];
            }
            $discountPercent = ($priceCents !== null && $origCents > $priceCents && $origCents > 0)
                ? (int) round((($origCents - $priceCents) / $origCents) * 100)
                : 0;

            $byId[$pid] = [
                'id' => $pid,
                'slug' => $row['slug'],
                'title' => $row['title'],
                'subtitle' => $row['subtitle'],
                'short_description' => $row['short_description'],
                'cover_image_url' => $row['cover_image_url'],
                'hero_image_url' => $row['hero_image_url'],
                'product_type' => [
                    'slug' => $row['product_type_slug'],
                    'name' => $row['product_type_name'],
                ],
                'release_date' => $row['release_date'],
                'metacritic_score' => $row['metacritic_score'] !== null ? (int) $row['metacritic_score'] : null,
                'msrp_cents' => (int) $row['msrp_cents'],
                'lowest_price_cents' => $priceCents,
                'original_price_cents' => $origCents,
                'discount_percent' => $discountPercent,
                'offer_count' => (int) $row['offer_count'],
                'total_stock' => (int) $row['total_stock'],
                'in_stock' => (int) $row['total_stock'] > 0,
                'sales_count' => (int) $row['sales_count'],
                'popularity_score' => (float) $row['popularity_score'],
                'platforms' => array_values($productPlatforms[$pid] ?? []),
                'genres' => $productGenres[$pid] ?? [],
                'best_offer' => $best !== null ? [
                    'id' => (int) $best['offer_id'],
                    'price_cents' => (int) $best['price_cents'],
                    'original_price_cents' => $origCents,
                    'delivery_type' => $best['delivery_type'],
                    'stock_count' => (int) $best['stock_count'],
                    'platform' => [
                        'slug' => $best['platform_slug'],
                        'name' => $best['platform_name'],
                        'color_hex' => $best['platform_color'],
                    ],
                    'region' => [
                        'code' => $best['region_code'],
                        'name' => $best['region_name'],
                        'is_global' => (bool) $best['region_is_global'],
                    ],
                    'seller' => [
                        'slug' => $best['seller_slug'],
                        'name' => $best['seller_name'],
                        'avg_rating' => (float) $best['seller_rating'],
                    ],
                ] : null,
            ];
        }

        $ordered = [];
        foreach ($productIds as $id) {
            if (isset($byId[$id])) {
                $ordered[] = $byId[$id];
            }
        }
        return $ordered;
    }

    /** @return array<string, mixed>|null */
    public function findBySlug(string $slug): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT
                p.*,
                pt.slug AS product_type_slug,
                pt.name AS product_type_name,
                pub.slug AS publisher_slug,
                pub.name AS publisher_name,
                dev.slug AS developer_slug,
                dev.name AS developer_name
             FROM products p
             INNER JOIN product_types pt ON pt.id = p.product_type_id
             LEFT JOIN publishers pub ON pub.id = p.publisher_id
             LEFT JOIN developers dev ON dev.id = p.developer_id
             WHERE p.slug = :slug AND p.is_active = 1
             LIMIT 1"
        );
        $stmt->execute([':slug' => $slug]);
        $product = $stmt->fetch();
        if (!$product) {
            return null;
        }

        $pid = (int) $product['id'];

        $mediaStmt = $this->pdo->prepare('SELECT id, media_type, url, thumbnail_url, alt_text, sort_order FROM product_media WHERE product_id = ? ORDER BY sort_order ASC');
        $mediaStmt->execute([$pid]);

        $editionStmt = $this->pdo->prepare('SELECT id, slug, name, sort_order FROM product_editions WHERE product_id = ? ORDER BY sort_order ASC');
        $editionStmt->execute([$pid]);

        $genreStmt = $this->pdo->prepare('SELECT g.slug, g.name FROM product_genres pg JOIN genres g ON g.id = pg.genre_id WHERE pg.product_id = ? ORDER BY g.sort_order ASC');
        $genreStmt->execute([$pid]);

        $tagStmt = $this->pdo->prepare('SELECT t.slug, t.name FROM product_tags pt JOIN tags t ON t.id = pt.tag_id WHERE pt.product_id = ?');
        $tagStmt->execute([$pid]);

        $reqStmt = $this->pdo->prepare('SELECT tier, os, processor, memory, graphics, storage FROM product_system_requirements WHERE product_id = ?');
        $reqStmt->execute([$pid]);
        $reqs = [];
        foreach ($reqStmt->fetchAll() as $r) {
            $reqs[$r['tier']] = $r;
        }

        $card = $this->findCardSummariesByIds([$pid])[0] ?? null;

        return [
            'id' => $pid,
            'slug' => $product['slug'],
            'title' => $product['title'],
            'subtitle' => $product['subtitle'],
            'short_description' => $product['short_description'],
            'description' => $product['description'],
            'release_date' => $product['release_date'],
            'metacritic_score' => $product['metacritic_score'] !== null ? (int) $product['metacritic_score'] : null,
            'age_rating' => $product['age_rating'],
            'msrp_cents' => (int) $product['msrp_cents'],
            'cover_image_url' => $product['cover_image_url'],
            'hero_image_url' => $product['hero_image_url'],
            'product_type' => [
                'slug' => $product['product_type_slug'],
                'name' => $product['product_type_name'],
            ],
            'publisher' => $product['publisher_slug'] ? ['slug' => $product['publisher_slug'], 'name' => $product['publisher_name']] : null,
            'developer' => $product['developer_slug'] ? ['slug' => $product['developer_slug'], 'name' => $product['developer_name']] : null,
            'media' => $mediaStmt->fetchAll(),
            'editions' => $editionStmt->fetchAll(),
            'genres' => $genreStmt->fetchAll(),
            'tags' => $tagStmt->fetchAll(),
            'system_requirements' => $reqs,
            'lowest_price_cents' => $card['lowest_price_cents'] ?? null,
            'original_price_cents' => $card['original_price_cents'] ?? (int) $product['msrp_cents'],
            'discount_percent' => $card['discount_percent'] ?? 0,
            'offer_count' => $card['offer_count'] ?? 0,
            'total_stock' => $card['total_stock'] ?? 0,
            'in_stock' => $card['in_stock'] ?? false,
            'platforms' => $card['platforms'] ?? [],
            'best_offer' => $card['best_offer'] ?? null,
        ];
    }

    /**
     * Fetch offers for a specific product with optional filters and sorting.
     *
     * @param array<string, mixed> $filters
     * @return list<array<string, mixed>>
     */
    public function findOffersForProduct(int $productId, array $filters = []): array
    {
        $where = ['o.product_id = :pid', 'o.is_active = 1'];
        $params = [':pid' => $productId];

        if (!empty($filters['platform'])) {
            $where[] = 'pl.slug = :platform';
            $params[':platform'] = (string) $filters['platform'];
        }
        if (!empty($filters['region'])) {
            $where[] = 'r.code = :region';
            $params[':region'] = strtoupper((string) $filters['region']);
        }
        if (!empty($filters['edition'])) {
            $where[] = 'pe.slug = :edition';
            $params[':edition'] = (string) $filters['edition'];
        }
        if (!empty($filters['delivery_type'])) {
            $where[] = 'o.delivery_type = :delivery';
            $params[':delivery'] = (string) $filters['delivery_type'];
        }

        $orderBy = match ((string) ($filters['sort'] ?? 'price_asc')) {
            'price_desc' => 'o.price_cents DESC',
            'rating_desc' => 's.avg_rating DESC, o.price_cents ASC',
            'instant_first' => "CASE WHEN o.delivery_type = 'instant' THEN 0 ELSE 1 END, o.price_cents ASC",
            default => 'CASE WHEN stock_count > 0 THEN 0 ELSE 1 END, o.price_cents ASC',
        };

        $sql = "
            SELECT
                o.id,
                o.product_id,
                o.price_cents,
                o.original_price_cents,
                o.delivery_type,
                o.activation_instructions,
                o.is_promoted,
                pe.slug AS edition_slug,
                pe.name AS edition_name,
                pl.slug AS platform_slug,
                pl.name AS platform_name,
                pl.color_hex AS platform_color,
                r.code AS region_code,
                r.name AS region_name,
                r.is_global AS region_is_global,
                r.flag_code AS region_flag_code,
                s.id AS seller_id,
                s.slug AS seller_slug,
                s.name AS seller_name,
                s.is_verified AS seller_verified,
                s.total_sales AS seller_total_sales,
                s.avg_rating AS seller_avg_rating,
                s.rating_count AS seller_rating_count,
                s.response_time_label AS seller_response_time,
                (SELECT COUNT(*) FROM offer_keys k WHERE k.offer_id = o.id AND k.status = 'available') AS stock_count
            FROM offers o
            LEFT JOIN product_editions pe ON pe.id = o.edition_id
            INNER JOIN platforms pl ON pl.id = o.platform_id
            INNER JOIN regions r ON r.id = o.region_id
            INNER JOIN sellers s ON s.id = o.seller_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY {$orderBy}
        ";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $results = [];
        foreach ($stmt->fetchAll() as $row) {
            $price = (int) $row['price_cents'];
            $orig = (int) ($row['original_price_cents'] ?? $price);
            $discount = ($orig > $price && $orig > 0) ? (int) round((($orig - $price) / $orig) * 100) : 0;

            $results[] = [
                'id' => (int) $row['id'],
                'product_id' => (int) $row['product_id'],
                'price_cents' => $price,
                'original_price_cents' => $orig,
                'discount_percent' => $discount,
                'delivery_type' => $row['delivery_type'],
                'activation_instructions' => $row['activation_instructions'],
                'is_promoted' => (bool) $row['is_promoted'],
                'stock_count' => (int) $row['stock_count'],
                'in_stock' => (int) $row['stock_count'] > 0,
                'edition' => $row['edition_slug'] ? ['slug' => $row['edition_slug'], 'name' => $row['edition_name']] : null,
                'platform' => [
                    'slug' => $row['platform_slug'],
                    'name' => $row['platform_name'],
                    'color_hex' => $row['platform_color'],
                ],
                'region' => [
                    'code' => $row['region_code'],
                    'name' => $row['region_name'],
                    'is_global' => (bool) $row['region_is_global'],
                    'flag_code' => $row['region_flag_code'],
                ],
                'seller' => [
                    'id' => (int) $row['seller_id'],
                    'slug' => $row['seller_slug'],
                    'name' => $row['seller_name'],
                    'is_verified' => (bool) $row['seller_verified'],
                    'total_sales' => (int) $row['seller_total_sales'],
                    'avg_rating' => (float) $row['seller_avg_rating'],
                    'rating_count' => (int) $row['seller_rating_count'],
                    'response_time_label' => $row['seller_response_time'],
                ],
            ];
        }

        return $results;
    }

    /** @return list<array<string, mixed>> */
    public function findRelatedProducts(int $productId, int $limit = 4): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT DISTINCT p2.id
             FROM products p2
             LEFT JOIN product_genres pg2 ON pg2.product_id = p2.id
             WHERE p2.id != :pid
               AND p2.is_active = 1
               AND (
                   pg2.genre_id IN (SELECT genre_id FROM product_genres WHERE product_id = :pid2)
                   OR p2.product_type_id = (SELECT product_type_id FROM products WHERE id = :pid3)
               )
             ORDER BY p2.popularity_score DESC
             LIMIT :lim"
        );
        $stmt->bindValue(':pid', $productId, PDO::PARAM_INT);
        $stmt->bindValue(':pid2', $productId, PDO::PARAM_INT);
        $stmt->bindValue(':pid3', $productId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $ids = array_map(static fn (array $r): int => (int) $r['id'], $stmt->fetchAll());
        return $this->findCardSummariesByIds($ids);
    }

    /** @return list<array{id: int, title: string, slug: string, aliases: string}> */
    public function fetchSearchCandidates(): array
    {
        $stmt = $this->pdo->query(
            "SELECT p.id, p.title, p.slug,
                    COALESCE((SELECT GROUP_CONCAT(a.alias, ' ') FROM product_search_aliases a WHERE a.product_id = p.id), '') AS aliases
             FROM products p
             WHERE p.is_active = 1"
        );
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'title' => (string) $row['title'],
                'slug' => (string) $row['slug'],
                'aliases' => (string) $row['aliases'],
            ];
        }
        return $out;
    }
}
