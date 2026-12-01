<?php
declare(strict_types=1);

/**
 * Equipment Inventory Reports & Statistics Page (Tabler UI — Milestone 2)
 *
 * File: reports.php
 * Displays live active-inventory statistics (`archived_at IS NULL`), unit totals,
 * condition & category charts, department/category/structured-location tables,
 * and active items needing repair.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
requireRole(['Administrator', 'Staff']);

require_once __DIR__ . '/config/database.php';

$summary = [
    'total_equipment'  => 0,
    'total_units'      => 0,
    'available_units'  => 0,
    'archived_records' => 0,
    'total_categories' => 0,
    'total_departments'=> 0,
    'good_count'       => 0,
    'fair_count'       => 0,
    'repair_count'     => 0,
];
$byCategory = [];
$byDepartment = [];
$byLocation = [];
$repairItems = [];
$reportError = '';

try {
    // 1. Overall active equipment totals, unit counts, and condition breakdown
    $sumStmt = $pdo->query(
        "SELECT
            COUNT(*) AS total_equipment,
            COALESCE(SUM(total_qty), 0) AS total_units,
            COALESCE(SUM(available_qty), 0) AS available_units,
            COALESCE(SUM(CASE WHEN condition_status = 'Good' THEN 1 ELSE 0 END), 0) AS good_count,
            COALESCE(SUM(CASE WHEN condition_status = 'Fair' THEN 1 ELSE 0 END), 0) AS fair_count,
            COALESCE(SUM(CASE WHEN condition_status = 'Needs Repair' THEN 1 ELSE 0 END), 0) AS repair_count
         FROM equipment_records
         WHERE archived_at IS NULL"
    );
    $sumRow = $sumStmt->fetch();
    if ($sumRow) {
        $summary['total_equipment'] = (int) $sumRow['total_equipment'];
        $summary['total_units']     = (int) $sumRow['total_units'];
        $summary['available_units'] = (int) $sumRow['available_units'];
        $summary['good_count']      = (int) $sumRow['good_count'];
        $summary['fair_count']      = (int) $sumRow['fair_count'];
        $summary['repair_count']    = (int) $sumRow['repair_count'];
    }

    $summary['archived_records']  = (int) $pdo->query('SELECT COUNT(*) FROM equipment_records WHERE archived_at IS NOT NULL')->fetchColumn();
    $summary['total_categories']  = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    $summary['total_departments'] = (int) $pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn();

    // 2. Active equipment grouped by category
    $catGroupStmt = $pdo->query(
        "SELECT c.id, c.name,
                COUNT(e.id) AS total_items,
                COALESCE(SUM(e.total_qty), 0) AS total_units,
                COALESCE(SUM(e.available_qty), 0) AS available_units,
                COALESCE(SUM(CASE WHEN e.condition_status = 'Good' THEN 1 ELSE 0 END), 0) AS good_items,
                COALESCE(SUM(CASE WHEN e.condition_status = 'Fair' THEN 1 ELSE 0 END), 0) AS fair_items,
                COALESCE(SUM(CASE WHEN e.condition_status = 'Needs Repair' THEN 1 ELSE 0 END), 0) AS repair_items
         FROM categories c
         LEFT JOIN equipment_records e ON e.category_id = c.id AND e.archived_at IS NULL
         GROUP BY c.id, c.name
         ORDER BY total_items DESC, c.name ASC"
    );
    $byCategory = $catGroupStmt->fetchAll();

    // 3. Active equipment grouped by department
    $deptGroupStmt = $pdo->query(
        "SELECT d.id, d.code, d.name,
                COUNT(e.id) AS total_items,
                COALESCE(SUM(e.total_qty), 0) AS total_units,
                COALESCE(SUM(e.available_qty), 0) AS available_units
         FROM departments d
         LEFT JOIN equipment_records e ON e.department_id = d.id AND e.archived_at IS NULL
         GROUP BY d.id, d.code, d.name
         ORDER BY total_items DESC, d.name ASC"
    );
    $byDepartment = $deptGroupStmt->fetchAll();

    // 4. Active equipment grouped by structured location
    $locGroupStmt = $pdo->query(
        "SELECT l.id, l.building, l.room, l.storage_area,
                COUNT(e.id) AS total_items,
                COALESCE(SUM(e.total_qty), 0) AS total_units,
                COALESCE(SUM(e.available_qty), 0) AS available_units,
                COALESCE(SUM(CASE WHEN e.condition_status = 'Needs Repair' THEN 1 ELSE 0 END), 0) AS repair_items
         FROM locations l
         LEFT JOIN equipment_records e ON e.location_id = l.id AND e.archived_at IS NULL
         GROUP BY l.id, l.building, l.room, l.storage_area
         ORDER BY total_items DESC, l.building ASC, l.room ASC"
    );
    $byLocation = $locGroupStmt->fetchAll();

    // 5. Active items needing repair
    $repairStmt = $pdo->query(
        "SELECT e.id, e.asset_tag, e.name, e.total_qty, e.available_qty, e.notes,
                c.name AS category_name,
                d.code AS department_code,
                l.building, l.room, l.storage_area
         FROM equipment_records e
         INNER JOIN categories c ON e.category_id = c.id
         INNER JOIN departments d ON e.department_id = d.id
         INNER JOIN locations l ON e.location_id = l.id
         WHERE e.archived_at IS NULL AND e.condition_status = 'Needs Repair'
         ORDER BY e.updated_at DESC, e.id DESC"
    );
    $repairItems = $repairStmt->fetchAll();
} catch (PDOException $e) {
    error_log('Reports query error: ' . $e->getMessage());
    $reportError = 'Unable to load report statistics right now.';
}

$categoryLabels = array_map(static fn(array $r): string => (string) $r['name'], $byCategory);
$categoryCounts = array_map(static fn(array $r): int => (int) $r['total_items'], $byCategory);

$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$generatedAt = date('F j, Y g:i A');

$pageTitle = 'Reports';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none no-print">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Analytics &amp; Summary</div>
                <h2 class="page-title">Inventory Reports &amp; Statistics</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="equipment.php" class="btn">
                        <i class="ti ti-packages icon me-1" aria-hidden="true"></i>
                        View All Equipment
                    </a>
                    <button type="button" id="printReportBtn" class="btn btn-primary">
                        <i class="ti ti-printer icon me-1" aria-hidden="true"></i>
                        Print Report
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <!-- Print-only header -->
        <div class="d-none d-print-block mb-4 pb-2 border-bottom">
            <h1 class="h2 fw-bold mb-1">College Equipment Inventory Management System &mdash; Summary Report</h1>
            <div class="small text-secondary">
                Generated on <?= e($generatedAt) ?> by <?= e($adminFullName !== '' ? $adminFullName : $adminUsername) ?>
            </div>
        </div>

        <?php if ($reportError !== ''): ?>
            <div class="alert alert-danger mb-3" role="alert">
                <div class="d-flex align-items-center">
                    <i class="ti ti-alert-triangle icon alert-icon" aria-hidden="true"></i>
                    <div><?= e($reportError) ?></div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Top KPI Summary Cards -->
        <div class="row row-deck row-cards mb-3">
            <div class="col-6 col-md-4 col-xl">
                <div class="card stat-card">
                    <div class="card-body">
                        <div class="subheader">Active Records</div>
                        <div class="h1 mb-0 mt-1"><?= $summary['total_equipment'] ?></div>
                        <div class="text-secondary small mt-1"><?= $summary['archived_records'] ?> archived</div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-4 col-xl">
                <div class="card stat-card">
                    <div class="card-body">
                        <div class="subheader">Units (Avail / Total)</div>
                        <div class="h1 mb-0 mt-1 text-blue">
                            <?= $summary['available_units'] ?> <span class="fs-3 text-secondary fw-normal">/ <?= $summary['total_units'] ?></span>
                        </div>
                        <div class="text-secondary small mt-1"><?= $summary['total_departments'] ?> depts &middot; <?= $summary['total_categories'] ?> cats</div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-4 col-xl">
                <div class="card stat-card">
                    <div class="card-body">
                        <div class="subheader">Good Condition</div>
                        <div class="h1 mb-0 mt-1 text-green"><?= $summary['good_count'] ?></div>
                    </div>
                </div>
            </div>

            <div class="col-6 col-md-6 col-xl">
                <div class="card stat-card">
                    <div class="card-body">
                        <div class="subheader">Fair Condition</div>
                        <div class="h1 mb-0 mt-1 text-yellow"><?= $summary['fair_count'] ?></div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-md-6 col-xl">
                <div class="card stat-card">
                    <div class="card-body">
                        <div class="subheader">Needs Repair</div>
                        <div class="h1 mb-0 mt-1 text-red"><?= $summary['repair_count'] ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Responsive Charts Row -->
        <div class="row row-cards mb-3">
            <div class="col-12 col-lg-5">
                <div class="card h-100">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-chart-donut icon me-2 text-primary" aria-hidden="true"></i>
                            Equipment by Condition
                        </h3>
                    </div>
                    <div class="card-body d-flex flex-column align-items-center justify-content-center">
                        <div class="w-100" style="max-width: 300px; height: 240px;">
                            <canvas id="conditionChart" aria-label="Equipment condition distribution chart"></canvas>
                        </div>
                        <p id="conditionChartFallback" class="text-secondary small d-none mt-2 mb-0">
                            Chart preview unavailable offline. See summary cards above.
                        </p>
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-7">
                <div class="card h-100">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-chart-bar icon me-2 text-primary" aria-hidden="true"></i>
                            Equipment by Category
                        </h3>
                    </div>
                    <div class="card-body d-flex flex-column justify-content-center">
                        <div class="w-100" style="height: 240px;">
                            <canvas id="categoryChart" aria-label="Equipment category distribution chart"></canvas>
                        </div>
                        <p id="categoryChartFallback" class="text-secondary small d-none mt-2 mb-0">
                            Chart preview unavailable offline. See the category table below.
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Grouped Tables Row: Category & Department -->
        <div class="row row-cards mb-3">
            <div class="col-12 col-lg-6">
                <div class="card h-100">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-category icon me-2 text-primary" aria-hidden="true"></i>
                            Equipment Grouped by Category
                        </h3>
                    </div>
                    <?php if (empty($byCategory)): ?>
                        <div class="card-body text-center text-secondary">No categories available.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-vcenter table-hover card-table">
                                <thead>
                                    <tr>
                                        <th>Category</th>
                                        <th class="text-center">Records</th>
                                        <th class="text-center">Avail / Total</th>
                                        <th class="text-center">Repair</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($byCategory as $cat): ?>
                                        <?php
                                        $pct = $summary['total_equipment'] > 0
                                            ? round(((int) $cat['total_items'] / $summary['total_equipment']) * 100)
                                            : 0;
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="fw-medium"><?= e((string) $cat['name']) ?></div>
                                                <div class="progress progress-xs mt-1" aria-hidden="true">
                                                    <div class="progress-bar bg-primary" style="width: <?= $pct ?>%;"></div>
                                                </div>
                                            </td>
                                            <td class="text-center fw-bold"><?= (int) $cat['total_items'] ?></td>
                                            <td class="text-center text-secondary">
                                                <?= (int) $cat['available_units'] ?> / <?= (int) $cat['total_units'] ?>
                                            </td>
                                            <td class="text-center text-red"><?= (int) $cat['repair_items'] ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-12 col-lg-6">
                <div class="card h-100">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-building icon me-2 text-primary" aria-hidden="true"></i>
                            Equipment Grouped by Department
                        </h3>
                    </div>
                    <?php if (empty($byDepartment)): ?>
                        <div class="card-body text-center text-secondary">No departments available.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-vcenter table-hover card-table">
                                <thead>
                                    <tr>
                                        <th>Department</th>
                                        <th class="text-center">Records</th>
                                        <th class="text-center">Avail / Total Units</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($byDepartment as $dept): ?>
                                        <?php
                                        $pct = $summary['total_equipment'] > 0
                                            ? round(((int) $dept['total_items'] / $summary['total_equipment']) * 100)
                                            : 0;
                                        ?>
                                        <tr>
                                            <td>
                                                <div class="fw-medium">
                                                    <span class="badge bg-azure-lt me-1"><?= e((string) $dept['code']) ?></span>
                                                    <?= e((string) $dept['name']) ?>
                                                </div>
                                                <div class="progress progress-xs mt-1" aria-hidden="true">
                                                    <div class="progress-bar bg-azure" style="width: <?= $pct ?>%;"></div>
                                                </div>
                                            </td>
                                            <td class="text-center fw-bold"><?= (int) $dept['total_items'] ?></td>
                                            <td class="text-center text-secondary">
                                                <?= (int) $dept['available_units'] ?> / <?= (int) $dept['total_units'] ?>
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

        <!-- Grouped by Structured Location -->
        <div class="card mb-3">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="ti ti-map-pin icon me-2 text-primary" aria-hidden="true"></i>
                    Equipment Grouped by Structured Location
                </h3>
            </div>
            <?php if (empty($byLocation)): ?>
                <div class="card-body text-center text-secondary">No locations recorded yet.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-vcenter table-hover card-table">
                        <thead>
                            <tr>
                                <th>Building &rsaquo; Room/Laboratory &rsaquo; Storage</th>
                                <th class="text-center">Records</th>
                                <th class="text-center">Avail / Total Units</th>
                                <th class="text-center">Needs Repair</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($byLocation as $loc): ?>
                                <tr>
                                    <td class="fw-medium">
                                        <?= e(formatStructuredLocation(
                                            (string) $loc['building'],
                                            (string) $loc['room'],
                                            (string) $loc['storage_area']
                                        )) ?>
                                    </td>
                                    <td class="text-center fw-bold"><?= (int) $loc['total_items'] ?></td>
                                    <td class="text-center text-secondary">
                                        <?= (int) $loc['available_units'] ?> / <?= (int) $loc['total_units'] ?>
                                    </td>
                                    <td class="text-center text-red"><?= (int) $loc['repair_items'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>

        <!-- Active Equipment Needing Repair -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="ti ti-tool icon me-2 text-danger" aria-hidden="true"></i>
                    Equipment Needing Repair
                </h3>
                <div class="card-actions">
                    <span class="badge bg-red-lt">
                        <?= count($repairItems) ?> item<?= count($repairItems) === 1 ? '' : 's' ?>
                    </span>
                </div>
            </div>

            <?php if (empty($repairItems)): ?>
                <div class="card-body">
                    <div class="empty py-4">
                        <div class="empty-icon text-green">
                            <i class="ti ti-circle-check icon" aria-hidden="true"></i>
                        </div>
                        <p class="empty-title">All active equipment operational</p>
                        <p class="empty-subtitle text-secondary">
                            No active equipment items are currently marked as <strong>Needs Repair</strong>.
                        </p>
                    </div>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-vcenter table-hover card-table">
                        <thead>
                            <tr>
                                <th>Asset Tag</th>
                                <th>Equipment Name</th>
                                <th>Dept &amp; Category</th>
                                <th>Structured Location</th>
                                <th>Notes</th>
                                <th class="w-1 text-end d-print-none no-print">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($repairItems as $item): ?>
                                <tr>
                                    <td>
                                        <span class="asset-tag-pill"><?= e((string) $item['asset_tag']) ?></span>
                                    </td>
                                    <td class="fw-medium"><?= e((string) $item['name']) ?></td>
                                    <td>
                                        <span class="badge bg-azure-lt me-1"><?= e((string) $item['department_code']) ?></span>
                                        <span class="text-secondary small"><?= e((string) $item['category_name']) ?></span>
                                    </td>
                                    <td class="text-secondary small">
                                        <?= e(formatStructuredLocation(
                                            (string) $item['building'],
                                            (string) $item['room'],
                                            (string) $item['storage_area']
                                        )) ?>
                                    </td>
                                    <td class="text-secondary small">
                                        <?= $item['notes'] !== null && $item['notes'] !== ''
                                            ? e((string) $item['notes'])
                                            : '<span class="fst-italic">No notes</span>' ?>
                                    </td>
                                    <td class="text-end d-print-none no-print">
                                        <a href="view_equipment.php?id=<?= (int) $item['id'] ?>"
                                           class="btn btn-sm">
                                            <i class="ti ti-eye icon me-1" aria-hidden="true"></i>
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
</div>

<!-- Chart.js 4 CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js" crossorigin="anonymous"></script>

<script>
'use strict';

document.addEventListener('DOMContentLoaded', () => {
    const printReportBtn = document.getElementById('printReportBtn');
    if (printReportBtn) {
        printReportBtn.addEventListener('click', () => {
            window.print();
        });
    }

    const condFallback = document.getElementById('conditionChartFallback');
    const catFallback = document.getElementById('categoryChartFallback');

    if (typeof Chart === 'undefined') {
        if (condFallback) condFallback.classList.remove('d-none');
        if (catFallback) catFallback.classList.remove('d-none');
        return;
    }

    const conditionCanvas = document.getElementById('conditionChart');
    if (conditionCanvas) {
        new Chart(conditionCanvas, {
            type: 'doughnut',
            data: {
                labels: ['Good', 'Fair', 'Needs Repair'],
                datasets: [{
                    data: [
                        <?= $summary['good_count'] ?>,
                        <?= $summary['fair_count'] ?>,
                        <?= $summary['repair_count'] ?>
                    ],
                    backgroundColor: ['#2fb344', '#f59f00', '#d63939'],
                    borderWidth: 2,
                    borderColor: '#ffffff'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });
    }

    const categoryCanvas = document.getElementById('categoryChart');
    if (categoryCanvas) {
        new Chart(categoryCanvas, {
            type: 'bar',
            data: {
                labels: <?= json_encode($categoryLabels, $jsonFlags) ?>,
                datasets: [{
                    label: 'Active Equipment Records',
                    data: <?= json_encode($categoryCounts, $jsonFlags) ?>,
                    backgroundColor: '#206bc4',
                    borderRadius: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 }
                    }
                }
            }
        });
    }
});
</script>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
