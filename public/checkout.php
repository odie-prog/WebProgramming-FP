<?php
// Checkout page: delivery form, and confirmation after the order is saved
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
// Only logged-in customers can order
if (empty($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$_SESSION['cart'] ??= [];
require_once __DIR__ . '/../src/db.php';

$e = fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$money = fn(int $amount): string => 'Rp ' . number_format($amount, 0, ',', '.');

// After a successful order: checkout.php?order=5
$order = null;
if (isset($_GET['order'])) {
    // user_id check: customers can only see their own order
    $find = db()->prepare('SELECT id, total FROM orders WHERE id = ? AND user_id = ?');
    $find->execute([(int) $_GET['order'], $_SESSION['user']['id']]);
    $order = $find->fetch(PDO::FETCH_ASSOC);
}

if (!$order && !$_SESSION['cart']) {
    header('Location: cart.php');
    exit;
}

// Order summary, with prices from the database
$rows = [];
$total = 0;
if (!$order) {
    $find = db()->prepare(
        'SELECT p.name AS product, v.name AS variant, v.price
         FROM product_variants v
         JOIN products p ON p.id = v.product_id
         WHERE v.id = ? AND p.id = ?'
    );
    foreach ($_SESSION['cart'] as $item) {
        $find->execute([$item['variant_id'], $item['product_id']]);
        if ($info = $find->fetch(PDO::FETCH_ASSOC)) {
            $subtotal = (int) $info['price'] * $item['qty'];
            $total += $subtotal;
            $rows[] = $item + $info + ['subtotal' => $subtotal];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Checkout</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 text-gray-900">
<main class="max-w-4xl mx-auto px-4 py-10">
<?php if ($order): ?>
    <div class="bg-white rounded-lg border p-8 text-center">
        <h1 class="text-3xl font-bold mb-2">Thank you for your order!</h1>
        <p>Order #<?= $e($order['id']) ?> &middot; Total <?= $money((int) $order['total']) ?></p>
        <p class="text-gray-600 mt-2">Please pay in cash when your order arrives.</p>
        <a href="orders.php" class="inline-block mt-6 bg-gray-900 text-white rounded-lg px-6 py-3">View my orders</a>
    </div>
<?php else: ?>
    <a href="cart.php" class="text-sm text-gray-600 hover:underline">&larr; Back to cart</a>
    <h1 class="text-3xl font-bold mt-2 mb-6">Checkout</h1>
    <p id="checkout-error" class="hidden mb-4 rounded bg-red-100 text-red-800 px-4 py-3" role="alert"></p>

    <div class="grid md:grid-cols-2 gap-6 items-start">
        <form id="checkout-form" class="bg-white rounded-lg border p-6 space-y-4">
            <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_token']) ?>">
            <label class="block">Full name
                <input name="customer_name" required maxlength="100" autocomplete="name"
                       value="<?= $e($_SESSION['user']['name'] ?? '') ?>" class="mt-1 w-full border rounded px-3 py-2">
            </label>
            <label class="block">Phone number
                <input name="phone" type="tel" required maxlength="20" autocomplete="tel"
                       class="mt-1 w-full border rounded px-3 py-2">
            </label>
            <label class="block">Delivery address
                <textarea name="address" required maxlength="500" rows="3" autocomplete="street-address"
                          class="mt-1 w-full border rounded px-3 py-2"></textarea>
            </label>
            <p class="text-sm text-gray-600">Payment: cash on delivery</p>
            <button id="place-order" class="w-full bg-gray-900 text-white rounded-lg px-6 py-3 hover:bg-gray-700">Place order</button>
        </form>

        <section class="bg-white rounded-lg border p-6">
            <h2 class="font-semibold mb-4">Order summary</h2>
            <?php foreach ($rows as $row): ?>
                <div class="flex justify-between gap-4 py-2 border-b text-sm">
                    <span><?= $e($row['product']) ?> (<?= $e($row['variant']) ?>) &times; <?= $e($row['qty']) ?></span>
                    <span class="whitespace-nowrap"><?= $money($row['subtotal']) ?></span>
                </div>
            <?php endforeach; ?>
            <p class="flex justify-between font-bold text-lg mt-4"><span>Total</span><span><?= $money($total) ?></span></p>
        </section>
    </div>
    <script>
        const form = document.getElementById('checkout-form');
        const button = document.getElementById('place-order');
        const errorBox = document.getElementById('checkout-error');

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            button.disabled = true; // stops double orders
            errorBox.classList.add('hidden');
            try {
                const response = await fetch('api/save_order.php', { method: 'POST', body: new FormData(form) });
                const result = await response.json();
                if (!result.ok) {
                    throw new Error(result.error);
                }
                location.href = 'checkout.php?order=' + result.order_id;
            } catch (error) {
                errorBox.textContent = error.message || 'Something went wrong. Please try again.';
                errorBox.classList.remove('hidden');
                button.disabled = false;
            }
        });
    </script>
<?php endif; ?>
</main>
</body>
</html>