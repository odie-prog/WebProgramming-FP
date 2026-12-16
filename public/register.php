<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/auth.php';

send_security_headers();
start_secure_session();

if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

$error = '';
$name = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        $error = 'Security check failed. Please refresh the page and try again.';
    } else {
        $name = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
        $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $confirm = is_string($_POST['password_confirm'] ?? null) ? $_POST['password_confirm'] : '';

        if ($password !== $confirm) {
            $error = 'Passwords do not match.';
        } else {
            $result = register_user($name, $email, $password);
            if ($result['ok']) {
                header('Location: index.php');
                exit;
            }
            $error = (string) ($result['error'] ?? 'Could not create account.');
        }
    }
}

$token = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e($token) ?>">
    <title>Register — Custom Merch Store</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 text-gray-900 min-h-screen flex items-center justify-center px-4">
<main class="w-full max-w-md bg-white rounded-lg border p-8 shadow-sm">
    <a href="index.php" class="text-sm text-gray-600 hover:underline">&larr; Back to store</a>
    <h1 class="text-2xl font-bold mt-2 mb-6">Create an account</h1>

    <p id="register-error" class="<?= $error === '' ? 'hidden ' : '' ?>mb-4 rounded bg-red-100 text-red-800 px-4 py-3 text-sm" role="alert">
        <?= e($error) ?>
    </p>

    <form id="register-form" method="POST" action="register.php" class="space-y-4">
        <input type="hidden" name="action" value="register">
        <?= csrf_field() ?>

        <label class="block text-sm font-medium">
            Full name
            <input name="name" type="text" required autocomplete="name" minlength="2" maxlength="100"
                   value="<?= e($name) ?>"
                   class="mt-1 w-full border rounded px-3 py-2 font-normal focus:outline-none focus:ring-2 focus:ring-gray-900">
        </label>

        <label class="block text-sm font-medium">
            Email
            <input name="email" type="email" required autocomplete="email" maxlength="190"
                   value="<?= e($email) ?>"
                   class="mt-1 w-full border rounded px-3 py-2 font-normal focus:outline-none focus:ring-2 focus:ring-gray-900">
        </label>

        <label class="block text-sm font-medium">
            Password
            <input name="password" type="password" required autocomplete="new-password" minlength="8" maxlength="128"
                   class="mt-1 w-full border rounded px-3 py-2 font-normal focus:outline-none focus:ring-2 focus:ring-gray-900">
            <span class="block text-xs text-gray-500 mt-1 font-normal">At least 8 characters.</span>
        </label>

        <label class="block text-sm font-medium">
            Confirm password
            <input name="password_confirm" type="password" required autocomplete="new-password" minlength="8" maxlength="128"
                   class="mt-1 w-full border rounded px-3 py-2 font-normal focus:outline-none focus:ring-2 focus:ring-gray-900">
        </label>

        <button id="register-btn" type="submit"
                class="w-full bg-gray-900 text-white rounded-lg px-6 py-3 font-medium hover:bg-gray-700">
            Create account
        </button>
    </form>

    <p class="mt-6 text-sm text-center text-gray-600">
        Already have an account?
        <a href="login.php" class="text-gray-900 font-medium hover:underline">Log in</a>
    </p>
</main>

<script>
const form = document.getElementById('register-form');
const btn = document.getElementById('register-btn');
const errorBox = document.getElementById('register-error');

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    btn.disabled = true;
    errorBox.classList.add('hidden');
    try {
        const res = await fetch('api/auth.php', { method: 'POST', body: new FormData(form) });
        const data = await res.json();
        if (!data.ok) {
            throw new Error(data.error || 'Registration failed.');
        }
        location.href = 'index.php';
    } catch (err) {
        errorBox.textContent = err.message || 'Something went wrong. Please try again.';
        errorBox.classList.remove('hidden');
        btn.disabled = false;
    }
});
</script>
</body>
</html>
