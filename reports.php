<?php
declare(strict_types=1);

/**
 * Equipment Inventory Reports & Statistics Page
 *
 * File: reports.php
 * Displays overall inventory counts, condition monitoring charts,
 * equipment grouped by category and location, maintenance alerts,
 * and a print-ready report view.
 */

require_once __DIR__ . '/includes/auth.php';
requireAdminLogin();

require_once __DIR__ . '/config/database.php';

$summary = [
    'total_equipment'  => 0,
    'total_categories' => 0,
    'good_count'       => 0,
    'fair_count'       => 0,
    'repair_count'     => 0,
];
$byCategory = [];
$byLocation = [];
$repairItems = [];
$reportError = '';

try {
    // 1. Overall equipment totals and condition counts
    $sumStmt = $pdo->query(
        "SELECT
            COUNT(*) AS total_equipment,
            COALESCE(SUM(CASE WHEN condition_status = 'Good' THEN 1 ELSE 0 END), 0) AS good_count,
            COALESCE(SUM(CASE WHEN condition_status = 'Fair' THEN 1 ELSE 0 END), 0) AS fair_count,
            COALESCE(SUM(CASE WHEN condition_status = 'Needs Repair' THEN 1 ELSE 0 END), 0) AS repair_count
         FROM equipment_records"
    );
    $sumRow = $sumStmt->fetch();
    if ($sumRow) {
        $summary['total_equipment'] = (int) $sumRow['total_equipment'];
        $summary['good_count']      = (int) $sumRow['good_count'];
        $summary['fair_count']      = (int) $sumRow['fair_count'];
        $summary['repair_count']    = (int) $sumRow['repair_count'];
    }

    // 2. Total categories
    $catTotalStmt = $pdo->query('SELECT COUNT(*) FROM categories');
    $summary['total_categories'] = (int) $catTotalStmt->fetchColumn();

    // 3. Equipment grouped by category with condition breakdown
    $catGroupStmt = $pdo->query(
        "SELECT c.id, c.name,
                COUNT(e.id) AS total_items,
                COALESCE(SUM(CASE WHEN e.condition_status = 'Good' THEN 1 ELSE 0 END), 0) AS good_items,
                COALESCE(SUM(CASE WHEN e.condition_status = 'Fair' THEN 1 ELSE 0 END), 0) AS fair_items,
                COALESCE(SUM(CASE WHEN e.condition_status = 'Needs Repair' THEN 1 ELSE 0 END), 0) AS repair_items
         FROM categories c
         LEFT JOIN equipment_records e ON e.category_id = c.id
         GROUP BY c.id, c.name
         ORDER BY total_items DESC, c.name ASC"
    );
    $byCategory = $catGroupStmt->fetchAll();

    // 4. Equipment grouped by location with condition breakdown
    $locGroupStmt = $pdo->query(
        "SELECT location,
                COUNT(*) AS total_items,
                COALESCE(SUM(CASE WHEN condition_status = 'Good' THEN 1 ELSE 0 END), 0) AS good_items,
                COALESCE(SUM(CASE WHEN condition_status = 'Fair' THEN 1 ELSE 0 END), 0) AS fair_items,
                COALESCE(SUM(CASE WHEN condition_status = 'Needs Repair' THEN 1 ELSE 0 END), 0) AS repair_items
         FROM equipment_records
         GROUP BY location
         ORDER BY total_items DESC, location ASC"
    );
    $byLocation = $locGroupStmt->fetchAll();

    // 5. Items needing repair
    $repairStmt = $pdo->query(
        "SELECT e.id, e.asset_tag, e.name, e.location, e.notes, c.name AS category_name
         FROM equipment_records e
         INNER JOIN categories c ON e.category_id = c.id
         WHERE e.condition_status = 'Needs Repair'
         ORDER BY e.updated_at DESC, e.id DESC"
    );
    $repairItems = $repairStmt->fetchAll();
} catch (PDOException $e) {
    error_log('Reports query error: ' . $e->getMessage());
    $reportError = 'Unable to load report statistics right now.';
}

// Prepare JSON-safe chart data
$categoryLabels = array_map(static fn(array $r): string => (string) $r['name'], $byCategory);
$categoryCounts = array_map(static fn(array $r): int => (int) $r['total_items'], $byCategory);

$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$generatedAt = date('F j, Y g:i A');

