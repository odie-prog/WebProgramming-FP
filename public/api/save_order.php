<?php
// Order API: checks the form, recalculates prices and saves the order
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
header('Content-Type: application/json; charset=utf-8');

function reply(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function fail(string $message, int $status = 400): void
{
    reply(['ok' => false, 'error' => $message], $status);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail('Only POST is allowed.', 405);
}
if (empty($_SESSION['user'])) {
    fail('Please log in first.', 401);
}

// Read a form value safely as text
$text = fn(string $name): string => is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';

// CSRF check: the request must come from our own website
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $text('csrf_token'))) {
    fail('Security check failed. Please refresh the page.', 403);
}

$name = $text('customer_name');
$phone = $text('phone');
$address = $text('address');

if (preg_match('/^.{2,100}$/u', $name) !== 1) {
    fail('Please enter your full name.');
}
if (preg_match('/^\+?[0-9 \-]{8,20}$/', $phone) !== 1) {
    fail('Please enter a valid phone number.');
}
if (preg_match('/^.{10,500}$/us', $address) !== 1) {
    fail('Please enter your full address (at least 10 characters).');
}
if (empty($_SESSION['cart'])) {
    fail('Your cart is empty.');
}

require_once __DIR__ . '/../../src/db.php';
$db = db();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

try {
    // Transaction: save everything, or nothing
    $db->beginTransaction();

    $find = $db->prepare('SELECT price FROM product_variants WHERE id = ? AND product_id = ?');
    $items = [];
    $total = 0;
    foreach ($_SESSION['cart'] as $item) {
        // Price comes from the database, never from the browser
        $find->execute([$item['variant_id'], $item['product_id']]);
        $price = $find->fetchColumn();
        if ($price === false) {
            $db->rollBack();
            fail('An item is no longer available. Please check your cart.', 409);
        }
        $item['unit_price'] = (int) $price;
        $total += $item['unit_price'] * $item['qty'];
        $items[] = $item;
    }

    $db->prepare(
        'INSERT INTO orders (user_id, customer_name, phone, address, total, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([$_SESSION['user']['id'], $name, $phone, $address, $total, 'pending', date('Y-m-d H:i:s')]);
    $orderId = (int) $db->lastInsertId();

    $save = $db->prepare(
        'INSERT INTO order_items (order_id, product_id, variant_id, qty, unit_price, custom_text, design_path)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($items as $item) {
        $save->execute([
            $orderId, $item['product_id'], $item['variant_id'], $item['qty'],
            $item['unit_price'], $item['custom_text'], $item['design_path'],
        ]);
    }

    $db->commit();
} catch (PDOException $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log($error->getMessage()); // details for us, not for the customer
    fail('Could not save your order. Please try again.', 500);
}

$_SESSION['cart'] = [];
reply(['ok' => true, 'order_id' => $orderId]);