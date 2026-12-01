<?php
declare(strict_types=1);

/**
 * Database Connection Configuration (PDO)
 *
 * File: config/database.php
 * Connects PHP to the MySQL/MariaDB database `college_equipment_inventory`.
 * Default XAMPP credentials: host = 127.0.0.1, user = root, password = "" (empty).
 */

$dbHost = '127.0.0.1';
$dbPort = '3306';
$dbName = 'college_equipment_inventory';
$dbUser = 'root';
$dbPass = '';
$dbCharset = 'utf8mb4';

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
