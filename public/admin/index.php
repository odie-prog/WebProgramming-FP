<?php
// Admin dashboard: all customer orders and their status
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
if (empty($_SESSION['user'])) {
    header('Location: ../login.php');
    exit;
}
// Only admins can see this page
if (($_SESSION['user']['role'] ?? '') !== 'admin') {
    http_response_code(403);
    exit('Admins only.');
}
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
require_once __DIR__ . '/../../src/db.php';

$e = fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$money = fn(int $amount): string => 'Rp ' . number_format($amount, 0, ',', '.');
$statuses = ['pending', 'processing', 'shipped', 'completed', 'cancelled'];

$orders = db()->query('SELECT * FROM orders ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);

// Group the items by order
$items = [];
$result = db()->query(
    'SELECT i.*, p.name AS product, v.name AS variant
     FROM order_items i
     LEFT JOIN products p ON p.id = i.product_id
     LEFT JOIN product_variants v ON v.id = i.variant_id'
);
foreach ($result->fetchAll(PDO::FETCH_ASSOC) as $item) {
    $items[$item['order_id']][] = $item;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin: Orders</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 text-gray-900">
<main class="max-w-5xl mx-auto px-4 py-10">
    <nav class="flex gap-6 mb-6">
        <a href="index.php" class="font-bold underline">Orders</a>
        <a href="products.php" class="hover:underline">Products</a>
        <a href="../index.php" class="hover:underline">View store</a>
    </nav>
    <h1 class="text-3xl font-bold mb-6">Orders (<?= count($orders) ?>)</h1>
    <p id="admin-error" class="hidden mb-4 rounded bg-red-100 text-red-800 px-4 py-3" role="alert"></p>

    <?php if (!$orders): ?>
        <p class="bg-white rounded-lg border p-8 text-center text-gray-600">No orders yet.</p>
    <?php endif; ?>

    <div class="space-y-4">
    <?php foreach ($orders as $order): ?>
        <article class="bg-white rounded-lg border p-5">
            <div class="flex flex-wrap justify-between gap-4">
                <div>
                    <h2 class="font-semibold">Order #<?= $e($order['id']) ?> &middot; <?= $money((int) $order['total']) ?></h2>
                    <p class="text-sm text-gray-600"><?= $e($order['created_at']) ?></p>
                    <p class="text-sm mt-2"><?= $e($order['customer_name']) ?> &middot; <?= $e($order['phone']) ?></p>
                    <p class="text-sm break-words"><?= $e($order['address']) ?></p>
                </div>
                <form class="admin-form flex items-start gap-2">
                    <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="order_status">
                    <input type="hidden" name="id" value="<?= $e($order['id']) ?>">
                    <select name="status" aria-label="Order status" class="border rounded px-2 py-2">
                        <?php foreach ($statuses as $status): ?>
                            <option value="<?= $status ?>" <?= $status === $order['status'] ? 'selected' : '' ?>><?= ucfirst($status) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="bg-gray-900 text-white rounded px-4 py-2">Save</button>
                </form>
            </div>
            <ul class="mt-4 border-t pt-3 text-sm space-y-2">
                <?php foreach ($items[$order['id']] ?? [] as $item): ?>
                    <li>
                        <?= $e($item['product'] ?? 'Deleted product') ?> (<?= $e($item['variant'] ?? '-') ?>)
                        &times; <?= $e($item['qty']) ?> &middot; <?= $money((int) $item['unit_price']) ?> each
                        <?php if ($item['custom_text']): ?>
                            <span class="block text-gray-600 break-words">Text: <?= $e($item['custom_text']) ?></span>
                        <?php endif; ?>
                        <?php if ($item['design_path']): ?>
                            <a href="../<?= $e($item['design_path']) ?>" target="_blank" class="block underline">View design</a>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </article>
    <?php endforeach; ?>
    </div>
</main>
<script>
    const errorBox = document.getElementById('admin-error');
    document.querySelectorAll('.admin-form').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            errorBox.classList.add('hidden');
            try {
                const response = await fetch('../api/admin_action.php', { method: 'POST', body: new FormData(form) });
                const result = await response.json();
                if (!result.ok) {
                    throw new Error(result.error);
                }
                location.reload();
            } catch (error) {
                errorBox.textContent = error.message || 'Something went wrong. Please try again.';
                errorBox.classList.remove('hidden');
                errorBox.scrollIntoView();
            }
        });
    });
</script>
</body>
</html>