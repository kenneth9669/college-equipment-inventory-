<?php
declare(strict_types=1);

/**
 * Main Entry Point
 *
 * File: index.php
 * Automatically routes visitors based on their authentication state:
 *   - Authenticated administrator -> dashboard.php
 *   - Unauthenticated visitor     -> login.php
 */

require_once __DIR__ . '/includes/auth.php';

if (isAdminLoggedIn()) {
    header('Location: dashboard.php');
    exit;
}

header('Location: login.php');
exit;
