<?php
declare(strict_types=1);

/**
 * Role-Aware Dashboard (Tabler UI — Milestone 3)
 *
 * File: dashboard.php
 * Displays live active-inventory KPIs and borrowing/overdue counters from
 * actual database records. Staff & Administrators see institutional inventory
 * and borrowing/overdue queues; Students see their own request & overdue summary.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
requireAdminLogin();

require_once __DIR__ . '/config/database.php';

$currentUserId = getCurrentUserId();
$isStaffAdmin = isStaffOrAdmin();

$stats = [
    'active_records'     => 0,
    'total_units'        => 0,
    'available_units'    => 0,
    'available_items'    => 0,
    'attention_items'    => 0,
    'low_stock_items'    => 0,
    'borrowed_items'     => 0,
    'maintenance_items'  => 0,
    'archived_records'   => 0,
    'total_categories'   => 0,
    'total_departments'  => 0,
    'total_locations'    => 0,
    'br_pending'         => 0,
    'br_approved'        => 0,
    'br_active_out'      => 0,
    'br_overdue'         => 0,
];
$recentEquipment = [];
$departmentSummary = [];
$categorySummary = [];
$overdueBorrowings = [];
$myRecentRequests = [];
$dashboardError = '';

$availCaseSql = getAvailabilitySqlCase('e');
$borrowStatusSql = getBorrowingStatusSqlCase('br');

try {
    // 1. Live active inventory statistics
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

    $stats['archived_records']  = (int) $pdo->query('SELECT COUNT(*) FROM equipment_records WHERE archived_at IS NOT NULL')->fetchColumn();
    $stats['total_categories']  = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    $stats['total_departments'] = (int) $pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn();
    $stats['total_locations']   = (int) $pdo->query('SELECT COUNT(*) FROM locations')->fetchColumn();

    // 2. Live Borrowing & Overdue Counters (scoped to all for Staff/Admin, or own for Student)
    $brCountSql = "SELECT
            COALESCE(SUM(CASE WHEN ({$borrowStatusSql}) = 'Pending' THEN 1 ELSE 0 END), 0) AS br_pending,
            COALESCE(SUM(CASE WHEN ({$borrowStatusSql}) = 'Approved' THEN 1 ELSE 0 END), 0) AS br_approved,
            COALESCE(SUM(CASE WHEN ({$borrowStatusSql}) IN ('Released', 'Partially Returned', 'Overdue') THEN 1 ELSE 0 END), 0) AS br_active_out,
            COALESCE(SUM(CASE WHEN ({$borrowStatusSql}) = 'Overdue' THEN 1 ELSE 0 END), 0) AS br_overdue
         FROM borrowing_requests br"
        . ($isStaffAdmin ? '' : ' WHERE br.borrower_id = :uid');
    $brCntStmt = $pdo->prepare($brCountSql);
    if (!$isStaffAdmin) {
        $brCntStmt->execute([':uid' => $currentUserId]);
    } else {
        $brCntStmt->execute();
    }
    $brRow = $brCntStmt->fetch();
    if ($brRow) {
        $stats['br_pending']    = (int) $brRow['br_pending'];
        $stats['br_approved']   = (int) $brRow['br_approved'];
        $stats['br_active_out'] = (int) $brRow['br_active_out'];
        $stats['br_overdue']    = (int) $brRow['br_overdue'];
    }

    // 3. Overdue Borrowing Records (automatically derived from expected_return_date < CURDATE())
    $overdueSql = "SELECT br.id, br.reference_no, br.released_qty,
                          br.returned_good_qty, br.returned_damaged_qty, br.returned_incomplete_qty,
                          br.expected_return_date,
                          b.full_name AS borrower_name, b.username AS borrower_username,
                          e.asset_tag, e.name AS equipment_name
                   FROM borrowing_requests br
                   INNER JOIN admins b ON br.borrower_id = b.id
                   INNER JOIN equipment_records e ON br.equipment_id = e.id
                   WHERE ({$borrowStatusSql}) = 'Overdue'"
                 . ($isStaffAdmin ? '' : ' AND br.borrower_id = :uid')
                 . ' ORDER BY br.expected_return_date ASC LIMIT 5';
    $overdueStmt = $pdo->prepare($overdueSql);
    if (!$isStaffAdmin) {
        $overdueStmt->execute([':uid' => $currentUserId]);
    } else {
        $overdueStmt->execute();
    }
    $overdueBorrowings = $overdueStmt->fetchAll();

    if ($isStaffAdmin) {
        // 4a. Recent active equipment + Dept/Category summaries for Staff/Admin
        $recentEquipment = $pdo->query(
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
        )->fetchAll();

        $departmentSummary = $pdo->query(
            'SELECT d.id, d.code, d.name,
                    COALESCE(SUM(CASE WHEN e.archived_at IS NULL THEN 1 ELSE 0 END), 0) AS item_count
             FROM departments d
             LEFT JOIN equipment_records e ON e.department_id = d.id
             GROUP BY d.id, d.code, d.name
             ORDER BY d.name ASC'
        )->fetchAll();

        $categorySummary = $pdo->query(
            'SELECT c.id, c.name,
                    COALESCE(SUM(CASE WHEN e.archived_at IS NULL THEN 1 ELSE 0 END), 0) AS item_count
             FROM categories c
             LEFT JOIN equipment_records e ON e.category_id = c.id
             GROUP BY c.id, c.name
             ORDER BY c.name ASC'
        )->fetchAll();
    } else {
        // 4b. Student view: own recent borrowing requests
        $myReqStmt = $pdo->prepare(
            "SELECT br.id, br.reference_no, br.requested_qty, br.released_qty,
                    br.returned_good_qty, br.returned_damaged_qty, br.returned_incomplete_qty,
                    br.borrow_date, br.expected_return_date,
                    ({$borrowStatusSql}) AS display_status,
                    e.asset_tag, e.name AS equipment_name
             FROM borrowing_requests br
             INNER JOIN equipment_records e ON br.equipment_id = e.id
             WHERE br.borrower_id = :uid
             ORDER BY br.created_at DESC, br.id DESC
             LIMIT 5"
        );
        $myReqStmt->execute([':uid' => $currentUserId]);
        $myRecentRequests = $myReqStmt->fetchAll();
    }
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
                    <a href="submit_borrowing.php" class="btn <?= $isStaffAdmin ? '' : 'btn-primary' ?>">
                        <i class="ti ti-file-plus icon me-1" aria-hidden="true"></i>
                        Submit Borrowing Request
                    </a>
                    <?php if ($isStaffAdmin): ?>
                        <a href="add_equipment.php" class="btn btn-primary">
                            <i class="ti ti-plus icon me-1" aria-hidden="true"></i>
                            Add Equipment
                        </a>
                    <?php endif; ?>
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

        <?php if ($isStaffAdmin): ?>
            <!-- Inventory KPI Row (Staff & Administrator) -->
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

            <!-- Borrowing & Overdue Counters Row -->
            <div class="row row-deck row-cards mb-3">
                <div class="col-6 col-lg-3">
                    <a href="manage_borrowings.php?status=Pending" class="card card-sm text-decoration-none text-reset">
                        <div class="card-body d-flex align-items-center justify-content-between">
                            <div>
                                <div class="subheader">Pending Requests</div>
                                <div class="h2 mb-0 text-yellow"><?= $stats['br_pending'] ?></div>
                            </div>
                            <span class="bg-yellow-lt avatar"><i class="ti ti-hourglass icon" aria-hidden="true"></i></span>
                        </div>
                    </a>
                </div>
                <div class="col-6 col-lg-3">
                    <a href="release_equipment.php" class="card card-sm text-decoration-none text-reset">
                        <div class="card-body d-flex align-items-center justify-content-between">
                            <div>
                                <div class="subheader">Ready for Release</div>
                                <div class="h2 mb-0 text-azure"><?= $stats['br_approved'] ?></div>
                            </div>
                            <span class="bg-azure-lt avatar"><i class="ti ti-package-export icon" aria-hidden="true"></i></span>
                        </div>
                    </a>
                </div>
                <div class="col-6 col-lg-3">
                    <a href="returns.php" class="card card-sm text-decoration-none text-reset">
                        <div class="card-body d-flex align-items-center justify-content-between">
                            <div>
                                <div class="subheader">Active Borrowed</div>
                                <div class="h2 mb-0 text-blue"><?= $stats['br_active_out'] ?></div>
                            </div>
                            <span class="bg-blue-lt avatar"><i class="ti ti-arrows-exchange icon" aria-hidden="true"></i></span>
                        </div>
                    </a>
                </div>
                <div class="col-6 col-lg-3">
                    <a href="manage_borrowings.php?status=Overdue" class="card card-sm text-decoration-none text-reset">
                        <div class="card-body d-flex align-items-center justify-content-between">
                            <div>
                                <div class="subheader">Overdue Loans</div>
                                <div class="h2 mb-0 text-red"><?= $stats['br_overdue'] ?></div>
                            </div>
                            <span class="bg-red-lt avatar"><i class="ti ti-clock-exclamation icon" aria-hidden="true"></i></span>
                        </div>
                    </a>
                </div>
            </div>
        <?php else: ?>
            <!-- Student Role Summary Row -->
            <div class="row row-deck row-cards mb-3">
                <div class="col-6 col-lg-3">
                    <a href="my_borrowings.php?status=Pending" class="card card-sm text-decoration-none text-reset">
                        <div class="card-body">
                            <div class="subheader">My Pending</div>
                            <div class="h1 mb-0 mt-1 text-yellow"><?= $stats['br_pending'] ?></div>
                        </div>
                    </a>
                </div>
                <div class="col-6 col-lg-3">
                    <a href="my_borrowings.php?status=Approved" class="card card-sm text-decoration-none text-reset">
                        <div class="card-body">
                            <div class="subheader">Approved</div>
                            <div class="h1 mb-0 mt-1 text-azure"><?= $stats['br_approved'] ?></div>
                        </div>
                    </a>
                </div>
                <div class="col-6 col-lg-3">
                    <a href="my_borrowings.php?status=Released" class="card card-sm text-decoration-none text-reset">
                        <div class="card-body">
                            <div class="subheader">Currently Borrowed</div>
                            <div class="h1 mb-0 mt-1 text-blue"><?= $stats['br_active_out'] ?></div>
                        </div>
                    </a>
                </div>
                <div class="col-6 col-lg-3">
                    <a href="my_borrowings.php?status=Overdue" class="card card-sm text-decoration-none text-reset">
                        <div class="card-body">
                            <div class="subheader">My Overdue</div>
                            <div class="h1 mb-0 mt-1 text-red"><?= $stats['br_overdue'] ?></div>
                        </div>
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <!-- Overdue Alert Table (shown whenever real overdue records exist) -->
        <?php if (!empty($overdueBorrowings)): ?>
            <div class="card mb-3">
                <div class="card-status-top bg-danger"></div>
                <div class="card-header">
                    <h3 class="card-title text-danger">
                        <i class="ti ti-clock-exclamation icon me-2 text-danger" aria-hidden="true"></i>
                        Overdue Equipment Loans (<?= $stats['br_overdue'] ?>)
                    </h3>
                    <div class="card-actions">
                        <a href="<?= $isStaffAdmin ? 'returns.php' : 'my_borrowings.php?status=Overdue' ?>" class="btn btn-sm btn-outline-danger">
                            <?= $isStaffAdmin ? 'Process Returns' : 'View All' ?>
                        </a>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-vcenter table-hover card-table">
                        <thead>
                            <tr>
                                <th>Reference #</th>
                                <?php if ($isStaffAdmin): ?>
                                    <th>Borrower</th>
                                <?php endif; ?>
                                <th>Equipment</th>
                                <th class="text-center">Outstanding</th>
                                <th>Expected Return</th>
                                <th class="w-1 text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($overdueBorrowings as $ov): ?>
                                <?php
                                $ovRet = (int) $ov['returned_good_qty'] + (int) $ov['returned_damaged_qty'] + (int) $ov['returned_incomplete_qty'];
                                $ovOut = max(0, (int) $ov['released_qty'] - $ovRet);
                                ?>
                                <tr>
                                    <td><span class="asset-tag-pill"><?= e((string) $ov['reference_no']) ?></span></td>
                                    <?php if ($isStaffAdmin): ?>
                                        <td class="fw-medium"><?= e((string) ($ov['borrower_name'] ?: $ov['borrower_username'])) ?></td>
                                    <?php endif; ?>
                                    <td><?= e((string) $ov['asset_tag'] . ' — ' . (string) $ov['equipment_name']) ?></td>
                                    <td class="text-center fw-bold text-danger"><?= $ovOut ?></td>
                                    <td class="text-danger fw-semibold"><?= e((string) $ov['expected_return_date']) ?></td>
                                    <td class="text-end">
                                        <a href="<?= $isStaffAdmin ? 'returns.php?id=' . (int) $ov['id'] : 'view_borrowing.php?id=' . (int) $ov['id'] ?>"
                                           class="btn btn-sm btn-outline-danger">
                                            <?= $isStaffAdmin ? 'Receive Return' : 'Details' ?>
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($isStaffAdmin): ?>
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
        <?php else: ?>
            <!-- Student Recent Borrowing Requests -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="ti ti-clipboard-list icon me-2 text-primary" aria-hidden="true"></i>
                        My Recent Borrowing Requests
                    </h3>
                    <div class="card-actions">
                        <a href="my_borrowings.php" class="btn btn-sm btn-outline-primary">View All</a>
                    </div>
                </div>
                <?php if (empty($myRecentRequests)): ?>
                    <div class="card-body">
                        <div class="empty py-4">
                            <div class="empty-icon">
                                <i class="ti ti-clipboard-plus icon" aria-hidden="true"></i>
                            </div>
                            <p class="empty-title">No borrowing requests submitted yet</p>
                            <p class="empty-subtitle text-secondary">
                                Browse available college equipment and submit a borrowing request when needed.
                            </p>
                            <div class="empty-action">
                                <a href="equipment.php" class="btn btn-primary">Browse Equipment</a>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-vcenter table-hover card-table">
                            <thead>
                                <tr>
                                    <th>Reference #</th>
                                    <th>Equipment</th>
                                    <th class="text-center">Qty (Req / Rel)</th>
                                    <th>Expected Return</th>
                                    <th>Status</th>
                                    <th class="w-1"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($myRecentRequests as $mr): ?>
                                    <tr>
                                        <td><span class="asset-tag-pill"><?= e((string) $mr['reference_no']) ?></span></td>
                                        <td><?= e((string) $mr['asset_tag'] . ' — ' . (string) $mr['equipment_name']) ?></td>
                                        <td class="text-center"><?= (int) $mr['requested_qty'] ?> / <?= (int) $mr['released_qty'] ?></td>
                                        <td class="text-secondary small"><?= e((string) $mr['expected_return_date']) ?></td>
                                        <td>
                                            <span class="badge <?= e(getBorrowingStatusBadgeClass((string) $mr['display_status'])) ?>">
                                                <?= e((string) $mr['display_status']) ?>
                                            </span>
                                        </td>
                                        <td class="text-end">
                                            <a href="view_borrowing.php?id=<?= (int) $mr['id'] ?>" class="btn btn-sm btn-ghost-primary">View</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
