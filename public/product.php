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

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id <= 0) {
    http_response_code(400);
    exit('Invalid product ID.');
}

$prodStmt = $pdo->prepare('SELECT id, name, description, image FROM products WHERE id = :id LIMIT 1');
$prodStmt->execute([':id' => $id]);
$product = $prodStmt->fetch();

if (!$product) {
    http_response_code(404);
    exit('Product not found.');
}

$varStmt = $pdo->prepare('SELECT id, name, price, image FROM product_variants WHERE product_id = :pid ORDER BY id ASC');
$varStmt->execute([':pid' => $id]);
$variants = $varStmt->fetchAll();

$firstPrice = !empty($variants) ? (int) $variants[0]['price'] : 0;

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

$defaultImgSrc = mockup_url((string) ($product['image'] ?? ''));
$firstVariantImg = !empty($variants) && trim((string) ($variants[0]['image'] ?? '')) !== ''
    ? mockup_url((string) $variants[0]['image'])
    : $defaultImgSrc;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= esc((string) $product['name']) ?> - Customizer</title>
  <?php render_theme_head(); ?>
</head>
<body class="bg-cream text-espresso min-h-screen flex flex-col">
  <header class="bg-espresso text-cream border-b-2 border-gold shadow-sm">
    <div class="max-w-7xl mx-auto px-6 py-4 flex items-center justify-between">
      <a href="index.php" class="text-base font-medium text-cream hover:text-gold transition">&larr; Back to Catalog</a>
      <div class="flex items-center gap-5 text-base font-medium">
        <a href="cart.php" class="text-cream/90 hover:text-gold transition">Cart</a>
        <?php if (is_array($user)): ?>
          <a href="orders.php" class="text-cream/90 hover:text-gold transition">My Orders</a>
        <?php else: ?>
          <a href="login.php" class="text-cream/90 hover:text-gold transition">Login</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <main class="flex-1 max-w-7xl w-full mx-auto px-6 py-10 grid grid-cols-1 lg:grid-cols-2 gap-10 items-start">
    <div class="bg-parchment border-2 border-gold rounded-2xl p-6 shadow-md">
      <div id="mockup-stage" class="relative aspect-square bg-[#fdf0cc] rounded-xl overflow-hidden flex items-center justify-center">
        <img
          id="base-mockup-img"
          src="<?= esc($firstVariantImg) ?>"
          data-default-image="<?= esc($defaultImgSrc) ?>"
          alt="<?= esc((string) $product['name']) ?>"
          class="w-full h-full object-contain select-none"
        />
        <div
          id="print-area"
          style="top: 25%; left: 30%; width: 40%; height: 40%;"
          class="absolute border-2 border-dashed border-burgundy/70 flex flex-col items-center justify-center p-2 pointer-events-none overflow-hidden text-center"
        >
          <img id="preview-artwork" src="" alt="Artwork preview" class="hidden min-h-0 max-h-full max-w-full object-contain mb-1" />
          <span id="preview-text" class="shrink-0 font-bold text-espresso break-words leading-snug" style="font-size: 18px;"></span>
        </div>
      </div>
    </div>

    <div class="bg-parchment border-2 border-gold rounded-2xl p-7 shadow-md space-y-6">
      <div>
        <h1 class="text-3xl font-bold text-espresso"><?= esc((string) $product['name']) ?></h1>
        <p class="text-base text-espresso/80 mt-2"><?= esc((string) $product['description']) ?></p>
        <p class="text-2xl font-bold text-burgundy mt-4">
          Price: <span id="display-price" data-unit-price="<?= $firstPrice ?>"><?= esc(format_idr($firstPrice)) ?></span>
        </p>
      </div>

      <form id="customizer-form" method="POST" action="api/cart_action.php" class="space-y-5">
        <input type="hidden" name="csrf_token" value="<?= esc((string) $csrfToken) ?>" />
        <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>" />
        <input type="hidden" id="uploaded-design-path" name="design_path" value="" />

        <div>
          <label for="variant-select" class="block text-sm font-medium text-espresso mb-1.5">Variant</label>
          <select id="variant-select" name="variant_id" class="w-full rounded-lg border border-gold bg-[#fffdf5] px-4 py-2.5 text-base" required>
            <?php foreach ($variants as $v): ?>
              <?php
                $vPrice = (int) $v['price'];
                $vImg = trim((string) ($v['image'] ?? '')) !== ''
                    ? mockup_url((string) $v['image'])
                    : $defaultImgSrc;
              ?>
              <option value="<?= (int) $v['id'] ?>" data-price="<?= $vPrice ?>" data-image="<?= esc($vImg) ?>">
                <?= esc((string) $v['name']) ?> — <?= esc(format_idr($vPrice)) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label for="custom-text-input" class="block text-sm font-medium text-espresso mb-1.5">Custom Text (Max 60 chars)</label>
          <input type="text" id="custom-text-input" name="custom_text" maxlength="60" class="w-full rounded-lg border border-gold bg-[#fffdf5] px-4 py-2.5 text-base" />
        </div>

        <div class="grid grid-cols-2 gap-4">
          <div>
            <label for="text-color-input" class="block text-sm font-medium text-espresso mb-1.5">Text Color</label>
            <input type="color" id="text-color-input" value="#432818" class="h-11 w-full rounded-lg border border-gold bg-[#fffdf5] p-1" />
          </div>
          <div>
            <label for="font-size-range" class="block text-sm font-medium text-espresso mb-1.5">
              Text Size (<span id="font-size-label">18px</span>)
            </label>
            <input type="range" id="font-size-range" min="12" max="36" value="18" class="w-full mt-2.5" />
          </div>
        </div>

        <div>
          <label for="artwork-file-input" class="block text-sm font-medium text-espresso mb-1.5">Upload Artwork</label>
          <input type="file" id="artwork-file-input" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm text-espresso/80" />
          <p id="upload-status" class="text-xs text-copper mt-1.5"></p>
        </div>

        <div>
          <label for="qty-input" class="block text-sm font-medium text-espresso mb-1.5">Quantity</label>
          <input type="number" id="qty-input" name="qty" min="1" max="50" value="1" class="w-32 rounded-lg border border-gold bg-[#fffdf5] px-4 py-2.5 text-base" required />
        </div>

        <div id="form-feedback" class="hidden text-sm rounded-lg p-3.5"></div>

        <button type="submit" class="w-full py-3.5 px-5 rounded-xl bg-burgundy hover:bg-copper text-cream font-semibold text-base transition">
          Add to Cart
        </button>
      </form>
    </div>
  </main>

  <script src="assets/js/customizer.js"></script>
</body>
</html>