<?php
declare(strict_types=1);

/**
 * Database Connection Configuration (PDO)
 *
 * File: config/database.php
 * Connects PHP to the MySQL/MariaDB database `college_equipment_inventory`.
 * Supports environment variables and an optional untracked `config/database.local.php`
 * override file so deployment credentials are never committed to Git.
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

$appEnv = getenv('CEI_APP_ENV') !== false ? strtolower((string) getenv('CEI_APP_ENV')) : 'production';
if ($appEnv !== 'development' && $appEnv !== 'local') {
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
}
ini_set('log_errors', '1');

global $pdo;

$dbConfig = [
    'host'    => getenv('CEI_DB_HOST') !== false ? (string) getenv('CEI_DB_HOST') : '127.0.0.1',
    'port'    => getenv('CEI_DB_PORT') !== false ? (string) getenv('CEI_DB_PORT') : '3306',
    'dbname'  => getenv('CEI_DB_NAME') !== false ? (string) getenv('CEI_DB_NAME') : 'college_equipment_inventory',
    'user'    => getenv('CEI_DB_USER') !== false ? (string) getenv('CEI_DB_USER') : 'root',
    'pass'    => getenv('CEI_DB_PASS') !== false ? (string) getenv('CEI_DB_PASS') : '',
    'charset' => 'utf8mb4',
];

$localConfigFile = __DIR__ . '/database.local.php';
if (is_file($localConfigFile)) {
    $localOverrides = require $localConfigFile;
    if (is_array($localOverrides)) {
        $dbConfig = array_merge($dbConfig, $localOverrides);
    }
}

$dbHost    = (string) $dbConfig['host'];
$dbPort    = (string) $dbConfig['port'];
$dbName    = (string) $dbConfig['dbname'];
$dbUser    = (string) $dbConfig['user'];
$dbPass    = (string) $dbConfig['pass'];
$dbCharset = (string) $dbConfig['charset'];

// Data Source Name (DSN): tells PDO which driver, server, port, database, and charset to use
$dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset={$dbCharset}";

// Secure PDO options
$options = [
    // Throw a PDOException when a database error occurs so we can catch it safely
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,

    // Return query results as associative arrays (e.g., $row['asset_tag'])
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,

    // Use real prepared statements in MySQL/MariaDB for stronger SQL injection protection
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    // Create the PDO connection object stored in $pdo
    $pdo = new PDO($dsn, $dbUser, $dbPass, $options);
} catch (PDOException $e) {
    // Log the technical error internally without exposing sensitive details to users
    error_log('Database connection failed: ' . $e->getMessage());

    // Stop cleanly with a simple user-friendly message
    http_response_code(500);
    exit('Database connection error. Please check that MySQL is running and try again.');
}
