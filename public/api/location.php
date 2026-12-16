<?php
declare(strict_types=1);

/**
 * Location & Currency API
 * GET  /api/location.php -> detects user country (via external ipwho.is API + fallback) & currency
 * POST /api/location.php -> updates the user's preferred currency in session (CSRF-protected)
 */

require_once __DIR__ . '/../../src/pricing.php';
require_once __DIR__ . '/../../src/csrf.php';

send_security_headers();
start_secure_session();
header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    if (isset($_GET['refresh'])) {
        unset($_SESSION['currency'], $_SESSION['location_meta']);
    }
    $location = detect_user_location();
    echo json_encode([
        'ok'                   => true,
        'location'             => $location,
        'supported_currencies' => supported_currencies(),
        'csrf_token'           => csrf_token(),
    ]);
    exit;
}

if ($method === 'POST') {
    $input = $_POST;
    if (str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
        $parsed = read_json_body();
        if (!$parsed['ok']) {
            http_response_code((int) ($parsed['status'] ?? 400));
            echo json_encode(['ok' => false, 'error' => $parsed['error']]);
            exit;
        }
        $input = $parsed['data'];
    }

    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($input['csrf_token'] ?? '');
    if (!is_string($token) || !verify_csrf($token)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Invalid or missing CSRF token.']);
        exit;
    }

    $requested = strtoupper(trim((string) ($input['currency'] ?? '')));
    if (!isset(CURRENCY_CONFIG[$requested])) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Unsupported currency code.']);
        exit;
    }

    $saved = set_user_currency($requested);
    echo json_encode([
        'ok'       => true,
        'currency' => $saved,
        'location' => $_SESSION['location_meta'],
    ]);
    exit;
}

http_response_code(405);
echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
