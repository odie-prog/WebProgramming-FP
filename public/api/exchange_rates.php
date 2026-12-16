<?php
// Exchange rate API: reads live rates from an external API (frankfurter.dev)
declare(strict_types=1);

require_once __DIR__ . '/../../src/security.php';
send_security_headers();
header('Content-Type: application/json; charset=utf-8');

function reply(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    reply(['ok' => false, 'error' => 'Only GET is allowed.'], 405);
}

// The address is fixed, so nobody can make our server open another website
const RATES_URL = 'https://api.frankfurter.dev/v2/rates?base=USD&quotes=IDR,EUR,GBP,SGD,MYR,AUD,JPY,INR';
const CACHE_SECONDS = 6 * 60 * 60;

// Use saved rates for 6 hours, so we don't call the external API on every visit
$cacheFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'merch_store_rates.json';
$cached = is_file($cacheFile) ? json_decode((string) file_get_contents($cacheFile), true) : null;
if (is_array($cached) && time() - filemtime($cacheFile) < CACHE_SECONDS) {
    reply($cached);
}

// Ask the external API, with a time limit and a secure HTTPS connection
$curl = curl_init(RATES_URL);
curl_setopt_array($curl, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 5,
    CURLOPT_HTTPHEADER     => ['Accept: application/json'],
]);
$body = curl_exec($curl);
$status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
if ($body === false) {
    error_log('Exchange rates: ' . curl_error($curl));
}

// Never trust outside data: keep only valid currency codes and numbers
$usd = ['USD' => 1.0];
$rows = $status === 200 ? json_decode((string) $body, true) : null;
foreach (is_array($rows) ? $rows : [] as $row) {
    $code = $row['quote'] ?? '';
    $rate = $row['rate'] ?? 0;
    if (is_string($code) && preg_match('/\A[A-Z]{3}\z/', $code) && is_numeric($rate) && $rate > 0) {
        $usd[$code] = (float) $rate;
    }
}

if (empty($usd['IDR'])) {
    // External API is down: use the old saved rates if we have them
    if (is_array($cached)) {
        reply($cached);
    }
    reply(['ok' => false, 'error' => 'Exchange rates are not available right now.'], 502);
}

// Change the rates from "per 1 USD" to "per 1 IDR", because our prices are in Rupiah
$idr = $usd['IDR'];
unset($usd['IDR']);
$result = ['ok' => true, 'base' => 'IDR', 'rates' => array_map(fn(float $rate): float => $rate / $idr, $usd)];

file_put_contents($cacheFile, json_encode($result), LOCK_EX);
reply($result);