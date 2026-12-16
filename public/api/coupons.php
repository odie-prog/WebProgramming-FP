<?php
declare(strict_types=1);

/**
 * Secure Discount Coupons REST API (CRUD on related tables: coupons <-> orders, users)
 *
 * Customer endpoint (requires login):
 *   GET    /api/coupons.php?code=WELCOME10&subtotal=150000  -> validate & preview discount
 *
 * Admin CRUD endpoints (requires admin role + CSRF token on POST/PUT/DELETE):
 *   GET    /api/coupons.php          -> list all coupons with creator & order usage stats
 *   GET    /api/coupons.php?id=1     -> get single coupon
 *   POST   /api/coupons.php          -> create coupon (201 Created + Location header)
 *   PUT    /api/coupons.php?id=1     -> update coupon (200 OK)
 *   DELETE /api/coupons.php?id=1     -> delete coupon (204 No Content)
 */

require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/pricing.php';

send_security_headers();
start_secure_session();
header('Content-Type: application/json; charset=utf-8');

function coupon_reply(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function coupon_fail(string $message, int $status = 400): void
{
    coupon_reply(['ok' => false, 'error' => $message], $status);
}

function coupon_select_sql(): string
{
    return 'SELECT c.id, c.code, c.description, c.discount_type, c.discount_value,
                   c.min_order, c.max_uses, c.used_count, c.expires_at, c.is_active,
                   c.created_by, c.created_at,
                   u.name AS creator_name,
                   COUNT(o.id) AS orders_count,
                   COALESCE(SUM(o.discount_amount), 0) AS total_discounted_idr
            FROM coupons c
            LEFT JOIN users u ON u.id = c.created_by
            LEFT JOIN orders o ON o.coupon_id = c.id';
}

function fetch_coupon_by_id(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare(coupon_select_sql() . ' WHERE c.id = ? GROUP BY c.id LIMIT 1');
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Validates coupon payload fields.
 *
 * @param array<string, mixed> $in
 * @return array{ok: bool, error?: string, clean?: array<string, mixed>}
 */
function validate_coupon_payload(array $in): array
{
    $code = strtoupper(trim((string) ($in['code'] ?? '')));
    $description = trim((string) ($in['description'] ?? ''));
    $type = strtolower(trim((string) ($in['discount_type'] ?? '')));
    $value = filter_var($in['discount_value'] ?? null, FILTER_VALIDATE_INT);
    $minOrder = filter_var($in['min_order'] ?? 0, FILTER_VALIDATE_INT);
    $maxUsesRaw = $in['max_uses'] ?? null;
    $expiresRaw = trim((string) ($in['expires_at'] ?? ''));
    $isActive = !empty($in['is_active']) ? 1 : 0;

    if (preg_match('/^[A-Z0-9_-]{3,32}$/', $code) !== 1) {
        return ['ok' => false, 'error' => 'Code must be 3-32 characters (letters, numbers, _ or -).'];
    }
    if (strlen($description) > 200) {
        return ['ok' => false, 'error' => 'Description must be 200 characters or fewer.'];
    }
    if (!in_array($type, ['percent', 'fixed'], true)) {
        return ['ok' => false, 'error' => 'Discount type must be "percent" or "fixed".'];
    }
    if ($value === false || $value <= 0) {
        return ['ok' => false, 'error' => 'Discount value must be a positive whole number.'];
    }
    if ($type === 'percent' && $value > 100) {
        return ['ok' => false, 'error' => 'Percentage discount cannot exceed 100%.'];
    }
    if ($minOrder === false || $minOrder < 0) {
        return ['ok' => false, 'error' => 'Minimum order must be 0 or greater (in IDR).'];
    }

    $maxUses = null;
    if ($maxUsesRaw !== null && $maxUsesRaw !== '') {
        $parsedMax = filter_var($maxUsesRaw, FILTER_VALIDATE_INT);
        if ($parsedMax === false || $parsedMax <= 0) {
            return ['ok' => false, 'error' => 'Max uses must be a positive integer or blank for unlimited.'];
        }
        $maxUses = $parsedMax;
    }

    $expiresAt = null;
    if ($expiresRaw !== '') {
        $ts = strtotime($expiresRaw);
        if ($ts === false) {
            return ['ok' => false, 'error' => 'Invalid expiration date format (use YYYY-MM-DD).'];
        }
        $expiresAt = date('Y-m-d 23:59:59', $ts);
    }

    return [
        'ok'    => true,
        'clean' => [
            'code'           => $code,
            'description'    => $description,
            'discount_type'  => $type,
            'discount_value' => $value,
            'min_order'      => $minOrder,
            'max_uses'       => $maxUses,
            'expires_at'     => $expiresAt,
            'is_active'      => $isActive,
        ],
    ];
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$pdo = db();

// Customer preview/validation: GET /api/coupons.php?code=WELCOME10&subtotal=150000
if ($method === 'GET' && isset($_GET['code'])) {
    require_login(true);
    $subtotal = filter_var($_GET['subtotal'] ?? 0, FILTER_VALIDATE_INT);
    if ($subtotal === false || $subtotal < 0) {
        coupon_fail('Subtotal must be a valid non-negative IDR amount.', 422);
    }
    $result = validate_and_calculate_coupon((string) $_GET['code'], $subtotal, $pdo);
    if (!$result['ok']) {
        coupon_fail((string) $result['error'], 422);
    }
    $currency = detect_user_currency();
    coupon_reply([
        'ok'                    => true,
        'coupon'                => [
            'id'             => (int) $result['coupon']['id'],
            'code'           => (string) $result['coupon']['code'],
            'description'    => (string) $result['coupon']['description'],
            'discount_type'  => (string) $result['coupon']['discount_type'],
            'discount_value' => (int) $result['coupon']['discount_value'],
        ],
        'discount_idr'          => $result['discount_idr'],
        'final_total_idr'       => $result['final_total_idr'],
        'currency'              => $currency,
        'discount_formatted'    => format_price((int) $result['discount_idr'], $currency),
        'final_total_formatted' => format_price((int) $result['final_total_idr'], $currency),
    ]);
}

// All remaining endpoints require admin role
$admin = require_admin(true);

if ($method === 'GET') {
    if (isset($_GET['id'])) {
        $id = filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$id) {
            coupon_fail('The id must be a positive number.', 400);
        }
        $coupon = fetch_coupon_by_id($pdo, $id);
        if (!$coupon) {
            coupon_fail('Coupon not found.', 404);
        }
        coupon_reply(['ok' => true, 'coupon' => $coupon]);
    }

    $rows = $pdo->query(coupon_select_sql() . ' GROUP BY c.id ORDER BY c.id DESC')->fetchAll(PDO::FETCH_ASSOC);
    coupon_reply(['ok' => true, 'coupons' => $rows]);
}

// State-changing methods (POST, PUT, DELETE) require CSRF token
$input = [];
if (in_array($method, ['POST', 'PUT'], true)) {
    if (str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        $parsed = read_json_body();
        if (!$parsed['ok']) {
            coupon_fail((string) $parsed['error'], (int) ($parsed['status'] ?? 400));
        }
        $input = $parsed['data'];
    } else {
        $input = $_POST;
    }
}

$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? '');
if (!is_string($token) || !verify_csrf($token)) {
    coupon_fail('Invalid or missing CSRF token.', 403);
}

if ($method === 'POST') {
    $validated = validate_coupon_payload($input);
    if (!$validated['ok']) {
        coupon_fail((string) $validated['error'], 422);
    }
    $c = $validated['clean'];

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO coupons (code, description, discount_type, discount_value, min_order, max_uses, expires_at, is_active, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $c['code'], $c['description'], $c['discount_type'], $c['discount_value'],
            $c['min_order'], $c['max_uses'], $c['expires_at'], $c['is_active'],
            $admin['id'], date('Y-m-d H:i:s'),
        ]);
        $newId = (int) $pdo->lastInsertId();
    } catch (PDOException $ex) {
        if (str_contains($ex->getMessage(), 'UNIQUE')) {
            coupon_fail('A coupon with that code already exists.', 409);
        }
        error_log($ex->getMessage());
        coupon_fail('Could not create coupon.', 500);
    }

    header('Location: /api/coupons.php?id=' . $newId);
    coupon_reply(['ok' => true, 'coupon' => fetch_coupon_by_id($pdo, $newId)], 201);
}

