<?php
declare(strict_types=1);

/**
 * Midtrans HTTP Notification Webhook.
 * Verifies Midtrans SHA-512 signature_key and updates order payment_status & status.
 */

require_once __DIR__ . '/../../src/security.php';
require_once __DIR__ . '/../../src/db.php';
require_once __DIR__ . '/../../src/midtrans.php';

send_security_headers();
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Only POST is allowed.']);
    exit;
}

$parsed = read_json_body();
if (!$parsed['ok']) {
    http_response_code((int) ($parsed['status'] ?? 400));
    echo json_encode(['ok' => false, 'error' => $parsed['error']]);
    exit;
}

$data = $parsed['data'];
$midOrderId = trim((string) ($data['order_id'] ?? ''));
$statusCode = trim((string) ($data['status_code'] ?? ''));
$grossAmount = trim((string) ($data['gross_amount'] ?? ''));
$signatureKey = trim((string) ($data['signature_key'] ?? ''));
$txStatus = trim((string) ($data['transaction_status'] ?? ''));
$fraudStatus = trim((string) ($data['fraud_status'] ?? ''));

if ($midOrderId === '' || $statusCode === '' || $grossAmount === '' || $signatureKey === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing required notification fields.']);
    exit;
}

if (!midtrans_verify_signature($midOrderId, $statusCode, $grossAmount, $signatureKey)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid signature.']);
    exit;
}

$db = db();
$stmt = $db->prepare('SELECT id, total, status, payment_method, payment_status FROM orders WHERE midtrans_order_id = ? LIMIT 1');
$stmt->execute([$midOrderId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'Order not found.']);
    exit;
}

if ((int) $order['total'] !== (int) round((float) $grossAmount)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Order amount mismatch.']);
    exit;
}

$mapped = midtrans_map_status($txStatus, $fraudStatus);
$nextOrderStatus = (string) $order['status'];
if ($nextOrderStatus === 'pending' && is_string($mapped['order_status'])) {
    $nextOrderStatus = $mapped['order_status'];
}

$db->prepare('UPDATE orders SET payment_status = ?, status = ? WHERE id = ?')
    ->execute([$mapped['payment_status'], $nextOrderStatus, (int) $order['id']]);

echo json_encode(['ok' => true]);
