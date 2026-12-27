<?php

declare(strict_types=1);

/**
 * ENEB Marketplace — Lightweight Zero-Dependency PHP 8.3 Test Runner
 *
 * Runs against an isolated temporary SQLite database so the working
 * backend/database/marketplace.sqlite is NEVER modified or reset.
 *
 * Usage:
 *   php tests/run.php
 */

require_once __DIR__ . '/../backend/src/autoload.php';
require_once __DIR__ . '/../backend/database/seed.php';

use App\Core\Auth;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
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

// ---------------------------------------------------------------------------
// Test harness
// ---------------------------------------------------------------------------
$passed = 0;
$failed = 0;
$failures = [];

function test(string $name, callable $fn): void
{
    global $passed, $failed, $failures;
    try {
        $fn();
        $passed++;
        echo "  [PASS] {$name}\n";
    } catch (\Throwable $e) {
        $failed++;
        $msg = $e->getMessage();
        $failures[] = "{$name}: {$msg}";
        echo "  [FAIL] {$name} — {$msg}\n";
    }
}

function assertTrue(bool $cond, string $msg = 'Expected condition to be true'): void
{
    if (!$cond) {
        throw new \RuntimeException($msg);
    }
}

function assertSame(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        $prefix = $msg !== '' ? "{$msg} — " : '';
        throw new \RuntimeException($prefix . 'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function assertThrowsHttp(int $expectedStatus, callable $fn, ?string $expectedCode = null): HttpException
{
    try {
        $fn();
    } catch (HttpException $e) {
        if ($e->status !== $expectedStatus) {
            throw new \RuntimeException("Expected HTTP {$expectedStatus}, got HTTP {$e->status} ({$e->errorCode}: {$e->getMessage()})");
        }
        if ($expectedCode !== null && $e->errorCode !== $expectedCode) {
            throw new \RuntimeException("Expected error code {$expectedCode}, got {$e->errorCode}");
        }
        return $e;
    }
    throw new \RuntimeException("Expected HttpException({$expectedStatus}), but nothing was thrown.");
}

function makeRequest(
    string $method = 'GET',
    string $path = '/',
    array $body = [],
    array $cookies = [],
    ?array $user = null,
    array $query = [],
    array $headers = [],
): Request {
    $raw = $body !== [] ? (json_encode($body) ?: '') : '';
    return new Request(
        method: $method,
        path: $path,
        query: $query,
        headers: $headers,
        cookies: $cookies,
        rawBody: $raw,
        params: [],
        user: $user,
    );
}

// ---------------------------------------------------------------------------
// Isolated Temp SQLite DB Setup
// ---------------------------------------------------------------------------
$baseConfig = require __DIR__ . '/../backend/config/config.php';
$tmpDb = __DIR__ . '/.tmp-eneb-test-' . bin2hex(random_bytes(4)) . '.sqlite';
$config = array_merge($baseConfig, ['db_path' => $tmpDb]);

$pdo = null;
$cleanup = static function () use ($tmpDb, &$pdo): void {
    $pdo = null;
    Database::reset();
    gc_collect_cycles();
    foreach (['', '-wal', '-shm'] as $suffix) {
        $f = $tmpDb . $suffix;
        if (is_file($f)) {
            @unlink($f);
        }
    }
};

register_shutdown_function($cleanup);

try {
    echo "Setting up isolated temp DB: " . basename($tmpDb) . "\n";
    $pdo = Database::connect($config);
    $schema = file_get_contents(__DIR__ . '/../backend/database/schema.sql');
    if ($schema === false) {
        throw new \RuntimeException('Unable to read backend/database/schema.sql');
    }
    $pdo->exec($schema);

    ob_start();
    seedMarketplace($pdo, $config);
    ob_end_clean();

    // Wire services
    $crypto = new Crypto((string) $config['vault_secret']);
    $auth = new Auth($pdo, $config['session']);
    $productRepo = new ProductRepository($pdo);
    $homeRepo = new HomeRepository($pdo);
    $userRepo = new UserRepository($pdo);
    $sellerRepo = new SellerRepository($pdo);
    $cartRepo = new CartRepository($pdo);
    $orderRepo = new OrderRepository($pdo);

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

    // Fetch fixture users
    $demoUser = $userRepo->findByEmail('demo@eneb.local');
    $secondUserId = $userRepo->create('buyer2@eneb.local', password_hash('SecretPass99!', PASSWORD_BCRYPT), 'Second Buyer');
    $secondUser = $userRepo->findPublicById($secondUserId);
    assertTrue($demoUser !== null && $secondUser !== null, 'Fixture users ready');

    // =========================================================================
    // GROUP A — Fuzzy Search
    // =========================================================================
    echo "\nGroup A — Fuzzy Search\n";

    test('A1. Exact/prefix "elden" ranks elden-ring #1 ahead of DLC subtitle', function () use ($searchService): void {
        $res = $searchService->search('elden', 10, null, false);
        assertTrue(count($res['items']) >= 2, 'Expected base game + DLC');
        assertSame('elden-ring', $res['items'][0]['slug']);
    });

    test('A2. Acronym aliases match BG3 and RDR2', function () use ($searchService): void {
        $bg = $searchService->search('BG3', 5, null, false);
        assertSame('baldurs-gate-3', $bg['items'][0]['slug'] ?? null);
        $rdr = $searchService->search('RDR2', 5, null, false);
        assertSame('red-dead-redemption-2', $rdr['items'][0]['slug'] ?? null);
    });

    test('A3. Typo tolerance "eldn rign" and "cybrpnk" find right games', function () use ($searchService): void {
        $er = $searchService->search('eldn rign', 5, null, false);
        assertSame('elden-ring', $er['items'][0]['slug'] ?? null);
        assertSame('Elden Ring', $er['did_you_mean']);

        $cp = $searchService->search('cybrpnk', 5, null, false);
        assertSame('cyberpunk-2077', $cp['items'][0]['slug'] ?? null);
    });

    test('A4. Trigram substring "witch" matches witcher-3-wild-hunt', function () use ($searchService): void {
        $res = $searchService->search('witch', 5, null, false);
        $slugs = array_column($res['items'], 'slug');
        assertTrue(in_array('witcher-3-wild-hunt', $slugs, true), 'Expected witcher-3-wild-hunt in results');
    });

    test('A5. Empty / punctuation-only query returns 0 cleanly', function () use ($searchService): void {
        $r1 = $searchService->search('   ', 10, null, false);
        $r2 = $searchService->search('!!! ???', 10, null, false);
        assertSame(0, $r1['total']);
        assertSame(0, $r2['total']);
    });

    test('A6. Suggest returns trending when empty and entities when populated', function () use ($searchService): void {
        $empty = $searchService->suggest('');
        assertTrue(count($empty['trending']) > 0, 'Expected DB-backed trending terms');

        $pop = $searchService->suggest('steam');
        assertTrue(count($pop['products']) > 0, 'Expected matching products');
        assertTrue(count($pop['platforms']) > 0, 'Expected matching Steam platform');
    });

    test('A7. Single-digit token fuzzy search ("forz 5", "witchr 3")', function () use ($searchService): void {
        $fh = $searchService->search('forz 5', 5, null, false);
        assertSame('forza-horizon-5', $fh['items'][0]['slug'] ?? null);
        $w3 = $searchService->search('witchr 3', 5, null, false);
        assertSame('witcher-3-wild-hunt', $w3['items'][0]['slug'] ?? null);
    });

    // =========================================================================
    // GROUP B — Catalog Filters: price_min, price_max, discount, sort, facets
    // =========================================================================
    echo "\nGroup B — Catalog Filters & Facets\n";

    test('B8. price_min enforces lower bound on all returned cards', function () use ($catalogService): void {
        $res = $catalogService->query(['price_min_cents' => 3000, 'per_page' => 24]);
        assertTrue(count($res['items']) > 0, 'Expected items >= €30');
        foreach ($res['items'] as $it) {
            assertTrue((int) $it['lowest_price_cents'] >= 3000, "{$it['slug']} below €30");
        }
    });

    test('B9. price_max enforces upper bound on all returned cards', function () use ($catalogService): void {
        $res = $catalogService->query(['price_max_cents' => 1000, 'per_page' => 24]);
        assertTrue(count($res['items']) >= 4, 'Expected budget items <= €10');
        foreach ($res['items'] as $it) {
            assertTrue((int) $it['lowest_price_cents'] <= 1000, "{$it['slug']} above €10");
        }
    });

    test('B10. Combined price_min + price_max and inverted range', function () use ($catalogService): void {
        $range = $catalogService->query(['price_min_cents' => 1500, 'price_max_cents' => 3000, 'per_page' => 24]);
        assertTrue(count($range['items']) > 0, 'Expected items in €15–€30');
        foreach ($range['items'] as $it) {
            $p = (int) $it['lowest_price_cents'];
            assertTrue($p >= 1500 && $p <= 3000, "{$it['slug']} out of range: {$p}");
        }
        $inv = $catalogService->query(['price_min_cents' => 8000, 'price_max_cents' => 500]);
        assertSame(0, $inv['pagination']['total']);
    });

    test('B11. Cross-platform price isolation (witcher-3 excluded from playstation <= €10)', function () use ($catalogService): void {
        $res = $catalogService->query(['platforms' => ['playstation'], 'price_max_cents' => 1000]);
        $slugs = array_column($res['items'], 'slug');
        assertTrue(!in_array('witcher-3-wild-hunt', $slugs, true), 'Cross-platform leak detected');
    });

    test('B12. Filtered card displays matching platform best_offer', function () use ($catalogService): void {
        $res = $catalogService->query(['platforms' => ['playstation'], 'per_page' => 24]);
        assertTrue(count($res['items']) > 0, 'Expected PlayStation products');
        foreach ($res['items'] as $it) {
            assertSame('playstation', $it['best_offer']['platform']['slug'] ?? null, $it['slug']);
        }
    });

    test('B13. discount_min=30 matches every card discount_percent (SQLite affinity check)', function () use ($catalogService): void {
        $res = $catalogService->query(['discount_min' => 30, 'per_page' => 24]);
        assertTrue(count($res['items']) > 0, 'Expected discounted items >= 30%');
        foreach ($res['items'] as $it) {
            assertTrue((int) $it['discount_percent'] >= 30, "{$it['slug']} discount={$it['discount_percent']}");
        }
    });

    test('B14. sort=discount_desc produces strictly non-increasing card discounts', function () use ($catalogService): void {
        $res = $catalogService->query(['discount_min' => 20, 'sort' => 'discount_desc', 'per_page' => 24]);
        $prev = 999;
        foreach ($res['items'] as $it) {
            assertTrue($it['discount_percent'] <= $prev, "Order violation at {$it['slug']}");
            $prev = $it['discount_percent'];
        }
    });

    test('B15. sort=price_asc and sort=price_desc are monotonic', function () use ($catalogService): void {
        $asc = $catalogService->query(['sort' => 'price_asc', 'in_stock' => true, 'per_page' => 24])['items'];
        for ($i = 1; $i < count($asc); $i++) {
            assertTrue($asc[$i]['lowest_price_cents'] >= $asc[$i - 1]['lowest_price_cents'], 'price_asc violation');
        }
        $desc = $catalogService->query(['sort' => 'price_desc', 'in_stock' => true, 'per_page' => 24])['items'];
        for ($i = 1; $i < count($desc); $i++) {
            assertTrue($desc[$i]['lowest_price_cents'] <= $desc[$i - 1]['lowest_price_cents'], 'price_desc violation');
        }
    });

    test('B16. Case-insensitive region=eu matches EU best_offer', function () use ($catalogService): void {
        $res = $catalogService->query(['regions' => ['eu'], 'per_page' => 24]);
        assertTrue(count($res['items']) > 0);
        foreach ($res['items'] as $it) {
            assertSame('EU', strtoupper((string) ($it['best_offer']['region']['code'] ?? '')));
        }
    });

    test('B17. Combined fuzzy query + platform + price_max + sort', function () use ($catalogService): void {
        $res = $catalogService->query(['q' => 'eldn rign', 'platforms' => ['steam'], 'price_max_cents' => 6000, 'sort' => 'price_asc']);
        assertTrue(count($res['items']) >= 1);
        assertSame('steam', $res['items'][0]['best_offer']['platform']['slug']);
    });

    test('B18. delivery_type=instant returns only instant offers', function () use ($catalogService): void {
        $res = $catalogService->query(['delivery_type' => 'instant', 'per_page' => 24]);
        assertTrue(count($res['items']) > 0);
        foreach ($res['items'] as $it) {
            assertSame('instant', $it['best_offer']['delivery_type']);
        }
    });

    test('B19. Facets exclude 0-count platforms and product types', function () use ($catalogService): void {
        $facets = $catalogService->getFacets();
        foreach ($facets['platforms'] as $pl) {
            assertTrue((int) $pl['count'] > 0, "Zero-count platform leaked: {$pl['slug']}");
        }
        foreach ($facets['product_types'] as $pt) {
            assertTrue((int) $pt['count'] > 0, "Zero-count type leaked: {$pt['slug']}");
        }
    });

    test('B20. Pagination splits results and handles out-of-range page cleanly', function () use ($catalogService): void {
        $p1 = $catalogService->query(['page' => 1, 'per_page' => 6]);
        $p2 = $catalogService->query(['page' => 2, 'per_page' => 6]);
        assertSame(6, count($p1['items']));
        assertSame(6, count($p2['items']));
        assertTrue($p1['items'][0]['id'] !== $p2['items'][0]['id'], 'Page 1 and Page 2 overlap');
        $far = $catalogService->query(['page' => 99, 'per_page' => 6]);
        assertSame(0, count($far['items']));
        assertSame($p1['pagination']['total'], $far['pagination']['total']);
    });

    // =========================================================================
    // GROUP C — Cart, Coupons & Guest-to-User Merge
    // =========================================================================
    echo "\nGroup C — Cart, Coupons & Merge\n";

    $eldenProduct = $productRepo->findBySlug('elden-ring');
    assertTrue($eldenProduct !== null);
    $eldenOffers = $productRepo->findOffersForProduct((int) $eldenProduct['id']);
    $offerId = (int) $eldenOffers[0]['id'];
    $offerStock = (int) $eldenOffers[0]['stock_count'];
    $offerPrice = (int) $eldenOffers[0]['price_cents'];

    $guestRaw = Crypto::randomToken(24);
    $guestCookie = [$config['session']['guest_cookie_name'] => $guestRaw];
    $guestReq = makeRequest('POST', '/api/cart/items', [], $guestCookie, null);

    test('C21. Guest cart add, update, and remove without auth', function () use ($cartService, $guestReq, $offerId): void {
        $added = $cartService->addItem($guestReq, $offerId, 1);
        assertSame(1, $added['item_count']);
        $itemId = (int) $added['items'][0]['id'];

        $updated = $cartService->updateItemQuantity($guestReq, $itemId, 2);
        assertSame(2, $updated['item_count']);

        $cleared = $cartService->removeItem($guestReq, $itemId);
        assertSame(0, $cleared['item_count']);
    });

    test('C22. Cart rejects invalid quantities (0, >10, negative update) and over-stock', function () use ($cartService, $guestReq, $offerId, $offerStock): void {
        assertThrowsHttp(422, fn () => $cartService->addItem($guestReq, $offerId, 0), 'INVALID_QUANTITY');
        assertThrowsHttp(422, fn () => $cartService->addItem($guestReq, $offerId, 11), 'INVALID_QUANTITY');
        assertThrowsHttp(409, fn () => $cartService->addItem($guestReq, $offerId, min(10, $offerStock + 1)), 'INSUFFICIENT_STOCK');

        $added = $cartService->addItem($guestReq, $offerId, 1);
        $itemId = (int) $added['items'][0]['id'];
        assertThrowsHttp(422, fn () => $cartService->updateItemQuantity($guestReq, $itemId, -3), 'INVALID_QUANTITY');
        $cartService->clear($guestReq);
    });

    test('C23. Login merges guest cart into user cart and caps quantity', function () use ($cartService, $guestReq, $demoUser, $offerId, $offerStock): void {
        $cartService->addItem($guestReq, $offerId, min(2, $offerStock));
        $cartService->mergeGuestCartIntoUser($guestReq, (int) $demoUser['id']);
        $userReq = makeRequest('GET', '/api/cart', [], [], $demoUser);
        $cart = $cartService->getCartPayload($userReq);
        assertSame(min(2, $offerStock), $cart['item_count']);
    });

    test('C24. Coupon validation covers percent, fixed, missing, min-not-met, expired, exhausted', function () use ($cartService, $pdo): void {
        $pct = $cartService->evaluateCoupon('SAVE10', 2000);
        assertSame(200, $pct['discount_cents']);

        $fix = $cartService->evaluateCoupon('WELCOME5', 2500);
        assertSame(500, $fix['discount_cents']);

        assertThrowsHttp(404, fn () => $cartService->evaluateCoupon('NOPE999', 5000), 'INVALID_COUPON');
        assertThrowsHttp(422, fn () => $cartService->evaluateCoupon('SAVE10', 500), 'COUPON_MIN_NOT_MET');

        $pdo->exec("INSERT INTO coupons (code, description, discount_type, discount_value, min_subtotal_cents, max_uses, uses_count, is_active, ends_at)
                    VALUES ('EXPOLD', 'Expired', 'fixed', 300, 0, 5, 0, 1, '2020-01-01T00:00:00Z')");
        assertThrowsHttp(422, fn () => $cartService->evaluateCoupon('EXPOLD', 5000), 'COUPON_EXPIRED');

        $pdo->exec("INSERT INTO coupons (code, description, discount_type, discount_value, min_subtotal_cents, max_uses, uses_count, is_active)
                    VALUES ('MAXOUT', 'Used up', 'fixed', 300, 0, 1, 1, 1)");
        assertThrowsHttp(422, fn () => $cartService->evaluateCoupon('MAXOUT', 5000), 'COUPON_EXHAUSTED');
    });

    test('C25. Fixed coupon discount never exceeds subtotal', function () use ($cartService, $pdo): void {
        $pdo->exec("INSERT INTO coupons (code, description, discount_type, discount_value, min_subtotal_cents, is_active)
                    VALUES ('HUGE99', 'Huge discount', 'fixed', 99999, 0, 1)");
        $res = $cartService->evaluateCoupon('HUGE99', 1500);
        assertSame(1500, $res['discount_cents']);
    });

    // =========================================================================
    // GROUP D — Checkout, Simulated Payment, Key Vault & Orders
    // =========================================================================
    echo "\nGroup D — Checkout, Simulated Payment & Key Vault\n";

    $demoReq = makeRequest('GET', '/', [], [], $demoUser);
    $cartService->clear($demoReq);
    $cartService->addItem($demoReq, $offerId, 1);

    test('D26. Auth::requireUser blocks unauthenticated checkout with 401', function () use ($auth): void {
        $anonReq = makeRequest('POST', '/api/checkout/orders');
        assertThrowsHttp(401, fn () => $auth->requireUser($anonReq), 'UNAUTHORIZED');
    });

    test('D27. Preview computes subtotal - discount + service_fee = total accurately', function () use ($checkoutService, $demoReq, $offerPrice): void {
        $wallet = $checkoutService->preview($demoReq, 'wallet', 'SAVE10');
        $expectedDisc = (int) round($offerPrice * 0.10);
        assertSame($offerPrice, $wallet['subtotal_cents']);
        assertSame($expectedDisc, $wallet['discount_cents']);
        assertSame(0, $wallet['service_fee_cents']);
        assertSame($offerPrice - $expectedDisc, $wallet['total_cents']);

        $card = $checkoutService->preview($demoReq, 'card', null);
        $expectedFee = (int) round($offerPrice * 0.015) + 25;
        assertSame($expectedFee, $card['service_fee_cents']);
        assertSame($offerPrice + $expectedFee, $card['total_cents']);
    });

    test('D28. createOrder atomically reserves keys and clears cart', function () use ($checkoutService, $cartService, $productRepo, $demoReq, $demoUser, $eldenProduct, $offerId, $offerStock): void {
        $order = $checkoutService->createOrder($demoReq, $demoUser, 'wallet', null, null, 't-idem-1');
        assertSame('pending_payment', $order['status']);
        assertSame(0, $cartService->getCartPayload($demoReq)['item_count']);

        $afterOffers = $productRepo->findOffersForProduct((int) $eldenProduct['id']);
        $afterOffer = array_values(array_filter($afterOffers, fn ($o) => $o['id'] === $offerId))[0];
        assertSame($offerStock - 1, $afterOffer['stock_count']);

        // Store for next tests
        $GLOBALS['test_order_1'] = $order['order_number'];
    });

    test('D29. Idempotency key returns same order and allows same key across different users', function () use ($checkoutService, $cartService, $demoReq, $demoUser, $secondUser, $offerId): void {
        $dup = $checkoutService->createOrder($demoReq, $demoUser, 'wallet', null, null, 't-idem-1');
        assertSame($GLOBALS['test_order_1'], $dup['order_number']);

        // Second user reuses SAME idempotency_key -> must NOT 500!
        $u2Req = makeRequest('POST', '/', [], [], $secondUser);
        $cartService->addItem($u2Req, $offerId, 1);
        $u2Ord = $checkoutService->createOrder($u2Req, $secondUser, 'wallet', null, null, 't-idem-1');
        assertTrue($u2Ord['order_number'] !== $GLOBALS['test_order_1'], 'Different users should get distinct orders');
        $checkoutService->cancelOrder($u2Ord['order_number'], (int) $secondUser['id']);
    });

    test('D30. Invalid simulation_outcome rejected with 422 (no silent approve)', function () use ($checkoutService, $demoUser): void {
        assertThrowsHttp(422, fn () => $checkoutService->processPayment($GLOBALS['test_order_1'], (int) $demoUser['id'], 'declined'), 'INVALID_SIMULATION_OUTCOME');
    });

    test('D31. Declined payment releases reserved key back to available stock', function () use ($checkoutService, $productRepo, $demoUser, $eldenProduct, $offerId, $offerStock): void {
        $res = $checkoutService->processPayment($GLOBALS['test_order_1'], (int) $demoUser['id'], 'decline');
        assertSame('payment_failed', $res['order']['status']);
        $afterOffers = $productRepo->findOffersForProduct((int) $eldenProduct['id']);
        $afterOffer = array_values(array_filter($afterOffers, fn ($o) => $o['id'] === $offerId))[0];
        assertSame($offerStock, $afterOffer['stock_count']);
    });

    test('D32. Timeout payment releases reserved key and restoreOrderToCart works', function () use ($checkoutService, $cartService, $demoReq, $demoUser): void {
        $restored = $checkoutService->restoreOrderToCart($demoReq, $GLOBALS['test_order_1'], (int) $demoUser['id']);
        assertSame(1, $restored['restored_count']);
        $ord = $checkoutService->createOrder($demoReq, $demoUser, 'wallet', null, null, 't-idem-timeout');
        $res = $checkoutService->processPayment($ord['order_number'], (int) $demoUser['id'], 'timeout');
        assertSame('payment_failed', $res['order']['status']);
        assertSame(0, $cartService->getCartPayload($demoReq)['item_count']);
    });

    test('D33. 3DS flow: challenge -> processing -> complete fulfills order & marks key sold', function () use ($checkoutService, $cartService, $orderService, $demoReq, $demoUser, $offerId): void {
        $cartService->addItem($demoReq, $offerId, 1);
        $ord = $checkoutService->createOrder($demoReq, $demoUser, 'card', null, null, 't-idem-3ds');
        $ch = $checkoutService->processPayment($ord['order_number'], (int) $demoUser['id'], '3ds_required');
        assertSame('requires_action', $ch['payment_result']['status']);
        assertSame('processing', $ch['order']['status']);

        $done = $checkoutService->processPayment($ord['order_number'], (int) $demoUser['id'], '3ds_required', 'complete');
        assertSame('fulfilled', $done['order']['status']);
        assertSame(1, count($done['order']['items'][0]['keys']));

        // Fulfilled order cannot be restored to cart
        assertThrowsHttp(409, fn () => $checkoutService->restoreOrderToCart($demoReq, $ord['order_number'], (int) $demoUser['id']), 'CANNOT_RESTORE');

        $GLOBALS['fulfilled_order_num'] = $ord['order_number'];
        $GLOBALS['fulfilled_item_id'] = (int) $done['order']['items'][0]['id'];
        $GLOBALS['fulfilled_seller_id'] = (int) $done['order']['items'][0]['seller_id'];
        unset($orderService);
    });

    test('D34. Expired reservation cancels BOTH pending_payment and processing (3DS) orders', function () use ($checkoutService, $cartService, $keyVault, $pdo, $demoReq, $demoUser, $offerId): void {
        $cartService->addItem($demoReq, $offerId, 1);
        $ord = $checkoutService->createOrder($demoReq, $demoUser, 'card', null, null, 't-idem-exp-3ds');
        $checkoutService->processPayment($ord['order_number'], (int) $demoUser['id'], '3ds_required');

        // Backdate reserved_until into the past
        $pdo->prepare("UPDATE offer_keys SET reserved_until = '2020-01-01T00:00:00Z' WHERE order_item_id IN (SELECT id FROM order_items WHERE order_id = ?)")
            ->execute([$ord['id']]);
        $released = $keyVault->releaseExpiredReservations();
        assertSame(1, $released);

        $fresh = $checkoutService->hydrateOrder($orderRepoRow = $pdo->query("SELECT o.*, pm.code AS payment_method_code, pm.name AS payment_method_name, NULL AS coupon_code FROM orders o JOIN payment_methods pm ON pm.id=o.payment_method_id WHERE o.id={$ord['id']}")->fetch());
        assertSame('cancelled', $fresh['status']);
        assertThrowsHttp(409, fn () => $checkoutService->processPayment($ord['order_number'], (int) $demoUser['id'], '3ds_required', 'complete'), 'ORDER_NOT_PAYABLE');
    });

    test('D35. Single-use coupon cannot be redeemed twice via concurrent pending orders', function () use ($checkoutService, $cartService, $pdo, $demoReq, $demoUser, $secondUser, $offerId): void {
        $pdo->exec("INSERT INTO coupons (code, description, discount_type, discount_value, min_subtotal_cents, max_uses, uses_count, is_active)
                    VALUES ('ONLYONE', 'Single use', 'fixed', 200, 0, 1, 0, 1)");
        $cartService->addItem($demoReq, $offerId, 1);
        $u2Req = makeRequest('POST', '/', [], [], $secondUser);
        $cartService->addItem($u2Req, $offerId, 1);

        $o1 = $checkoutService->createOrder($demoReq, $demoUser, 'wallet', 'ONLYONE', null, 't-c-1');
        $o2 = $checkoutService->createOrder($u2Req, $secondUser, 'wallet', 'ONLYONE', null, 't-c-2');

        $r1 = $checkoutService->processPayment($o1['order_number'], (int) $demoUser['id'], 'approve');
        assertSame('fulfilled', $r1['order']['status']);
        assertThrowsHttp(409, fn () => $checkoutService->processPayment($o2['order_number'], (int) $secondUser['id'], 'approve'), 'COUPON_EXHAUSTED');
    });

    test('D36. Key reveal decrypts key, logs audit row, and keeps list view masked', function () use ($orderService, $pdo, $demoUser): void {
        $detail = $orderService->getDetail($GLOBALS['fulfilled_order_num'], (int) $demoUser['id']);
        $masked = $detail['items'][0]['keys'][0]['masked_key'];
        assertTrue(str_starts_with($masked, 'XXXX-XXXX-XXXX-'), "Expected masked key, got {$masked}");

        $revealed = $orderService->revealItemKeys($GLOBALS['fulfilled_order_num'], $GLOBALS['fulfilled_item_id'], (int) $demoUser['id'], '127.0.0.1');
        assertTrue(strlen($revealed[0]['key']) >= 12 && !str_starts_with($revealed[0]['key'], 'XXXX'));

        $auditCount = (int) $pdo->query("SELECT COUNT(*) FROM key_reveal_logs WHERE offer_key_id = {$revealed[0]['id']}")->fetchColumn();
        assertTrue($auditCount >= 1, 'Reveal audit row missing');
    });

    test('D37. Cross-user access blocked (403) on view, pay, cancel, reveal', function () use ($orderService, $checkoutService, $secondUser): void {
        $onum = $GLOBALS['fulfilled_order_num'];
        $iid = $GLOBALS['fulfilled_item_id'];
        assertThrowsHttp(403, fn () => $orderService->getDetail($onum, (int) $secondUser['id']));
        assertThrowsHttp(403, fn () => $checkoutService->processPayment($onum, (int) $secondUser['id'], 'approve'));
        assertThrowsHttp(403, fn () => $checkoutService->cancelOrder($onum, (int) $secondUser['id']));
        assertThrowsHttp(403, fn () => $orderService->revealItemKeys($onum, $iid, (int) $secondUser['id'], '127.0.0.1'));
    });

    test('D38. Seller review preserves baseline rating count and blocks duplicates', function () use ($orderService, $pdo, $demoUser): void {
        $sid = $GLOBALS['fulfilled_seller_id'];
        $before = $pdo->query("SELECT rating_count FROM sellers WHERE id = {$sid}")->fetchColumn();
        $orderService->submitReview($GLOBALS['fulfilled_order_num'], $GLOBALS['fulfilled_item_id'], (int) $demoUser['id'], 5, 'Super fast!');
        $after = $pdo->query("SELECT rating_count FROM sellers WHERE id = {$sid}")->fetchColumn();
        assertSame((int) $before + 1, (int) $after, 'Seller rating_count should increment, not reset to 1');

        assertThrowsHttp(409, fn () => $orderService->submitReview($GLOBALS['fulfilled_order_num'], $GLOBALS['fulfilled_item_id'], (int) $demoUser['id'], 4, 'Dup'), 'ALREADY_REVIEWED');
    });

    // =========================================================================
    // GROUP E — Homepage Blocks & Asset Integrity
    // =========================================================================
    echo "\nGroup E — Homepage Blocks & Asset Integrity\n";

    test('E39. All 10 DB homepage blocks resolve non-empty items', function () use ($homeService): void {
        $layout = $homeService->getLayout();
        assertSame(10, count($layout['blocks']));
        foreach ($layout['blocks'] as $block) {
            $res = $homeService->resolveBlock($block['block_key']);
            assertTrue(count($res['items']) > 0, "Empty block: {$block['block_key']}");
        }
    });

    test('E40. 20 Steam CDN covers and all 24 local fallback SVGs exist on disk', function () use ($pdo, $config): void {
        $rows = $pdo->query('SELECT slug, cover_image_url FROM products WHERE is_active = 1')->fetchAll();
        $steamCount = 0;
        foreach ($rows as $row) {
            if (str_starts_with((string) $row['cover_image_url'], 'https://cdn.akamai.steamstatic.com/')) {
                $steamCount++;
            }
            $svg = $config['assets_dir'] . '/covers/' . $row['slug'] . '.svg';
            assertTrue(is_file($svg), "Missing local fallback SVG: {$svg}");
        }
        assertSame(20, $steamCount);
    });
} finally {
    unset(
        $orderService, $checkoutService, $paymentSim, $authService, $cartService,
        $homeService, $catalogService, $searchService, $keyVault,
        $orderRepo, $cartRepo, $sellerRepo, $userRepo, $homeRepo, $productRepo,
        $auth, $crypto, $pdo
    );
    $cleanup();
}

echo "\n------------------------------------------------------------\n";
echo "Results: {$passed} passed, {$failed} failed\n";
if ($failed > 0) {
    fwrite(STDERR, "\nFailures:\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}
echo "ALL TESTS PASSED!\n";
