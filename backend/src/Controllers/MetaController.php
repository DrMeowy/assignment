<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\ProductRepository;
use App\Repositories\SellerRepository;
use App\Repositories\UserRepository;
use App\Services\CatalogService;
use App\Services\CheckoutService;
use PDO;

final class MetaController
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly CatalogService $catalogService,
        private readonly CheckoutService $checkoutService,
        private readonly SellerRepository $sellerRepo,
        private readonly UserRepository $userRepo,
        private readonly ProductRepository $productRepo,
        private readonly Auth $auth,
    ) {
    }

    public function health(Request $request): void
    {
        $ok = (int) $this->pdo->query('SELECT 1')->fetchColumn() === 1;
        Response::data([
            'status' => $ok ? 'ok' : 'error',
            'php_version' => PHP_VERSION,
            'sqlite_version' => \SQLite3::version()['versionString'],
            'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }

    public function filters(Request $request): void
    {
        Response::data($this->catalogService->getFacets());
    }

    public function currencies(Request $request): void
    {
        $rows = $this->pdo->query('SELECT code, name, symbol, rate_from_eur, decimal_places, is_default FROM currencies ORDER BY is_default DESC, code ASC')->fetchAll();
        foreach ($rows as &$r) {
            $r['rate_from_eur'] = (float) $r['rate_from_eur'];
            $r['decimal_places'] = (int) $r['decimal_places'];
            $r['is_default'] = (bool) $r['is_default'];
        }
        Response::data(['currencies' => $rows]);
    }

    public function paymentMethods(Request $request): void
    {
        Response::data(['payment_methods' => $this->checkoutService->getPaymentMethods()]);
    }

    public function seller(Request $request): void
    {
        $slug = $request->param('slug');
        $seller = $this->sellerRepo->findBySlug($slug);
        if ($seller === null) {
            throw HttpException::notFound("Seller '{$slug}' not found.", 'SELLER_NOT_FOUND');
        }
        $sid = (int) $seller['id'];
        Response::data([
            'seller' => [
                'id' => $sid,
                'slug' => $seller['slug'],
                'name' => $seller['name'],
                'description' => $seller['description'],
                'is_verified' => (bool) $seller['is_verified'],
                'joined_at' => $seller['joined_at'],
                'total_sales' => (int) $seller['total_sales'],
                'avg_rating' => (float) $seller['avg_rating'],
                'rating_count' => (int) $seller['rating_count'],
                'response_time_label' => $seller['response_time_label'],
            ],
            'reviews' => $this->sellerRepo->findReviews($sid),
            'offers' => $this->sellerRepo->findActiveOffers($sid),
        ]);
    }

    public function wishlist(Request $request): void
    {
        $user = $this->auth->requireUser($request);
        $ids = $this->userRepo->getWishlistProductIds((int) $user['id']);
        Response::data(['items' => $this->productRepo->findCardSummariesByIds($ids), 'product_ids' => $ids]);
    }

    public function addWishlist(Request $request): void
    {
        $user = $this->auth->requireUser($request);
        $pid = (int) $request->param('productId');
        $exists = $this->pdo->prepare('SELECT 1 FROM products WHERE id = ? AND is_active = 1 LIMIT 1');
        $exists->execute([$pid]);
        if ($exists->fetchColumn() === false) {
            throw HttpException::notFound('Product not found.', 'PRODUCT_NOT_FOUND');
        }
        $this->userRepo->addWishlist((int) $user['id'], $pid);
        $ids = $this->userRepo->getWishlistProductIds((int) $user['id']);
        Response::data(['product_ids' => $ids, 'wishlist_count' => count($ids)], 201);
    }

    public function removeWishlist(Request $request): void
    {
        $user = $this->auth->requireUser($request);
        $pid = (int) $request->param('productId');
        $this->userRepo->removeWishlist((int) $user['id'], $pid);
        $ids = $this->userRepo->getWishlistProductIds((int) $user['id']);
        Response::data(['product_ids' => $ids, 'wishlist_count' => count($ids)]);
    }
}
