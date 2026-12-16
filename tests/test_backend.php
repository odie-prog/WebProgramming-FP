<?php
declare(strict_types=1);

/**
 * Automated verification test suite for Kyan's Database, Auth, CSRF, Security,
 * Coupons CRUD (related tables), and External Geolocation Currency modules.
 * Run via CLI: php tests/test_backend.php
 */

$passed = 0;
$failed = 0;

// Buffer output so PHP can still start a session while the tests print results.
ob_start();
register_shutdown_function(static fn() => ob_end_flush());

function assert_true(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

function assert_same(mixed $expected, mixed $actual, string $label): void
{
    assert_true(
        $expected === $actual,
        $label . ($expected === $actual ? '' : ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')')
    );
}

// Use an isolated temporary SQLite database for testing
$tmpDb = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'merch_store_test_' . bin2hex(random_bytes(6)) . '.sqlite';
putenv('DB_PATH=' . $tmpDb);

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/csrf.php';
require_once __DIR__ . '/../src/security.php';
require_once __DIR__ . '/../src/pricing.php';
require_once __DIR__ . '/../src/midtrans.php';

$rateTestIp = '198.51.100.' . random_int(1, 250);

try {
    // 1. Database & Schema tests
    $pdo = db();
    assert_true($pdo instanceof PDO, 'db() returns a PDO instance');
    assert_same($pdo, db(), 'db() returns the same singleton PDO instance');

    $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
    foreach (['users', 'products', 'product_variants', 'coupons', 'orders', 'order_items'] as $table) {
        assert_true(in_array($table, $tables, true), "Table '{$table}' exists");
    }

    $checkCols = static function (PDO $pdo, string $table, array $expectedCols): void {
        $cols = array_column($pdo->query("PRAGMA table_info({$table})")->fetchAll(PDO::FETCH_ASSOC), 'name');
        foreach ($expectedCols as $col) {
            assert_true(in_array($col, $cols, true), "Column '{$table}.{$col}' exists");
        }
    };

    $checkCols($pdo, 'products', ['id', 'name', 'description', 'image']);
    $checkCols($pdo, 'product_variants', ['id', 'product_id', 'name', 'price', 'image']);
    $checkCols($pdo, 'coupons', ['id', 'code', 'discount_type', 'discount_value', 'min_order', 'max_uses', 'used_count', 'is_active', 'created_by']);
    $checkCols($pdo, 'orders', ['id', 'user_id', 'customer_name', 'phone', 'address', 'total', 'status', 'payment_method', 'payment_status', 'midtrans_order_id', 'midtrans_redirect_url', 'coupon_id', 'discount_amount', 'created_at']);
    $checkCols($pdo, 'order_items', ['id', 'order_id', 'product_id', 'variant_id', 'qty', 'unit_price', 'custom_text', 'design_path']);

    assert_true((int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn() >= 4, 'Seeded products exist');
    assert_true((int) $pdo->query('SELECT COUNT(*) FROM product_variants')->fetchColumn() >= 10, 'Seeded product variants exist');
    assert_true((int) $pdo->query('SELECT COUNT(*) FROM coupons')->fetchColumn() >= 2, 'Seeded coupons exist');

    // 2. CSRF tests
    $token = csrf_token();
    assert_true(strlen($token) === 64, 'csrf_token() returns 64-char hex token');
    assert_same($token, $_SESSION['csrf_token'] ?? null, 'CSRF token stored in $_SESSION[\'csrf_token\']');
    assert_true(verify_csrf($token), 'verify_csrf() accepts valid token');
    assert_true(!verify_csrf('invalid-token'), 'verify_csrf() rejects invalid token');
    assert_true(str_contains(csrf_field(), $token), 'csrf_field() renders hidden input with token');

    // 3. Security hardening tests (XSS, JSON body limit, Session TTL, Login rate limiter)
    assert_same('&lt;script&gt;alert(1)&lt;/script&gt;', e('<script>alert(1)</script>'), 'e() escapes HTML/XSS');

    $tooBig = read_json_body(16, '{"code":"THIS_PAYLOAD_IS_TOO_LONG"}');
    assert_same(413, $tooBig['status'] ?? 0, 'read_json_body() rejects oversized payload with 413');

    $badJson = read_json_body(1024, '{not-valid-json');
    assert_same(400, $badJson['status'] ?? 0, 'read_json_body() rejects invalid JSON with 400');

    $goodJson = read_json_body(1024, '{"code":"SAVE15"}');
    assert_same(true, $goodJson['ok'], 'read_json_body() parses valid JSON');
    assert_same('SAVE15', $goodJson['data']['code'] ?? null, 'read_json_body() returns decoded fields');

    $_SESSION['user'] = ['id' => 999, 'name' => 'Idle', 'email' => 'idle@example.com', 'role' => 'customer'];
    $_SESSION['last_activity'] = time() - (SESSION_IDLE_TTL + 10);
    enforce_session_timeout();
    assert_same(null, current_user(), 'enforce_session_timeout() clears expired session after 30 min idle');

    // 4. Auth & rate limiter tests
    assert_same(null, current_user(), 'current_user() is null before login');

    $badReg = register_user('A', 'not-an-email', 'short');
    assert_same(false, $badReg['ok'], 'register_user() rejects invalid input');

    $reg = register_user('Kyan Tester', 'kyan@example.com', 'SecretPass123');
    assert_same(true, $reg['ok'], 'register_user() succeeds for valid customer');
    assert_same('customer', current_user()['role'] ?? null, 'current_user() populated after registration');

    $dup = register_user('Kyan Dup', 'KYAN@example.com', 'SecretPass123');
    assert_same(false, $dup['ok'], 'register_user() rejects duplicate email (case-insensitive)');

    logout_user();
    assert_same(null, current_user(), 'current_user() is null after logout_user()');

    login_rate_reset($rateTestIp);
    for ($i = 0; $i < LOGIN_RATE_MAX_FAILS; $i++) {
        $fail = attempt_login('kyan@example.com', 'WrongPassword', $pdo, $rateTestIp);
        assert_same(401, $fail['status'] ?? 0, 'Failed login #' . ($i + 1) . ' returns 401');
    }
    $blocked = attempt_login('kyan@example.com', 'SecretPass123', $pdo, $rateTestIp);
    assert_same(429, $blocked['status'] ?? 0, '6th login attempt is rate-limited with 429');
    assert_true(($blocked['retry_after'] ?? 0) > 0, 'Rate-limited response includes retry_after seconds');
    login_rate_reset($rateTestIp);

    $goodLogin = attempt_login('kyan@example.com', 'SecretPass123', $pdo, $rateTestIp);
    assert_same(true, $goodLogin['ok'], 'attempt_login() succeeds after rate reset');
    assert_same($goodLogin['user']['id'], require_login()['id'], 'require_login() returns authenticated user');

    $adminReg = register_user('Admin User', 'admin@example.com', 'AdminPass123', 'admin');
    assert_same(true, $adminReg['ok'], 'Admin registration succeeds');
    assert_same('admin', require_admin()['role'], 'require_admin() allows admin role');

    // 5. Pricing & External Geolocation API tests
    assert_same(95000, get_variant_price(1, 1), 'get_variant_price(1, 1) returns whole-number IDR 95000');

    unset($_SESSION['currency'], $_SESSION['location_meta']);
    $mockJpApi = static fn(string $url): string => json_encode([
        'success'      => true,
        'country_code' => 'JP',
        'country'      => 'Japan',
    ]);
    $jpLoc = detect_user_location(['REMOTE_ADDR' => '8.8.8.8'], true, $mockJpApi);
    assert_same('JP', $jpLoc['country_code'], 'External geolocation API detects country code JP');
    assert_same('JPY', $jpLoc['currency'], 'External geolocation API maps JP to JPY');
    assert_same('external_api', $jpLoc['source'], 'Location source recorded as external_api');

    unset($_SESSION['currency'], $_SESSION['location_meta']);
    $failedApi = static fn(string $url): ?string => null;
    $fallbackLoc = detect_user_location(['HTTP_ACCEPT_LANGUAGE' => 'en-SG,en;q=0.9'], true, $failedApi);
    assert_same('SGD', $fallbackLoc['currency'], 'Gracefully falls back to Accept-Language (SGD) if external API fails');

    unset($_SESSION['currency'], $_SESSION['location_meta']);
    assert_same('USD', detect_user_currency(['HTTP_CF_IPCOUNTRY' => 'US'], false), 'Detects USD from geo header');

    assert_same('Rp 95.000', format_price(95000, 'IDR'), 'format_price() formats IDR cleanly');
    assert_same('$6.25', format_price(100000, 'USD'), 'format_price() converts and formats USD');

    $cartTotals = calculate_cart_totals([
        'k1' => ['product_id' => 1, 'variant_id' => 1, 'qty' => 2, 'custom_text' => 'Hi', 'design_path' => ''],
        'k2' => ['product_id' => 4, 'variant_id' => 10, 'qty' => 1, 'custom_text' => '', 'design_path' => ''],
    ], $pdo, 'IDR');
    assert_same(245000, $cartTotals['total_idr'], 'calculate_cart_totals() computes 2*95000 + 55000 = 245000');

    // 6. Discount Coupons validation & related-table JOIN with orders
    $c1 = validate_and_calculate_coupon('WELCOME10', 200000, $pdo);
    assert_same(true, $c1['ok'], 'WELCOME10 coupon validates on Rp 200.000 subtotal');
    assert_same(20000, $c1['discount_idr'] ?? 0, 'WELCOME10 gives 10% = Rp 20.000 discount');
    assert_same(180000, $c1['final_total_idr'] ?? 0, 'Final total after WELCOME10 is Rp 180.000');

    $cTooLow = validate_and_calculate_coupon('MERCH20K', 50000, $pdo);
    assert_same(false, $cTooLow['ok'], 'MERCH20K rejects subtotal below Rp 100.000 minimum');

    // 6b. redeem_coupon() consumes a use atomically and respects max_uses
    $pdo->exec("INSERT INTO coupons (code, discount_type, discount_value, max_uses) VALUES ('ONCEONLY', 'fixed', 5000, 1)");
    $r1 = redeem_coupon('ONCEONLY', 100000, $pdo);
    assert_same(true, $r1['ok'], 'redeem_coupon() succeeds the first time');
    assert_same(5000, $r1['discount_idr'] ?? 0, 'redeem_coupon() returns the discount');
    $used = (int) $pdo->query("SELECT used_count FROM coupons WHERE code = 'ONCEONLY'")->fetchColumn();
    assert_same(1, $used, 'redeem_coupon() increments used_count');
    $r2 = redeem_coupon('ONCEONLY', 100000, $pdo);
    assert_same(false, $r2['ok'], 'redeem_coupon() rejects a coupon that hit max_uses');

    // 7. Compatibility with Nisha's save_order.php + coupon_id FK relation
    $pdo->beginTransaction();
    $pdo->prepare(
        'INSERT INTO orders (user_id, customer_name, phone, address, total, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([$goodLogin['user']['id'], 'Kyan Tester', '+628123456789', 'Jl. Teknik Kimia No. 1, Surabaya', 245000, 'pending', date('Y-m-d H:i:s')]);
    $orderId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        'INSERT INTO order_items (order_id, product_id, variant_id, qty, unit_price, custom_text, design_path)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([$orderId, 1, 1, 2, 95000, 'ITS Merch', 'uploads/0123456789abcdef0123456789abcdef.png']);

    // Order using coupon FK
    $pdo->prepare(
        'INSERT INTO orders (user_id, customer_name, phone, address, total, status, coupon_id, discount_amount, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$goodLogin['user']['id'], 'Kyan Coupon', '+628123456789', 'Jl. Teknik Kimia No. 2, Surabaya', 180000, 'pending', 1, 20000, date('Y-m-d H:i:s')]);
    $pdo->commit();

    $joinRow = $pdo->query(
        'SELECT c.code, COUNT(o.id) AS orders_count, COALESCE(SUM(o.discount_amount), 0) AS total_discounted
         FROM coupons c
         LEFT JOIN orders o ON o.coupon_id = c.id
         WHERE c.id = 1
         GROUP BY c.id'
    )->fetch(PDO::FETCH_ASSOC);
    assert_same('WELCOME10', $joinRow['code'] ?? null, 'Coupons <-> orders JOIN returns WELCOME10');
    assert_same(1, (int) ($joinRow['orders_count'] ?? 0), 'Coupons <-> orders JOIN counts 1 linked order');
    assert_same(20000, (int) ($joinRow['total_discounted'] ?? 0), 'Coupons <-> orders JOIN sums Rp 20.000 discount');

    // 8. Midtrans Sandbox helper & status sync tests (mocked HTTP requester)
    assert_same(['payment_status' => 'paid', 'order_status' => 'processing'], midtrans_map_status('settlement', 'accept'), 'midtrans_map_status() maps settlement to paid/processing');
    assert_same(['payment_status' => 'pending', 'order_status' => 'pending'], midtrans_map_status('capture', 'challenge'), 'midtrans_map_status() maps challenged capture to pending');
    assert_same(['payment_status' => 'expired', 'order_status' => 'cancelled'], midtrans_map_status('expire', ''), 'midtrans_map_status() maps expire to expired/cancelled');

    $snapUrl = 'https://app.sandbox.midtrans.com/snap/v4/redirection/c2369710-57f9-43e8-bf61-658413c50983';
    assert_same('c2369710-57f9-43e8-bf61-658413c50983', midtrans_extract_snap_token($snapUrl), 'midtrans_extract_snap_token() extracts Snap token');

    $mockSnapCreate = static fn(string $method, string $url, string $key, ?array $payload): array => [
        'ok'     => true,
        'status' => 201,
        'data'   => [
            'token'        => 'c2369710-57f9-43e8-bf61-658413c50983',
            'redirect_url' => $snapUrl,
        ],
    ];
    $snapCreated = midtrans_create_snap_transaction(['transaction_details' => ['order_id' => 'MERCH-TEST-1', 'gross_amount' => 95000]], $mockSnapCreate);
    assert_same(true, $snapCreated['ok'], 'midtrans_create_snap_transaction() succeeds with valid redirect URL');

    $pdo->prepare(
        'INSERT INTO orders (user_id, customer_name, phone, address, total, status, payment_method, payment_status, midtrans_order_id, midtrans_redirect_url, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([$goodLogin['user']['id'], 'Midtrans Tester', '+628123456789', 'Jl. Raya ITS, Surabaya', 95000, 'pending', 'midtrans', 'pending', 'MERCH-MOCK-99', $snapUrl, date('Y-m-d H:i:s')]);
    $midOrderRowId = (int) $pdo->lastInsertId();
    $midOrder = $pdo->query("SELECT * FROM orders WHERE id = {$midOrderRowId}")->fetch(PDO::FETCH_ASSOC);

    $mockSnapStatus = static fn(string $method, string $url, string $key, ?array $payload): array => [
        'ok'     => true,
        'status' => 200,
        'data'   => ['transaction_status' => 'settlement', 'fraud_status' => 'accept'],
    ];
    $synced = midtrans_sync_order_status($pdo, $midOrder, $mockSnapStatus);
    assert_same('paid', $synced['payment_status'] ?? null, 'midtrans_sync_order_status() updates payment_status to paid');
    assert_same('processing', $synced['status'] ?? null, 'midtrans_sync_order_status() advances pending order to processing');
} finally {
    login_rate_reset($rateTestIp);
    $pdo = null;
    gc_collect_cycles();
    foreach ([$tmpDb, $tmpDb . '-wal', $tmpDb . '-shm'] as $f) {
        if (is_file($f)) {
            @unlink($f);
        }
    }
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
