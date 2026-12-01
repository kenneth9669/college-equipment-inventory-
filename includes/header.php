<?php
declare(strict_types=1);

/**
 * Shared Website Header & Top Navigation Renderer (Tabler UI 1.0.0-beta20)
 *
 * File: includes/header.php
 * Provides HTML5 document head, local Tabler Core + Tabler Icons assets,
 * session protection, flash state extraction, and top navbar rendering helper.
 *
 * Optional page variables you can set before including this file:
 *   $pageTitle   (string) - Title shown in the browser tab.
 *   $requireAuth (bool)   - Set to false only on public pages (default: true).
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

// Protect administrator-only pages by default
$requireAuth = $requireAuth ?? true;
if ($requireAuth) {
    requireAdminLogin();
} else {
    startSecureSession();
}

$pageTitle = $pageTitle ?? 'College Equipment Inventory Management System';
$currentPage = basename($_SERVER['PHP_SELF'] ?? '');

$adminInfo = getAdminDisplayInfo(isset($pdo) && $pdo instanceof PDO ? $pdo : null);
$adminUsername = $adminInfo['username'];
$adminFullName = $adminInfo['full_name'];
$adminRoleLabel = $adminInfo['role'];
$adminInitials = getAdminInitials($adminFullName !== '' ? $adminFullName : $adminUsername);

// Flash feedback messages (set by actions like add/edit/delete/login)
$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError   = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$isPublicAuthLayout = !$requireAuth && !isAdminLoggedIn();

if (!function_exists('renderTopNavbar')) {
    /**
     * Renders the Tabler top horizontal bar (desktop >= lg) after aside.navbar-vertical
     * so Tabler's `.navbar-vertical ~ .navbar` sibling offset rule applies cleanly.
     */
    function renderTopNavbar(
        string $fullName,
        string $username,
        string $roleLabel,
        string $initials
    ): void {
        ?>
        <header class="navbar navbar-expand-md d-none d-lg-flex d-print-none">
            <div class="container-xl">
                <div class="d-flex align-items-center text-secondary small">
                    <i class="ti ti-building-community me-2 text-primary fs-3" aria-hidden="true"></i>
                    <span class="fw-medium text-body">College Equipment Inventory Management System</span>
                </div>

                <div class="navbar-nav flex-row order-md-last align-items-center gap-2 ms-auto">
                    <div class="nav-item dropdown">
                        <a href="#"
                           class="nav-link d-flex lh-1 text-reset p-0 align-items-center"
                           data-bs-toggle="dropdown"
                           aria-label="Open user menu"
                           aria-expanded="false">
                            <span class="avatar avatar-sm bg-blue-lt text-blue fw-semibold">
                                <?= e($initials) ?>
                            </span>
                            <div class="d-none d-xl-block ps-2">
                                <div class="fw-medium"><?= e($fullName) ?></div>
                                <div class="mt-1 small text-secondary d-flex align-items-center gap-1">
                                    <span class="badge <?= e(getRoleBadgeClass($roleLabel)) ?>"><?= e($roleLabel) ?></span>
                                    <span>@<?= e($username) ?></span>
                                </div>
                            </div>
                        </a>
                        <div class="dropdown-menu dropdown-menu-end dropdown-menu-arrow">
                            <div class="dropdown-header">
                                <div class="fw-semibold text-body"><?= e($fullName) ?></div>
                                <div class="small text-secondary">@<?= e($username) ?> &middot; <?= e($roleLabel) ?></div>
                            </div>
                            <a href="profile.php" class="dropdown-item">
                                <i class="ti ti-user-cog icon dropdown-item-icon" aria-hidden="true"></i>
                                Administrator Profile
                            </a>
                            <div class="dropdown-divider"></div>
                            <form method="POST" action="logout.php" class="m-0">
                                <?= csrfField() ?>
                                <button type="submit" class="dropdown-item text-danger">
                                    <i class="ti ti-logout icon dropdown-item-icon text-danger" aria-hidden="true"></i>
                                    Logout
                                </button>
                            </form>
                        </div>
                    </div>

                    <a href="profile.php"
                       class="btn btn-sm btn-ghost-secondary d-none d-lg-inline-flex"
                       title="Administrator Profile">
                        <i class="ti ti-user-cog icon me-1" aria-hidden="true"></i>
                        Profile
                    </a>

                    <form method="POST" action="logout.php" class="d-inline m-0">
                        <?= csrfField() ?>
                        <button type="submit" class="btn btn-sm btn-outline-danger">
                            <i class="ti ti-logout icon me-1" aria-hidden="true"></i>
                            Logout
                        </button>
                    </form>
                </div>
            </div>
        </header>
        <?php
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($pageTitle) ?> | College Equipment Inventory</title>

    <!-- Tabler Core 1.0.0-beta20 CSS (includes Bootstrap 5 foundation) -->
    <link href="assets/vendor/tabler/core/tabler.min.css" rel="stylesheet">

    <!-- Tabler Icons Webfont -->
    <link href="assets/vendor/tabler/icons/tabler-icons.min.css" rel="stylesheet">

    <!-- Custom Institutional Refinements & Print Rules -->
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="<?= $isPublicAuthLayout ? 'd-flex flex-column' : 'layout-fluid' ?>">
<div class="page<?= $isPublicAuthLayout ? ' page-center' : '' ?>">
