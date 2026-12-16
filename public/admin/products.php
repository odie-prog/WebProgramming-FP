<?php
// Admin products: add, edit and delete products and variants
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

$products = db()->query('SELECT id, name, description, image FROM products ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);

// Group the variants by product
$variants = [];
foreach (db()->query('SELECT id, product_id, name, price FROM product_variants ORDER BY id')->fetchAll(PDO::FETCH_ASSOC) as $variant) {
    $variants[$variant['product_id']][] = $variant;
}

$token = '<input type="hidden" name="csrf_token" value="' . $e($_SESSION['csrf_token']) . '">';
$field = 'border rounded px-3 py-2';
$save = 'bg-gray-900 text-white rounded px-4 py-2';
$delete = 'text-red-700 hover:underline px-2 py-2';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin: Products</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 text-gray-900">
<main class="max-w-5xl mx-auto px-4 py-10">
    <nav class="flex gap-6 mb-6">
        <a href="index.php" class="hover:underline">Orders</a>
        <a href="products.php" class="font-bold underline">Products</a>
        <a href="../index.php" class="hover:underline">View store</a>
    </nav>
    <h1 class="text-3xl font-bold mb-6">Products (<?= count($products) ?>)</h1>
    <p id="admin-error" class="hidden mb-4 rounded bg-red-100 text-red-800 px-4 py-3" role="alert"></p>

    <form id="add-product" class="admin-form bg-white rounded-lg border p-5 mb-8 grid md:grid-cols-2 gap-3">
        <h2 class="font-semibold md:col-span-2">Add a product</h2>
        <?= $token ?>
        <input name="name" required maxlength="100" placeholder="Product name" aria-label="Product name" class="<?= $field ?>">
        <input name="image" placeholder="assets/mockups/tshirt.png" aria-label="Image path" class="<?= $field ?>">
        <textarea name="description" maxlength="1000" placeholder="Description" aria-label="Description" class="<?= $field ?> md:col-span-2"></textarea>
        <input name="variant_name" required maxlength="100" placeholder="First variant, e.g. Black / M" aria-label="Variant name" class="<?= $field ?>">
        <input name="price" type="number" min="1" required placeholder="Price in Rupiah" aria-label="Price in Rupiah" class="<?= $field ?>">
        <button name="action" value="add_product" class="<?= $save ?> md:col-span-2">Add product</button>
    </form>

    <div class="space-y-6">
    <?php foreach ($products as $product): ?>
        <article class="bg-white rounded-lg border p-5">
            <form class="admin-form grid md:grid-cols-2 gap-3">
                <?= $token ?>
                <input type="hidden" name="id" value="<?= $e($product['id']) ?>">
                <input name="name" required maxlength="100" value="<?= $e($product['name']) ?>" aria-label="Product name" class="<?= $field ?>">
                <input name="image" value="<?= $e($product['image']) ?>" aria-label="Image path" class="<?= $field ?>">
                <textarea name="description" maxlength="1000" aria-label="Description" class="<?= $field ?> md:col-span-2"><?= $e($product['description']) ?></textarea>
                <div class="md:col-span-2">
                    <button name="action" value="update_product" class="<?= $save ?>">Save product</button>
                    <button name="action" value="delete_product" class="<?= $delete ?>">Delete product</button>
                </div>
            </form>

            <h3 class="font-semibold mt-5 mb-2">Variants</h3>
            <?php foreach ($variants[$product['id']] ?? [] as $variant): ?>
                <form class="admin-form flex flex-wrap gap-2 mb-2">
                    <?= $token ?>
                    <input type="hidden" name="id" value="<?= $e($variant['id']) ?>">
                    <input name="variant_name" required maxlength="100" value="<?= $e($variant['name']) ?>" aria-label="Variant name" class="<?= $field ?>">
                    <input name="price" type="number" min="1" required value="<?= $e($variant['price']) ?>" aria-label="Price in Rupiah" class="<?= $field ?>">
                    <button name="action" value="update_variant" class="<?= $save ?>">Save</button>
                    <button name="action" value="delete_variant" class="<?= $delete ?>">Delete</button>
                </form>
            <?php endforeach; ?>
            <form class="admin-form flex flex-wrap gap-2">
                <?= $token ?>
                <input type="hidden" name="id" value="<?= $e($product['id']) ?>">
                <input name="variant_name" required maxlength="100" placeholder="New variant" aria-label="New variant name" class="<?= $field ?>">
                <input name="price" type="number" min="1" required placeholder="Price in Rupiah" aria-label="Price in Rupiah" class="<?= $field ?>">
                <button name="action" value="add_variant" class="<?= $save ?>">Add</button>
            </form>
        </article>
    <?php endforeach; ?>
    </div>
</main>
<script>
    const errorBox = document.getElementById('admin-error');
    document.querySelectorAll('.admin-form').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const action = event.submitter.value; // which button was clicked
            if (action.startsWith('delete') && !confirm('Delete this? This cannot be undone.')) {
                return;
            }
            const data = new FormData(form);
            data.set('action', action);
            errorBox.classList.add('hidden');
            try {
                const response = await fetch('../api/admin_action.php', { method: 'POST', body: data });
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