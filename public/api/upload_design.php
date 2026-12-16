<?php
// Upload API: checks the customer's image and saves it with a random name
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

const MAX_BYTES = 2 * 1024 * 1024; // 2 MB
const ALLOWED_TYPES = [
    'image/png'  => 'png',
    'image/jpeg' => 'jpg',
    'image/webp' => 'webp',
];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    fail('Only POST is allowed.', 405);
}

// CSRF check: the request must come from our own website
$token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '';
if (empty($_SESSION['csrf_token']) || !is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
    fail('Security check failed. Please refresh the page.', 403);
}

$file = $_FILES['design'] ?? null;
if (!$file || is_array($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
    fail('Please choose an image.');
}
if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > MAX_BYTES) {
    fail('Image must be 2 MB or smaller.', 413);
}
if ($file['error'] !== UPLOAD_ERR_OK) {
    fail('Upload failed. Please try again.', 500);
}

// Check the real file content, not the file name (a renamed .php is rejected)
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
if (!isset(ALLOWED_TYPES[$mime]) || !@getimagesize($file['tmp_name'])) {
    fail('Only PNG, JPG and WEBP images are allowed.', 415);
}

$folder = __DIR__ . '/../uploads';
if (!is_dir($folder)) {
    mkdir($folder, 0755, true);
}

// Random name + our own extension, so the user's file name is never used
$name = bin2hex(random_bytes(16)) . '.' . ALLOWED_TYPES[$mime];
if (!move_uploaded_file($file['tmp_name'], "$folder/$name")) {
    fail('Could not save the image.', 500);
}

reply(['ok' => true, 'design_path' => "uploads/$name"]);
