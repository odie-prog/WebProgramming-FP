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
require_once __DIR__ . '/../../src/midtrans.php';
require_once __DIR__ . '/../../src/ui.php';

$e = fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$money = fn(int $amount): string => 'Rp ' . number_format($amount, 0, ',', '.');
$statuses = ['pending', 'processing', 'shipped', 'completed', 'cancelled'];

$orders = db()->query('SELECT * FROM orders ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
foreach ($orders as $idx => $ord) {
    if (($ord['payment_method'] ?? 'cod') === 'midtrans' && in_array($ord['payment_status'] ?? '', ['unpaid', 'pending'], true)) {
        $orders[$idx] = midtrans_sync_order_status(db(), $ord);
    }
}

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
    <?php render_theme_head('../'); ?>
</head>
<body class="bg-cream text-espresso min-h-screen">
<main class="max-w-7xl mx-auto px-6 py-10">
    <nav class="flex flex-wrap gap-6 mb-7 text-base font-medium bg-espresso text-cream px-6 py-4 rounded-2xl border-2 border-gold shadow-sm">
        <a href="index.php" class="font-bold underline decoration-gold decoration-2 underline-offset-4">Orders</a>
        <a href="product.php" class="text-cream/90 hover:text-gold transition">Products</a>
        <a href="coupons.php" class="text-cream/90 hover:text-gold transition">Coupons</a>
        <a href="../index.php" class="text-cream/90 hover:text-gold transition">View store</a>
    </nav>
    <h1 class="text-4xl font-bold mb-7 text-espresso">Orders (<?= count($orders) ?>)</h1>
    <p id="admin-error" class="hidden mb-4 rounded-lg bg-burgundy/10 border border-burgundy/40 text-burgundy px-4 py-3" role="alert"></p>

    <?php if (!$orders): ?>
        <p class="bg-parchment rounded-2xl border-2 border-gold p-10 text-center text-espresso/80 text-lg">No orders yet.</p>
    <?php endif; ?>

    <div class="space-y-5">
    <?php foreach ($orders as $order): ?>
        <article class="bg-parchment rounded-2xl border-2 border-gold p-6 shadow-md">
            <div class="flex flex-wrap justify-between gap-4">
                <div>
                    <h2 class="text-lg font-semibold text-espresso">Order #<?= $e($order['id']) ?> &middot; <?= $money((int) $order['total']) ?></h2>
                    <p class="text-sm text-copper">
                        <?= $e($order['created_at']) ?> &middot;
                        <?= ($order['payment_method'] ?? 'cod') === 'midtrans' ? 'Midtrans (' . $e(ucfirst((string) ($order['payment_status'] ?? 'unpaid'))) . ')' : 'Cash on Delivery' ?>
                    </p>
                    <p class="text-base mt-2"><?= $e($order['customer_name']) ?> &middot; <?= $e($order['phone']) ?></p>
                    <p class="text-sm break-words text-espresso/85"><?= $e($order['address']) ?></p>
                </div>
                <form class="admin-form flex items-start gap-2.5">
                    <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="order_status">
                    <input type="hidden" name="id" value="<?= $e($order['id']) ?>">
                    <select name="status" aria-label="Order status" class="border border-gold rounded-lg px-3 py-2 text-base">
                        <?php foreach ($statuses as $status): ?>
                            <option value="<?= $status ?>" <?= $status === $order['status'] ? 'selected' : '' ?>><?= ucfirst($status) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="bg-burgundy hover:bg-copper text-cream rounded-lg px-5 py-2 text-base font-medium transition">Save</button>
                </form>
            </div>
            <ul class="mt-4 border-t border-gold/40 pt-3.5 text-sm space-y-2">
                <?php foreach ($items[$order['id']] ?? [] as $item): ?>
                    <li>
                        <?= $e($item['product'] ?? 'Deleted product') ?> (<?= $e($item['variant'] ?? '-') ?>)
                        &times; <?= $e($item['qty']) ?> &middot; <?= $money((int) $item['unit_price']) ?> each
                        <?php if ($item['custom_text']): ?>
                            <span class="block text-copper break-words">Text: <?= $e($item['custom_text']) ?></span>
                        <?php endif; ?>
                        <?php if ($item['design_path']): ?>
                            <a href="../<?= $e($item['design_path']) ?>" target="_blank" class="block text-burgundy hover:underline">View design</a>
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