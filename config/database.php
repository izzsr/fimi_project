<?php

/**
 * FiMi (FitMind) - Single Database Settings & Connection File
 * Aligned with Lecture 11 (try/catch, localhost, utf8mb4, ERRMODE_EXCEPTION)
 */

date_default_timezone_set('Asia/Kuala_Lumpur');

$env_file = __DIR__ . '/../.env';
if (is_readable($env_file)) {
    $lines = file($env_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (is_array($lines)) {
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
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

$db_host    = getenv('DB_HOST') ?: 'localhost';
$db_port    = getenv('DB_PORT') ?: '3306';
$db_name    = getenv('DB_NAME') ?: 'fimi_db';
$db_user    = getenv('DB_USER') ?: 'root';
$db_pass    = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '123456';
$db_charset = 'utf8mb4';

$pdo      = null;
$conn     = null;
$db_error = null;

$is_local = (
    PHP_SAPI === 'cli' ||
    in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
);

if (extension_loaded('pdo_mysql')) {
    $dsn = "mysql:host={$db_host};port={$db_port};dbname={$db_name};charset={$db_charset}";
    try {
        $pdo = new PDO($dsn, $db_user, $db_pass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        // Keep MySQL session timestamps aligned with Malaysia time (+08:00)
        $pdo->exec("SET time_zone = '+08:00'");
    } catch (PDOException $e) {
        error_log('[FiMi DB PDO Error] ' . $e->getMessage());
        $code = (int) ($e->errorInfo[1] ?? 0);
        if (!$is_local) {
            $db_error = 'Unable to connect to the database service.';
        } elseif ($code === 1049) {
            $db_error = "Unknown database '{$db_name}'. Import database/fimi_db.sql in phpMyAdmin.";
        } elseif ($code === 1045) {
            $db_error = "Access denied for '{$db_user}'@'{$db_host}'. Check config/database.php.";
        } elseif ($code === 2002) {
            $db_error = "Cannot reach MySQL at {$db_host}:{$db_port}. Start MySQL in XAMPP/Laragon.";
        } else {
            $db_error = 'Database error: ' . $e->getMessage();
        }
    }
} elseif (extension_loaded('mysqli')) {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $conn = new mysqli($db_host, $db_user, $db_pass, $db_name, (int) $db_port);
        $conn->set_charset($db_charset);
        $conn->query("SET time_zone = '+08:00'");
    } catch (mysqli_sql_exception $e) {
        error_log('[FiMi DB MySQLi Error] ' . $e->getMessage());
        $db_error = $is_local ? 'MySQLi error: ' . $e->getMessage() : 'Unable to connect to the database service.';
    }
} else {
    $db_error = 'Neither pdo_mysql nor mysqli extension is enabled in php.ini.';
}
