<?php
// Cart API: add, update, remove, clear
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

// Accept JSON (from JavaScript) or normal form data
$input = $_POST;
if (str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        fail('Invalid JSON.');
    }
}

// Read a value safely as text
$text = fn(string $name): string => is_scalar($input[$name] ?? null) ? trim((string) $input[$name]) : '';

// CSRF check: the request must come from our own website
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $text('csrf_token');
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    fail('Security check failed. Please refresh the page.', 403);
}

$_SESSION['cart'] ??= [];
$key = $text('key');
$qty = filter_var($text('qty'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99]]);

switch ($text('action')) {
    case 'add':
        $idRule = ['options' => ['min_range' => 1]];
        $productId = filter_var($text('product_id'), FILTER_VALIDATE_INT, $idRule);
        $variantId = filter_var($text('variant_id'), FILTER_VALIDATE_INT, $idRule);
        $customText = $text('custom_text');
        $designPath = $text('design_path');

        if (!$productId || !$variantId) {
            fail('Please choose a product and a variant.');
        }
        if (!$qty) {
            fail('Quantity must be between 1 and 99.');
        }
        if (preg_match('/^.{0,100}$/us', $customText) !== 1) {
            fail('Custom text can have at most 100 characters.');
        }
        // Only accept file names created by upload_design.php
        if ($designPath !== '' && !preg_match('#\Auploads/[a-f0-9]{32}\.(png|jpg|webp)\z#', $designPath)) {
            fail('Invalid design file.');
        }

        // Same product + same design = same cart row
        $key = md5(json_encode([$productId, $variantId, $customText, $designPath]));
        $newQty = ($_SESSION['cart'][$key]['qty'] ?? 0) + $qty;
        if ($newQty > 99) {
            fail('You can order at most 99 of the same item.');
        }

        $_SESSION['cart'][$key] = [
            'product_id'  => $productId,
            'variant_id'  => $variantId,
            'qty'         => $newQty,
            'custom_text' => $customText,
            'design_path' => $designPath,
        ];
        break;

    case 'update':
        if (!isset($_SESSION['cart'][$key])) {
            fail('Item not found in cart.', 404);
        }
        if (!$qty) {
            fail('Quantity must be between 1 and 99.');
        }
        $_SESSION['cart'][$key]['qty'] = $qty;
        break;

    case 'remove':
        unset($_SESSION['cart'][$key]);
        break;

    case 'clear':
        $_SESSION['cart'] = [];
                break;

    default:
        fail('Unknown action.');
}

reply([
    'ok' => true,
    'cart_count' => array_sum(array_column($_SESSION['cart'], 'qty')),
]);