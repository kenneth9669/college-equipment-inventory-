<?php
declare(strict_types=1);

/**
 * Administrator Authentication & Session Protection Helpers
 *
 * File: includes/auth.php
 * Handles secure PHP sessions, login/logout state, and page protection.
 */

/**
 * Starts a PHP session with safe cookie settings if one is not already active.
 */
function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    // Use strict session mode so PHP rejects uninitialized session IDs
    ini_set('session.use_strict_mode', '1');

    // Detect HTTPS automatically (false on local XAMPP HTTP, true on HTTPS hosts)
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    session_set_cookie_params([
        'lifetime' => 0,          // Cookie expires when the browser closes
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,   // Only require HTTPS when the site actually uses HTTPS
        'httponly' => true,       // Prevent JavaScript from reading the session cookie
        'samesite' => 'Lax',      // Helps protect against cross-site request attacks
    ]);

    session_start();
}

/**
 * Returns true if an authorized administrator is currently logged in.
 */
function isAdminLoggedIn(): bool
{
    startSecureSession();

    return isset($_SESSION['admin_id'], $_SESSION['admin_username'])
        && is_int($_SESSION['admin_id'])
        && $_SESSION['admin_id'] > 0
        && $_SESSION['admin_username'] !== '';
}

/**
 * Protects a page so only a logged-in administrator can view it.
 * Unauthenticated visitors are redirected to login.php.
 */
function requireAdminLogin(): void
{
    if (!isAdminLoggedIn()) {
        $_SESSION['flash_error'] = 'Please log in to access that page.';
        header('Location: login.php');
        exit;
    }
}

/**
 * Logs in an administrator and regenerates the session ID for security.
 */
function loginAdmin(int $adminId, string $username): void
{
    startSecureSession();

    // Regenerate session ID on login to prevent session fixation attacks
    session_regenerate_id(true);

    $_SESSION['admin_id'] = $adminId;
    $_SESSION['admin_username'] = $username;
}

/**
 * Logs out the current administrator and clears all session data.
 */
function logoutAdmin(): void
{
    startSecureSession();

    // Clear all session variables
    $_SESSION = [];

    // Expire the session cookie in the browser
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    // Destroy the session on the server
    session_destroy();
}
