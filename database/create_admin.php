<?php
declare(strict_types=1);

/**
 * CLI-only helper to create (or promote) an admin account.
 * Public registration can only create customers, so this is the only way to get an admin.
 *
 * Usage: php database/create_admin.php "Full Name" admin@example.com "StrongPassword123"
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../src/db.php';

[$script, $name, $email, $password] = array_pad($argv, 4, '');
$email = strtolower(trim($email));

if (trim($name) === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
    fwrite(STDERR, "Usage: php database/create_admin.php \"Full Name\" admin@example.com \"Password (8+ chars)\"\n");
    exit(1);
}

$pdo = db();
$hash = password_hash($password, PASSWORD_DEFAULT);

$find = $pdo->prepare('SELECT id FROM users WHERE email = ?');
$find->execute([$email]);
$id = $find->fetchColumn();

if ($id !== false) {
    $pdo->prepare('UPDATE users SET name = ?, password_hash = ?, role = ? WHERE id = ?')
        ->execute([trim($name), $hash, 'admin', (int) $id]);
    echo "Updated existing user #{$id} and set role to admin.\n";
} else {
    $pdo->prepare('INSERT INTO users (name, email, password_hash, role, created_at) VALUES (?, ?, ?, ?, ?)')
        ->execute([trim($name), $email, $hash, 'admin', date('Y-m-d H:i:s')]);
    echo 'Created admin #' . $pdo->lastInsertId() . " ({$email}).\n";
}
