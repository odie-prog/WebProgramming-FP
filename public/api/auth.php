<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';

send_security_headers();
start_secure_session();
header('Content-Type: application/json; charset=utf-8');

function auth_reply(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function auth_fail(string $message, int $status = 400): void
{
    auth_reply(['ok' => false, 'error' => $message], $status);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $action = (string) ($_GET['action'] ?? 'me');
    if ($action === 'me') {
        auth_reply([
            'ok'         => true,
            'user'       => current_user(),
            'csrf_token' => csrf_token(),
        ]);
    }
    auth_fail('Method not allowed.', 405);
}

if ($method !== 'POST') {
    auth_fail('Only POST is allowed.', 405);
}

$input = $_POST;
if (str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
    $parsed = read_json_body();
    if (!$parsed['ok']) {
        auth_fail((string) $parsed['error'], (int) ($parsed['status'] ?? 400));
    }
    $input = $parsed['data'];
}

$text = static fn(string $key): string => is_scalar($input[$key] ?? null) ? trim((string) $input[$key]) : '';

$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $text('csrf_token');
if (!is_string($token) || !verify_csrf($token)) {
    auth_fail('Security check failed. Please refresh the page.', 403);
}

$action = $text('action');

switch ($action) {
    case 'login':
        $email = $text('email');
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        $result = attempt_login($email, $password);
        if (!$result['ok']) {
            if (!empty($result['retry_after'])) {
                header('Retry-After: ' . (int) $result['retry_after']);
            }
            auth_fail((string) $result['error'], (int) ($result['status'] ?? 401));
        }
        auth_reply([
            'ok'         => true,
            'user'       => $result['user'],
            'csrf_token' => csrf_token(),
        ]);
        break;

    case 'register':
        $name = $text('name');
        $email = $text('email');
        $password = is_string($input['password'] ?? null) ? $input['password'] : '';
        $confirm = is_string($input['password_confirm'] ?? null) ? $input['password_confirm'] : null;

        if ($confirm !== null && $password !== $confirm) {
            auth_fail('Passwords do not match.');
        }

        $result = register_user($name, $email, $password);
        if (!$result['ok']) {
            $status = str_contains((string) $result['error'], 'already exists') ? 409 : 400;
            auth_fail((string) $result['error'], $status);
        }
        auth_reply([
            'ok'         => true,
            'user'       => $result['user'],
            'csrf_token' => csrf_token(),
        ], 201);
        break;

    case 'logout':
        logout_user();
        auth_reply(['ok' => true]);
        break;

    default:
        auth_fail('Unknown auth action.');
}
