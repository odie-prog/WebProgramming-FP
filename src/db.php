<?php
declare(strict_types=1);

/**
 * Database connection helper.
 * Returns a shared PDO instance connected to SQLite (database/store.sqlite).
 * Automatically initializes the schema if the database file or core tables do not exist.
 */

function db_path(): string
{
    $envPath = getenv('DB_PATH');
    if (is_string($envPath) && trim($envPath) !== '') {
        return trim($envPath);
    }
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'store.sqlite';
}

function db(?string $overridePath = null): PDO
{
    static $connections = [];

    $path = $overridePath ?? db_path();
    if (isset($connections[$path])) {
        return $connections[$path];
    }

    if ($path !== ':memory:') {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }

    $pdo = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);

    $pdo->exec('PRAGMA foreign_keys = ON');
    if ($path !== ':memory:') {
        $pdo->exec('PRAGMA journal_mode = WAL');
    }

    db_ensure_schema($pdo);

    $connections[$path] = $pdo;
    return $pdo;
}

function db_ensure_schema(PDO $pdo): void
{
    $stmt = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name IN ('users', 'coupons')");
    $existing = $stmt !== false ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
    if (!in_array('users', $existing, true) || !in_array('coupons', $existing, true)) {
        $schemaFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql';
        if (!is_file($schemaFile)) {
            throw new RuntimeException('Database schema file not found: ' . $schemaFile);
        }

        $sql = file_get_contents($schemaFile);
        if ($sql === false) {
            throw new RuntimeException('Unable to read database schema file.');
        }

        $pdo->exec($sql);
    }

    db_ensure_order_payment_columns($pdo);
}

function db_ensure_order_payment_columns(PDO $pdo): void
{
    $colsStmt = $pdo->query('PRAGMA table_info(orders)');
    $cols = $colsStmt !== false ? $colsStmt->fetchAll(PDO::FETCH_COLUMN, 1) : [];
    if (empty($cols)) {
        return;
    }

    $additions = [
        'payment_method'        => "ALTER TABLE orders ADD COLUMN payment_method TEXT NOT NULL DEFAULT 'cod'",
        'payment_status'        => "ALTER TABLE orders ADD COLUMN payment_status TEXT NOT NULL DEFAULT 'unpaid'",
        'midtrans_order_id'     => 'ALTER TABLE orders ADD COLUMN midtrans_order_id TEXT DEFAULT NULL',
        'midtrans_redirect_url' => 'ALTER TABLE orders ADD COLUMN midtrans_redirect_url TEXT DEFAULT NULL',
    ];

    foreach ($additions as $col => $sql) {
        if (!in_array($col, $cols, true)) {
            $pdo->exec($sql);
        }
    }
}
