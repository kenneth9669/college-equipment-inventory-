<?php
declare(strict_types=1);

/**
 * Administrator Dashboard
 *
 * File: dashboard.php
 * Displays total equipment count, condition monitoring statistics,
 * category breakdown, and the most recently added equipment records.
 */

require_once __DIR__ . '/includes/auth.php';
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

/**
 * Maps condition_status values to Bootstrap badge classes.
 */
function getConditionBadgeClass(string $condition): string
{
    return match ($condition) {
        'Good'         => 'bg-success-subtle text-success border border-success-subtle',
        'Fair'         => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
        'Needs Repair' => 'bg-danger-subtle text-danger border border-danger-subtle',
        default        => 'bg-secondary-subtle text-secondary',
    };
}

$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Dashboard</h1>
        <p class="text-muted small mb-0">
            Overview of college equipment records, condition status, and categories
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="scan_qr.php" class="btn btn-outline-primary btn-action">
            <i class="bi bi-qr-code-scan" aria-hidden="true"></i>
            <span>Scan QR Code</span>
        </a>
        <a href="add_equipment.php" class="btn btn-primary btn-action">
            <i class="bi bi-plus-circle" aria-hidden="true"></i>
            <span>Add Equipment</span>
        </a>
    </div>
</div>

<?php if ($dashboardError !== ''): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>
        <?= e($dashboardError) ?>
    </div>
<?php endif; ?>

<!-- Statistic Cards Row -->
<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon">
                    <i class="bi bi-box-seam-fill" aria-hidden="true"></i>
                </div>
                <div>
                    <div class="stat-value"><?= $stats['total_equipment'] ?></div>
                    <div class="stat-label">Total Equipment</div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-success-subtle text-success">
                    <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                </div>
                <div>
                    <div class="stat-value"><?= $stats['good_count'] ?></div>
                    <div class="stat-label">Good Condition</div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-warning-subtle text-warning-emphasis">
                    <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
                </div>
                <div>
                    <div class="stat-value"><?= $stats['fair_count'] ?></div>
                    <div class="stat-label">Fair Condition</div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-danger-subtle text-danger">
                    <i class="bi bi-tools" aria-hidden="true"></i>
                </div>
                <div>
                    <div class="stat-value"><?= $stats['repair_count'] ?></div>
                    <div class="stat-label">Needs Repair</div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Recent Equipment & Category Breakdown -->
<div class="row g-4">
    <div class="col-12 col-lg-8">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>
                    <i class="bi bi-clock-history text-primary me-2" aria-hidden="true"></i>
                    Recent Equipment Records
                </span>
                <a href="equipment.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="card-body p-0">
                <?php if (empty($recentEquipment)): ?>
                    <div class="p-4 text-center text-muted">
                        <i class="bi bi-inbox fs-2 d-block mb-2" aria-hidden="true"></i>
                        No equipment records found yet. Click <strong>Add Equipment</strong> to create your first item.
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
                                    <th>Condition</th>
                                    <th class="text-end">Action</th>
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
                                        <td><?= e((string) $item['category_name']) ?></td>
                                        <td><?= e((string) $item['location']) ?></td>
                                        <td>
                                            <span class="badge rounded-pill <?= e(getConditionBadgeClass((string) $item['condition_status'])) ?>">
                                                <?= e((string) $item['condition_status']) ?>
                                            </span>
                                        </td>
                                        <td class="text-end">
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
    </div>

    <div class="col-12 col-lg-4">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>
                    <i class="bi bi-tags text-primary me-2" aria-hidden="true"></i>
                    Categories (<?= $stats['total_categories'] ?>)
                </span>
                <a href="categories.php" class="btn btn-sm btn-outline-secondary">Manage</a>
            </div>
            <div class="card-body">
                <?php if (empty($categorySummary)): ?>
                    <p class="text-muted small mb-0">No categories found.</p>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($categorySummary as $cat): ?>
                            <li class="list-group-item px-0 d-flex justify-content-between align-items-center">
                                <a href="equipment.php?category_id=<?= (int) $cat['id'] ?>"
                                   class="text-decoration-none text-dark fw-medium">
                                    <?= e((string) $cat['name']) ?>
                                </a>
                                <span class="badge bg-primary-subtle text-primary rounded-pill">
                                    <?= (int) $cat['item_count'] ?>
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