$pageTitle = 'Reports';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<style media="print">
    @media print {
        body {
            background: #ffffff !important;
        }

        .navbar,
        header,
        footer,
        .sidebar-panel,
        .no-print,
        .filter-bar {
            display: none !important;
        }

        main {
            width: 100% !important;
            max-width: 100% !important;
            flex: 0 0 100% !important;
        }

        .card {
            box-shadow: none !important;
            break-inside: avoid;
        }

        .stat-card {
            break-inside: avoid;
        }

        canvas {
            max-height: 220px !important;
        }
    }
</style>

<!-- Print-only header -->
<div class="d-none d-print-block mb-4 pb-2 border-bottom">
    <h1 class="h4 fw-bold mb-1">College Equipment Inventory Management System — Summary Report</h1>
    <div class="small text-muted">
        Generated on <?= e($generatedAt) ?> by <?= e($adminUsername) ?>
    </div>
</div>

<div class="page-header no-print">
    <div>
        <h1 class="page-title">Inventory Reports &amp; Statistics</h1>
        <p class="text-muted small mb-0">
            Summary of equipment counts, condition monitoring, categories, and locations
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <button type="button" id="printReportBtn" class="btn btn-primary btn-action">
            <i class="bi bi-printer" aria-hidden="true"></i>
            <span>Print Report</span>
        </button>
        <a href="equipment.php" class="btn btn-outline-secondary btn-action">
            <i class="bi bi-box-seam" aria-hidden="true"></i>
            <span>View All Equipment</span>
        </a>
    </div>
</div>

<?php if ($reportError !== ''): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>
        <?= e($reportError) ?>
    </div>
<?php endif; ?>

<!-- Top KPI Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="stat-label mb-1">Total Equipment</div>
                <div class="stat-value"><?= $summary['total_equipment'] ?></div>
            </div>
        </div>
    </div>

    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="stat-label mb-1">Total Categories</div>
                <div class="stat-value text-primary"><?= $summary['total_categories'] ?></div>
            </div>
        </div>
    </div>

    <div class="col-6 col-md-4 col-xl">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="stat-label mb-1">Good Condition</div>
                <div class="stat-value text-success"><?= $summary['good_count'] ?></div>
            </div>
        </div>
    </div>

    <div class="col-6 col-md-6 col-xl">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="stat-label mb-1">Fair Condition</div>
                <div class="stat-value text-warning-emphasis"><?= $summary['fair_count'] ?></div>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-6 col-xl">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="stat-label mb-1">Needs Repair</div>
                <div class="stat-value text-danger"><?= $summary['repair_count'] ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Responsive Charts Row -->
<div class="row g-4 mb-4">
    <div class="col-12 col-lg-5">
        <div class="card h-100">
            <div class="card-header">
                <i class="bi bi-pie-chart text-primary me-2" aria-hidden="true"></i>
                Equipment by Condition
            </div>
            <div class="card-body d-flex flex-column align-items-center justify-content-center">
                <div class="w-100" style="max-width: 300px; height: 240px;">
                    <canvas id="conditionChart" aria-label="Equipment condition distribution chart"></canvas>
                </div>
                <p id="conditionChartFallback" class="text-muted small d-none mt-2 mb-0">
                    Chart preview unavailable offline. See summary cards above.
                </p>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-7">
        <div class="card h-100">
            <div class="card-header">
                <i class="bi bi-bar-chart text-primary me-2" aria-hidden="true"></i>
                Equipment by Category
            </div>
            <div class="card-body d-flex flex-column justify-content-center">
                <div class="w-100" style="height: 240px;">
                    <canvas id="categoryChart" aria-label="Equipment category distribution chart"></canvas>
                </div>
                <p id="categoryChartFallback" class="text-muted small d-none mt-2 mb-0">
                    Chart preview unavailable offline. See the category table below.
                </p>
            </div>
        </div>
    </div>
</div>

