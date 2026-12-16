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
$couponCode = $text('coupon_code');
$paymentMethod = $text('payment_method') ?: 'cod';

if (!in_array($paymentMethod, ['cod', 'midtrans'], true)) {
    fail('Invalid payment method selected.');
}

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
require_once __DIR__ . '/../../src/pricing.php';
require_once __DIR__ . '/../../src/midtrans.php';
$db = db();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

try {
    // Transaction: save everything, or nothing
    $db->beginTransaction();

    $find = $db->prepare(
        'SELECT v.price, p.name AS product_name, v.name AS variant_name
         FROM product_variants v
         JOIN products p ON p.id = v.product_id
         WHERE v.id = ? AND p.id = ?'
    );
    $items = [];
    $total = 0;
    foreach ($_SESSION['cart'] as $item) {
        // Price comes from the database, never from the browser
        $find->execute([$item['variant_id'], $item['product_id']]);
        $row = $find->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $db->rollBack();
            fail('An item is no longer available. Please check your cart.', 409);
        }
        $item['unit_price'] = (int) $row['price'];
        $item['product_name'] = (string) $row['product_name'];
        $item['variant_name'] = (string) $row['variant_name'];
        $total += $item['unit_price'] * $item['qty'];
        $items[] = $item;
    }

    $couponId = null;
    $discountAmount = 0;
    $finalTotal = $total;
    if ($couponCode !== '') {
        $redeemed = redeem_coupon($couponCode, $total, $db);
        if (!$redeemed['ok']) {
            $db->rollBack();
            fail((string) ($redeemed['error'] ?? 'Coupon cannot be applied to this order.'), 422);
        }
        $couponId = (int) $redeemed['coupon_id'];
        $discountAmount = (int) $redeemed['discount_idr'];
        $finalTotal = (int) $redeemed['final_total_idr'];
    }

    $initialOrderStatus = ($paymentMethod === 'midtrans' && $finalTotal <= 0) ? 'processing' : 'pending';
    $initialPaymentStatus = ($paymentMethod === 'midtrans' && $finalTotal <= 0) ? 'paid' : 'unpaid';

    $db->prepare(
        'INSERT INTO orders (user_id, customer_name, phone, address, total, status, payment_method, payment_status, coupon_id, discount_amount, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $_SESSION['user']['id'], $name, $phone, $address, $finalTotal,
        $initialOrderStatus, $paymentMethod, $initialPaymentStatus,
        $couponId, $discountAmount, date('Y-m-d H:i:s'),
    ]);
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

    $redirectUrl = null;
    if ($paymentMethod === 'midtrans' && $finalTotal > 0) {
        $midtransOrderId = 'MERCH-' . $orderId . '-' . bin2hex(random_bytes(4));
        $itemDetails = [];
        foreach ($items as $item) {
            $label = substr($item['product_name'] . ' (' . $item['variant_name'] . ')', 0, 50);
            $itemDetails[] = [
                'id'       => 'P' . $item['product_id'] . '-V' . $item['variant_id'],
                'price'    => $item['unit_price'],
                'quantity' => (int) $item['qty'],
                'name'     => $label,
            ];
        }
        if ($discountAmount > 0) {
            $itemDetails[] = [
                'id'       => 'COUPON-DISCOUNT',
                'price'    => -$discountAmount,
                'quantity' => 1,
                'name'     => 'Coupon Discount',
            ];
        }

        $scheme = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $scriptDir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/api/save_order.php'))), '/');
        $publicBase = preg_replace('#/api$#', '', $scriptDir) ?: '';
        $finishUrl = $scheme . '://' . $host . $publicBase . '/checkout.php?order=' . $orderId;

        $snapPayload = [
            'transaction_details' => [
                'order_id'     => $midtransOrderId,
                'gross_amount' => $finalTotal,
            ],
            'item_details'        => $itemDetails,
            'customer_details'    => [
                'first_name' => $name,
                'email'      => (string) ($_SESSION['user']['email'] ?? ''),
                'phone'      => $phone,
                'shipping_address' => [
                    'first_name' => $name,
                    'phone'      => $phone,
                    'address'    => $address,
                ],
            ],
            'callbacks'           => [
                'finish' => $finishUrl,
            ],
        ];

        $snap = midtrans_create_snap_transaction($snapPayload);
        if (empty($snap['ok'])) {
            $db->rollBack();
            fail((string) ($snap['error'] ?? 'Unable to start Midtrans payment.'), 502);
        }

        $redirectUrl = (string) $snap['redirect_url'];
        $db->prepare('UPDATE orders SET payment_status = ?, midtrans_order_id = ?, midtrans_redirect_url = ? WHERE id = ?')
            ->execute(['pending', $midtransOrderId, $redirectUrl, $orderId]);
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
$response = [
    'ok'             => true,
    'order_id'       => $orderId,
    'payment_method' => $paymentMethod,
];
if ($redirectUrl !== null) {
    $response['redirect_url'] = $redirectUrl;
}
reply($response);