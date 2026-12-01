<?php
declare(strict_types=1);

/**
 * Administrator Dashboard (Tabler UI — Milestone 2)
 *
 * File: dashboard.php
 * Displays live active-inventory metrics (`archived_at IS NULL`) including
 * total records, total & available physical units, derived availability breakdown,
 * department & category summaries, and recent equipment records.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
requireAdminLogin();

require_once __DIR__ . '/config/database.php';

$stats = [
    'active_records'   => 0,
    'total_units'      => 0,
    'available_units'  => 0,
    'available_items'  => 0,
    'attention_items'  => 0, // Low Stock + All Borrowed
    'low_stock_items'  => 0,
    'borrowed_items'   => 0,
    'maintenance_items'=> 0, // Needs Repair
    'archived_records' => 0,
    'total_categories' => 0,
    'total_departments'=> 0,
    'total_locations'  => 0,
];
$recentEquipment = [];
$departmentSummary = [];
$categorySummary = [];
$dashboardError = '';

$availCaseSql = getAvailabilitySqlCase('e');

try {
    // 1. Fetch live active inventory counts, quantities, and derived availability breakdown
    $statsStmt = $pdo->query(
        "SELECT
            COUNT(*) AS active_records,
            COALESCE(SUM(e.total_qty), 0) AS total_units,
            COALESCE(SUM(e.available_qty), 0) AS available_units,
            COALESCE(SUM(CASE WHEN ({$availCaseSql}) = 'Available' THEN 1 ELSE 0 END), 0) AS available_items,
            COALESCE(SUM(CASE WHEN ({$availCaseSql}) = 'Low Stock' THEN 1 ELSE 0 END), 0) AS low_stock_items,
            COALESCE(SUM(CASE WHEN ({$availCaseSql}) = 'All Borrowed' THEN 1 ELSE 0 END), 0) AS borrowed_items,
            COALESCE(SUM(CASE WHEN ({$availCaseSql}) = 'Maintenance' THEN 1 ELSE 0 END), 0) AS maintenance_items
         FROM equipment_records e
         WHERE e.archived_at IS NULL"
    );
    $row = $statsStmt->fetch();
    if ($row) {
        $stats['active_records']    = (int) $row['active_records'];
        $stats['total_units']       = (int) $row['total_units'];
        $stats['available_units']   = (int) $row['available_units'];
        $stats['available_items']   = (int) $row['available_items'];
        $stats['low_stock_items']   = (int) $row['low_stock_items'];
        $stats['borrowed_items']    = (int) $row['borrowed_items'];
        $stats['attention_items']   = $stats['low_stock_items'] + $stats['borrowed_items'];
        $stats['maintenance_items'] = (int) $row['maintenance_items'];
    }

    // 2. Reference entity counts & archived count
    $stats['archived_records']  = (int) $pdo->query('SELECT COUNT(*) FROM equipment_records WHERE archived_at IS NOT NULL')->fetchColumn();
    $stats['total_categories']  = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    $stats['total_departments'] = (int) $pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn();
    $stats['total_locations']   = (int) $pdo->query('SELECT COUNT(*) FROM locations')->fetchColumn();

    // 3. Fetch 5 most recent active equipment records
    $recentStmt = $pdo->query(
        'SELECT e.id, e.asset_tag, e.name, e.total_qty, e.available_qty, e.condition_status,
                c.name AS category_name,
                d.code AS department_code,
                l.building, l.room, l.storage_area
         FROM equipment_records e
         INNER JOIN categories c ON e.category_id = c.id
         INNER JOIN departments d ON e.department_id = d.id
         INNER JOIN locations l ON e.location_id = l.id
         WHERE e.archived_at IS NULL
         ORDER BY e.created_at DESC, e.id DESC
         LIMIT 5'
    );
    $recentEquipment = $recentStmt->fetchAll();

    // 4. Active equipment count per department
    $deptSummaryStmt = $pdo->query(
        'SELECT d.id, d.code, d.name,
                COALESCE(SUM(CASE WHEN e.archived_at IS NULL THEN 1 ELSE 0 END), 0) AS item_count
         FROM departments d
         LEFT JOIN equipment_records e ON e.department_id = d.id
         GROUP BY d.id, d.code, d.name
         ORDER BY d.name ASC'
    );
    $departmentSummary = $deptSummaryStmt->fetchAll();

    // 5. Active equipment count per category
    $catSummaryStmt = $pdo->query(
        'SELECT c.id, c.name,
                COALESCE(SUM(CASE WHEN e.archived_at IS NULL THEN 1 ELSE 0 END), 0) AS item_count
         FROM categories c
         LEFT JOIN equipment_records e ON e.category_id = c.id
         GROUP BY c.id, c.name
         ORDER BY c.name ASC'
    );
    $categorySummary = $catSummaryStmt->fetchAll();
} catch (PDOException $e) {
    error_log('Dashboard query error: ' . $e->getMessage());
    $dashboardError = 'Unable to load dashboard statistics right now.';
}

$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Overview</div>
                <h2 class="page-title">Dashboard</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="scan_qr.php" class="btn">
                        <i class="ti ti-qrcode icon me-1" aria-hidden="true"></i>
                        Scan QR Code
                    </a>
                    <a href="add_equipment.php" class="btn btn-primary">
                        <i class="ti ti-plus icon me-1" aria-hidden="true"></i>
                        Add Equipment
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <?php if ($dashboardError !== ''): ?>
            <div class="alert alert-danger mb-3" role="alert">
                <div class="d-flex align-items-center">
                    <i class="ti ti-alert-triangle icon alert-icon" aria-hidden="true"></i>
                    <div><?= e($dashboardError) ?></div>
                </div>
            </div>
        <?php endif; ?>

        <!-- KPI Statistic Cards -->
        <div class="row row-deck row-cards mb-3">
            <div class="col-sm-6 col-lg-3">
                <div class="card card-sm">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-auto">
                                <span class="bg-primary text-white avatar">
                                    <i class="ti ti-packages icon" aria-hidden="true"></i>
                                </span>
                            </div>
                            <div class="col">
                                <div class="text-secondary small text-uppercase fw-semibold">Active Equipment</div>
                                <div class="h2 mb-0 fw-bold"><?= $stats['active_records'] ?></div>
                                <div class="text-secondary small">
                                    <?= $stats['total_units'] ?> total unit<?= $stats['total_units'] === 1 ? '' : 's' ?>
                                    &middot; <?= $stats['total_departments'] ?> depts
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-lg-3">
                <div class="card card-sm">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-auto">
                                <span class="bg-green-lt avatar">
                                    <i class="ti ti-circle-check icon" aria-hidden="true"></i>
                                </span>
                            </div>
                            <div class="col">
                                <div class="text-secondary small text-uppercase fw-semibold">Available</div>
                                <div class="h2 mb-0 fw-bold"><?= $stats['available_items'] ?></div>
                                <div class="text-secondary small">
                                    <?= $stats['available_units'] ?> unit<?= $stats['available_units'] === 1 ? '' : 's' ?> on hand
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-lg-3">
                <div class="card card-sm">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-auto">
                                <span class="bg-orange-lt avatar">
                                    <i class="ti ti-alert-circle icon" aria-hidden="true"></i>
                                </span>
                            </div>
                            <div class="col">
                                <div class="text-secondary small text-uppercase fw-semibold">Low / All Borrowed</div>
                                <div class="h2 mb-0 fw-bold"><?= $stats['attention_items'] ?></div>
                                <div class="text-secondary small">
                                    <?= $stats['low_stock_items'] ?> low stock &middot; <?= $stats['borrowed_items'] ?> all out
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-sm-6 col-lg-3">
                <div class="card card-sm">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-auto">
                                <span class="bg-red-lt avatar">
                                    <i class="ti ti-tool icon" aria-hidden="true"></i>
                                </span>
                            </div>
                            <div class="col">
                                <div class="text-secondary small text-uppercase fw-semibold">Maintenance</div>
                                <div class="h2 mb-0 fw-bold"><?= $stats['maintenance_items'] ?></div>
                                <div class="text-secondary small">
                                    <?= $stats['archived_records'] ?> archived record<?= $stats['archived_records'] === 1 ? '' : 's' ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Equipment & Department / Category Summaries -->
        <div class="row row-cards">
            <div class="col-12 col-lg-8">
                <div class="card h-100">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-clock icon me-2 text-primary" aria-hidden="true"></i>
                            Recent Active Equipment
                        </h3>
                        <div class="card-actions">
                            <a href="equipment.php" class="btn btn-sm btn-outline-primary">View All</a>
                        </div>
                    </div>

                    <?php if (empty($recentEquipment)): ?>
                        <div class="card-body">
                            <div class="empty">
                                <div class="empty-icon">
                                    <i class="ti ti-inbox icon" aria-hidden="true"></i>
                                </div>
                                <p class="empty-title">No active equipment records found</p>
                                <p class="empty-subtitle text-secondary">
                                    Register equipment items or restore archived records to populate your inventory.
                                </p>
                                <div class="empty-action">
                                    <a href="add_equipment.php" class="btn btn-primary">
                                        <i class="ti ti-plus icon me-1" aria-hidden="true"></i>
                                        Add Equipment
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-vcenter table-hover card-table">
                                <thead>
                                    <tr>
                                        <th>Asset Tag</th>
                                        <th>Equipment</th>
                                        <th>Location</th>
                                        <th class="text-center">Qty</th>
                                        <th>Availability</th>
                                        <th class="w-1"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentEquipment as $item): ?>
                                        <?php
                                        $avail = deriveAvailabilityStatus(
                                            (string) $item['condition_status'],
                                            (int) $item['total_qty'],
                                            (int) $item['available_qty']
                                        );
                                        ?>
                                        <tr>
                                            <td>
                                                <span class="asset-tag-pill"><?= e((string) $item['asset_tag']) ?></span>
                                            </td>
                                            <td>
                                                <div class="fw-medium"><?= e((string) $item['name']) ?></div>
                                                <div class="text-secondary small">
                                                    <span class="badge bg-azure-lt me-1"><?= e((string) $item['department_code']) ?></span>
                                                    <?= e((string) $item['category_name']) ?>
                                                </div>
                                            </td>
                                            <td class="text-secondary small">
                                                <?= e(formatStructuredLocation(
                                                    (string) $item['building'],
                                                    (string) $item['room'],
                                                    (string) $item['storage_area']
                                                )) ?>
                                            </td>
                                            <td class="text-center">
                                                <span class="fw-semibold"><?= (int) $item['available_qty'] ?></span>
                                                <span class="text-secondary">/ <?= (int) $item['total_qty'] ?></span>
                                            </td>
                                            <td>
                                                <span class="badge <?= e(getAvailabilityBadgeClass($avail)) ?>">
                                                    <?= e($avail) ?>
                                                </span>
                                            </td>
                                            <td class="text-end">
                                                <a href="view_equipment.php?id=<?= (int) $item['id'] ?>"
                                                   class="btn btn-sm btn-ghost-primary">
                                                    View
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-12 col-lg-4">
                <div class="card mb-3">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-building icon me-2 text-primary" aria-hidden="true"></i>
                            Departments
                            <span class="badge bg-blue-lt ms-1"><?= $stats['total_departments'] ?></span>
                        </h3>
                        <div class="card-actions">
                            <a href="departments.php" class="btn btn-sm">Manage</a>
                        </div>
                    </div>
                    <?php if (empty($departmentSummary)): ?>
                        <div class="card-body text-secondary small">No departments configured.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-vcenter table-hover card-table">
                                <tbody>
                                    <?php foreach ($departmentSummary as $dept): ?>
                                        <tr>
                                            <td>
                                                <a href="equipment.php?department_id=<?= (int) $dept['id'] ?>"
                                                   class="text-reset text-decoration-none d-flex align-items-center gap-2">
                                                    <span class="badge bg-azure-lt"><?= e((string) $dept['code']) ?></span>
                                                    <span class="fw-medium"><?= e((string) $dept['name']) ?></span>
                                                </a>
                                            </td>
                                            <td class="text-end">
                                                <span class="badge bg-blue-lt"><?= (int) $dept['item_count'] ?></span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-category icon me-2 text-primary" aria-hidden="true"></i>
                            Categories
                            <span class="badge bg-blue-lt ms-1"><?= $stats['total_categories'] ?></span>
                        </h3>
                        <div class="card-actions">
                            <a href="categories.php" class="btn btn-sm">Manage</a>
                        </div>
                    </div>
                    <?php if (empty($categorySummary)): ?>
                        <div class="card-body text-secondary small">No categories configured.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-vcenter table-hover card-table">
                                <tbody>
                                    <?php foreach ($categorySummary as $cat): ?>
                                        <tr>
                                            <td>
                                                <a href="equipment.php?category_id=<?= (int) $cat['id'] ?>"
                                                   class="text-reset fw-medium text-decoration-none">
                                                    <?= e((string) $cat['name']) ?>
                                                </a>
                                            </td>
                                            <td class="text-end">
                                                <span class="badge bg-blue-lt"><?= (int) $cat['item_count'] ?></span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
