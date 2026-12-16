<?php
// Admin products page: add, edit, and delete products and their variants
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/db.php';
require_once __DIR__ . '/../../src/ui.php';

send_security_headers();
$admin = require_admin(false, '../login.php');
$csrfToken = csrf_token();
$db = db();

$products = $db->query('SELECT id, name, description, image FROM products ORDER BY id ASC')->fetchAll();
$variantRows = $db->query('SELECT id, product_id, name, price, image FROM product_variants ORDER BY product_id ASC, id ASC')->fetchAll();

$variantsByProduct = [];
foreach ($variantRows as $variant) {
    $variantsByProduct[(int) $variant['product_id']][] = $variant;
}

$mockupFiles = [];
$mockupDir = __DIR__ . '/../assets/mockups';
if (is_dir($mockupDir)) {
    foreach (scandir($mockupDir) ?: [] as $file) {
        if (preg_match('/\A[\w-]+\.(png|jpg|webp)\z/i', $file) === 1) {
            $mockupFiles[] = 'assets/mockups/' . $file;
        }
    }
    sort($mockupFiles);
}

$esc = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$mockupSrc = static function (?string $path): string {
    $clean = ltrim(str_replace('\\', '/', (string) $path), '/');
    if ($clean === '') {
        return '../assets/mockups/t-shirt.png';
    }
    if (str_starts_with($clean, 'public/')) {
        $clean = substr($clean, strlen('public/'));
    }
    return '../' . $clean;
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin: Products</title>
    <?php render_theme_head('../'); ?>
</head>
<body class="bg-cream text-espresso min-h-screen">
<main class="max-w-7xl mx-auto px-6 py-10">
    <div class="flex flex-wrap items-center justify-between gap-4 mb-7 bg-espresso text-cream px-6 py-4 rounded-2xl border-2 border-gold shadow-sm">
        <nav class="flex flex-wrap gap-6 text-base font-medium">
            <a href="index.php" class="text-cream/90 hover:text-gold transition">Orders</a>
            <a href="product.php" class="font-bold underline decoration-gold decoration-2 underline-offset-4">Products</a>
            <a href="coupons.php" class="text-cream/90 hover:text-gold transition">Coupons</a>
            <a href="../index.php" class="text-cream/90 hover:text-gold transition">View store</a>
        </nav>
        <p class="text-sm text-cream/80">Signed in as <?= $esc($admin['name'] ?? 'Admin') ?></p>
    </div>

    <h1 class="text-4xl font-bold mb-7 text-espresso">Products (<?= count($products) ?>)</h1>
    <p id="admin-error" class="hidden mb-4 rounded-lg bg-burgundy/10 border border-burgundy/40 text-burgundy px-4 py-3 text-sm" role="alert"></p>

    <datalist id="mockup-options">
        <?php foreach ($mockupFiles as $mockup): ?>
            <option value="<?= $esc($mockup) ?>"></option>
        <?php endforeach; ?>
    </datalist>

    <section class="bg-parchment rounded-2xl border-2 border-gold p-6 mb-8 shadow-md">
        <h2 class="text-xl font-semibold mb-4 text-espresso">Add New Product</h2>
        <form class="admin-form grid grid-cols-1 sm:grid-cols-2 gap-4">
            <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
            <input type="hidden" name="action" value="add_product">

            <label class="block text-sm font-medium">
                Product Name
                <input type="text" name="name" required minlength="2" maxlength="100" placeholder="Custom Mug"
                       class="mt-1 w-full border border-gold rounded-lg px-3.5 py-2 font-normal">
            </label>

            <label class="block text-sm font-medium">
                Default Mockup Path
                <input type="text" name="image" list="mockup-options" placeholder="assets/mockups/t-shirt.png"
                       class="mt-1 w-full border border-gold rounded-lg px-3.5 py-2 font-normal">
            </label>

            <label class="block text-sm font-medium sm:col-span-2">
                Description
                <textarea name="description" rows="2" maxlength="1000" placeholder="Describe the merchandise item..."
                          class="mt-1 w-full border border-gold rounded-lg px-3.5 py-2 font-normal"></textarea>
            </label>

            <label class="block text-sm font-medium">
                Initial Variant Name
                <input type="text" name="variant_name" required maxlength="100" placeholder="White / M"
                       class="mt-1 w-full border border-gold rounded-lg px-3.5 py-2 font-normal">
            </label>

            <div class="grid grid-cols-2 gap-3">
                <label class="block text-sm font-medium">
                    Price (IDR)
                    <input type="number" name="price" required min="1" placeholder="95000"
                           class="mt-1 w-full border border-gold rounded-lg px-3.5 py-2 font-normal">
                </label>

                <label class="block text-sm font-medium">
                    Variant Mockup (optional)
                    <input type="text" name="variant_image" list="mockup-options" placeholder="assets/mockups/..."
                           class="mt-1 w-full border border-gold rounded-lg px-3.5 py-2 font-normal">
                </label>
            </div>

            <div class="sm:col-span-2">
                <button type="submit" class="bg-burgundy hover:bg-copper text-cream rounded-xl px-5 py-2.5 text-base font-medium transition">
                    Add Product
                </button>
            </div>
        </form>
    </section>

    <div class="space-y-6">
        <?php if (empty($products)): ?>
            <p class="bg-parchment rounded-2xl border-2 border-gold p-10 text-center text-espresso/80 text-lg">No products yet.</p>
        <?php endif; ?>

        <?php foreach ($products as $product): ?>
            <?php
            $pid = (int) $product['id'];
            $productVariants = $variantsByProduct[$pid] ?? [];
            ?>
            <article class="bg-parchment rounded-2xl border-2 border-gold p-6 space-y-5 shadow-md">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div class="flex items-center gap-4">
                        <img src="<?= $esc($mockupSrc($product['image'] ?? '')) ?>"
                             alt="<?= $esc($product['name']) ?>"
                             class="w-20 h-20 rounded-xl border border-gold bg-[#fdf0cc] object-contain shrink-0">
                        <div>
                            <h2 class="text-xl font-semibold text-espresso">
                                #<?= $pid ?> &middot; <?= $esc($product['name']) ?>
                            </h2>
                            <a href="../product.php?id=<?= $pid ?>" target="_blank" class="text-sm text-burgundy hover:text-copper hover:underline">
                                Preview in customizer &rarr;
                            </a>
                        </div>
                    </div>

                    <form class="admin-form" data-confirm="Delete this product and its variants?">
                        <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
                        <input type="hidden" name="action" value="delete_product">
                        <input type="hidden" name="id" value="<?= $pid ?>">
                        <button type="submit" class="border border-burgundy/40 text-burgundy hover:bg-burgundy/10 rounded-lg px-3.5 py-2 text-xs font-medium transition">
                            Delete Product
                        </button>
                    </form>
                </div>

                <form class="admin-form grid grid-cols-1 sm:grid-cols-3 gap-3 border-t border-gold/40 pt-4">
                    <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
                    <input type="hidden" name="action" value="update_product">
                    <input type="hidden" name="id" value="<?= $pid ?>">

                    <label class="block text-xs font-medium text-espresso">
                        Name
                        <input type="text" name="name" required minlength="2" maxlength="100"
                               value="<?= $esc($product['name']) ?>"
                               class="mt-1 w-full border border-gold rounded-lg px-3 py-2 text-sm font-normal">
                    </label>

                    <label class="block text-xs font-medium text-espresso">
                        Default Mockup Path
                        <input type="text" name="image" list="mockup-options"
                               value="<?= $esc($product['image']) ?>"
                               class="mt-1 w-full border border-gold rounded-lg px-3 py-2 text-sm font-normal">
                    </label>

                    <label class="block text-xs font-medium text-espresso sm:col-span-3">
                        Description
                        <textarea name="description" rows="2" maxlength="1000"
                                  class="mt-1 w-full border border-gold rounded-lg px-3 py-2 text-sm font-normal"><?= $esc($product['description']) ?></textarea>
                    </label>

                    <div class="sm:col-span-3">
                        <button type="submit" class="bg-espresso hover:bg-copper text-cream rounded-lg px-4 py-2 text-sm font-medium transition">
                            Save Product
                        </button>
                    </div>
                </form>

                <div class="border-t border-gold/40 pt-4 space-y-3">
                    <h3 class="text-base font-semibold text-espresso">Variants (<?= count($productVariants) ?>)</h3>

                    <?php foreach ($productVariants as $variant): ?>
                        <?php $vid = (int) $variant['id']; ?>
                        <div class="flex flex-wrap items-end gap-2 bg-[#fdf0cc] rounded-xl border border-gold/60 p-3.5">
                            <form class="admin-form flex-1 flex flex-wrap items-end gap-2.5">
                                <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
                                <input type="hidden" name="action" value="update_variant">
                                <input type="hidden" name="id" value="<?= $vid ?>">

                                <label class="block text-xs font-medium text-espresso flex-1 min-w-[140px]">
                                    Variant Name
                                    <input type="text" name="variant_name" required maxlength="100"
                                           value="<?= $esc($variant['name']) ?>"
                                           class="mt-1 w-full border border-gold rounded-lg px-3 py-2 text-sm font-normal">
                                </label>

                                <label class="block text-xs font-medium text-espresso w-32">
                                    Price (IDR)
                                    <input type="number" name="price" required min="1"
                                           value="<?= (int) $variant['price'] ?>"
                                           class="mt-1 w-full border border-gold rounded-lg px-3 py-2 text-sm font-normal">
                                </label>

                                <label class="block text-xs font-medium text-espresso flex-1 min-w-[180px]">
                                    Variant Mockup (optional)
                                    <input type="text" name="variant_image" list="mockup-options"
                                           value="<?= $esc($variant['image']) ?>"
                                           placeholder="Uses default if empty"
                                           class="mt-1 w-full border border-gold rounded-lg px-3 py-2 text-sm font-normal">
                                </label>

                                <button type="submit" class="bg-espresso hover:bg-copper text-cream rounded-lg px-3.5 py-2 text-xs font-medium transition">
                                    Save
                                </button>
                            </form>

                            <form class="admin-form" data-confirm="Delete this variant?">
                                <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
                                <input type="hidden" name="action" value="delete_variant">
                                <input type="hidden" name="id" value="<?= $vid ?>">
                                <button type="submit" class="border border-burgundy/40 text-burgundy hover:bg-burgundy/10 rounded-lg px-3.5 py-2 text-xs font-medium bg-parchment transition">
                                    Delete
                                </button>
                            </form>
                        </div>
                    <?php endforeach; ?>

                    <form class="admin-form flex flex-wrap items-end gap-2.5 pt-2">
                        <input type="hidden" name="csrf_token" value="<?= $esc($csrfToken) ?>">
                        <input type="hidden" name="action" value="add_variant">
                        <input type="hidden" name="id" value="<?= $pid ?>">

                        <label class="block text-xs font-medium text-espresso flex-1 min-w-[140px]">
                            New Variant Name
                            <input type="text" name="variant_name" required maxlength="100" placeholder="Navy / L"
                                   class="mt-1 w-full border border-gold rounded-lg px-3 py-2 text-sm font-normal">
                        </label>

                        <label class="block text-xs font-medium text-espresso w-32">
                            Price (IDR)
                            <input type="number" name="price" required min="1" placeholder="105000"
                                   class="mt-1 w-full border border-gold rounded-lg px-3 py-2 text-sm font-normal">
                        </label>

                        <label class="block text-xs font-medium text-espresso flex-1 min-w-[180px]">
                            Variant Mockup (optional)
                            <input type="text" name="variant_image" list="mockup-options" placeholder="assets/mockups/..."
                                   class="mt-1 w-full border border-gold rounded-lg px-3 py-2 text-sm font-normal">
                        </label>

                        <button type="submit" class="bg-burgundy hover:bg-copper text-cream rounded-lg px-4 py-2 text-xs font-medium transition">
                            + Add Variant
                        </button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
</main>
<script>
    const errorBox = document.getElementById('admin-error');
    document.querySelectorAll('.admin-form').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const confirmMsg = form.dataset.confirm;
            if (confirmMsg && !window.confirm(confirmMsg)) {
                return;
            }
            errorBox.classList.add('hidden');
            try {
                const response = await fetch('../api/admin_action.php', { method: 'POST', body: new FormData(form) });
                const result = await response.json();
                if (!response.ok || !result.ok) {
                    throw new Error(result.error || 'Request failed.');
                }
                location.reload();
            } catch (error) {
                errorBox.textContent = error.message || 'Something went wrong. Please try again.';
                errorBox.classList.remove('hidden');
                errorBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
    });
</script>
</body>
</html>
