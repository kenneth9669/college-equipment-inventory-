<?php
declare(strict_types=1);

/**
 * Administrator Logout Handler (POST + CSRF Protected)
 *
 * File: logout.php
 * Safely ends the administrator's session only on a valid CSRF-protected POST
 * request, clears session cookies, and redirects back to login.php.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/audit.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    startSecureSession();
    http_response_code(405);
    header('Allow: POST');
    exit('Method Not Allowed. Please use the Logout button inside the application.');
}

requireValidCsrfToken();

$wasLoggedIn = isAdminLoggedIn();
if ($wasLoggedIn) {
    logActivity($pdo, 'auth.logout', 'user', getCurrentUserId(), 'User signed out.');
}

// Clear session data, expire the session cookie, and destroy the session
logoutAdmin();

if ($wasLoggedIn) {
    // Start a fresh clean session just to show a logout message on login.php
    startSecureSession();
    $_SESSION['flash_success'] = 'You have been logged out safely.';
}

header('Location: login.php');
exit;
