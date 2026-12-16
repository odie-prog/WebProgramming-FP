<?php
declare(strict_types=1);

require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/csrf.php';
require_once __DIR__ . '/../src/security.php';
require_once __DIR__ . '/../src/pricing.php';
require_once __DIR__ . '/../src/ui.php';

if (function_exists('start_secure_session')) {
    start_secure_session();
} elseif (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$user = function_exists('current_user') ? current_user() : ($_SESSION['user'] ?? null);
$csrfToken = function_exists('csrf_token') ? csrf_token() : ($_SESSION['csrf_token'] ?? '');
$pdo = db();

$search = trim((string) ($_GET['q'] ?? ''));

$sql = '
    SELECT
        p.id,
        p.name,
        p.description,
        p.image,
        MIN(v.price) AS starting_price,
        COUNT(v.id) AS variant_count
    FROM products p
    LEFT JOIN product_variants v ON v.product_id = p.id
';
$params = [];

if ($search !== '') {
    $sql .= ' WHERE p.name LIKE :q OR p.description LIKE :q';
    $params[':q'] = '%' . $search . '%';
}

$sql .= ' GROUP BY p.id, p.name, p.description, p.image ORDER BY p.id ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

function esc(string $value): string
{
    return function_exists('e')
        ? e($value)
        : htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function mockup_url(?string $imagePath): string
{
    $clean = ltrim(str_replace('\\', '/', (string) $imagePath), '/');
    if ($clean === '') {
        return 'assets/mockups/t-shirt.png';
    }
    if (str_starts_with($clean, 'public/')) {
        $clean = substr($clean, strlen('public/'));
    }
    return $clean;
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
  <title>Catalog - CustomMerch</title>
  <?php render_theme_head(); ?>
</head>
<body class="bg-cream text-espresso min-h-screen flex flex-col">
  <header class="bg-espresso text-cream border-b-2 border-gold sticky top-0 z-20 shadow-sm">
    <div class="max-w-7xl mx-auto px-6 py-4 flex flex-wrap items-center justify-between gap-4">
      <a href="index.php" class="text-2xl font-bold tracking-tight text-cream hover:text-gold transition">CustomMerch</a>
      <nav class="flex flex-wrap items-center gap-5 text-base font-medium">
        <a href="index.php" class="text-cream underline decoration-gold decoration-2 underline-offset-4">Catalog</a>
        <a href="cart.php" class="text-cream/90 hover:text-gold transition">Cart</a>
        <?php if (is_array($user)): ?>
          <a href="orders.php" class="text-cream/90 hover:text-gold transition">My Orders</a>
          <?php if (($user['role'] ?? '') === 'admin'): ?>
            <a href="admin/coupons.php" class="text-cream/90 hover:text-gold transition">Coupons</a>
          <?php endif; ?>
          <form method="POST" action="api/auth.php" class="inline">
            <input type="hidden" name="action" value="logout" />
            <input type="hidden" name="csrf_token" value="<?= esc((string) $csrfToken) ?>" />
            <button type="submit" class="px-4 py-2 rounded-lg bg-copper hover:bg-burgundy text-cream transition">Logout</button>
          </form>
        <?php else: ?>
          <a href="login.php" class="px-4 py-2 rounded-lg bg-burgundy hover:bg-copper text-cream transition">Login</a>
          <a href="register.php" class="text-cream/90 hover:text-gold transition">Register</a>
        <?php endif; ?>
      </nav>
    </div>
  </header>

  <main class="flex-1 max-w-7xl w-full mx-auto px-6 py-10">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-5 mb-8">
      <div>
        <h1 class="text-3xl sm:text-4xl font-bold text-espresso">Custom Merchandise Catalog</h1>
        <p class="text-base text-copper mt-1.5">Choose an item to customize text, preview artwork, and select a variant.</p>
      </div>

      <form method="GET" action="index.php" class="flex items-center gap-2.5">
        <input
          type="search"
          name="q"
          value="<?= esc($search) ?>"
          placeholder="Search merch..."
          class="rounded-lg border border-gold bg-[#fffdf5] px-4 py-2 text-base text-espresso w-64"
        />
        <button type="submit" class="px-4 py-2 rounded-lg bg-espresso text-cream text-base font-medium hover:bg-copper transition">
          Search
        </button>
        <?php if ($search !== ''): ?>
          <a href="index.php" class="text-sm text-burgundy hover:underline">Reset</a>
        <?php endif; ?>
      </form>
    </div>

    <?php if (empty($products)): ?>
      <div class="bg-parchment border border-gold rounded-2xl p-10 text-center text-espresso/80 text-lg">
        No merchandise items found.
      </div>
    <?php else: ?>
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-7">
        <?php foreach ($products as $product): ?>
          <?php
            $pid = (int) $product['id'];
            $imgSrc = mockup_url((string) ($product['image'] ?? ''));
            $startingPrice = (int) ($product['starting_price'] ?? 0);
            $variantCount = (int) ($product['variant_count'] ?? 0);
          ?>
          <article class="bg-parchment border-2 border-gold rounded-2xl overflow-hidden shadow-md flex flex-col">
            <a href="product.php?id=<?= $pid ?>" class="aspect-square bg-[#fdf0cc] flex items-center justify-center p-5 border-b border-gold/50">
              <img
                src="<?= esc($imgSrc) ?>"
                alt="<?= esc((string) $product['name']) ?>"
                class="max-h-full max-w-full object-contain"
              />
            </a>
            <div class="p-5 flex-1 flex flex-col justify-between gap-4">
              <div>
                <h2 class="text-lg font-semibold text-espresso">
                  <a href="product.php?id=<?= $pid ?>" class="hover:text-burgundy transition">
                    <?= esc((string) $product['name']) ?>
                  </a>
                </h2>
                <p class="text-sm text-espresso/80 mt-1.5 line-clamp-2">
                  <?= esc((string) $product['description']) ?>
                </p>
                <p class="text-xs text-copper mt-2.5">
                  <?= $variantCount ?> variant<?= $variantCount === 1 ? '' : 's' ?>
                </p>
              </div>
              <div class="flex items-center justify-between pt-3.5 border-t border-gold/40 gap-2">
                <span class="font-bold text-espresso text-base">
                  <?= esc(format_idr($startingPrice)) ?>
                </span>
                <a
                  href="product.php?id=<?= $pid ?>"
                  class="px-4 py-2.5 rounded-lg bg-burgundy hover:bg-copper text-cream text-sm font-semibold shrink-0 transition"
                >
                  Customize
                </a>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>
</body>
</html>