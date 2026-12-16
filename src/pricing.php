<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/security.php';

/**
 * Server-side pricing, discount coupon calculation, and location-based currency conversion.
 * Base prices in the database (product_variants.price) are stored as whole numbers in IDR.
 * Location detection reads an external IP geolocation API (ipwho.is) with session caching
 * and graceful fallback to proxy headers, Accept-Language, and IDR.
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

function is_public_ip(string $ip): bool
{
    return filter_var(
        $ip,
        FILTER_VALIDATE_IP,
        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
    ) !== false;
}

/**
 * Calls the external IP geolocation API (https://ipwho.is/) to detect the visitor's country.
 * Accepts an optional HTTP fetcher callable for deterministic unit testing.
 *
 * @param ?callable(string): ?string $fetcher
 * @return ?array{country_code: string, country_name: string}
 */
function fetch_location_from_external_api(?string $ip = null, ?callable $fetcher = null): ?array
{
    $url = 'https://ipwho.is/';
    if ($ip !== null && is_public_ip($ip)) {
        $url .= rawurlencode($ip);
    }

    if ($fetcher !== null) {
        $raw = $fetcher($url);
    } else {
        $context = stream_context_create([
            'http' => [
                'method'        => 'GET',
                'timeout'       => 2.0,
                'ignore_errors' => true,
                'header'        => "Accept: application/json\r\nUser-Agent: CustomMerchStore/1.0\r\n",
            ],
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ]);
        $result = @file_get_contents($url, false, $context);
        $raw = is_string($result) ? $result : null;
    }

    if (!is_string($raw) || $raw === '') {
        return null;
    }

    $data = json_decode($raw, true);
    if (!is_array($data) || empty($data['success'])) {
        return null;
    }

    $code = strtoupper(trim((string) ($data['country_code'] ?? '')));
    if (preg_match('/^[A-Z]{2}$/', $code) !== 1) {
        return null;
    }

    return [
        'country_code' => $code,
        'country_name' => trim((string) ($data['country'] ?? $code)),
    ];
}

/**
 * Detects visitor location & currency with session caching:
 * 1. Explicit override (?currency=USD)
 * 2. Session cache ($_SESSION['currency'])
 * 3. Geo-IP reverse proxy headers (CF-IPCountry, X-Country-Code, etc.)
 * 4. External geolocation API (ipwho.is) when enabled and not on CLI without fetcher
 * 5. Browser Accept-Language region tag -> fallback IDR
 *
 * @param ?callable(string): ?string $apiFetcher
 * @return array{country_code: string, country_name: string, currency: string, source: string}
 */
function detect_user_location(?array $server = null, bool $allowExternalApi = true, ?callable $apiFetcher = null): array
{
    start_secure_session();
    $srv = $server ?? $_SERVER;

    if (isset($_GET['currency']) && is_string($_GET['currency'])) {
        $requested = strtoupper(trim($_GET['currency']));
        if (isset(CURRENCY_CONFIG[$requested])) {
            $_SESSION['currency'] = $requested;
            $_SESSION['location_meta'] = [
                'country_code' => (string) ($_SESSION['location_meta']['country_code'] ?? 'ID'),
                'country_name' => (string) ($_SESSION['location_meta']['country_name'] ?? 'Manual Selection'),
                'currency'     => $requested,
                'source'       => 'query_override',
            ];
            return $_SESSION['location_meta'];
        }
    }

    if (
        !empty($_SESSION['currency'])
        && is_string($_SESSION['currency'])
        && isset(CURRENCY_CONFIG[strtoupper($_SESSION['currency'])])
        && !empty($_SESSION['location_meta'])
        && is_array($_SESSION['location_meta'])
    ) {
        return $_SESSION['location_meta'];
    }

    // 1. Check proxy geo headers
    foreach (['HTTP_CF_IPCOUNTRY', 'HTTP_X_COUNTRY_CODE', 'HTTP_X_VERCEL_IP_COUNTRY', 'GEOIP_COUNTRY_CODE'] as $header) {
        if (!empty($srv[$header]) && is_string($srv[$header])) {
            $code = strtoupper(trim($srv[$header]));
            if (preg_match('/^[A-Z]{2}$/', $code) === 1) {
                $currency = COUNTRY_TO_CURRENCY[$code] ?? 'IDR';
                $meta = ['country_code' => $code, 'country_name' => $code, 'currency' => $currency, 'source' => 'geo_header'];
                $_SESSION['currency'] = $currency;
                $_SESSION['location_meta'] = $meta;
                return $meta;
            }
        }
    }

    // 2. Call external geolocation API (ipwho.is)
    if ($allowExternalApi && ($apiFetcher !== null || PHP_SAPI !== 'cli')) {
        $ip = client_ip($srv);
        $geo = fetch_location_from_external_api(is_public_ip($ip) ? $ip : null, $apiFetcher);
        if ($geo !== null) {
            $code = $geo['country_code'];
            $currency = COUNTRY_TO_CURRENCY[$code] ?? 'IDR';
            $meta = [
                'country_code' => $code,
                'country_name' => $geo['country_name'],
                'currency'     => $currency,
                'source'       => 'external_api',
            ];
            $_SESSION['currency'] = $currency;
            $_SESSION['location_meta'] = $meta;
            return $meta;
        }
    }

    // 3. Fallback to Accept-Language region tag
    $acceptLang = (string) ($srv['HTTP_ACCEPT_LANGUAGE'] ?? '');
    if (preg_match('/^[a-z]{2,3}[-_]([A-Za-z]{2})\b/', $acceptLang, $matches) === 1) {
        $code = strtoupper($matches[1]);
        $currency = COUNTRY_TO_CURRENCY[$code] ?? 'IDR';
        $meta = ['country_code' => $code, 'country_name' => $code, 'currency' => $currency, 'source' => 'accept_language'];
        $_SESSION['currency'] = $currency;
        $_SESSION['location_meta'] = $meta;
        return $meta;
    }

    // 4. Default to Indonesia / IDR
    $meta = ['country_code' => 'ID', 'country_name' => 'Indonesia', 'currency' => 'IDR', 'source' => 'default'];
    $_SESSION['currency'] = 'IDR';
    $_SESSION['location_meta'] = $meta;
    return $meta;
}

