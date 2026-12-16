<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/csrf.php';

/**
 * Authentication and authorization helpers.
 * Stores logged-in user info in $_SESSION['user'] as:
 * ['id' => int, 'name' => string, 'email' => string, 'role' => 'customer'|'admin']
 */

function current_user(): ?array
{
    start_secure_session();
    if (empty($_SESSION['user']) || !is_array($_SESSION['user']) || empty($_SESSION['user']['id'])) {
        return null;
    }
    return $_SESSION['user'];
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    $user = current_user();
    return $user !== null && ($user['role'] ?? '') === 'admin';
}

function is_json_request(): bool
{
    $accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
    $contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    return str_contains($accept, 'application/json')
        || str_contains($contentType, 'application/json')
        || str_contains($uri, '/api/');
}

function require_login(bool $json = false, string $loginUrl = 'login.php'): array
{
    $user = current_user();
    if ($user !== null) {
        return $user;
    }

    if ($json || is_json_request()) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Please log in first.']);
        exit;
    }

    header('Location: ' . $loginUrl);
    exit;
}

function require_admin(bool $json = false, string $loginUrl = '../login.php'): array
{
    $user = require_login($json, $loginUrl);
    if (($user['role'] ?? '') === 'admin') {
        return $user;
    }

    http_response_code(403);
    if ($json || is_json_request()) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Admin access required.']);
    } else {
        echo '403 Forbidden: Admin access required.';
    }
    exit;
}

/**
 * Registers a new customer account.
 *
 * @return array{ok: bool, user?: array, error?: string}
 */
function register_user(string $name, string $email, string $password, string $role = 'customer', ?PDO $pdo = null): array
{
    $name = trim($name);
    $email = strtolower(trim($email));

    if (preg_match('/^.{2,100}$/u', $name) !== 1) {
        return ['ok' => false, 'error' => 'Please enter your full name (2-100 characters).'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        return ['ok' => false, 'error' => 'Please enter a valid email address.'];
    }
    if (strlen($password) < 8 || strlen($password) > 128) {
        return ['ok' => false, 'error' => 'Password must be at least 8 characters long.'];
    }
    if (!in_array($role, ['customer', 'admin'], true)) {
        $role = 'customer';
    }

    $db = $pdo ?? db();

    $check = $db->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $check->execute([$email]);
    if ($check->fetchColumn() !== false) {
        return ['ok' => false, 'error' => 'An account with that email already exists.'];
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $db->prepare(
        'INSERT INTO users (name, email, password_hash, role, created_at) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$name, $email, $hash, $role, date('Y-m-d H:i:s')]);

    $user = [
        'id'    => (int) $db->lastInsertId(),
        'name'  => $name,
        'email' => $email,
        'role'  => $role,
    ];

    login_session_user($user);

    return ['ok' => true, 'user' => $user];
}

/**
 * Verifies credentials and starts an authenticated session.
 * Includes sliding-window login rate limiting (5 fails / 60s per client IP).
 *
 * @return array{ok: bool, user?: array, error?: string, status?: int, retry_after?: int}
 */
function attempt_login(string $email, string $password, ?PDO $pdo = null, ?string $ipOverride = null): array
{
    $ip = $ipOverride ?? client_ip();
    $wait = login_rate_blocked_seconds($ip);
    if ($wait > 0) {
        return [
            'ok'          => false,
            'status'      => 429,
            'retry_after' => $wait,
            'error'       => "Too many failed login attempts. Try again in {$wait} seconds.",
        ];
    }

    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        login_rate_record_failure($ip);
        return ['ok' => false, 'status' => 401, 'error' => 'Invalid email or password.'];
    }

    $db = $pdo ?? db();
    $stmt = $db->prepare('SELECT id, name, email, password_hash, role FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row || !password_verify($password, (string) $row['password_hash'])) {
        login_rate_record_failure($ip);
        return ['ok' => false, 'status' => 401, 'error' => 'Invalid email or password.'];
    }

    login_rate_reset($ip);

    if (password_needs_rehash((string) $row['password_hash'], PASSWORD_DEFAULT)) {
        $rehash = $db->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $rehash->execute([password_hash($password, PASSWORD_DEFAULT), (int) $row['id']]);
    }

    $user = [
        'id'    => (int) $row['id'],
        'name'  => (string) $row['name'],
        'email' => (string) $row['email'],
        'role'  => (string) $row['role'],
    ];

    login_session_user($user);

    return ['ok' => true, 'user' => $user];
}

function login_session_user(array $user): void
{
    start_secure_session();
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        session_regenerate_id(true);
    }
    $_SESSION['user'] = [
        'id'    => (int) $user['id'],
        'name'  => (string) $user['name'],
        'email' => (string) $user['email'],
        'role'  => (string) ($user['role'] ?? 'customer'),
    ];
    // Ensure a fresh CSRF token exists in $_SESSION['csrf_token']
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function logout_user(): void
{
    start_secure_session();
    $_SESSION = [];

    if (PHP_SAPI !== 'cli' && !headers_sent() && ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}
