<?php
declare(strict_types=1);

/**
 * Shared Website Header & Responsive Navigation Bar
 *
 * File: includes/header.php
 * Provides HTML5 document head, Bootstrap 5 styling, system branding,
 * responsive navigation links, logged-in admin display, and session protection.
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
$adminUsername = isAdminLoggedIn() ? (string) $_SESSION['admin_username'] : '';

// Flash feedback messages (set by actions like add/edit/delete/login)
$flashSuccess = $_SESSION['flash_success'] ?? null;
$flashError   = $_SESSION['flash_error'] ?? null;
unset($_SESSION['flash_success'], $_SESSION['flash_error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> | College Equipment Inventory</title>

    <!-- Bootstrap 5 CSS CDN -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
          crossorigin="anonymous">

    <!-- Bootstrap Icons CDN -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          rel="stylesheet">

    <!-- Custom Project Stylesheet -->
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="d-flex flex-column min-vh-100">

<header>
    <nav class="navbar navbar-expand-md navbar-dark bg-primary shadow-sm" aria-label="Main navigation">
        <div class="container-fluid px-3 px-lg-4">
            <!-- Website Branding with Equipment Icon -->
            <a class="navbar-brand d-flex align-items-center fw-semibold" href="dashboard.php">
                <i class="bi bi-pc-display-horizontal fs-4 me-2" aria-hidden="true"></i>
                <span class="d-none d-sm-inline">College Equipment Inventory Management System</span>
                <span class="d-inline d-sm-none">Equipment Inventory</span>
            </a>

            <?php if (isAdminLoggedIn()): ?>
                <!-- Responsive Hamburger Button for Mobile (< 768px; tablet/desktop use left sidebar) -->
                <button class="navbar-toggler"
                        type="button"
                        data-bs-toggle="collapse"
                        data-bs-target="#mainNavbar"
                        aria-controls="mainNavbar"
                        aria-expanded="false"
                        aria-label="Toggle navigation menu">
                    <span class="navbar-toggler-icon"></span>
                </button>

                <div class="collapse navbar-collapse" id="mainNavbar">
                    <!-- Mobile-Only Navigation Links (hidden at >= md where sidebar is visible) -->
                    <ul class="navbar-nav me-auto mb-2 mt-2 d-md-none">
                        <li class="nav-item">
                            <a class="nav-link <?= $currentPage === 'dashboard.php' ? 'active fw-semibold' : '' ?>"
                               href="dashboard.php">
                                <i class="bi bi-speedometer2 me-1" aria-hidden="true"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= in_array($currentPage, ['equipment.php', 'view_equipment.php', 'edit_equipment.php', 'delete_equipment.php'], true) ? 'active fw-semibold' : '' ?>"
                               href="equipment.php">
                                <i class="bi bi-box-seam me-1" aria-hidden="true"></i>Equipment Records
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $currentPage === 'add_equipment.php' ? 'active fw-semibold' : '' ?>"
                               href="add_equipment.php">
                                <i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Add Equipment
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $currentPage === 'categories.php' ? 'active fw-semibold' : '' ?>"
                               href="categories.php">
                                <i class="bi bi-tags me-1" aria-hidden="true"></i>Categories
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $currentPage === 'reports.php' ? 'active fw-semibold' : '' ?>"
                               href="reports.php">
                                <i class="bi bi-bar-chart-line me-1" aria-hidden="true"></i>Reports
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $currentPage === 'scan_qr.php' ? 'active fw-semibold' : '' ?>"
                               href="scan_qr.php">
                                <i class="bi bi-qr-code-scan me-1" aria-hidden="true"></i>Scan QR Code
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link <?= $currentPage === 'profile.php' ? 'active fw-semibold' : '' ?>"
                               href="profile.php">
                                <i class="bi bi-person-gear me-1" aria-hidden="true"></i>Administrator Profile
                            </a>
                        </li>
                    </ul>

                    <!-- Logged-in Administrator Info & CSRF-Protected POST Logout -->
                    <div class="d-flex align-items-center gap-3 mt-2 mt-md-0 ms-md-auto">
                        <span class="navbar-text text-white small mb-0">
                            <i class="bi bi-person-circle me-1" aria-hidden="true"></i>
                            Signed in as <strong><?= e($adminUsername) ?></strong>
                        </span>
                        <form method="POST" action="logout.php" class="d-inline m-0">
                            <?= csrfField() ?>
                            <button type="submit" class="btn btn-outline-light btn-sm">
                                <i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>Logout
                            </button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </nav>
</header>

<div class="container-fluid flex-grow-1">
    <div class="row">