function detect_user_currency(?array $server = null, bool $allowExternalApi = true, ?callable $apiFetcher = null): string
{
    $meta = detect_user_location($server, $allowExternalApi, $apiFetcher);
    return $meta['currency'];
}

function set_user_currency(string $currency): string
{
    start_secure_session();
    $code = strtoupper(trim($currency));
    if (!isset(CURRENCY_CONFIG[$code])) {
        $code = 'IDR';
    }
    $_SESSION['currency'] = $code;
    $_SESSION['location_meta'] = [
        'country_code' => (string) ($_SESSION['location_meta']['country_code'] ?? 'ID'),
        'country_name' => (string) ($_SESSION['location_meta']['country_name'] ?? 'Manual Selection'),
        'currency'     => $code,
        'source'       => 'manual',
    ];
    return $code;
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
 * Validates a discount coupon code against the database and computes the IDR discount.
 *
 * @return array{ok: bool, error?: string, coupon?: array<string, mixed>, discount_idr?: int, final_total_idr?: int}
 */
function validate_and_calculate_coupon(string $code, int $subtotalIdr, ?PDO $pdo = null): array
{
    $normalized = strtoupper(trim($code));
    if ($normalized === '' || preg_match('/^[A-Z0-9_-]{3,32}$/', $normalized) !== 1) {
        return ['ok' => false, 'error' => 'Invalid coupon code format.'];
    }

    $db = $pdo ?? db();
    $stmt = $db->prepare('SELECT * FROM coupons WHERE code = ? LIMIT 1');
    $stmt->execute([$normalized]);
    $coupon = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$coupon || (int) $coupon['is_active'] !== 1) {
        return ['ok' => false, 'error' => 'Coupon not found or inactive.'];
    }

    if (!empty($coupon['expires_at']) && strtotime((string) $coupon['expires_at']) < time()) {
        return ['ok' => false, 'error' => 'This coupon has expired.'];
    }

    if ($coupon['max_uses'] !== null && (int) $coupon['used_count'] >= (int) $coupon['max_uses']) {
        return ['ok' => false, 'error' => 'This coupon has reached its usage limit.'];
    }

    $minOrder = (int) $coupon['min_order'];
    if ($subtotalIdr < $minOrder) {
        return [
            'ok'    => false,
            'error' => 'Minimum order of ' . format_price($minOrder, 'IDR') . ' is required for this coupon.',
        ];
    }

    if ($coupon['discount_type'] === 'percent') {
        $pct = min(100, max(1, (int) $coupon['discount_value']));
        $discount = (int) floor($subtotalIdr * ($pct / 100));
    } else {
        $discount = min($subtotalIdr, (int) $coupon['discount_value']);
    }

    $finalTotal = max(0, $subtotalIdr - $discount);

    return [
        'ok'              => true,
        'coupon'          => $coupon,
        'discount_idr'    => $discount,
        'final_total_idr' => $finalTotal,
    ];
}

/**
 * Validates a coupon AND atomically consumes one use (used_count + 1).
 * Call this inside the same transaction that inserts the order, then store
 * `coupon_id` and `discount_idr` in orders.coupon_id / orders.discount_amount.
 *
 * @return array{ok: bool, error?: string, coupon_id?: int, discount_idr?: int, final_total_idr?: int}
 */
function redeem_coupon(string $code, int $subtotalIdr, ?PDO $pdo = null): array
{
    $db = $pdo ?? db();
    $result = validate_and_calculate_coupon($code, $subtotalIdr, $db);
    if (!$result['ok']) {
        return $result;
    }

    $stmt = $db->prepare(
        'UPDATE coupons SET used_count = used_count + 1
         WHERE id = ? AND is_active = 1 AND (max_uses IS NULL OR used_count < max_uses)'
    );
    $stmt->execute([(int) $result['coupon']['id']]);
    if ($stmt->rowCount() === 0) {
        return ['ok' => false, 'error' => 'This coupon has reached its usage limit.'];
    }

    return [
        'ok'              => true,
        'coupon_id'       => (int) $result['coupon']['id'],
        'discount_idr'    => $result['discount_idr'],
        'final_total_idr' => $result['final_total_idr'],
    ];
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
