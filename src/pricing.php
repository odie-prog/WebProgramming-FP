<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';

/**
 * Server-side pricing and location-based currency conversion.
 * Base prices in the database (product_variants.price) are stored as whole numbers in IDR.
 */

const CURRENCY_CONFIG = [
    'IDR' => ['symbol' => 'Rp ', 'rate' => 1.0,       'decimals' => 0, 'dec_sep' => ',', 'thousands_sep' => '.'],
    'USD' => ['symbol' => '$',   'rate' => 0.0000625, 'decimals' => 2, 'dec_sep' => '.', 'thousands_sep' => ','],
    'SGD' => ['symbol' => 'S$',  'rate' => 0.000084,  'decimals' => 2, 'dec_sep' => '.', 'thousands_sep' => ','],
    'MYR' => ['symbol' => 'RM ', 'rate' => 0.00028,   'decimals' => 2, 'dec_sep' => '.', 'thousands_sep' => ','],
    'EUR' => ['symbol' => '€',   'rate' => 0.000058,  'decimals' => 2, 'dec_sep' => '.', 'thousands_sep' => ','],
    'GBP' => ['symbol' => '£',   'rate' => 0.000049,  'decimals' => 2, 'dec_sep' => '.', 'thousands_sep' => ','],
    'AUD' => ['symbol' => 'A$',  'rate' => 0.000096,  'decimals' => 2, 'dec_sep' => '.', 'thousands_sep' => ','],
    'JPY' => ['symbol' => '¥',   'rate' => 0.0096,    'decimals' => 0, 'dec_sep' => '.', 'thousands_sep' => ','],
];

const COUNTRY_TO_CURRENCY = [
    'ID' => 'IDR',
    'US' => 'USD',
    'SG' => 'SGD',
    'MY' => 'MYR',
    'GB' => 'GBP',
    'UK' => 'GBP',
    'AU' => 'AUD',
    'JP' => 'JPY',
    'DE' => 'EUR',
    'FR' => 'EUR',
    'NL' => 'EUR',
    'ES' => 'EUR',
    'IT' => 'EUR',
];

function supported_currencies(): array
{
    return array_keys(CURRENCY_CONFIG);
}

/**
 * Resolves the visitor's currency from:
 * 1. Explicit override (?currency=USD) saved to session
 * 2. Existing session preference ($_SESSION['currency'])
 * 3. Geo-location proxy headers (CF-IPCountry, X-Country-Code, GEOIP_COUNTRY_CODE)
 * 4. Browser Accept-Language region tag (e.g., en-US -> US -> USD, id-ID -> ID -> IDR)
 * Defaults to IDR.
 */
function detect_user_currency(?array $server = null): string
{
    start_secure_session();
    $srv = $server ?? $_SERVER;

    if (isset($_GET['currency']) && is_string($_GET['currency'])) {
        $requested = strtoupper(trim($_GET['currency']));
        if (isset(CURRENCY_CONFIG[$requested])) {
            $_SESSION['currency'] = $requested;
            return $requested;
        }
    }

    if (!empty($_SESSION['currency']) && is_string($_SESSION['currency'])) {
        $saved = strtoupper($_SESSION['currency']);
        if (isset(CURRENCY_CONFIG[$saved])) {
            return $saved;
        }
    }

    $country = detect_country_code($srv);
    $currency = COUNTRY_TO_CURRENCY[$country] ?? 'IDR';
    $_SESSION['currency'] = $currency;
    return $currency;
}

function set_user_currency(string $currency): string
{
    start_secure_session();
    $code = strtoupper(trim($currency));
    if (!isset(CURRENCY_CONFIG[$code])) {
        $code = 'IDR';
    }
    $_SESSION['currency'] = $code;
    return $code;
}

