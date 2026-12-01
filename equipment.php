<?php
declare(strict_types=1);

/**
 * Equipment List, Search, and Filter Page
 *
 * File: equipment.php
 * Displays all equipment records from MySQL with server-side PDO search/filtering
 * and instant client-side filtering via assets/js/app.js.
 */

require_once __DIR__ . '/includes/auth.php';
requireAdminLogin();

require_once __DIR__ . '/config/database.php';

$allowedConditions = ['Good', 'Fair', 'Needs Repair'];

// Read and sanitize GET search/filter parameters
$search = isset($_GET['search']) && is_string($_GET['search'])
    ? trim($_GET['search'])
    : '';
$categoryId = isset($_GET['category_id']) && ctype_digit((string) $_GET['category_id'])
    ? (int) $_GET['category_id']
    : 0;
$conditionFilter = isset($_GET['condition']) && is_string($_GET['condition'])
    ? trim($_GET['condition'])
    : '';

if (!in_array($conditionFilter, $allowedConditions, true)) {
    $conditionFilter = '';
}

if (!function_exists('escapeLikePattern')) {
    /**
     * Escapes SQL LIKE special characters (!, %, _) for safe literal matching.
     */
    function escapeLikePattern(string $value, string $escapeChar = '!'): string
    {
        return strtr($value, [
            $escapeChar => $escapeChar . $escapeChar,
            '%'         => $escapeChar . '%',
            '_'         => $escapeChar . '_',
        ]);
    }
}

$categories = [];
$equipmentList = [];
$pageError = '';

try {
    // 1. Load all categories for the filter dropdown
    $catStmt = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC');
    $categories = $catStmt->fetchAll();

    // 2. Build dynamic WHERE conditions safely using unique named placeholders
    $whereClauses = [];
    $params = [];

    if ($search !== '') {
        $likeValue = '%' . escapeLikePattern($search, '!') . '%';
        $whereClauses[] = "(e.asset_tag LIKE :search_tag ESCAPE '!' OR e.name LIKE :search_name ESCAPE '!' OR e.serial_number LIKE :search_serial ESCAPE '!' OR e.location LIKE :search_location ESCAPE '!')";
        $params[':search_tag']      = $likeValue;
        $params[':search_name']     = $likeValue;
        $params[':search_serial']   = $likeValue;
        $params[':search_location'] = $likeValue;
    }

    if ($categoryId > 0) {
        $whereClauses[] = 'e.category_id = :category_id';
        $params[':category_id'] = $categoryId;
    }

    if ($conditionFilter !== '') {
        $whereClauses[] = 'e.condition_status = :condition_status';
        $params[':condition_status'] = $conditionFilter;
    }

    $sql = 'SELECT e.id, e.asset_tag, e.name, e.serial_number, e.location,
                   e.condition_status, e.created_at, e.updated_at,
                   e.category_id, c.name AS category_name
            FROM equipment_records e
            INNER JOIN categories c ON e.category_id = c.id';

    if (!empty($whereClauses)) {
        $sql .= ' WHERE ' . implode(' AND ', $whereClauses);
    }

    $sql .= ' ORDER BY e.created_at DESC, e.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $equipmentList = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Equipment list query error: ' . $e->getMessage());
    $pageError = 'Unable to load equipment records right now.';
}

if (!function_exists('getConditionBadgeClass')) {
    function getConditionBadgeClass(string $condition): string
    {
        return match ($condition) {
            'Good'         => 'bg-success-subtle text-success border border-success-subtle',
            'Fair'         => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            'Needs Repair' => 'bg-danger-subtle text-danger border border-danger-subtle',
            default        => 'bg-secondary-subtle text-secondary',
        };
    }
}

$pageTitle = 'Equipment Records';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Equipment Records</h1>
        <p class="text-muted small mb-0">
            Search, filter, view QR details, edit, or remove college equipment records
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="scan_qr.php" class="btn btn-outline-primary btn-action">
            <i class="bi bi-qr-code-scan" aria-hidden="true"></i>
            <span>Scan QR</span>
        </a>
        <a href="add_equipment.php" class="btn btn-primary btn-action">
            <i class="bi bi-plus-circle" aria-hidden="true"></i>
            <span>Add Equipment</span>
        </a>
    </div>
</div>

<?php if ($pageError !== ''): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>
        <?= e($pageError) ?>
    </div>
<?php endif; ?>

