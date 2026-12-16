<?php
declare(strict_types=1);

/**
 * Automated verification test suite for Kyan's Database, Auth, CSRF, Security, and Pricing modules.
 * Run via CLI: php tests/test_backend.php
 */

$passed = 0;
$failed = 0;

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
    assert_true($expected === $actual, $label . ($expected === $actual ? '' : ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')'));
}

// Use an isolated temporary SQLite database for testing
$tmpDb = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'merch_store_test_' . bin2hex(random_bytes(6)) . '.sqlite';
putenv('DB_PATH=' . $tmpDb);

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/csrf.php';
require_once __DIR__ . '/../src/security.php';
require_once __DIR__ . '/../src/pricing.php';

try {
    // 1. Database & Schema tests
    $pdo = db();
    assert_true($pdo instanceof PDO, 'db() returns a PDO instance');
    assert_same($pdo, db(), 'db() returns the same singleton PDO instance');

    $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
    foreach (['users', 'products', 'product_variants', 'orders', 'order_items'] as $table) {
        assert_true(in_array($table, $tables, true), "Table '{$table}' exists");
    }

    // Verify exact columns requested by teammates
    $checkCols = static function (PDO $pdo, string $table, array $expectedCols): void {
        $cols = array_column($pdo->query("PRAGMA table_info({$table})")->fetchAll(PDO::FETCH_ASSOC), 'name');
        foreach ($expectedCols as $col) {
            assert_true(in_array($col, $cols, true), "Column '{$table}.{$col}' exists");
        }
    };

    $checkCols($pdo, 'products', ['id', 'name', 'description', 'image']);
    $checkCols($pdo, 'product_variants', ['id', 'product_id', 'name', 'price']);
    $checkCols($pdo, 'orders', ['id', 'user_id', 'customer_name', 'phone', 'address', 'total', 'status', 'created_at']);
    $checkCols($pdo, 'order_items', ['id', 'order_id', 'product_id', 'variant_id', 'qty', 'unit_price', 'custom_text', 'design_path']);

    // Verify seeded catalog
    $productCount = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    $variantCount = (int) $pdo->query('SELECT COUNT(*) FROM product_variants')->fetchColumn();
    assert_true($productCount >= 4, 'Seeded products exist');
    assert_true($variantCount >= 12, 'Seeded product variants exist');

    // 2. CSRF tests
    $token = csrf_token();
    assert_true(strlen($token) === 64, 'csrf_token() returns 64-char hex token');
    assert_same($token, $_SESSION['csrf_token'] ?? null, 'CSRF token stored in $_SESSION[\'csrf_token\']');
    assert_true(verify_csrf($token), 'verify_csrf() accepts valid token');
    assert_true(!verify_csrf('invalid-token'), 'verify_csrf() rejects invalid token');
    assert_true(str_contains(csrf_field(), $token), 'csrf_field() renders hidden input with token');

    // 3. Security escaping test
    assert_same('&lt;script&gt;alert(1)&lt;/script&gt;', e('<script>alert(1)</script>'), 'e() escapes HTML/XSS');

    // 4. Auth tests
    assert_same(null, current_user(), 'current_user() is null before login');

    $badReg = register_user('A', 'not-an-email', 'short');
    assert_same(false, $badReg['ok'], 'register_user() rejects invalid input');

    $reg = register_user('Kyan Tester', 'kyan@example.com', 'SecretPass123');
    assert_same(true, $reg['ok'], 'register_user() succeeds for valid customer');
    assert_same('customer', current_user()['role'] ?? null, 'current_user() populated after registration');
    assert_same('kyan@example.com', current_user()['email'] ?? null, 'current_user() email matches');

    $dup = register_user('Kyan Dup', 'KYAN@example.com', 'SecretPass123');
    assert_same(false, $dup['ok'], 'register_user() rejects duplicate email (case-insensitive)');

    logout_user();
    assert_same(null, current_user(), 'current_user() is null after logout_user()');

    $badLogin = attempt_login('kyan@example.com', 'WrongPassword');
    assert_same(false, $badLogin['ok'], 'attempt_login() rejects wrong password');

    $goodLogin = attempt_login('kyan@example.com', 'SecretPass123');
    assert_same(true, $goodLogin['ok'], 'attempt_login() succeeds with correct credentials');
    assert_same($goodLogin['user']['id'], require_login()['id'], 'require_login() returns authenticated user');

    $adminReg = register_user('Admin User', 'admin@example.com', 'AdminPass123', 'admin');
    assert_same(true, $adminReg['ok'], 'Admin registration succeeds');
    assert_same('admin', require_admin()['role'], 'require_admin() allows admin role');

    // 5. Pricing & location-based currency tests
    $price = get_variant_price(1, 1);
    assert_same(95000, $price, 'get_variant_price(1, 1) returns whole-number IDR 95000');

    unset($_SESSION['currency']);
    assert_same('IDR', detect_user_currency(['HTTP_CF_IPCOUNTRY' => 'ID']), 'Detects IDR for Indonesia (ID)');
    unset($_SESSION['currency']);
    assert_same('USD', detect_user_currency(['HTTP_CF_IPCOUNTRY' => 'US']), 'Detects USD for United States (US)');
    unset($_SESSION['currency']);
    assert_same('SGD', detect_user_currency(['HTTP_ACCEPT_LANGUAGE' => 'en-SG,en;q=0.9']), 'Detects SGD from Accept-Language');

    assert_same('Rp 95.000', format_price(95000, 'IDR'), 'format_price() formats IDR cleanly');
    assert_same('$6.25', format_price(100000, 'USD'), 'format_price() converts and formats USD');

    $cartTotals = calculate_cart_totals([
        'k1' => ['product_id' => 1, 'variant_id' => 1, 'qty' => 2, 'custom_text' => 'Hi', 'design_path' => ''],
        'k2' => ['product_id' => 4, 'variant_id' => 11, 'qty' => 1, 'custom_text' => '', 'design_path' => ''],
    ], $pdo, 'IDR');
    assert_same(true, $cartTotals['ok'], 'calculate_cart_totals() succeeds for valid cart items');
    assert_same(245000, $cartTotals['total_idr'], 'calculate_cart_totals() computes 2*95000 + 55000 = 245000');
    assert_same('Rp 245.000', $cartTotals['total_formatted'], 'calculate_cart_totals() formats grand total');

    // 6. Compatibility test with Nisha's save_order.php SQL queries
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
    $pdo->commit();

    $savedOrder = $pdo->prepare('SELECT id, total FROM orders WHERE id = ? AND user_id = ?');
    $savedOrder->execute([$orderId, $goodLogin['user']['id']]);
    $orderRow = $savedOrder->fetch(PDO::FETCH_ASSOC);
    assert_same(245000, (int) ($orderRow['total'] ?? 0), 'Nisha checkout/save_order SQL flow succeeds');
} finally {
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
