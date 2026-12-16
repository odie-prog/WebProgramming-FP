<?php
declare(strict_types=1);

/**
 * Midtrans Snap Sandbox/Production API helper.
 * Reads MIDTRANS_SERVER_KEY from the process environment or project-root .env file.
 */

function midtrans_read_env_key(string $keyName): string
{
    $envVal = getenv($keyName);
    if (is_string($envVal) && trim($envVal) !== '') {
        return trim($envVal);
    }
    if (isset($_ENV[$keyName]) && is_string($_ENV[$keyName]) && trim($_ENV[$keyName]) !== '') {
        return trim($_ENV[$keyName]);
    }
    if (isset($_SERVER[$keyName]) && is_string($_SERVER[$keyName]) && trim($_SERVER[$keyName]) !== '') {
        return trim($_SERVER[$keyName]);
    }

    $envFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env';
    if (!is_file($envFile)) {
        return '';
    }

    $lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) {
        return '';
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
            continue;
        }
        [$name, $value] = explode('=', $trimmed, 2);
        if (trim($name) !== $keyName) {
            continue;
        }
        $clean = trim($value);
        if (strlen($clean) >= 2 && (
            ($clean[0] === '"' && $clean[strlen($clean) - 1] === '"') ||
            ($clean[0] === "'" && $clean[strlen($clean) - 1] === "'")
        )) {
            $clean = substr($clean, 1, -1);
        }
        return trim($clean);
    }

    return '';
}

function midtrans_server_key(): string
{
    return midtrans_read_env_key('MIDTRANS_SERVER_KEY');
}

function midtrans_is_sandbox(string $serverKey): bool
{
    return str_starts_with($serverKey, 'SB-Mid-');
}

function midtrans_snap_endpoint(string $serverKey): string
{
    return midtrans_is_sandbox($serverKey)
        ? 'https://app.sandbox.midtrans.com/snap/v1/transactions'
        : 'https://app.midtrans.com/snap/v1/transactions';
}

function midtrans_api_base(string $serverKey): string
{
    return midtrans_is_sandbox($serverKey)
        ? 'https://api.sandbox.midtrans.com/v2'
        : 'https://api.midtrans.com/v2';
}

/**
 * Performs an authenticated JSON HTTP request to Midtrans using cURL with strict TLS verification.
 *
 * @return array{ok: bool, status: int, data?: array<string, mixed>, error?: string}
 */
function midtrans_http_request(string $method, string $url, string $serverKey, ?array $payload = null): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'status' => 500, 'error' => 'cURL extension is required for Midtrans.'];
    }

    $ch = curl_init($url);
    $headers = [
        'Accept: application/json',
        'Authorization: Basic ' . base64_encode($serverKey . ':'),
    ];

    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];

    if ($method === 'POST') {
        $json = json_encode($payload ?? []);
        if ($json === false) {
            return ['ok' => false, 'status' => 400, 'error' => 'Could not encode Midtrans payload.'];
        }
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = $json;
    }

    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);

    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $curlErr = curl_error($ch);

    if ($raw === false) {
        error_log('Midtrans HTTP error: ' . $curlErr);
        return ['ok' => false, 'status' => 502, 'error' => 'Unable to reach Midtrans payment gateway.'];
    }

    $decoded = json_decode((string) $raw, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'status' => 502, 'error' => 'Invalid response from Midtrans.'];
    }

    if ($status < 200 || $status >= 300) {
        $msg = is_array($decoded['error_messages'] ?? null)
            ? implode('; ', $decoded['error_messages'])
            : (string) ($decoded['status_message'] ?? $decoded['error'] ?? 'Midtrans rejected the request.');
        return ['ok' => false, 'status' => $status ?: 502, 'error' => $msg, 'data' => $decoded];
    }

    return ['ok' => true, 'status' => $status, 'data' => $decoded];
}

/**
 * Creates a Midtrans Snap transaction and validates the returned redirect URL.
 *
 * @param ?callable(string, string, string, ?array): array $requester
 * @return array{ok: bool, token?: string, redirect_url?: string, error?: string}
 */
