<?php
declare(strict_types=1);

/**
 * Multi-Role Authentication, Session & Authorization Helpers
 *
 * File: includes/auth.php
 * Handles HTTP security headers, secure PHP sessions, login/logout state,
 * session regeneration, and server-side role-based access control
 * (`Administrator`, `Staff`, `Student`).
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

const ALLOWED_USER_ROLES = ['Administrator', 'Staff', 'Student'];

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

    ini_set('session.use_strict_mode', '1');

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443)
        || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

/**
 * Returns true if an authorized user is currently logged in.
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
 * Returns the authenticated user's database ID, or 0 if not logged in.
 */
function getCurrentUserId(): int
{
    return isAdminLoggedIn() ? (int) $_SESSION['admin_id'] : 0;
}

/**
 * Returns the authenticated user's role (`Administrator`, `Staff`, or `Student`).
 */
function getCurrentUserRole(): string
{
    if (!isAdminLoggedIn()) {
        return '';
    }

    $role = isset($_SESSION['user_role']) && is_string($_SESSION['user_role'])
        ? $_SESSION['user_role']
        : 'Administrator';

    return in_array($role, ALLOWED_USER_ROLES, true) ? $role : 'Administrator';
}

/**
 * Returns true if the current user has any of the supplied roles.
 *
 * @param string[] $allowedRoles
 */
function hasRole(array $allowedRoles): bool
{
    if (!isAdminLoggedIn()) {
        return false;
    }

    return in_array(getCurrentUserRole(), $allowedRoles, true);
}

/**
 * Returns true for Staff and Administrator personnel.
 */
function isStaffOrAdmin(): bool
{
    return hasRole(['Administrator', 'Staff']);
}

/**
 * Protects a page so only an authenticated user can view it.
 * Unauthenticated visitors are redirected to login.php.
 */
function mustChangePassword(): bool
{
    return !empty($_SESSION['must_change_password']);
}

/**
 * Synchronizes active session state (`is_active`, `role`, `full_name`, `must_change_password`)
 * with MariaDB so deactivated users are logged out immediately on their next request.
 */
function syncSessionWithDatabase(): void
{
    global $pdo;
    if (!($pdo instanceof PDO)) {
        $dbFile = __DIR__ . '/../config/database.php';
        if (is_file($dbFile)) {
            require_once $dbFile;
        }
    }

    if (!($pdo instanceof PDO) || !isset($_SESSION['admin_id'])) {
        return;
    }

    try {
        $stmt = $pdo->prepare(
            'SELECT id, username, full_name, role, is_active, must_change_password
             FROM admins
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => (int) $_SESSION['admin_id']]);
        $row = $stmt->fetch();

        if (!$row || (int) ($row['is_active'] ?? 0) !== 1) {
            logoutAdmin();
            startSecureSession();
            $_SESSION['flash_error'] = 'Your account has been deactivated or removed. Please contact an administrator.';
            header('Location: login.php');
            exit;
        }

        $_SESSION['admin_username'] = (string) $row['username'];
        $fullName = isset($row['full_name']) ? trim((string) $row['full_name']) : '';
        $_SESSION['admin_full_name'] = $fullName !== '' ? $fullName : (string) $row['username'];

        $role = (string) ($row['role'] ?? 'Administrator');
        if (in_array($role, ALLOWED_USER_ROLES, true)) {
            $_SESSION['user_role'] = $role;
        }

        $_SESSION['must_change_password'] = ((int) ($row['must_change_password'] ?? 0) === 1);
    } catch (PDOException $e) {
        error_log('Session DB sync error: ' . $e->getMessage());
    }
}

function requireAdminLogin(): void
{
    if (!isAdminLoggedIn()) {
        $_SESSION['flash_error'] = 'Please log in to access that page.';
        header('Location: login.php');
        exit;
    }

    syncSessionWithDatabase();

    $currentScript = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
    if (mustChangePassword() && !in_array($currentScript, ['profile.php', 'logout.php'], true)) {
        $_SESSION['flash_error'] = 'You must change your temporary password before continuing.';
        header('Location: profile.php');
        exit;
    }
}

/**
 * Enforces server-side role authorization.
 * Unauthenticated visitors redirect to login.php; authenticated users lacking
 * permission receive HTTP 403 Forbidden.
 *
 * @param string[] $allowedRoles
 */
