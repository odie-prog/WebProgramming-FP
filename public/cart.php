<?php
// Cart page: shows items saved in $_SESSION['cart']
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$_SESSION['cart'] ??= [];

// Escape text so custom text can never run as code (XSS safety)
$e = fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$money = fn(int $amount): string => 'Rp ' . number_format($amount, 0, ',', '.');

$rows = [];
$total = 0;

if ($_SESSION['cart']) {
    require_once __DIR__ . '/../src/db.php';
    $find = db()->prepare(
        'SELECT p.name AS product, v.name AS variant, v.price
         FROM product_variants v
         JOIN products p ON p.id = v.product_id
         WHERE v.id = ? AND p.id = ?'
    );
    foreach ($_SESSION['cart'] as $key => $item) {
        $find->execute([$item['variant_id'], $item['product_id']]);
        $info = $find->fetch(PDO::FETCH_ASSOC);
        if (!$info) {
            unset($_SESSION['cart'][$key]); // product no longer exists
            continue;
        }
        // Price always comes from the database, never from the browser
        $subtotal = (int) $info['price'] * $item['qty'];
        $total += $subtotal;
        $rows[$key] = $item + $info + ['subtotal' => $subtotal];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= $e($_SESSION['csrf_token']) ?>">
    <title>Your Cart</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 text-gray-900">
<main class="max-w-4xl mx-auto px-4 py-10">
    <a href="index.php" class="text-sm text-gray-600 hover:underline">&larr; Continue shopping</a>
    <h1 class="text-3xl font-bold mt-2 mb-6">Your Cart</h1>
    <p id="cart-error" class="hidden mb-4 rounded bg-red-100 text-red-800 px-4 py-3" role="alert"></p>

<?php if (!$rows): ?>
    <p class="bg-white rounded-lg border p-8 text-center text-gray-600">Your cart is empty.</p>
<?php else: ?>
    <div class="space-y-4">
    <?php foreach ($rows as $key => $row): ?>
        <div class="cart-row bg-white rounded-lg border p-4 flex flex-wrap items-center gap-4" data-key="<?= $e($key) ?>">
            <?php if ($row['design_path'] !== ''): ?>
                <img src="<?= $e($row['design_path']) ?>" alt="Your design" class="w-20 h-20 object-contain rounded border">
            <?php endif; ?>
            <div class="flex-1 min-w-[10rem]">
                <h2 class="font-semibold"><?= $e($row['product']) ?></h2>
                <p class="text-sm text-gray-600"><?= $e($row['variant']) ?> &middot; <?= $money((int) $row['price']) ?></p>
                <?php if ($row['custom_text'] !== ''): ?>
                    <p class="text-sm break-words">Text: <?= $e($row['custom_text']) ?></p>
                <?php endif; ?>
            </div>
            <input type="number" min="1" max="99" value="<?= $e($row['qty']) ?>" aria-label="Quantity"
                   class="cart-qty w-20 border rounded px-2 py-1">
            <strong class="w-32 text-right"><?= $money($row['subtotal']) ?></strong>
            <button type="button" class="cart-remove text-red-700 hover:underline">Remove</button>
        </div>
    <?php endforeach; ?>
    </div>
    <div class="mt-6 flex items-center justify-between">
               <div>
            <p class="text-xl font-bold">Total: <?= $money($total) ?></p>
            <p id="converted" data-total="<?= $total ?>" class="hidden text-sm text-gray-600 mt-1">
                About <strong id="converted-price"></strong> in
                <select id="currency" aria-label="Currency" class="border rounded px-2 py-1"></select>
            </p>
        </div>
        <a href="checkout.php" class="bg-gray-900 text-white rounded-lg px-6 py-3 hover:bg-gray-700">Checkout</a>
    </div>
<?php endif; ?>
</main>
<script src="assets/js/cart.js"></script>
</body>
</html>