function midtrans_create_snap_transaction(array $payload, ?callable $requester = null): array
{
    $serverKey = midtrans_server_key();
    if ($serverKey === '') {
        return ['ok' => false, 'error' => 'Midtrans server key is not configured.'];
    }

    $url = midtrans_snap_endpoint($serverKey);
    $res = $requester !== null
        ? $requester('POST', $url, $serverKey, $payload)
        : midtrans_http_request('POST', $url, $serverKey, $payload);

    if (empty($res['ok'])) {
        return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Midtrans Snap creation failed.')];
    }

    $data = $res['data'] ?? [];
    $token = (string) ($data['token'] ?? '');
    $redirectUrl = (string) ($data['redirect_url'] ?? '');

    $allowedPrefix = midtrans_is_sandbox($serverKey)
        ? 'https://app.sandbox.midtrans.com/'
        : 'https://app.midtrans.com/';

    if ($token === '' || !str_starts_with($redirectUrl, $allowedPrefix)) {
        return ['ok' => false, 'error' => 'Midtrans returned an invalid payment redirect URL.'];
    }

    return [
        'ok'           => true,
        'token'        => $token,
        'redirect_url' => $redirectUrl,
    ];
}

/**
 * Maps Midtrans transaction_status & fraud_status to local payment_status & order status.
 *
 * @return array{payment_status: string, order_status: ?string}
 */
function midtrans_map_status(string $txStatus, string $fraudStatus = ''): array
{
    $tx = strtolower(trim($txStatus));
    $fraud = strtolower(trim($fraudStatus));

    if ($tx === 'capture') {
        if ($fraud === 'challenge') {
            return ['payment_status' => 'pending', 'order_status' => 'pending'];
        }
        if ($fraud === 'accept' || $fraud === '') {
            return ['payment_status' => 'paid', 'order_status' => 'processing'];
        }
        return ['payment_status' => 'failed', 'order_status' => 'cancelled'];
    }

    return match ($tx) {
        'settlement' => ['payment_status' => 'paid', 'order_status' => 'processing'],
        'pending'    => ['payment_status' => 'pending', 'order_status' => 'pending'],
        'deny'       => ['payment_status' => 'failed', 'order_status' => 'cancelled'],
        'expire'     => ['payment_status' => 'expired', 'order_status' => 'cancelled'],
        'cancel'     => ['payment_status' => 'cancelled', 'order_status' => 'cancelled'],
        default      => ['payment_status' => 'unpaid', 'order_status' => null],
    };
}

function midtrans_extract_snap_token(?string $redirectUrl): string
{
    $url = trim((string) $redirectUrl);
    if ($url === '') {
        return '';
    }
    $path = (string) parse_url($url, PHP_URL_PATH);
    $token = basename($path);
    return preg_match('/\A[A-Za-z0-9-]{8,128}\z/', $token) === 1 ? $token : '';
}

/**
 * Fetches live transaction status from Midtrans (Snap status endpoint first, with v2 Core fallback).
 *
 * @param ?callable(string, string, string, ?array): array $requester
 * @return array{ok: bool, payment_status?: string, order_status?: ?string, raw?: array<string, mixed>, error?: string}
 */
