<?php

declare(strict_types=1);

ini_set('display_errors', '0');

require_once __DIR__ . '/../src/autoload.php';

use App\Controllers\AuthController;
use App\Controllers\CartController;
use App\Controllers\CatalogController;
use App\Controllers\CheckoutController;
use App\Controllers\HomeController;
use App\Controllers\MetaController;
use App\Controllers\OrderController;
use App\Controllers\SearchController;
use App\Core\Auth;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use App\Repositories\CartRepository;
use App\Repositories\HomeRepository;
use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use App\Repositories\SellerRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\CartService;
use App\Services\CatalogService;
use App\Services\CheckoutService;
use App\Services\HomeBlockService;
use App\Services\KeyVaultService;
use App\Services\OrderService;
use App\Services\PaymentSimulatorService;
use App\Services\SearchService;

$config = require __DIR__ . '/../config/config.php';

// CORS headers for direct API access
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && in_array($origin, $config['allowed_origins'], true)) {
    header("Access-Control-Allow-Origin: {$origin}");
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, Idempotency-Key');
    header('Access-Control-Allow-Methods: GET, POST, PATCH, PUT, DELETE, OPTIONS');
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    $pdo = Database::connect($config);
    $crypto = new Crypto((string) $config['vault_secret']);
    $auth = new Auth($pdo, $config['session']);

    // Repositories
    $productRepo = new ProductRepository($pdo);
    $homeRepo = new HomeRepository($pdo);
    $userRepo = new UserRepository($pdo);
    $sellerRepo = new SellerRepository($pdo);
    $cartRepo = new CartRepository($pdo);
    $orderRepo = new OrderRepository($pdo);

    // Services
    $keyVault = new KeyVaultService($pdo, $crypto);
    $searchService = new SearchService($pdo, $productRepo);
    $catalogService = new CatalogService($pdo, $productRepo, $searchService);
    $homeService = new HomeBlockService($pdo, $homeRepo, $productRepo, $catalogService);
    $cartService = new CartService($pdo, $auth, $cartRepo, $keyVault, (string) $config['default_currency']);
    $authService = new AuthService($auth, $userRepo, $cartService);
    $paymentSim = new PaymentSimulatorService();
    $checkoutService = new CheckoutService(
        $pdo, $cartService, $cartRepo, $orderRepo, $keyVault, $paymentSim,
        (int) $config['reservation_ttl_seconds']
    );
    $orderService = new OrderService($pdo, $orderRepo, $checkoutService, $keyVault, $sellerRepo);

    // Controllers
    $authCtrl = new AuthController($authService, $auth);
    $homeCtrl = new HomeController($homeService);
    $catalogCtrl = new CatalogController($catalogService, $productRepo);
    $searchCtrl = new SearchController($searchService, $auth);
    $cartCtrl = new CartController($cartService);
    $checkoutCtrl = new CheckoutController($checkoutService, $auth);
    $orderCtrl = new OrderController($orderService, $auth);
    $metaCtrl = new MetaController($pdo, $catalogService, $checkoutService, $sellerRepo, $userRepo, $productRepo, $auth);

    $router = new Router();

    // Health & Meta
    $router->get('/api/health', [$metaCtrl, 'health']);
    $router->get('/api/meta/filters', [$metaCtrl, 'filters']);
    $router->get('/api/meta/currencies', [$metaCtrl, 'currencies']);
    $router->get('/api/meta/payment-methods', [$metaCtrl, 'paymentMethods']);

    // Homepage (separate DB-backed block endpoints)
    $router->get('/api/home/layout', [$homeCtrl, 'layout']);
    $router->get('/api/home/navigation', [$homeCtrl, 'navigation']);
    $router->get('/api/home/footer', [$homeCtrl, 'footer']);
    foreach ([
        'hero',
        'categories',
        'flash-deals',
        'trending',
        'promo-banners',
        'best-sellers',
        'under-10',
        'gift-cards',
        'coming-soon',
        'trust-badges',
    ] as $blockKey) {
        $router->get("/api/home/blocks/{$blockKey}", static fn (Request $r) => $homeCtrl->namedBlock($blockKey));
    }
    $router->get('/api/home/blocks/{blockKey}', [$homeCtrl, 'block']);

    // Catalog, Products & Sellers
    $router->get('/api/catalog', [$catalogCtrl, 'index']);
    $router->get('/api/products/{slug}', [$catalogCtrl, 'product']);
    $router->get('/api/products/{slug}/offers', [$catalogCtrl, 'productOffers']);
    $router->get('/api/sellers/{slug}', [$metaCtrl, 'seller']);

    // Fuzzy Search
    $router->get('/api/search', [$searchCtrl, 'search']);
    $router->get('/api/search/suggest', [$searchCtrl, 'suggest']);
    $router->get('/api/search/trending', [$searchCtrl, 'trending']);

    // Auth
    $router->post('/api/auth/register', [$authCtrl, 'register']);
    $router->post('/api/auth/login', [$authCtrl, 'login']);
    $router->post('/api/auth/logout', [$authCtrl, 'logout']);
    $router->get('/api/auth/me', [$authCtrl, 'me']);

    // Wishlist
    $router->get('/api/wishlist', [$metaCtrl, 'wishlist']);
    $router->post('/api/wishlist/{productId}', [$metaCtrl, 'addWishlist']);
    $router->delete('/api/wishlist/{productId}', [$metaCtrl, 'removeWishlist']);

    // Cart (guest + auth)
    $router->get('/api/cart', [$cartCtrl, 'show']);
    $router->post('/api/cart/items', [$cartCtrl, 'addItem']);
    $router->patch('/api/cart/items/{itemId}', [$cartCtrl, 'updateItem']);
    $router->delete('/api/cart/items/{itemId}', [$cartCtrl, 'removeItem']);
    $router->delete('/api/cart', [$cartCtrl, 'clear']);
    $router->post('/api/cart/validate-coupon', [$cartCtrl, 'validateCoupon']);

    // Checkout & Simulated Payment
    $router->post('/api/checkout/preview', [$checkoutCtrl, 'preview']);
    $router->post('/api/checkout/orders', [$checkoutCtrl, 'createOrder']);
    $router->post('/api/checkout/orders/{orderNumber}/pay', [$checkoutCtrl, 'pay']);
    $router->post('/api/checkout/orders/{orderNumber}/cancel', [$checkoutCtrl, 'cancel']);
    $router->post('/api/checkout/orders/{orderNumber}/restore-cart', [$checkoutCtrl, 'restoreCart']);

    // Orders & Key Vault
    $router->get('/api/orders', [$orderCtrl, 'index']);
    $router->get('/api/orders/{orderNumber}', [$orderCtrl, 'show']);
    $router->post('/api/orders/{orderNumber}/items/{itemId}/reveal', [$orderCtrl, 'reveal']);
    $router->post('/api/orders/{orderNumber}/items/{itemId}/review', [$orderCtrl, 'review']);

    $request = Request::fromGlobals();
    $request->user = $auth->resolveUser($request);
    $router->dispatch($request);
} catch (HttpException $e) {
    Response::error($e->errorCode, $e->getMessage(), $e->status, $e->details);
} catch (\Throwable $e) {
    $isDev = ($config['env'] ?? 'development') === 'development';
    Response::error(
        'INTERNAL_ERROR',
        $isDev ? $e->getMessage() : 'An unexpected server error occurred.',
        500,
        $isDev ? ['file' => basename($e->getFile()), 'line' => $e->getLine()] : null
    );
}
