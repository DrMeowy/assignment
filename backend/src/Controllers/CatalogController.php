<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\ProductRepository;
use App\Services\CatalogService;

final class CatalogController
{
    public function __construct(
        private readonly CatalogService $catalogService,
        private readonly ProductRepository $productRepo,
    ) {
    }

    public function index(Request $request): void
    {
        $priceMin = $request->queryString('price_min');
        $priceMax = $request->queryString('price_max');
        $discountMin = $request->queryString('discount_min');

        $minCents = ($priceMin !== null && is_numeric($priceMin)) ? max(0, (int) round(((float) $priceMin) * 100)) : null;
        $maxCents = ($priceMax !== null && is_numeric($priceMax)) ? max(0, (int) round(((float) $priceMax) * 100)) : null;
        $discMin = ($discountMin !== null && is_numeric($discountMin)) ? max(0, min(99, (int) $discountMin)) : null;

        $filters = [
            'q' => $request->queryString('q', ''),
            'platforms' => $request->queryList('platform'),
            'genres' => $request->queryList('genre'),
            'regions' => $request->queryList('region'),
            'product_types' => $request->queryList('product_type'),
            'tags' => $request->queryList('tag'),
            'seller' => $request->queryString('seller'),
            'delivery_type' => $request->queryString('delivery_type'),
            'price_min_cents' => $minCents,
            'price_max_cents' => $maxCents,
            'discount_min' => $discMin,
            'in_stock' => $request->queryBool('in_stock', false),
            'sort' => $request->queryString('sort', $request->queryString('q') ? 'relevance' : 'popular'),
            'page' => max(1, $request->queryInt('page', 1)),
            'per_page' => min(48, max(1, $request->queryInt('per_page', 12))),
        ];

        Response::data($this->catalogService->query($filters));
    }

    public function product(Request $request): void
    {
        $slug = $request->param('slug');
        $product = $this->productRepo->findBySlug($slug);
        if ($product === null) {
            throw HttpException::notFound("Product '{$slug}' not found.", 'PRODUCT_NOT_FOUND');
        }
        $product['offers'] = $this->productRepo->findOffersForProduct((int) $product['id']);
        $product['related'] = $this->productRepo->findRelatedProducts((int) $product['id'], 4);
        Response::data($product);
    }

    public function productOffers(Request $request): void
    {
        $slug = $request->param('slug');
        $product = $this->productRepo->findBySlug($slug);
        if ($product === null) {
            throw HttpException::notFound("Product '{$slug}' not found.", 'PRODUCT_NOT_FOUND');
        }

        $offers = $this->productRepo->findOffersForProduct((int) $product['id'], [
            'platform' => $request->queryString('platform'),
            'region' => $request->queryString('region'),
            'edition' => $request->queryString('edition'),
            'delivery_type' => $request->queryString('delivery_type'),
            'sort' => $request->queryString('sort', 'price_asc'),
        ]);

        Response::data(['product_slug' => $slug, 'offers' => $offers]);
    }
}
