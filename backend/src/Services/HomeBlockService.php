<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\HttpException;
use App\Repositories\HomeRepository;
use App\Repositories\ProductRepository;
use PDO;

final class HomeBlockService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly HomeRepository $homeRepo,
        private readonly ProductRepository $productRepo,
        private readonly CatalogService $catalogService,
    ) {
    }

    /** @return array<string, mixed> */
    public function getLayout(): array
    {
        $blocks = $this->homeRepo->getActiveBlocks();
        $out = [];
        foreach ($blocks as $b) {
            $out[] = [
                'block_key' => $b['block_key'],
                'block_type' => $b['block_type'],
                'title' => $b['title'],
                'subtitle' => $b['subtitle'],
                'endpoint_path' => $b['endpoint_path'],
                'layout_config' => json_decode((string) $b['layout_config_json'], true) ?: [],
                'cta_label' => $b['cta_label'],
                'cta_url' => $b['cta_url'],
                'sort_order' => (int) $b['sort_order'],
            ];
        }

        return [
            'brand' => $this->homeRepo->getSiteConfig('brand'),
            'blocks' => $out,
        ];
    }

    /** @return array<string, mixed> */
    public function getNavigation(): array
    {
        return [
            'brand' => $this->homeRepo->getSiteConfig('brand'),
            'navigation' => $this->homeRepo->getSiteConfig('navigation'),
        ];
    }

    /** @return array<string, mixed> */
    public function getFooter(): array
    {
        return $this->homeRepo->getSiteConfig('footer') ?? ['columns' => [], 'payment_badges' => [], 'copyright' => ''];
    }

    /** @return array<string, mixed> */
    public function resolveBlock(string $blockKey): array
    {
        $block = $this->homeRepo->getBlockByKey($blockKey);
        if ($block === null) {
            throw HttpException::notFound("Homepage block '{$blockKey}' not found.", 'BLOCK_NOT_FOUND');
        }

        $queryConfig = json_decode((string) $block['query_config_json'], true) ?: [];
        $layoutConfig = json_decode((string) $block['layout_config_json'], true) ?: [];

        $items = match ((string) $block['block_type']) {
            'hero_carousel' => $this->buildHeroItems((int) $block['id']),
            'flash_deals' => $this->buildFlashDealItems((int) $block['id'], $layoutConfig),
            'product_rail' => $this->buildDynamicProductRail($queryConfig),
            'collection_strip' => $this->buildCollectionStrip($queryConfig),
            'category_grid', 'promo_banner_row', 'trust_badges' => $this->buildStaticBlockItems((int) $block['id']),
            default => $this->buildStaticBlockItems((int) $block['id']),
        };

        $payload = [
            'block_key' => $block['block_key'],
            'block_type' => $block['block_type'],
            'title' => $block['title'],
            'subtitle' => $block['subtitle'],
            'endpoint_path' => $block['endpoint_path'],
            'layout_config' => $layoutConfig,
            'cta_label' => $block['cta_label'],
            'cta_url' => $block['cta_url'],
            'items' => $items,
        ];

        if ($block['block_type'] === 'flash_deals') {
            $hours = (int) ($layoutConfig['countdown_hours'] ?? 12);
            // Stable rolling UTC deadline at top of next window
            $payload['ends_at'] = gmdate('Y-m-d\TH:00:00\Z', time() + ($hours * 3600));
        }

        return $payload;
    }

    /** @return list<array<string, mixed>> */
    private function buildHeroItems(int $blockId): array
    {
        $rawItems = $this->homeRepo->getBlockItems($blockId);
        $productIds = array_values(array_filter(array_map(static fn (array $r): int => (int) ($r['product_id'] ?? 0), $rawItems)));
        $cardsById = [];
        foreach ($this->productRepo->findCardSummariesByIds($productIds) as $c) {
            $cardsById[(int) $c['id']] = $c;
        }

        $out = [];
        foreach ($rawItems as $row) {
            $pid = (int) ($row['product_id'] ?? 0);
            $card = $cardsById[$pid] ?? null;
            $out[] = [
                'id' => (int) $row['id'],
                'title' => $row['title'],
                'subtitle' => $row['subtitle'],
                'badge_text' => $row['badge_text'],
                'image_url' => $row['image_url'],
                'cta_label' => $row['cta_label'],
                'cta_url' => $row['cta_url'],
                'accent_color' => $row['accent_color'],
                'product' => $card,
            ];
        }
        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function buildFlashDealItems(int $blockId, array $layoutConfig): array
    {
        $rawItems = $this->homeRepo->getBlockItems($blockId);
        $productIds = array_values(array_filter(array_map(static fn (array $r): int => (int) ($r['product_id'] ?? 0), $rawItems)));
        $cards = $this->productRepo->findCardSummariesByIds($productIds);

        if ($cards === []) {
            $res = $this->catalogService->query([
                'sort' => 'discount_desc',
                'in_stock' => true,
                'per_page' => (int) ($layoutConfig['limit'] ?? 5),
            ]);
            return $res['items'];
        }

        return $cards;
    }

    /** @return list<array<string, mixed>> */
    private function buildDynamicProductRail(array $queryConfig): array
    {
        $filters = [
            'sort' => (string) ($queryConfig['sort'] ?? 'popular'),
            'per_page' => (int) ($queryConfig['limit'] ?? 5),
            'in_stock' => true,
        ];
        if (!empty($queryConfig['type'])) {
            $filters['product_types'] = [(string) $queryConfig['type']];
        }
        if (!empty($queryConfig['types']) && is_array($queryConfig['types'])) {
            $filters['product_types'] = $queryConfig['types'];
        }
        if (isset($queryConfig['price_max_cents'])) {
            $filters['price_max_cents'] = (int) $queryConfig['price_max_cents'];
        }
        if (!empty($queryConfig['genre'])) {
            $filters['genres'] = [(string) $queryConfig['genre']];
        }

        return $this->catalogService->query($filters)['items'];
    }

    /** @return list<array<string, mixed>> */
    private function buildCollectionStrip(array $queryConfig): array
    {
        $slugs = $queryConfig['slugs'] ?? [];
        if (!is_array($slugs) || $slugs === []) {
            return $this->buildDynamicProductRail($queryConfig);
        }

        $ph = implode(',', array_fill(0, count($slugs), '?'));
        $stmt = $this->pdo->prepare("SELECT id, slug FROM products WHERE slug IN ({$ph}) AND is_active = 1");
        $stmt->execute(array_values($slugs));
        $idBySlug = [];
        foreach ($stmt->fetchAll() as $row) {
            $idBySlug[(string) $row['slug']] = (int) $row['id'];
        }
        $orderedIds = [];
        foreach ($slugs as $s) {
            if (isset($idBySlug[$s])) {
                $orderedIds[] = $idBySlug[$s];
            }
        }
        return $this->productRepo->findCardSummariesByIds($orderedIds);
    }

    /** @return list<array<string, mixed>> */
    private function buildStaticBlockItems(int $blockId): array
    {
        $rows = $this->homeRepo->getBlockItems($blockId);
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int) $row['id'],
                'item_type' => $row['item_type'],
                'title' => $row['title'],
                'subtitle' => $row['subtitle'],
                'badge_text' => $row['badge_text'],
                'image_url' => $row['image_url'],
                'cta_label' => $row['cta_label'],
                'cta_url' => $row['cta_url'],
                'icon_key' => $row['icon_key'],
                'accent_color' => $row['accent_color'],
                'meta' => json_decode((string) $row['meta_json'], true) ?: [],
            ];
        }
        return $out;
    }
}