<!-- Grouped Tables Row -->
<div class="row g-4 mb-4">
    <!-- Grouped by Category -->
    <div class="col-12 col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <i class="bi bi-tags text-primary me-2" aria-hidden="true"></i>
                Equipment Grouped by Category
            </div>
            <div class="card-body p-0">
                <?php if (empty($byCategory)): ?>
                    <div class="p-4 text-center text-muted">No categories available.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover table-equipment">
                            <thead>
                                <tr>
                                    <th>Category</th>
                                    <th class="text-center">Total</th>
                                    <th class="text-center">Good</th>
                                    <th class="text-center">Fair</th>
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
                                            <div class="progress mt-1" style="height: 5px;" aria-hidden="true">
                                                <div class="progress-bar bg-primary" style="width: <?= $pct ?>%;"></div>
                                            </div>
                                        </td>
                                        <td class="text-center fw-bold"><?= (int) $cat['total_items'] ?></td>
                                        <td class="text-center text-success"><?= (int) $cat['good_items'] ?></td>
                                        <td class="text-center text-warning-emphasis"><?= (int) $cat['fair_items'] ?></td>
                                        <td class="text-center text-danger"><?= (int) $cat['repair_items'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Grouped by Location -->
    <div class="col-12 col-lg-6">
        <div class="card h-100">
            <div class="card-header">
                <i class="bi bi-geo-alt text-primary me-2" aria-hidden="true"></i>
                Equipment Grouped by Location
            </div>
            <div class="card-body p-0">
                <?php if (empty($byLocation)): ?>
                    <div class="p-4 text-center text-muted">No equipment locations recorded yet.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover table-equipment">
                            <thead>
                                <tr>
                                    <th>Location</th>
                                    <th class="text-center">Total</th>
                                    <th class="text-center">Good</th>
                                    <th class="text-center">Fair</th>
                                    <th class="text-center">Repair</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($byLocation as $loc): ?>
                                    <?php
                                    $pct = $summary['total_equipment'] > 0
                                        ? round(((int) $loc['total_items'] / $summary['total_equipment']) * 100)
                                        : 0;
                                    ?>
                                    <tr>
                                        <td>
                                            <div class="fw-medium"><?= e((string) $loc['location']) ?></div>
                                            <div class="progress mt-1" style="height: 5px;" aria-hidden="true">
                                                <div class="progress-bar bg-info" style="width: <?= $pct ?>%;"></div>
                                            </div>
                                        </td>
                                        <td class="text-center fw-bold"><?= (int) $loc['total_items'] ?></td>
                                        <td class="text-center text-success"><?= (int) $loc['good_items'] ?></td>
                                        <td class="text-center text-warning-emphasis"><?= (int) $loc['fair_items'] ?></td>
                                        <td class="text-center text-danger"><?= (int) $loc['repair_items'] ?></td>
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

<!-- Equipment Needing Repair -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>
            <i class="bi bi-tools text-danger me-2" aria-hidden="true"></i>
            Equipment Needing Repair
        </span>
        <span class="badge bg-danger-subtle text-danger rounded-pill">
            <?= count($repairItems) ?> item<?= count($repairItems) === 1 ? '' : 's' ?>
        </span>
    </div>
    <div class="card-body p-0">
        <?php if (empty($repairItems)): ?>
            <div class="p-4 text-center text-muted">
                <i class="bi bi-check-circle text-success fs-3 d-block mb-1" aria-hidden="true"></i>
                No equipment items currently marked as <strong>Needs Repair</strong>.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover table-equipment">
                    <thead>
                        <tr>
                            <th>Asset Tag</th>
                            <th>Equipment Name</th>
                            <th>Category</th>
                            <th>Location</th>
                            <th>Notes</th>
                            <th class="text-end no-print">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($repairItems as $item): ?>
                            <tr>
                                <td>
                                    <span class="asset-tag-pill"><?= e((string) $item['asset_tag']) ?></span>
                                </td>
                                <td class="fw-medium"><?= e((string) $item['name']) ?></td>
                                <td><?= e((string) $item['category_name']) ?></td>
                                <td><?= e((string) $item['location']) ?></td>
                                <td class="text-muted small">
                                    <?= $item['notes'] !== null && $item['notes'] !== ''
                                        ? e((string) $item['notes'])
                                        : '<span class="fst-italic">No notes</span>' ?>
                                </td>
                                <td class="text-end no-print">
                                    <a href="view_equipment.php?id=<?= (int) $item['id'] ?>"
                                       class="btn btn-sm btn-outline-primary btn-action">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                        <span>View</span>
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
                    backgroundColor: ['#198754', '#ffc107', '#dc3545'],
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
                    label: 'Equipment Count',
                    data: <?= json_encode($categoryCounts, $jsonFlags) ?>,
                    backgroundColor: '#0d6efd',
                    borderRadius: 6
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
