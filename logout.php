<?php
declare(strict_types=1);

/**
 * Administrator Logout Handler
 *
 * File: logout.php
 * Safely ends the administrator's session, clears session cookies,
 * sets a friendly confirmation message, and redirects back to login.php.
 */

require_once __DIR__ . '/includes/auth.php';

$wasLoggedIn = isAdminLoggedIn();

// Clear session data, expire the session cookie, and destroy the session
logoutAdmin();

if ($wasLoggedIn) {
    // Start a fresh clean session just to show a logout message on login.php
    startSecureSession();
    $_SESSION['flash_success'] = 'You have been logged out safely.';
}

header('Location: login.php');
exit;
