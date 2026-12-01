<?php
declare(strict_types=1);

/**
 * Shared Administrator Sidebar Navigation
 *
 * File: includes/sidebar.php
 * Renders the vertical navigation menu inside the Bootstrap row opened by
 * includes/header.php, then opens the <main> content area and flash alerts.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

$currentPage = $currentPage ?? basename($_SERVER['PHP_SELF'] ?? '');

// Define sidebar navigation items cleanly in one array
$sidebarItems = [
    [
        'label'  => 'Dashboard',
        'href'   => 'dashboard.php',
        'icon'   => 'bi-speedometer2',
        'active' => $currentPage === 'dashboard.php',
    ],
    [
        'label'  => 'Equipment Records',
        'href'   => 'equipment.php',
        'icon'   => 'bi-box-seam',
        'active' => in_array($currentPage, [
            'equipment.php',
            'view_equipment.php',
            'edit_equipment.php',
            'delete_equipment.php',
        ], true),
    ],
    [
        'label'  => 'Add Equipment',
        'href'   => 'add_equipment.php',
        'icon'   => 'bi-plus-circle',
        'active' => $currentPage === 'add_equipment.php',
    ],
    [
        'label'  => 'Categories',
        'href'   => 'categories.php',
        'icon'   => 'bi-tags',
        'active' => $currentPage === 'categories.php',
    ],
    [
        'label'  => 'Reports',
        'href'   => 'reports.php',
        'icon'   => 'bi-bar-chart-line',
        'active' => $currentPage === 'reports.php',
    ],
    [
        'label'  => 'Scan QR Code',
        'href'   => 'scan_qr.php',
        'icon'   => 'bi-qr-code-scan',
        'active' => $currentPage === 'scan_qr.php',
    ],
    [
        'label'  => 'Administrator Profile',
        'href'   => 'profile.php',
        'icon'   => 'bi-person-gear',
        'active' => $currentPage === 'profile.php',
    ],
];
?>

<!-- Desktop & Tablet Sidebar (hidden on extra-small screens; mobile uses top navbar toggle) -->
<aside class="col-md-3 col-lg-2 bg-white border-end shadow-sm px-0 py-3 d-none d-md-block sidebar-panel">
    <div class="px-3 mb-3">
        <span class="text-uppercase text-muted fw-semibold small">Admin Menu</span>
    </div>

    <nav aria-label="Sidebar navigation">
        <ul class="nav nav-pills flex-column px-2 gap-1">
            <?php foreach ($sidebarItems as $item): ?>
                <?php
                $isActive = (bool) $item['active'];
                $linkClasses = $isActive
                    ? 'nav-link active d-flex align-items-center fw-semibold'
                    : 'nav-link text-dark d-flex align-items-center sidebar-link';
                ?>
                <li class="nav-item">
                    <a class="<?= htmlspecialchars($linkClasses, ENT_QUOTES, 'UTF-8') ?>"
                       href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>"
                       <?= $isActive ? 'aria-current="page"' : '' ?>>
                        <i class="bi <?= htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8') ?> me-2" aria-hidden="true"></i>
                        <span><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <hr class="mx-3 my-3">

        <ul class="nav nav-pills flex-column px-2">
            <li class="nav-item">
                <form method="POST" action="logout.php" class="m-0">
                    <?= csrfField() ?>
                    <button type="submit"
                            class="nav-link text-danger d-flex align-items-center sidebar-link w-100 border-0 bg-transparent text-start">
                        <i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>
                        <span>Logout</span>
                    </button>
                </form>
            </li>
        </ul>
    </nav>
</aside>

<!-- Main Page Content Area (closed in includes/footer.php) -->
<main class="col-md-9 col-lg-10 px-3 px-md-4 py-4">
    <?php if (!empty($flashSuccess)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill me-2" aria-hidden="true"></i>
            <?= htmlspecialchars((string) $flashSuccess, ENT_QUOTES, 'UTF-8') ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($flashError)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>
            <?= htmlspecialchars((string) $flashError, ENT_QUOTES, 'UTF-8') ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>