<!-- Search & Filter Bar -->
<form method="GET"
      action="equipment.php"
      id="equipmentFilterForm"
      class="filter-bar"
      data-server-search="<?= e($search) ?>"
      data-server-category="<?= $categoryId > 0 ? $categoryId : '' ?>"
      data-server-condition="<?= e($conditionFilter) ?>">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-4">
            <label for="equipmentSearch" class="form-label small mb-1">Search</label>
            <div class="input-group">
                <span class="input-group-text">
                    <i class="bi bi-search" aria-hidden="true"></i>
                </span>
                <input type="text"
                       class="form-control"
                       id="equipmentSearch"
                       name="search"
                       value="<?= e($search) ?>"
                       placeholder="Asset tag, name, serial, or location...">
            </div>
        </div>

        <div class="col-12 col-sm-6 col-md-3">
            <label for="categoryFilter" class="form-label small mb-1">Category</label>
            <select class="form-select" id="categoryFilter" name="category_id">
                <option value="">All Categories</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>"
                        <?= $categoryId === (int) $cat['id'] ? 'selected' : '' ?>>
                        <?= e((string) $cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-12 col-sm-6 col-md-3">
            <label for="conditionFilter" class="form-label small mb-1">Condition</label>
            <select class="form-select" id="conditionFilter" name="condition">
                <option value="">All Conditions</option>
                <?php foreach ($allowedConditions as $cond): ?>
                    <option value="<?= e($cond) ?>"
                        <?= $conditionFilter === $cond ? 'selected' : '' ?>>
                        <?= e($cond) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-12 col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Filter</button>
            <a href="equipment.php" class="btn btn-outline-secondary" title="Reset filters">Reset</a>
        </div>
    </div>
</form>

<!-- Equipment Table Card -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>
            <i class="bi bi-table text-primary me-2" aria-hidden="true"></i>
            Inventory List
        </span>
        <span id="equipmentRecordCount" class="badge bg-primary-subtle text-primary rounded-pill">
            <?= count($equipmentList) ?> record<?= count($equipmentList) === 1 ? '' : 's' ?>
        </span>
    </div>

    <div class="card-body p-0">
        <?php if (empty($equipmentList)): ?>
            <div class="p-4 text-center text-muted">
                <i class="bi bi-search fs-2 d-block mb-2" aria-hidden="true"></i>
                No matching equipment records found.
                <?php if ($search !== '' || $categoryId > 0 || $conditionFilter !== ''): ?>
                    <div class="mt-2">
                        <a href="equipment.php" class="btn btn-sm btn-outline-primary">Clear Filters</a>
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover table-equipment">
                    <thead>
                        <tr>
                            <th>Asset Tag</th>
                            <th>Equipment Name</th>
                            <th>Category</th>
                            <th>Serial Number</th>
                            <th>Location</th>
                            <th>Condition</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="equipmentTableBody">
                        <?php foreach ($equipmentList as $item): ?>
                            <?php
                            $searchIndex = strtolower(
                                (string) $item['asset_tag'] . ' ' .
                                (string) $item['name'] . ' ' .
                                (string) ($item['serial_number'] ?? '') . ' ' .
                                (string) $item['location'] . ' ' .
                                (string) $item['category_name']
                            );
                            ?>
                            <tr data-search="<?= e($searchIndex) ?>"
                                data-category="<?= (int) $item['category_id'] ?>"
                                data-condition="<?= e((string) $item['condition_status']) ?>">
                                <td>
                                    <span class="asset-tag-pill">
                                        <?= e((string) $item['asset_tag']) ?>
                                    </span>
                                </td>
                                <td class="fw-medium"><?= e((string) $item['name']) ?></td>
                                <td><?= e((string) $item['category_name']) ?></td>
                                <td class="text-muted">
                                    <?= $item['serial_number'] !== null && $item['serial_number'] !== ''
                                        ? e((string) $item['serial_number'])
                                        : '<span class="fst-italic">N/A</span>' ?>
                                </td>
                                <td><?= e((string) $item['location']) ?></td>
                                <td>
                                    <span class="badge rounded-pill <?= e(getConditionBadgeClass((string) $item['condition_status'])) ?>">
                                        <?= e((string) $item['condition_status']) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="action-group">
                                        <a href="view_equipment.php?id=<?= (int) $item['id'] ?>"
                                           class="btn btn-sm btn-outline-primary btn-action"
                                           title="View details & QR code">
                                            <i class="bi bi-eye" aria-hidden="true"></i>
                                            <span class="d-none d-xl-inline">View</span>
                                        </a>
                                        <a href="edit_equipment.php?id=<?= (int) $item['id'] ?>"
                                           class="btn btn-sm btn-outline-secondary btn-action"
                                           title="Edit equipment">
                                            <i class="bi bi-pencil-square" aria-hidden="true"></i>
                                            <span class="d-none d-xl-inline">Edit</span>
                                        </a>
                                        <a href="delete_equipment.php?id=<?= (int) $item['id'] ?>"
                                           class="btn btn-sm btn-outline-danger btn-action"
                                           title="Delete equipment">
                                            <i class="bi bi-trash" aria-hidden="true"></i>
                                            <span class="d-none d-xl-inline">Delete</span>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                        <!-- Shown by assets/js/app.js when live client-side filtering matches 0 rows -->
                        <tr id="emptyFilterRow" class="d-none">
                            <td colspan="7" class="text-center text-muted py-4">
                                No equipment records match your current search or filter.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
