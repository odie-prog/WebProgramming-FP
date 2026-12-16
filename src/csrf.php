<?php
declare(strict_types=1);

require_once __DIR__ . '/security.php';

/**
 * CSRF protection helpers.
 * Token is always stored in $_SESSION['csrf_token'] for compatibility across pages and APIs.
 */

function csrf_token(): string
{
    start_secure_session();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(?string $providedToken = null): bool
{
    start_secure_session();
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        return false;
    }

    if ($providedToken === null) {
        $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        $postToken = $_POST['csrf_token'] ?? null;
        if (is_string($headerToken) && $headerToken !== '') {
            $providedToken = $headerToken;
        } elseif (is_string($postToken)) {
            $providedToken = $postToken;
        } else {
            return false;
        }
    }

    return hash_equals($_SESSION['csrf_token'], $providedToken);
}

function require_csrf(bool $json = false, ?string $providedToken = null): void
{
    if (verify_csrf($providedToken)) {
        return;
    }

    http_response_code(403);
    if ($json) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'ok'    => false,
            'error' => 'Security check failed. Please refresh the page.',
        ]);
    } else {
        echo 'Security check failed. Please refresh the page and try again.';
    }
    exit;
}
