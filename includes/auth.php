<?php
declare(strict_types=1);

/**
 * Administrator Authentication & Session Protection Helpers
 *
 * File: includes/auth.php
 * Handles HTTP security headers, secure PHP sessions, login/logout state,
 * session regeneration, and page protection.
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

/**
 * Sends baseline HTTP security headers when headers have not yet been sent.
 */
function sendSecurityHeaders(): void
{
    if (headers_sent()) {
        return;
    }

    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

/**
 * Starts a PHP session with safe cookie settings if one is not already active.
 */
function startSecureSession(): void
{
    sendSecurityHeaders();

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
 * Regenerates the active session ID and rotates the CSRF token.
 * Call after authentication state changes (login, password change).
 */
function regenerateAdminSession(): void
{
    startSecureSession();
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Logs in an administrator, regenerates the session ID, and rotates the CSRF token.
 */
function loginAdmin(int $adminId, string $username, ?string $fullName = null): void
{
    regenerateAdminSession();

    $resolvedFullName = trim((string) $fullName);
    $_SESSION['admin_id'] = $adminId;
    $_SESSION['admin_username'] = $username;
    $_SESSION['admin_full_name'] = $resolvedFullName !== '' ? $resolvedFullName : $username;
}

/**
 * Resolves the signed-in administrator's display metadata (hydrating full_name
 * from PDO if needed for already-open sessions).
 *
 * @return array{username:string, full_name:string, role:string}
 */
function getAdminDisplayInfo(?PDO $pdo = null): array
{
    if (!isAdminLoggedIn()) {
        return [
            'username'  => '',
            'full_name' => '',
            'role'      => 'Administrator',
        ];
    }

    $username = (string) $_SESSION['admin_username'];
    $fullName = isset($_SESSION['admin_full_name']) && is_string($_SESSION['admin_full_name'])
        ? trim($_SESSION['admin_full_name'])
        : '';

    if ($fullName === '' && $pdo instanceof PDO) {
        try {
            $stmt = $pdo->prepare('SELECT full_name FROM admins WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => (int) $_SESSION['admin_id']]);
            $fetched = $stmt->fetchColumn();
            if (is_string($fetched) && trim($fetched) !== '') {
                $fullName = trim($fetched);
                $_SESSION['admin_full_name'] = $fullName;
            }
        } catch (PDOException $e) {
            error_log('Hydrate admin full_name error: ' . $e->getMessage());
        }
    }

    return [
        'username'  => $username,
        'full_name' => $fullName !== '' ? $fullName : $username,
        'role'      => 'Administrator',
    ];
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