function midtrans_get_status(string $midtransOrderId, ?callable $requester = null, ?string $snapToken = null): array
{
    if (preg_match('/\A[A-Za-z0-9_-]{3,64}\z/', $midtransOrderId) !== 1) {
        return ['ok' => false, 'error' => 'Invalid Midtrans order ID.'];
    }

    $serverKey = midtrans_server_key();
    if ($serverKey === '') {
        return ['ok' => false, 'error' => 'Midtrans server key is not configured.'];
    }

    if ($snapToken !== null && preg_match('/\A[A-Za-z0-9-]{8,128}\z/', $snapToken) === 1) {
        $snapStatusUrl = midtrans_snap_endpoint($serverKey) . '/' . rawurlencode($snapToken) . '/status';
        $snapRes = $requester !== null
            ? $requester('GET', $snapStatusUrl, $serverKey, null)
            : midtrans_http_request('GET', $snapStatusUrl, $serverKey, null);

        if (!empty($snapRes['ok'])) {
            $data = $snapRes['data'] ?? [];
            if (!empty($data['transaction_status'])) {
                $mapped = midtrans_map_status(
                    (string) $data['transaction_status'],
                    (string) ($data['fraud_status'] ?? '')
                );
                return [
                    'ok'             => true,
                    'payment_status' => $mapped['payment_status'],
                    'order_status'   => $mapped['order_status'],
                    'raw'            => $data,
                ];
            }
            // Midtrans Snap returns HTTP 201 {"error_messages":["Payment has not been made"]} before payment starts.
            return [
                'ok'             => true,
                'payment_status' => 'pending',
                'order_status'   => 'pending',
                'raw'            => $data,
            ];
        }
    }

    $url = midtrans_api_base($serverKey) . '/' . rawurlencode($midtransOrderId) . '/status';
    $res = $requester !== null
        ? $requester('GET', $url, $serverKey, null)
        : midtrans_http_request('GET', $url, $serverKey, null);

    if (empty($res['ok'])) {
        return ['ok' => false, 'error' => (string) ($res['error'] ?? 'Could not fetch Midtrans status.')];
    }

    $data = $res['data'] ?? [];
    $mapped = midtrans_map_status(
        (string) ($data['transaction_status'] ?? ''),
        (string) ($data['fraud_status'] ?? '')
    );

    return [
        'ok'             => true,
        'payment_status' => $mapped['payment_status'],
        'order_status'   => $mapped['order_status'],
        'raw'            => $data,
    ];
}

/**
 * Verifies Midtrans webhook SHA-512 signature using constant-time comparison.
 */
function midtrans_verify_signature(string $orderId, string $statusCode, string $grossAmount, string $signatureKey): bool
{
    $serverKey = midtrans_server_key();
    if ($serverKey === '' || $signatureKey === '') {
        return false;
    }
    $expected = hash('sha512', $orderId . $statusCode . $grossAmount . $serverKey);
    return hash_equals($expected, strtolower(trim($signatureKey)));
}

/**
 * Queries Midtrans for a Midtrans-paid order and updates local payment_status/status when appropriate.
 *
 * @param array<string, mixed> $order
 * @param ?callable(string, string, string, ?array): array $requester
 * @return array<string, mixed> Updated order array
 */
function midtrans_sync_order_status(PDO $db, array $order, ?callable $requester = null): array
{
    if (($order['payment_method'] ?? 'cod') !== 'midtrans') {
        return $order;
    }

    $midOrderId = trim((string) ($order['midtrans_order_id'] ?? ''));
    if ($midOrderId === '') {
        return $order;
    }

    $snapToken = midtrans_extract_snap_token($order['midtrans_redirect_url'] ?? null);
    $statusRes = midtrans_get_status($midOrderId, $requester, $snapToken !== '' ? $snapToken : null);
    if (empty($statusRes['ok'])) {
        return $order;
    }

    $newPayStatus = (string) $statusRes['payment_status'];
    $suggestedOrderStatus = $statusRes['order_status'];
    $currentOrderStatus = (string) ($order['status'] ?? 'pending');

    // Only advance pending orders automatically so manual admin fulfillment (shipped/completed) isn't overwritten.
    $nextOrderStatus = $currentOrderStatus;
    if ($currentOrderStatus === 'pending' && is_string($suggestedOrderStatus)) {
        $nextOrderStatus = $suggestedOrderStatus;
    }

    $db->prepare('UPDATE orders SET payment_status = ?, status = ? WHERE id = ?')
        ->execute([$newPayStatus, $nextOrderStatus, (int) $order['id']]);

    $order['payment_status'] = $newPayStatus;
    $order['status'] = $nextOrderStatus;
    return $order;
}
