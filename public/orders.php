<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/csrf.php';
require_once __DIR__ . '/../src/security.php';
require_once __DIR__ . '/../src/pricing.php';
require_once __DIR__ . '/../src/midtrans.php';
require_once __DIR__ . '/../src/ui.php';

if (function_exists('start_secure_session')) {
    start_secure_session();
} elseif (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$user = function_exists('current_user') ? current_user() : ($_SESSION['user'] ?? null);
if (!is_array($user) || empty($user['id'])) {
    header('Location: login.php');
    exit;
}

$pdo = db();

$ordersStmt = $pdo->prepare(
    'SELECT o.id, o.customer_name, o.total, o.discount_amount, o.status,
            o.payment_method, o.payment_status, o.midtrans_order_id, o.midtrans_redirect_url, o.created_at,
            c.code AS coupon_code
     FROM orders o
     LEFT JOIN coupons c ON c.id = o.coupon_id
     WHERE o.user_id = :uid
     ORDER BY o.id DESC'
);
$ordersStmt->execute([':uid' => (int) $user['id']]);
$orders = $ordersStmt->fetchAll();

foreach ($orders as $idx => $ord) {
    if (($ord['payment_method'] ?? 'cod') === 'midtrans' && in_array($ord['payment_status'] ?? '', ['unpaid', 'pending'], true)) {
        $orders[$idx] = midtrans_sync_order_status($pdo, $ord);
    }
}

$itemsStmt = $pdo->prepare(
    'SELECT oi.order_id, oi.qty, oi.unit_price, oi.custom_text, oi.design_path,
            p.name AS product_name, pv.name AS variant_name
     FROM order_items oi
     JOIN orders o ON o.id = oi.order_id
     JOIN products p ON p.id = oi.product_id
     JOIN product_variants pv ON pv.id = oi.variant_id
     WHERE o.user_id = :uid
     ORDER BY oi.id ASC'
);
$itemsStmt->execute([':uid' => (int) $user['id']]);

$itemsByOrder = [];
foreach ($itemsStmt->fetchAll() as $row) {
    $itemsByOrder[(int) $row['order_id']][] = $row;
}

function esc(string $value): string
{
    return function_exists('e')
        ? e($value)
        : htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function format_idr(int|float $amount): string
{
    return 'Rp ' . number_format((int) round((float) $amount), 0, ',', '.');
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>My Orders / CustomMerch</title>
  <?php render_theme_head(); ?>
</head>
<body class="bg-cream text-espresso min-h-screen flex flex-col">
  <header class="bg-espresso text-cream border-b-2 border-gold shadow-sm">
    <div class="max-w-7xl mx-auto px-6 py-4 flex items-center justify-between">
      <a href="index.php" class="text-2xl font-bold text-cream hover:text-gold transition">CustomMerch</a>
      <nav class="flex items-center gap-5 text-base font-medium">
        <a href="index.php" class="text-cream/90 hover:text-gold transition">Catalog</a>
        <a href="cart.php" class="text-cream/90 hover:text-gold transition">Cart</a>
        <a href="orders.php" class="text-cream underline decoration-gold decoration-2 underline-offset-4">My Orders</a>
      </nav>
    </div>
  </header>

  <main class="flex-1 max-w-7xl w-full mx-auto px-6 py-10">
    <h1 class="text-4xl font-bold mb-7 text-espresso">My Orders</h1>

    <?php if (empty($orders)): ?>
      <div class="bg-parchment border-2 border-gold rounded-2xl p-10 text-center text-espresso/80 text-lg">
        No orders found yet.
      </div>
    <?php else: ?>
      <div class="space-y-6">
        <?php foreach ($orders as $order): ?>
          <?php
            $oid = (int) $order['id'];
            $orderItems = $itemsByOrder[$oid] ?? [];
            $orderDiscount = (int) ($order['discount_amount'] ?? 0);
            $couponCode = trim((string) ($order['coupon_code'] ?? ''));
            $payMethod = (string) ($order['payment_method'] ?? 'cod');
            $payStatus = (string) ($order['payment_status'] ?? 'unpaid');
            $midUrl = (string) ($order['midtrans_redirect_url'] ?? '');
            $needsMidtransPay = $payMethod === 'midtrans' && in_array($payStatus, ['unpaid', 'pending'], true);
          ?>
          <section class="bg-parchment border-2 border-gold rounded-2xl p-6 shadow-md">
            <div class="flex flex-wrap items-center justify-between gap-3 pb-3.5 border-b border-gold/40">
              <div>
                <span class="text-lg font-semibold text-espresso">Order #<?= $oid ?></span>
                <span class="text-xs text-copper ml-2"><?= esc((string) $order['created_at']) ?></span>
              </div>
              <div class="flex flex-wrap items-center gap-2.5">
                <span class="px-3 py-1 rounded-full text-xs font-semibold bg-[#fdf0cc] border border-gold text-espresso">
                  <?= $payMethod === 'midtrans' ? 'Midtrans: ' . esc(ucfirst($payStatus)) : 'COD' ?>
                </span>
                <?php if ($needsMidtransPay && $midUrl !== ''): ?>
                  <a href="checkout.php?order=<?= $oid ?>" class="px-3 py-1 rounded-full text-xs font-semibold bg-burgundy text-cream hover:bg-copper transition">
                    Pay / Verify
                  </a>
                <?php endif; ?>
                <span class="px-3 py-1 rounded-full text-xs font-semibold bg-cream border border-gold text-burgundy">
                  <?= esc((string) $order['status']) ?>
                </span>
                <span class="text-lg font-bold text-espresso"><?= esc(format_idr((int) $order['total'])) ?></span>
              </div>
            </div>

            <div class="divide-y divide-gold/30 mt-2">
              <?php foreach ($orderItems as $itemIndex => $item): ?>
                <?php $designFile = basename((string) ($item['design_path'] ?? '')); ?>
                <div class="py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-base">
                  <div>
                    <p class="font-medium text-espresso">
                      <?= esc((string) $item['product_name']) ?> &times; <?= (int) $item['qty'] ?>
                    </p>
                    <p class="text-xs text-copper">
                      Variant: <?= esc((string) $item['variant_name']) ?> &bull; Unit: <?= esc(format_idr((int) $item['unit_price'])) ?>
                    </p>
                    <?php if ($orderDiscount > 0 && $itemIndex === 0): ?>
                      <p class="text-xs text-copper/80 mt-0.5">
                        Coupon cut-off<?= $couponCode !== '' ? ' (' . esc($couponCode) . ')' : '' ?>: -<?= esc(format_idr($orderDiscount)) ?><?= count($orderItems) > 1 ? ' (total order)' : '' ?>
                      </p>
                    <?php endif; ?>
                    <?php if (!empty($item['custom_text'])): ?>
                      <p class="text-xs text-espresso/80 mt-1">Text: &ldquo;<?= esc((string) $item['custom_text']) ?>&rdquo;</p>
                    <?php endif; ?>
                  </div>
                  <?php if ($designFile !== ''): ?>
                    <a href="uploads/<?= urlencode($designFile) ?>" target="_blank" rel="noopener noreferrer" class="text-sm text-burgundy hover:text-copper hover:underline font-medium">
                      Artwork File
                    </a>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          </section>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>
</body>
</html>