function detect_country_code(?array $server = null): string
{
    $srv = $server ?? $_SERVER;

    foreach (['HTTP_CF_IPCOUNTRY', 'HTTP_X_COUNTRY_CODE', 'HTTP_X_VERCEL_IP_COUNTRY', 'GEOIP_COUNTRY_CODE'] as $header) {
        if (!empty($srv[$header]) && is_string($srv[$header])) {
            $code = strtoupper(trim($srv[$header]));
            if (preg_match('/^[A-Z]{2}$/', $code) === 1) {
                return $code;
            }
        }
    }

    $acceptLang = (string) ($srv['HTTP_ACCEPT_LANGUAGE'] ?? '');
    if (preg_match('/^[a-z]{2,3}[-_]([A-Za-z]{2})\b/', $acceptLang, $matches) === 1) {
        return strtoupper($matches[1]);
    }

    return 'ID';
}

function convert_price(int $idrAmount, ?string $currency = null): float
{
    $code = strtoupper($currency ?? detect_user_currency());
    if (!isset(CURRENCY_CONFIG[$code])) {
        $code = 'IDR';
    }

    $cfg = CURRENCY_CONFIG[$code];
    return round($idrAmount * $cfg['rate'], $cfg['decimals']);
}

function format_price(int $idrAmount, ?string $currency = null): string
{
    $code = strtoupper($currency ?? detect_user_currency());
    if (!isset(CURRENCY_CONFIG[$code])) {
        $code = 'IDR';
    }

    $cfg = CURRENCY_CONFIG[$code];
    $converted = convert_price($idrAmount, $code);
    return $cfg['symbol'] . number_format($converted, $cfg['decimals'], $cfg['dec_sep'], $cfg['thousands_sep']);
}

/**
 * Fetches authoritative unit price (in whole IDR) for a product variant from the database.
 */
function get_variant_price(int $productId, int $variantId, ?PDO $pdo = null): ?int
{
    $db = $pdo ?? db();
    $stmt = $db->prepare('SELECT price FROM product_variants WHERE id = ? AND product_id = ? LIMIT 1');
    $stmt->execute([$variantId, $productId]);
    $price = $stmt->fetchColumn();
    return $price === false ? null : (int) $price;
}

/**
 * Recalculates cart items and grand total strictly from database prices (never trusting client input).
 *
 * @param array<string|int, array<string, mixed>> $cart
 * @return array{ok: bool, items: array<int, array<string, mixed>>, total_idr: int, currency: string, total_formatted: string, missing_keys: array<int, string|int>}
 */
function calculate_cart_totals(array $cart, ?PDO $pdo = null, ?string $currency = null): array
{
    $db = $pdo ?? db();
    $code = strtoupper($currency ?? detect_user_currency());
    if (!isset(CURRENCY_CONFIG[$code])) {
        $code = 'IDR';
    }

    $stmt = $db->prepare(
        'SELECT p.name AS product, v.name AS variant, v.price
         FROM product_variants v
         JOIN products p ON p.id = v.product_id
         WHERE v.id = ? AND p.id = ?
         LIMIT 1'
    );

    $items = [];
    $missing = [];
    $totalIdr = 0;

    foreach ($cart as $key => $item) {
        $productId = (int) ($item['product_id'] ?? 0);
        $variantId = (int) ($item['variant_id'] ?? 0);
        $qty = max(1, (int) ($item['qty'] ?? 1));

        $stmt->execute([$variantId, $productId]);
        $info = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$info) {
            $missing[] = $key;
            continue;
        }

        $unitPrice = (int) $info['price'];
        $subtotal = $unitPrice * $qty;
        $totalIdr += $subtotal;

        $items[] = [
            'key'                => $key,
            'product_id'         => $productId,
            'variant_id'         => $variantId,
            'product'            => (string) $info['product'],
            'variant'            => (string) $info['variant'],
            'qty'                => $qty,
            'unit_price'         => $unitPrice,
            'subtotal'           => $subtotal,
            'unit_price_display' => format_price($unitPrice, $code),
            'subtotal_display'   => format_price($subtotal, $code),
            'custom_text'        => (string) ($item['custom_text'] ?? ''),
            'design_path'        => (string) ($item['design_path'] ?? ''),
        ];
    }

    return [
        'ok'              => empty($missing),
        'items'           => $items,
        'total_idr'       => $totalIdr,
        'currency'        => $code,
        'total_formatted' => format_price($totalIdr, $code),
        'missing_keys'    => $missing,
    ];
}
