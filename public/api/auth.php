<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/ui.php';

send_security_headers();
start_secure_session();

$accept = (string) ($_SERVER['HTTP_ACCEPT'] ?? '');
$contentType = (string) ($_SERVER['CONTENT_TYPE'] ?? '');
$isBrowserForm = !str_contains($contentType, 'application/json')
    && (str_contains($accept, 'text/html') || (($_SERVER['HTTP_SEC_FETCH_DEST'] ?? '') === 'document'));

function auth_reply(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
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

    case 'logout':
        logout_user();
        if ($isBrowserForm) {
            http_response_code(200);
            header('Content-Type: text/html; charset=utf-8');
            header('Refresh: 3; url=../index.php');
            ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta http-equiv="refresh" content="3;url=../index.php" />
  <title>Logged Out — CustomMerch</title>
  <?php render_theme_head('../'); ?>
</head>
<body class="bg-cream text-espresso min-h-screen flex items-center justify-center px-6">
  <main class="w-full max-w-lg bg-parchment border-2 border-gold rounded-2xl p-10 shadow-lg text-center space-y-5">
    <h1 class="text-2xl font-bold text-espresso">You have been logged out</h1>
    <p class="text-base text-copper">
      Redirecting back to the catalog in <span id="countdown" class="font-semibold text-burgundy">3</span> seconds...
    </p>
    <a href="../index.php" class="inline-block px-5 py-3 rounded-xl bg-burgundy hover:bg-copper text-cream text-base font-semibold transition">
      Return to Catalog Now
    </a>
  </main>
  <script>
    let seconds = 3;
    const el = document.getElementById('countdown');
    const timer = setInterval(() => {
      seconds -= 1;
      if (el && seconds >= 0) {
        el.textContent = String(seconds);
      }
      if (seconds <= 0) {
        clearInterval(timer);
        window.location.href = '../index.php';
      }
    }, 1000);
  </script>
</body>
</html>
<?php
            exit;
        }
        auth_reply(['ok' => true]);

    default:
        auth_fail('Unknown auth action.');
}
