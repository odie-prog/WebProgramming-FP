<?php
declare(strict_types=1);

/**
 * Security utilities: secure sessions with idle TTL, HTTP security headers (including CSP),
 * login rate limiting (5 fails / 60s per IP), request body size limiting, HTML escaping,
 * and uploaded image validation.
 */

const SESSION_IDLE_TTL = 1800; // 30 minutes
const LOGIN_RATE_MAX_FAILS = 5;
const LOGIN_RATE_WINDOW_SEC = 60;
const MAX_JSON_BODY_BYTES = 1048576; // 1 MB

function is_https_request(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((string) ($_SERVER['SERVER_PORT'] ?? '') === '443') {
        return true;
    }
    return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

function client_ip(?array $server = null): string
{
    $srv = $server ?? $_SERVER;
    $ip = trim((string) ($srv['REMOTE_ADDR'] ?? '127.0.0.1'));
    return $ip !== '' ? $ip : '127.0.0.1';
}

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        enforce_session_timeout();
        return;
    }

    if (PHP_SAPI === 'cli' && headers_sent()) {
        if (!isset($_SESSION) || !is_array($_SESSION)) {
            $_SESSION = [];
        }
        enforce_session_timeout();
        return;
    }

    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => is_https_request(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    session_start();
    enforce_session_timeout();
}

function enforce_session_timeout(?int $now = null): void
{
    $ts = $now ?? time();
    if (isset($_SESSION['last_activity']) && ($ts - (int) $_SESSION['last_activity']) > SESSION_IDLE_TTL) {
        $_SESSION = [];
        if (PHP_SAPI !== 'cli' && !headers_sent() && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }
    $_SESSION['last_activity'] = $ts;
}

function send_security_headers(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header(
        "Content-Security-Policy: default-src 'self'; " .
        "script-src 'self' https://cdn.tailwindcss.com 'unsafe-inline'; " .
        "style-src 'self' https://cdn.tailwindcss.com 'unsafe-inline'; " .
        "img-src 'self' data: blob:; " .
        "frame-ancestors 'none'"
    );
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Reads and decodes a JSON request body with a strict size limit (default 1 MB).
 *
 * @return array{ok: bool, data?: array<string, mixed>, status?: int, error?: string}
 */
function read_json_body(int $maxBytes = MAX_JSON_BODY_BYTES, ?string $rawOverride = null): array
{
    $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($rawOverride === null && $contentLength > $maxBytes) {
        return ['ok' => false, 'status' => 413, 'error' => 'Request body is too large.'];
    }

    $raw = $rawOverride ?? (string) file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if (strlen($raw) > $maxBytes) {
        return ['ok' => false, 'status' => 413, 'error' => 'Request body is too large.'];
    }

    if (trim($raw) === '') {
        return ['ok' => false, 'status' => 400, 'error' => 'Request body is empty.'];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return ['ok' => false, 'status' => 400, 'error' => 'Invalid JSON payload.'];
    }

    return ['ok' => true, 'data' => $decoded];
}

/**
 * File-backed sliding-window rate limiter for login brute-force protection.
 * Returns seconds remaining if blocked, or 0 if allowed.
 */
function login_rate_file(string $key): string
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'merch_store_ratelimit';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    return $dir . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
}

function login_rate_blocked_seconds(string $key, ?int $now = null): int
{
    $ts = $now ?? time();
    $file = login_rate_file($key);
    if (!is_file($file)) {
        return 0;
    }

    $raw = @file_get_contents($file);
    $attempts = is_string($raw) ? json_decode($raw, true) : [];
    if (!is_array($attempts)) {
        return 0;
    }

    $recent = array_values(array_filter(
        $attempts,
        static fn($t): bool => is_int($t) && ($ts - $t) < LOGIN_RATE_WINDOW_SEC
    ));

    if (count($recent) < LOGIN_RATE_MAX_FAILS) {
        return 0;
    }

    $oldest = (int) min($recent);
    return max(1, ($oldest + LOGIN_RATE_WINDOW_SEC) - $ts);
}

function login_rate_record_failure(string $key, ?int $now = null): void
{
    $ts = $now ?? time();
    $file = login_rate_file($key);
    $attempts = [];
    if (is_file($file)) {
        $raw = @file_get_contents($file);
        $decoded = is_string($raw) ? json_decode($raw, true) : [];
        if (is_array($decoded)) {
            $attempts = $decoded;
        }
    }

    $recent = array_values(array_filter(
        $attempts,
        static fn($t): bool => is_int($t) && ($ts - $t) < LOGIN_RATE_WINDOW_SEC
    ));
    $recent[] = $ts;
    @file_put_contents($file, json_encode($recent), LOCK_EX);
}

function login_rate_reset(string $key): void
{
    $file = login_rate_file($key);
    if (is_file($file)) {
        @unlink($file);
    }
}

/**
 * Validates an uploaded custom artwork image (PNG, JPG, or WEBP up to 2 MB).
 *
 * @return array{ok: bool, error?: string, mime?: string, extension?: string}
 */
function validate_uploaded_image(?array $file, int $maxBytes = 2097152): array
{
    $allowed = [
        'image/png'  => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    if (!$file || !isset($file['error']) || is_array($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Please choose an image.'];
    }

    if (
        in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
        || (int) ($file['size'] ?? 0) > $maxBytes
    ) {
        return ['ok' => false, 'error' => 'Image must be 2 MB or smaller.'];
    }

    if ($file['error'] !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_file($file['tmp_name'])) {
        return ['ok' => false, 'error' => 'Upload failed. Please try again.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!is_string($mime) || !isset($allowed[$mime]) || @getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'error' => 'Only PNG, JPG, and WEBP images are allowed.'];
    }

    return [
        'ok'        => true,
        'mime'      => $mime,
        'extension' => $allowed[$mime],
    ];
}
