<?php
// Admin API: change order status, and add / edit / delete products and variants
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
header('Content-Type: application/json; charset=utf-8');

function reply(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

function fail(string $message, int $status = 400): void
{
    reply(['ok' => false, 'error' => $message], $status);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail('Only POST is allowed.', 405);
}
// Only admins can use this file
if (($_SESSION['user']['role'] ?? '') !== 'admin') {
    fail('Admins only.', 403);
}

// Read a form value safely as text
$text = fn(string $name): string => is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';

// CSRF check: the request must come from our own website
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $text('csrf_token'))) {
    fail('Security check failed. Please refresh the page.', 403);
}

require_once __DIR__ . '/../../src/db.php';
$db = db();
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Run one SQL command safely (prepared statement)
$run = function (string $sql, array $values) use ($db): PDOStatement {
    $statement = $db->prepare($sql);
    $statement->execute($values);
    return $statement;
};

$checkMockupImage = function (string $fieldName) use ($text): string {
    $image = $text($fieldName);
    if ($image !== '' && !preg_match('#\Aassets/mockups/[\w-]+\.(png|jpg|webp)\z#', $image)) {
        fail('Image must look like assets/mockups/t-shirt.png');
    }
    return $image;
};

$checkProduct = function () use ($text, $checkMockupImage): array {
    if (preg_match('/^.{2,100}$/u', $text('name')) !== 1) {
        fail('Product name must be 2 to 100 characters.');
    }
    if (preg_match('/^.{0,1000}$/us', $text('description')) !== 1) {
        fail('Description can have at most 1000 characters.');
    }
    return [$text('name'), $text('description'), $checkMockupImage('image')];
};

$checkVariant = function () use ($text, $checkMockupImage): array {
    if (preg_match('/^.{1,100}$/u', $text('variant_name')) !== 1) {
        fail('Please enter a variant name.');
    }
    $price = filter_var($text('price'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000000]]);
    if (!$price) {
        fail('Price must be a whole number above 0.');
    }
    return [$text('variant_name'), $price, $checkMockupImage('variant_image')];
};

$id = (int) $text('id');

try {
    switch ($text('action')) {
        case 'order_status':
            $status = $text('status');
            if (!in_array($status, ['pending', 'processing', 'shipped', 'completed', 'cancelled'], true)) {
                fail('Unknown status.');
            }
            $run('UPDATE orders SET status = ? WHERE id = ?', [$status, $id]);
            break;

        case 'add_product':
            $product = $checkProduct();
            $variant = $checkVariant();
            $db->beginTransaction();
            $run('INSERT INTO products (name, description, image) VALUES (?, ?, ?)', $product);
            $run('INSERT INTO product_variants (product_id, name, price, image) VALUES (?, ?, ?, ?)',
                [(int) $db->lastInsertId(), ...$variant]);
            $db->commit();
            break;

        case 'update_product':
            $run('UPDATE products SET name = ?, description = ?, image = ? WHERE id = ?', [...$checkProduct(), $id]);
            break;

        case 'delete_product':
            // Keep products that customers already ordered, so old orders stay correct
            if ($run('SELECT COUNT(*) FROM order_items WHERE product_id = ?', [$id])->fetchColumn() > 0) {
                fail('This product has orders, so it cannot be deleted.', 409);
            }
            $db->beginTransaction();
            $run('DELETE FROM product_variants WHERE product_id = ?', [$id]);
            $run('DELETE FROM products WHERE id = ?', [$id]);
            $db->commit();
            break;

        case 'add_variant':
            $run('INSERT INTO product_variants (product_id, name, price, image) VALUES (?, ?, ?, ?)', [$id, ...$checkVariant()]);
            break;

        case 'update_variant':
            $run('UPDATE product_variants SET name = ?, price = ?, image = ? WHERE id = ?', [...$checkVariant(), $id]);
            break;

        case 'delete_variant':
            if ($run('SELECT COUNT(*) FROM order_items WHERE variant_id = ?', [$id])->fetchColumn() > 0) {
                fail('This variant has orders, so it cannot be deleted.', 409);
            }
            $run('DELETE FROM product_variants WHERE id = ?', [$id]);
            break;

        default:
            fail('Unknown action.');
    }
} catch (PDOException $error) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log($error->getMessage()); // details for us, not for the user
    fail('Could not save the change. Please try again.', 500);
}

reply(['ok' => true]);