<?php
declare(strict_types=1);

/**
 * Shared Dark Vertical Sidebar & Top Header Bar (Tabler UI — Role-Aware)
 *
 * File: includes/sidebar.php
 * Renders the responsive dark `.navbar-vertical` with grouped navigation filtered
 * by the authenticated user's role (`Administrator`, `Staff`, `Student`),
 * renders the desktop top `.navbar`, opens `<main class="page-wrapper">`,
 * and displays session flash alerts.
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

$layoutHasSidebar = true;
$currentPage = $currentPage ?? basename($_SERVER['PHP_SELF'] ?? '');
$adminUsername = $adminUsername ?? '';
$adminFullName = $adminFullName ?? $adminUsername;
$adminRoleLabel = $adminRoleLabel ?? getCurrentUserRole();
$adminInitials = $adminInitials ?? getAdminInitials($adminFullName);
$isStaffOrAdminUser = isStaffOrAdmin();
$isAdminUser = hasRole(['Administrator']);

$sidebarGroups = [
    'Overview' => [
        [
            'label'  => 'Dashboard',
            'href'   => 'dashboard.php',
            'icon'   => 'ti-layout-dashboard',
            'active' => $currentPage === 'dashboard.php',
            'show'   => true,
        ],
    ],
    'Borrowing & Returns' => [
        [
            'label'  => 'My Borrowing Requests',
            'href'   => 'my_borrowings.php',
            'icon'   => 'ti-clipboard-list',
            'active' => $currentPage === 'my_borrowings.php',
            'show'   => true,
        ],
        [
            'label'  => 'Submit Request',
            'href'   => 'submit_borrowing.php',
            'icon'   => 'ti-file-plus',
            'active' => $currentPage === 'submit_borrowing.php',
            'show'   => true,
        ],
        [
            'label'  => 'Borrowing Management',
            'href'   => 'manage_borrowings.php',
            'icon'   => 'ti-checks',
            'active' => in_array($currentPage, ['manage_borrowings.php', 'view_borrowing.php'], true),
            'show'   => $isStaffOrAdminUser,
        ],
        [
            'label'  => 'Equipment Release',
            'href'   => 'release_equipment.php',
            'icon'   => 'ti-package-export',
            'active' => $currentPage === 'release_equipment.php',
            'show'   => $isStaffOrAdminUser,
        ],
        [
            'label'  => 'Returns Management',
            'href'   => 'returns.php',
            'icon'   => 'ti-package-import',
            'active' => $currentPage === 'returns.php',
            'show'   => $isStaffOrAdminUser,
        ],
        [
            'label'  => 'Borrowing History',
            'href'   => 'borrowing_history.php',
            'icon'   => 'ti-history',
            'active' => $currentPage === 'borrowing_history.php',
            'show'   => true,
        ],
    ],
    'Inventory Management' => [
        [
            'label'  => 'Equipment Records',
            'href'   => 'equipment.php',
            'icon'   => 'ti-packages',
            'active' => in_array($currentPage, [
                'equipment.php',
                'view_equipment.php',
                'edit_equipment.php',
                'delete_equipment.php',
            ], true),
            'show'   => true,
        ],
        [
            'label'  => 'Add Equipment',
            'href'   => 'add_equipment.php',
            'icon'   => 'ti-circle-plus',
            'active' => $currentPage === 'add_equipment.php',
            'show'   => $isStaffOrAdminUser,
        ],
        [
            'label'  => 'Archived Equipment',
            'href'   => 'archived_equipment.php',
            'icon'   => 'ti-archive',
            'active' => $currentPage === 'archived_equipment.php',
            'show'   => $isStaffOrAdminUser,
        ],
        [
            'label'  => 'Maintenance',
            'href'   => 'maintenance.php',
            'icon'   => 'ti-tool',
            'active' => $currentPage === 'maintenance.php',
            'show'   => $isStaffOrAdminUser,
        ],
        [
            'label'  => 'Categories',
            'href'   => 'categories.php',
            'icon'   => 'ti-category',
            'active' => $currentPage === 'categories.php',
            'show'   => $isStaffOrAdminUser,
        ],
        [
            'label'  => 'Departments',
            'href'   => 'departments.php',
            'icon'   => 'ti-building',
            'active' => $currentPage === 'departments.php',
            'show'   => $isStaffOrAdminUser,
        ],
        [
            'label'  => 'Locations',
            'href'   => 'locations.php',
            'icon'   => 'ti-map-pin',
            'active' => $currentPage === 'locations.php',
            'show'   => $isStaffOrAdminUser,
        ],
        [
            'label'  => 'Scan QR Code',
            'href'   => 'scan_qr.php',
            'icon'   => 'ti-qrcode',
            'active' => $currentPage === 'scan_qr.php',
            'show'   => true,
        ],
    ],
    'Analytics & Account' => [
        [
            'label'  => 'Reports',
            'href'   => 'reports.php',
            'icon'   => 'ti-chart-bar',
            'active' => $currentPage === 'reports.php',
            'show'   => $isStaffOrAdminUser,
        ],
        [
            'label'  => 'User Management',
            'href'   => 'users.php',
            'icon'   => 'ti-users',
            'active' => $currentPage === 'users.php',
            'show'   => $isAdminUser,
        ],
        [
            'label'  => 'Activity Logs',
            'href'   => 'activity_logs.php',
            'icon'   => 'ti-list-details',
            'active' => $currentPage === 'activity_logs.php',
            'show'   => $isAdminUser,
        ],
        [
            'label'  => 'My Profile',
            'href'   => 'profile.php',
            'icon'   => 'ti-user-cog',
            'active' => $currentPage === 'profile.php',
            'show'   => true,
        ],
    ],
];
?>
<!-- Dark Vertical Sidebar (Tabler .navbar-vertical) -->
<aside class="navbar navbar-vertical navbar-expand-lg d-print-none" data-bs-theme="dark">
    <div class="container-fluid">
        <!-- Mobile Sidebar Collapse Toggle (< lg) -->
        <button class="navbar-toggler"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#sidebar-menu"
                aria-controls="sidebar-menu"
                aria-expanded="false"
                aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <!-- Institutional System Brand -->
        <h1 class="navbar-brand navbar-brand-autodark">
            <a href="dashboard.php" class="d-inline-flex align-items-center gap-2 text-decoration-none">
                <span class="avatar avatar-xs bg-primary text-white rounded">
                    <i class="ti ti-devices-pc" aria-hidden="true"></i>
                </span>
                <span class="fs-3 fw-semibold">Equipment Inventory</span>
            </a>
        </h1>

        <!-- Mobile-Only User Menu (< lg; desktop uses top navbar) -->
        <div class="navbar-nav flex-row d-lg-none">
            <div class="nav-item dropdown">
                <a href="#"
                   class="nav-link d-flex lh-1 text-reset p-0"
                   data-bs-toggle="dropdown"
                   aria-label="Open user menu"
                   aria-expanded="false">
                    <span class="avatar avatar-sm bg-blue-lt text-blue fw-semibold">
                        <?= e($adminInitials) ?>
                    </span>
                </a>
                <div class="dropdown-menu dropdown-menu-end dropdown-menu-arrow" data-bs-theme="light">
                    <div class="dropdown-header">
                        <div class="fw-semibold text-body"><?= e($adminFullName) ?></div>
                        <div class="small text-secondary">@<?= e($adminUsername) ?> &middot; <?= e($adminRoleLabel) ?></div>
                    </div>
                    <a href="profile.php" class="dropdown-item">
                        <i class="ti ti-user-cog icon dropdown-item-icon" aria-hidden="true"></i>
                        My Profile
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
        </div>

        <!-- Grouped Vertical Navigation Menu -->
        <div class="collapse navbar-collapse" id="sidebar-menu">
            <ul class="navbar-nav pt-lg-3">
                <?php foreach ($sidebarGroups as $groupTitle => $items): ?>
                    <?php
                    $visibleItems = array_filter($items, static fn(array $i): bool => !empty($i['show']));
                    if (empty($visibleItems)) {
                        continue;
                    }
                    ?>
                    <li class="nav-item cei-nav-group-label mt-2 mb-1 px-3">
                        <span class="text-uppercase text-secondary fw-bold small"><?= e($groupTitle) ?></span>
                    </li>
                    <?php foreach ($visibleItems as $item): ?>
                        <?php $isActive = (bool) $item['active']; ?>
                        <li class="nav-item <?= $isActive ? 'active' : '' ?>">
                            <a class="nav-link <?= $isActive ? 'active fw-semibold' : '' ?>"
                               href="<?= e($item['href']) ?>"
                               <?= $isActive ? 'aria-current="page"' : '' ?>>
                                <span class="nav-link-icon d-md-none d-lg-inline-block">
                                    <i class="ti <?= e($item['icon']) ?> icon" aria-hidden="true"></i>
                                </span>
                                <span class="nav-link-title"><?= e($item['label']) ?></span>
                            </a>
                        </li>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </ul>

            <div class="mt-auto pt-3 pb-2 px-2 border-top border-secondary-subtle d-lg-block">
                <form method="POST" action="logout.php" class="m-0">
                    <?= csrfField() ?>
                    <button type="submit"
                            class="nav-link text-danger w-100 border-0 bg-transparent text-start d-flex align-items-center">
                        <span class="nav-link-icon d-md-none d-lg-inline-block text-danger">
                            <i class="ti ti-logout icon" aria-hidden="true"></i>
                        </span>
                        <span class="nav-link-title">Logout</span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</aside>

<?php
if (function_exists('renderTopNavbar')) {
    renderTopNavbar($adminFullName, $adminUsername, $adminRoleLabel, $adminInitials);
}
?>

<!-- Main Page Wrapper (closed in includes/footer.php) -->
<main id="main-content" class="page-wrapper">
    <?php if (!empty($flashSuccess) || !empty($flashError)): ?>
        <div class="container-xl mt-3 d-print-none">
            <?php if (!empty($flashSuccess)): ?>
                <div class="alert alert-success alert-important alert-dismissible" role="alert">
                    <div class="d-flex align-items-center">
                        <i class="ti ti-circle-check icon me-2" aria-hidden="true"></i>
                        <div><?= e((string) $flashSuccess) ?></div>
                    </div>
                    <a class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></a>
                </div>
            <?php endif; ?>

            <?php if (!empty($flashError)): ?>
                <div class="alert alert-danger alert-important alert-dismissible" role="alert">
                    <div class="d-flex align-items-center">
                        <i class="ti ti-alert-triangle icon me-2" aria-hidden="true"></i>
                        <div><?= e((string) $flashError) ?></div>
                    </div>
                    <a class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></a>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
