<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/ui.php';

send_security_headers();
start_secure_session();

// Logout is POST-only and CSRF-protected, so another site can't log a user out
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logout') {
    require_csrf(false);
    logout_user();
    header('Location: login.php?logged_out=1');
    exit;
}

if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'Security check failed. Please refresh the page and try again.';
    } else {
        $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $result = attempt_login($email, $password);
        if ($result['ok']) {
            $dest = ($result['user']['role'] ?? 'customer') === 'admin' ? 'admin/index.php' : 'index.php';
            header('Location: ' . $dest);
            exit;
        }
        $error = (string) ($result['error'] ?? 'Invalid email or password.');
    }
}

$token = csrf_token();
$loggedOut = isset($_GET['logged_out']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e($token) ?>">
    <title>Log In - CustomMerch</title>
    <?php render_theme_head(); ?>
</head>
<body class="bg-cream text-espresso min-h-screen flex items-center justify-center px-6 py-10">
<main class="w-full max-w-lg bg-parchment rounded-2xl border-2 border-gold p-10 shadow-lg">
    <a href="index.php" class="text-sm text-burgundy hover:text-copper hover:underline">&larr; Back to store</a>
    <h1 class="text-3xl font-bold mt-2 mb-6 text-espresso">Log in to your account</h1>

    <?php if ($loggedOut): ?>
        <p class="mb-4 rounded-lg bg-cream border border-gold text-espresso px-4 py-3 text-sm" role="status">
            You have been logged out.
        </p>
    <?php endif; ?>

    <p id="login-error" class="<?= $error === '' ? 'hidden ' : '' ?>mb-4 rounded-lg bg-burgundy/10 border border-burgundy/40 text-burgundy px-4 py-3 text-sm" role="alert">
        <?= e($error) ?>
    </p>

    <form id="login-form" method="POST" action="login.php" class="space-y-5">
        <input type="hidden" name="action" value="login">
        <?= csrf_field() ?>

        <label class="block text-sm font-medium">
            Email
            <input name="email" type="email" required autocomplete="email" maxlength="190"
                   value="<?= e($email) ?>"
                   class="mt-1.5 w-full border border-gold rounded-lg px-4 py-2.5 text-base font-normal">
        </label>

        <label class="block text-sm font-medium">
            Password
            <input name="password" type="password" required autocomplete="current-password" minlength="8" maxlength="128"
                   class="mt-1.5 w-full border border-gold rounded-lg px-4 py-2.5 text-base font-normal">
        </label>

        <button id="login-btn" type="submit"
                class="w-full bg-burgundy text-cream rounded-xl px-6 py-3.5 text-base font-semibold hover:bg-copper transition">
            Log in
        </button>
    </form>

    <p class="mt-6 text-sm text-center text-copper">
        Don't have an account?
        <a href="register.php" class="text-burgundy font-semibold hover:underline">Create one</a>
    </p>
</main>

<script>
const form = document.getElementById('login-form');
const btn = document.getElementById('login-btn');
const errorBox = document.getElementById('login-error');

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    btn.disabled = true;
    errorBox.classList.add('hidden');
    try {
        const res = await fetch('api/auth.php', { method: 'POST', body: new FormData(form) });
        const data = await res.json();
        if (!data.ok) {
            throw new Error(data.error || 'Login failed.');
        }
        location.href = data.user && data.user.role === 'admin' ? 'admin/index.php' : 'index.php';
    } catch (err) {
        errorBox.textContent = err.message || 'Something went wrong. Please try again.';
        errorBox.classList.remove('hidden');
        btn.disabled = false;
    }
});
</script>
</body>
</html>