function requireRole(array $allowedRoles): void
{
    requireAdminLogin();

    if (!hasRole($allowedRoles)) {
        http_response_code(403);
        $currentRole = htmlspecialchars(getCurrentUserRole(), ENT_QUOTES, 'UTF-8');
        $allowedList = htmlspecialchars(implode(', ', $allowedRoles), ENT_QUOTES, 'UTF-8');
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <title>403 Forbidden | College Equipment Inventory</title>
            <link href="assets/vendor/tabler/core/tabler.min.css" rel="stylesheet">
            <link href="assets/vendor/tabler/icons/tabler-icons.min.css" rel="stylesheet">
        </head>
        <body class="border-top-wide border-danger d-flex flex-column">
        <div class="page page-center">
            <div class="container-tight py-4">
                <div class="empty">
                    <div class="empty-header text-danger">403</div>
                    <p class="empty-title">Access Denied</p>
                    <p class="empty-subtitle text-secondary">
                        Your current role (<strong><?= $currentRole ?></strong>) does not have permission to access this resource.
                        Required role(s): <?= $allowedList ?>.
                    </p>
                    <div class="empty-action">
                        <a href="dashboard.php" class="btn btn-primary">
                            <i class="ti ti-arrow-left icon me-1" aria-hidden="true"></i>
                            Back to Dashboard
                        </a>
                    </div>
                </div>
            </div>
        </div>
        </body>
        </html>
        <?php
        exit;
    }
}

/**
 * Regenerates the active session ID and rotates the CSRF token.
 */
function regenerateAdminSession(): void
{
    startSecureSession();
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Logs in an account (Administrator, Staff, or Student), regenerates session ID,
 * and rotates the CSRF token.
 */
function loginUser(int $userId, string $username, string $role = 'Administrator', ?string $fullName = null, bool $mustChangePassword = false): void
{
    regenerateAdminSession();

    $resolvedRole = in_array($role, ALLOWED_USER_ROLES, true) ? $role : 'Administrator';
    $resolvedFullName = trim((string) $fullName);

    $_SESSION['admin_id'] = $userId;
    $_SESSION['admin_username'] = $username;
    $_SESSION['user_role'] = $resolvedRole;
    $_SESSION['admin_full_name'] = $resolvedFullName !== '' ? $resolvedFullName : $username;
    $_SESSION['must_change_password'] = $mustChangePassword;
}

/**
 * Backward-compatible alias for loginUser().
 */
function loginAdmin(int $adminId, string $username, ?string $fullName = null, string $role = 'Administrator'): void
{
    loginUser($adminId, $username, $role, $fullName);
}

/**
 * Resolves the signed-in user's display metadata (hydrating full_name and role
 * from PDO if needed).
 *
 * @return array{username:string, full_name:string, role:string}
 */
function getAdminDisplayInfo(?PDO $pdo = null): array
{
    if (!isAdminLoggedIn()) {
        return [
            'username'  => '',
            'full_name' => '',
            'role'      => '',
        ];
    }

    $username = (string) $_SESSION['admin_username'];
    $fullName = isset($_SESSION['admin_full_name']) && is_string($_SESSION['admin_full_name'])
        ? trim($_SESSION['admin_full_name'])
        : '';
    $role = isset($_SESSION['user_role']) && is_string($_SESSION['user_role'])
        ? $_SESSION['user_role']
        : '';

    if (($fullName === '' || $role === '') && $pdo instanceof PDO) {
        try {
            $stmt = $pdo->prepare('SELECT full_name, role FROM admins WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => (int) $_SESSION['admin_id']]);
            $row = $stmt->fetch();
            if ($row) {
                if ($fullName === '' && isset($row['full_name']) && trim((string) $row['full_name']) !== '') {
                    $fullName = trim((string) $row['full_name']);
                    $_SESSION['admin_full_name'] = $fullName;
                }
                if (isset($row['role']) && in_array((string) $row['role'], ALLOWED_USER_ROLES, true)) {
                    $role = (string) $row['role'];
                    $_SESSION['user_role'] = $role;
                }
            }
        } catch (PDOException $e) {
            error_log('Hydrate user display info error: ' . $e->getMessage());
        }
    }

    return [
        'username'  => $username,
        'full_name' => $fullName !== '' ? $fullName : $username,
        'role'      => in_array($role, ALLOWED_USER_ROLES, true) ? $role : 'Administrator',
    ];
}

/**
 * Logs out the current user and clears all session data.
 */
function logoutAdmin(): void
{
    startSecureSession();

    $_SESSION = [];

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

    session_destroy();
}
