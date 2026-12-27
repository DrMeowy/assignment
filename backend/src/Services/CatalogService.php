<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ProductRepository;
use PDO;

final class CatalogService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly ProductRepository $productRepo,
        private readonly SearchService $searchService,
    ) {
    }

    /**
     * Query the catalog with multi-facet filtering, sorting, pagination, and dynamic facet counts.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function query(array $filters): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(48, max(1, (int) ($filters['per_page'] ?? 12)));
        $offset = ($page - 1) * $perPage;
        $sort = (string) ($filters['sort'] ?? 'popular');

        $where = ['p.is_active = 1'];
        $params = [];

        $fuzzyIds = null;
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $fuzzyIds = $this->searchService->matchProductIds($q, 100);
            if ($fuzzyIds === []) {
                return [
                    'items' => [],
                    'pagination' => ['page' => $page, 'per_page' => $perPage, 'total' => 0, 'total_pages' => 0],
                    'facets' => $this->getFacets(),
                ];
            }
            $ph = [];
            foreach ($fuzzyIds as $i => $fid) {
                $k = ":fq{$i}";
                $ph[] = $k;
                $params[$k] = $fid;
            }
            $where[] = 'p.id IN (' . implode(',', $ph) . ')';
        }

        // Product-level taxonomy filters
        if (!empty($filters['genres'])) {
            $genres = array_map('strtolower', (array) $filters['genres']);
            $ph = $this->bindList($params, 'gen', $genres);
            $where[] = "EXISTS (SELECT 1 FROM product_genres pg JOIN genres g ON g.id = pg.genre_id WHERE pg.product_id = p.id AND LOWER(g.slug) IN ({$ph}))";
        }
        if (!empty($filters['product_types'])) {
            $types = array_map('strtolower', (array) $filters['product_types']);
            $ph = $this->bindList($params, 'pt', $types);
            $where[] = "LOWER(pt.slug) IN ({$ph})";
        }
        if (!empty($filters['tags'])) {
            $tags = array_map('strtolower', (array) $filters['tags']);
            $ph = $this->bindList($params, 'tg', $tags);
            $where[] = "EXISTS (SELECT 1 FROM product_tags ptg JOIN tags t ON t.id = ptg.tag_id WHERE ptg.product_id = p.id AND LOWER(t.slug) IN ({$ph}))";
        }

        // Unified offer-level filter builder so platform/region/seller/delivery/price/discount/stock
        // ALL must match the SAME offer (prevents cross-platform price & out-of-stock leaks!).
        $offerConds = ['o.product_id = p.id', 'o.is_active = 1'];
        $offerJoins = '';
        $hasOfferFilter = false;
        $requireInStock = !empty($filters['in_stock']);

        // Normalize offer filter values for both SQL and ProductRepository hydration
        $offerFilters = [
            'platforms' => !empty($filters['platforms']) ? array_map('strtolower', (array) $filters['platforms']) : [],
            'regions' => !empty($filters['regions']) ? array_map('strtoupper', (array) $filters['regions']) : [],
            'seller' => !empty($filters['seller']) ? strtolower((string) $filters['seller']) : null,
            'delivery_type' => !empty($filters['delivery_type']) ? strtolower((string) $filters['delivery_type']) : null,
            'price_min_cents' => (isset($filters['price_min_cents']) && $filters['price_min_cents'] !== null) ? max(0, (int) $filters['price_min_cents']) : null,
            'price_max_cents' => (isset($filters['price_max_cents']) && $filters['price_max_cents'] !== null) ? max(0, (int) $filters['price_max_cents']) : null,
            'discount_min' => (!empty($filters['discount_min']) && (int) $filters['discount_min'] > 0) ? (int) $filters['discount_min'] : null,
        ];

        $buildOfferConditions = function (string $alias, array &$targetParams, string $prefix) use ($offerFilters, $requireInStock): array {
            $conds = ["{$alias}.product_id = p.id", "{$alias}.is_active = 1"];
            $joins = '';

            if ($offerFilters['platforms'] !== []) {
                $joins .= " INNER JOIN platforms {$prefix}pl ON {$prefix}pl.id = {$alias}.platform_id";
                $ph = $this->bindList($targetParams, "{$prefix}plat", $offerFilters['platforms']);
                $conds[] = "LOWER({$prefix}pl.slug) IN ({$ph})";
            }
            if ($offerFilters['regions'] !== []) {
                $joins .= " INNER JOIN regions {$prefix}r ON {$prefix}r.id = {$alias}.region_id";
                $ph = $this->bindList($targetParams, "{$prefix}reg", $offerFilters['regions']);
                $conds[] = "UPPER({$prefix}r.code) IN ({$ph})";
            }
            if ($offerFilters['seller'] !== null) {
                $joins .= " INNER JOIN sellers {$prefix}s ON {$prefix}s.id = {$alias}.seller_id";
                $targetParams[":{$prefix}seller"] = $offerFilters['seller'];
                $conds[] = "LOWER({$prefix}s.slug) = :{$prefix}seller";
            }
            if ($offerFilters['delivery_type'] !== null) {
                $targetParams[":{$prefix}delivery"] = $offerFilters['delivery_type'];
                $conds[] = "{$alias}.delivery_type = :{$prefix}delivery";
            }
            if ($offerFilters['price_min_cents'] !== null) {
                $targetParams[":{$prefix}pmin"] = $offerFilters['price_min_cents'];
                $conds[] = "{$alias}.price_cents >= :{$prefix}pmin";
            }
            if ($offerFilters['price_max_cents'] !== null) {
                $targetParams[":{$prefix}pmax"] = $offerFilters['price_max_cents'];
                $conds[] = "{$alias}.price_cents <= :{$prefix}pmax";
            }
            if ($offerFilters['discount_min'] !== null) {
                $origExpr = "COALESCE(NULLIF({$alias}.original_price_cents, 0), p.msrp_cents)";
                $targetParams[":{$prefix}dmin"] = $offerFilters['discount_min'];
                $conds[] = "(CASE WHEN {$origExpr} > {$alias}.price_cents AND {$origExpr} > 0 THEN ROUND((({$origExpr} - {$alias}.price_cents) * 100.0) / {$origExpr}) ELSE 0 END) >= CAST(:{$prefix}dmin AS REAL)";
            }
            // Always require available stock when filtering on offers or in_stock=1
            // so cards never match unavailable/out-of-stock offers
            if ($requireInStock || count($conds) > 2) {
                $conds[] = "EXISTS (SELECT 1 FROM offer_keys {$prefix}k WHERE {$prefix}k.offer_id = {$alias}.id AND {$prefix}k.status = 'available')";
            }
            return ['joins' => $joins, 'conds' => $conds];
        };

        $built = $buildOfferConditions('o', $params, 'f_');
        $hasOfferFilter = count($built['conds']) > 2;
        if ($hasOfferFilter) {
            $offerJoins = $built['joins'];
            $offerConds = $built['conds'];
            $where[] = "EXISTS (SELECT 1 FROM offers o{$offerJoins} WHERE " . implode(' AND ', $offerConds) . ')';
        }

        // Price & discount subqueries used for sorting match the exact same offer scope & card formula
        $sortParams = [];
        $sortBuilt = $buildOfferConditions('so', $sortParams, 's_');
        // Always restrict sort price/discount to in-stock offers
        if (!str_contains(implode(' ', $sortBuilt['conds']), 'offer_keys')) {
            $sortBuilt['conds'][] = "EXISTS (SELECT 1 FROM offer_keys s_k WHERE s_k.offer_id = so.id AND s_k.status = 'available')";
        }
        $sortWhereSql = implode(' AND ', $sortBuilt['conds']);
        $priceSubquery = "(SELECT MIN(so.price_cents) FROM offers so{$sortBuilt['joins']} WHERE {$sortWhereSql})";

        $discOrigExpr = "COALESCE(NULLIF(so.original_price_cents, 0), p.msrp_cents)";
        $discountSubquery = "COALESCE((SELECT MAX(CASE WHEN {$discOrigExpr} > so.price_cents AND {$discOrigExpr} > 0 THEN ROUND((({$discOrigExpr} - so.price_cents) * 100.0) / {$discOrigExpr}) ELSE 0 END) FROM offers so{$sortBuilt['joins']} WHERE {$sortWhereSql}), 0)";

        $whereSql = implode(' AND ', $where);

        $countSql = "SELECT COUNT(*) FROM products p INNER JOIN product_types pt ON pt.id = p.product_type_id WHERE {$whereSql}";
        $countStmt = $this->pdo->prepare($countSql);
        foreach ($params as $k => $v) {
            $countStmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $orderBy = match ($sort) {
            'price_asc' => "COALESCE({$priceSubquery}, 99999999) ASC, p.popularity_score DESC",
            'price_desc' => "COALESCE({$priceSubquery}, 0) DESC, p.popularity_score DESC",
            'discount_desc' => "{$discountSubquery} DESC, p.popularity_score DESC",
            'best_selling' => 'p.sales_count DESC, p.popularity_score DESC',
            'rating_desc' => 'COALESCE(p.metacritic_score, 0) DESC, p.popularity_score DESC',
            'release_desc' => "COALESCE(p.release_date, '1900-01-01') DESC",
            default => 'p.popularity_score DESC, p.sales_count DESC',
        };

        // If relevance sort with fuzzy query, preserve fuzzy rank order in PHP
        if ($q !== '' && $sort === 'relevance' && $fuzzyIds !== null) {
            $idStmt = $this->pdo->prepare("SELECT p.id FROM products p INNER JOIN product_types pt ON pt.id = p.product_type_id WHERE {$whereSql}");
            foreach ($params as $k => $v) {
                $idStmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $idStmt->execute();
            $matchedSet = array_flip(array_map(static fn (array $r): int => (int) $r['id'], $idStmt->fetchAll()));
            $orderedIds = array_values(array_filter($fuzzyIds, static fn (int $id): bool => isset($matchedSet[$id])));
            $pageIds = array_slice($orderedIds, $offset, $perPage);
        } else {
            $execParams = in_array($sort, ['price_asc', 'price_desc', 'discount_desc'], true)
                ? array_merge($params, $sortParams)
                : $params;
            $idSql = "SELECT p.id FROM products p INNER JOIN product_types pt ON pt.id = p.product_type_id WHERE {$whereSql} ORDER BY {$orderBy} LIMIT :lim OFFSET :off";
            $idStmt = $this->pdo->prepare($idSql);
            foreach ($execParams as $k => $v) {
                $idStmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
            }
            $idStmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
            $idStmt->bindValue(':off', $offset, PDO::PARAM_INT);
            $idStmt->execute();
            $pageIds = array_map(static fn (array $r): int => (int) $r['id'], $idStmt->fetchAll());
        }

        return [
            'items' => $this->productRepo->findCardSummariesByIds($pageIds, array_merge($offerFilters, ['sort' => $sort])),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => $total > 0 ? (int) ceil($total / $perPage) : 0,
            ],
            'facets' => $this->getFacets(),
        ];
    }

    /** @return array<string, mixed> */
    public function getFacets(): array
    {
        $platforms = $this->pdo->query(
            "SELECT pl.slug, pl.name, pl.color_hex,
                    COUNT(DISTINCT p.id) AS count
             FROM platforms pl
             INNER JOIN offers o ON o.platform_id = pl.id AND o.is_active = 1
             INNER JOIN products p ON p.id = o.product_id AND p.is_active = 1
             WHERE EXISTS (SELECT 1 FROM offer_keys k WHERE k.offer_id = o.id AND k.status = 'available')
             GROUP BY pl.id
             ORDER BY pl.sort_order ASC"
        )->fetchAll();

        $genres = $this->pdo->query(
            "SELECT g.slug, g.name,
                    COUNT(DISTINCT p.id) AS count
             FROM genres g
             INNER JOIN product_genres pg ON pg.genre_id = g.id
             INNER JOIN products p ON p.id = pg.product_id AND p.is_active = 1
             GROUP BY g.id
             ORDER BY g.sort_order ASC"
        )->fetchAll();

        $regions = $this->pdo->query(
            "SELECT r.code, r.name, r.is_global, r.flag_code,
                    COUNT(DISTINCT p.id) AS count
             FROM regions r
             INNER JOIN offers o ON o.region_id = r.id AND o.is_active = 1
             INNER JOIN products p ON p.id = o.product_id AND p.is_active = 1
             WHERE EXISTS (SELECT 1 FROM offer_keys k WHERE k.offer_id = o.id AND k.status = 'available')
             GROUP BY r.id
             ORDER BY r.sort_order ASC"
        )->fetchAll();

        $productTypes = $this->pdo->query(
            "SELECT pt.slug, pt.name,
                    COUNT(DISTINCT p.id) AS count
             FROM product_types pt
             INNER JOIN products p ON p.product_type_id = pt.id AND p.is_active = 1
             GROUP BY pt.id
             ORDER BY pt.sort_order ASC"
        )->fetchAll();

        $priceBounds = $this->pdo->query(
            "SELECT COALESCE(MIN(o.price_cents), 0) AS min_cents, COALESCE(MAX(o.price_cents), 10000) AS max_cents
             FROM offers o
             WHERE o.is_active = 1 AND EXISTS (SELECT 1 FROM offer_keys k WHERE k.offer_id = o.id AND k.status = 'available')"
        )->fetch();

        return [
            'platforms' => $platforms,
            'genres' => $genres,
            'regions' => $regions,
            'product_types' => $productTypes,
            'price_bounds' => [
                'min_cents' => (int) ($priceBounds['min_cents'] ?? 0),
                'max_cents' => (int) ($priceBounds['max_cents'] ?? 10000),
            ],
            'sort_options' => [
                ['value' => 'popular', 'label' => 'Most Popular'],
                ['value' => 'best_selling', 'label' => 'Best Sellers'],
                ['value' => 'price_asc', 'label' => 'Price: Low to High'],
                ['value' => 'price_desc', 'label' => 'Price: High to Low'],
                ['value' => 'discount_desc', 'label' => 'Biggest Discount'],
                ['value' => 'rating_desc', 'label' => 'Highest Rated'],
                ['value' => 'release_desc', 'label' => 'Release Date'],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @param list<string> $values
     */
    private function bindList(array &$params, string $prefix, array $values): string
    {
        $ph = [];
        foreach (array_values($values) as $idx => $val) {
            $key = ":{$prefix}_{$idx}";
            $ph[] = $key;
            $params[$key] = $val;
        }
        return implode(',', $ph);
    }
}
