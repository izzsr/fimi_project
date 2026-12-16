<?php

/**
 * FiMi (FitMind) - Secure Database Configuration (NFR-01, NFR-03)
 * Establishes PDO connection to MySQL 8.0+ / MariaDB 10.4+ (InnoDB / utf8mb4).
 */

// Load optional .env file if present in project root (excluded from Git via .gitignore)
$env_file = __DIR__ . '/../.env';
if (is_readable($env_file)) {
    $lines = file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (is_array($lines)) {
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '#') === 0 || strpos($line, '=') === false) {
                continue;
            }
            [$key, $val] = explode('=', $line, 2);
            $key = trim($key);
            $val = trim($val, " \t\n\r\0\x0B\"'");
            if ($key !== '' && getenv($key) === false) {
                putenv($key . '=' . $val);
                $_ENV[$key] = $val;
            }
        }
    }
}

$db_host    = getenv('DB_HOST') ?: '127.0.0.1';
$db_port    = getenv('DB_PORT') ?: '3306';
$db_name    = getenv('DB_NAME') ?: 'fimi_db';
$db_user    = getenv('DB_USER') ?: 'root';
$db_pass    = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';
$db_charset = 'utf8mb4';

$dsn = "mysql:host={$db_host};port={$db_port};dbname={$db_name};charset={$db_charset}";

$pdo_options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

$pdo      = null;
$db_error = null;

try {
    $pdo = new PDO($dsn, $db_user, $db_pass, $pdo_options);
} catch (PDOException $e) {
    error_log('[FiMi DB Connection Error] ' . $e->getMessage());
    $db_error = 'Unable to connect to the database service.';
}