if ($method === 'PUT') {
    $id = filter_var($_GET['id'] ?? ($input['id'] ?? null), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id) {
        coupon_fail('The id must be a positive number.', 400);
    }
    if (!fetch_coupon_by_id($pdo, $id)) {
        coupon_fail('Coupon not found.', 404);
    }

    $validated = validate_coupon_payload($input);
    if (!$validated['ok']) {
        coupon_fail((string) $validated['error'], 422);
    }
    $c = $validated['clean'];

    try {
        $stmt = $pdo->prepare(
            'UPDATE coupons
             SET code = ?, description = ?, discount_type = ?, discount_value = ?,
                 min_order = ?, max_uses = ?, expires_at = ?, is_active = ?
             WHERE id = ?'
        );
        $stmt->execute([
            $c['code'], $c['description'], $c['discount_type'], $c['discount_value'],
            $c['min_order'], $c['max_uses'], $c['expires_at'], $c['is_active'], $id,
        ]);
    } catch (PDOException $ex) {
        if (str_contains($ex->getMessage(), 'UNIQUE')) {
            coupon_fail('A coupon with that code already exists.', 409);
        }
        error_log($ex->getMessage());
        coupon_fail('Could not update coupon.', 500);
    }

    coupon_reply(['ok' => true, 'coupon' => fetch_coupon_by_id($pdo, $id)], 200);
}

if ($method === 'DELETE') {
    $id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!$id) {
        coupon_fail('The id must be a positive number.', 400);
    }
    $stmt = $pdo->prepare('DELETE FROM coupons WHERE id = ?');
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) {
        coupon_fail('Coupon not found.', 404);
    }
    http_response_code(204);
    exit;
}

coupon_fail('Method not allowed.', 405);
