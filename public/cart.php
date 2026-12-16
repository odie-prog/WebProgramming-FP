<?php
// Cart page: shows items saved in $_SESSION['cart']
declare(strict_types=1);

require_once __DIR__ . '/../src/ui.php';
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
    <?php render_theme_head(); ?>
</head>
<body class="bg-cream text-espresso min-h-screen">
<main class="max-w-6xl mx-auto px-6 py-12">
    <a href="index.php" class="text-base text-burgundy hover:text-copper hover:underline">&larr; Continue shopping</a>
    <h1 class="text-4xl font-bold mt-2 mb-7 text-espresso">Your Cart</h1>
    <p id="cart-error" class="hidden mb-4 rounded-lg bg-burgundy/10 border border-burgundy/40 text-burgundy px-4 py-3" role="alert"></p>

<?php if (!$rows): ?>
    <p class="bg-parchment rounded-2xl border-2 border-gold p-10 text-center text-espresso/80 text-lg">Your cart is empty.</p>
<?php else: ?>
    <div class="space-y-4">
    <?php foreach ($rows as $key => $row): ?>
        <div class="cart-row bg-parchment rounded-2xl border-2 border-gold p-5 flex flex-wrap items-center gap-5 shadow-sm" data-key="<?= $e($key) ?>">
            <?php if ($row['design_path'] !== ''): ?>
                <img src="<?= $e($row['design_path']) ?>" alt="Your design" class="w-24 h-24 object-contain rounded-lg border border-gold bg-[#fdf0cc]">
            <?php endif; ?>
            <div class="flex-1 min-w-[12rem]">
                <h2 class="text-lg font-semibold text-espresso"><?= $e($row['product']) ?></h2>
                <p class="text-sm text-copper"><?= $e($row['variant']) ?> &middot; <?= $money((int) $row['price']) ?></p>
                <?php if ($row['custom_text'] !== ''): ?>
                    <p class="text-sm break-words mt-1">Text: <?= $e($row['custom_text']) ?></p>
                <?php endif; ?>
            </div>
            <input type="number" min="1" max="99" value="<?= $e($row['qty']) ?>" aria-label="Quantity"
                   class="cart-qty w-24 border border-gold rounded-lg px-3 py-2 text-base">
            <strong class="w-36 text-right text-lg text-espresso"><?= $money($row['subtotal']) ?></strong>
            <button type="button" class="cart-remove text-burgundy hover:text-copper hover:underline font-medium">Remove</button>
        </div>
    <?php endforeach; ?>
    </div>
    <div class="mt-8 bg-parchment rounded-2xl border-2 border-gold p-6 flex flex-wrap items-center justify-between gap-4 shadow-sm">
        <div>
            <p class="text-2xl font-bold text-espresso">Total: <?= $money($total) ?></p>
            <p id="converted" data-total="<?= $total ?>" class="hidden text-sm text-copper mt-1.5">
                About <strong id="converted-price" class="text-espresso"></strong> in
                <select id="currency" aria-label="Currency" class="border border-gold rounded px-2.5 py-1"></select>
            </p>
        </div>
        <a href="checkout.php" class="bg-burgundy text-cream rounded-xl px-7 py-3.5 text-base font-semibold hover:bg-copper transition">Checkout</a>
    </div>
<?php endif; ?>
</main>
<script src="assets/js/cart.js"></script>
</body>
</html>
