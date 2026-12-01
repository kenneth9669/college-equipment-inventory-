<?php
declare(strict_types=1);

/**
 * Administrator Dashboard (Tabler UI)
 *
 * File: dashboard.php
 * Displays live database equipment counts, condition monitoring statistics,
 * category breakdown, and the most recently added equipment records.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
requireAdminLogin();

require_once __DIR__ . '/config/database.php';

$stats = [
    'total_equipment'  => 0,
    'good_count'       => 0,
    'fair_count'       => 0,
    'repair_count'     => 0,
    'total_categories' => 0,
];
$recentEquipment = [];
$categorySummary = [];
$dashboardError = '';

try {
    // 1. Fetch overall equipment counts and condition breakdown in one query
    $statsStmt = $pdo->query(
        "SELECT
            COUNT(*) AS total_equipment,
            COALESCE(SUM(CASE WHEN condition_status = 'Good' THEN 1 ELSE 0 END), 0) AS good_count,
            COALESCE(SUM(CASE WHEN condition_status = 'Fair' THEN 1 ELSE 0 END), 0) AS fair_count,
            COALESCE(SUM(CASE WHEN condition_status = 'Needs Repair' THEN 1 ELSE 0 END), 0) AS repair_count
         FROM equipment_records"
    );
    $row = $statsStmt->fetch();
    if ($row) {
        $stats['total_equipment'] = (int) $row['total_equipment'];
        $stats['good_count']      = (int) $row['good_count'];
        $stats['fair_count']      = (int) $row['fair_count'];
        $stats['repair_count']    = (int) $row['repair_count'];
    }

    // 2. Fetch total categories count
    $catCountStmt = $pdo->query('SELECT COUNT(*) AS total_categories FROM categories');
    $stats['total_categories'] = (int) $catCountStmt->fetchColumn();

    // 3. Fetch 5 most recent equipment records with their category name
    $recentStmt = $pdo->query(
        'SELECT e.id, e.asset_tag, e.name, e.location, e.condition_status, e.created_at,
                c.name AS category_name
         FROM equipment_records e
         INNER JOIN categories c ON e.category_id = c.id
         ORDER BY e.created_at DESC, e.id DESC
         LIMIT 5'
    );
    $recentEquipment = $recentStmt->fetchAll();

    // 4. Fetch equipment count per category
    $catSummaryStmt = $pdo->query(
        'SELECT c.id, c.name, COUNT(e.id) AS item_count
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
                                <div class="text-secondary small text-uppercase fw-semibold">Total Equipment</div>
                                <div class="h2 mb-0 fw-bold"><?= $stats['total_equipment'] ?></div>
                                <div class="text-secondary small">Across <?= $stats['total_categories'] ?> categories</div>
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
                                <div class="text-secondary small text-uppercase fw-semibold">Good Condition</div>
                                <div class="h2 mb-0 fw-bold"><?= $stats['good_count'] ?></div>
                                <div class="text-secondary small">Ready for regular use</div>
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
                                <span class="bg-yellow-lt avatar">
                                    <i class="ti ti-alert-circle icon" aria-hidden="true"></i>
                                </span>
                            </div>
                            <div class="col">
                                <div class="text-secondary small text-uppercase fw-semibold">Fair Condition</div>
                                <div class="h2 mb-0 fw-bold"><?= $stats['fair_count'] ?></div>
                                <div class="text-secondary small">Monitor during inspection</div>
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
                                <div class="text-secondary small text-uppercase fw-semibold">Needs Repair</div>
                                <div class="h2 mb-0 fw-bold"><?= $stats['repair_count'] ?></div>
                                <div class="text-secondary small">Requires maintenance</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Equipment & Category Breakdown -->
        <div class="row row-cards">
            <div class="col-12 col-lg-8">
                <div class="card h-100">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-clock icon me-2 text-primary" aria-hidden="true"></i>
                            Recent Equipment Records
                        </h3>
                        <div class="card-actions">
                            <a href="equipment.php" class="btn btn-sm btn-outline-primary">
                                View All
                            </a>
                        </div>
                    </div>

                    <?php if (empty($recentEquipment)): ?>
                        <div class="card-body">
                            <div class="empty">
                                <div class="empty-icon">
                                    <i class="ti ti-inbox icon" aria-hidden="true"></i>
                                </div>
                                <p class="empty-title">No equipment records found</p>
                                <p class="empty-subtitle text-secondary">
                                    Register your first college equipment item to begin tracking inventory.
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
                                        <th>Equipment Name</th>
                                        <th>Category</th>
                                        <th>Location</th>
                                        <th>Condition</th>
                                        <th class="w-1"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recentEquipment as $item): ?>
                                        <tr>
                                            <td>
                                                <span class="asset-tag-pill">
                                                    <?= e((string) $item['asset_tag']) ?>
                                                </span>
                                            </td>
                                            <td class="fw-medium"><?= e((string) $item['name']) ?></td>
                                            <td class="text-secondary"><?= e((string) $item['category_name']) ?></td>
                                            <td class="text-secondary"><?= e((string) $item['location']) ?></td>
                                            <td>
                                                <span class="badge <?= e(getConditionBadgeClass((string) $item['condition_status'])) ?>">
                                                    <?= e((string) $item['condition_status']) ?>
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
                <div class="card h-100">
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
                        <div class="card-body text-secondary small">
                            No categories configured yet.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-vcenter table-hover card-table">
                                <thead>
                                    <tr>
                                        <th>Category</th>
                                        <th class="text-end">Items</th>
                                    </tr>
                                </thead>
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
                                                <span class="badge bg-blue-lt">
                                                    <?= (int) $cat['item_count'] ?>
                                                </span>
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
