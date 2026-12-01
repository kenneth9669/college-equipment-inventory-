<?php
declare(strict_types=1);

/**
 * Equipment List, Search, Filter & Pagination Page (Tabler UI)
 *
 * File: equipment.php
 * Displays equipment records from MySQL with server-side PDO search/filtering,
 * pagination, Tabler delete confirmation modal, and instant client-side filtering.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';
requireAdminLogin();

require_once __DIR__ . '/config/database.php';

$allowedConditions = ['Good', 'Fair', 'Needs Repair'];
$perPage = 15;

// Read and sanitize GET search/filter/page parameters
$search = isset($_GET['search']) && is_string($_GET['search'])
    ? trim($_GET['search'])
    : '';
$categoryId = isset($_GET['category_id']) && ctype_digit((string) $_GET['category_id'])
    ? (int) $_GET['category_id']
    : 0;
$conditionFilter = isset($_GET['condition']) && is_string($_GET['condition'])
    ? trim($_GET['condition'])
    : '';
$currentPageNum = isset($_GET['page']) && ctype_digit((string) $_GET['page']) && (int) $_GET['page'] > 0
    ? (int) $_GET['page']
    : 1;

if (!in_array($conditionFilter, $allowedConditions, true)) {
    $conditionFilter = '';
}

$categories = [];
$equipmentList = [];
$totalRecords = 0;
$totalPages = 1;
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
        $whereClauses[] = "(e.asset_tag LIKE :search_tag ESCAPE '!' OR e.name LIKE :search_name ESCAPE '!' OR e.serial_number LIKE :search_serial ESCAPE '!' OR e.location LIKE :search_location ESCAPE '!' OR c.name LIKE :search_category ESCAPE '!')";
        $params[':search_tag']      = $likeValue;
        $params[':search_name']     = $likeValue;
        $params[':search_serial']   = $likeValue;
        $params[':search_location'] = $likeValue;
        $params[':search_category'] = $likeValue;
    }

    if ($categoryId > 0) {
        $whereClauses[] = 'e.category_id = :category_id';
        $params[':category_id'] = $categoryId;
    }

    if ($conditionFilter !== '') {
        $whereClauses[] = 'e.condition_status = :condition_status';
        $params[':condition_status'] = $conditionFilter;
    }

    $whereSql = !empty($whereClauses) ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

    // 3. Count total matching rows for accurate pagination
    $countSql = 'SELECT COUNT(*)
                 FROM equipment_records e
                 INNER JOIN categories c ON e.category_id = c.id' . $whereSql;
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalRecords = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($totalRecords / $perPage));
    if ($currentPageNum > $totalPages) {
        $currentPageNum = $totalPages;
    }
    $offset = ($currentPageNum - 1) * $perPage;

    // 4. Fetch current page records
    $sql = 'SELECT e.id, e.asset_tag, e.name, e.serial_number, e.location,
                   e.condition_status, e.created_at, e.updated_at,
                   e.category_id, c.name AS category_name
            FROM equipment_records e
            INNER JOIN categories c ON e.category_id = c.id'
         . $whereSql
         . ' ORDER BY e.created_at DESC, e.id DESC
             LIMIT :limit OFFSET :offset';

    $stmt = $pdo->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $equipmentList = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Equipment list query error: ' . $e->getMessage());
    $pageError = 'Unable to load equipment records right now.';
}

/**
 * Builds pagination query URL preserving active search/category/condition filters.
 */
function buildEquipmentPageUrl(int $targetPage, string $search, int $categoryId, string $condition): string
{
    $query = [];
    if ($search !== '') {
        $query['search'] = $search;
    }
    if ($categoryId > 0) {
        $query['category_id'] = (string) $categoryId;
    }
    if ($condition !== '') {
        $query['condition'] = $condition;
    }
    if ($targetPage > 1) {
        $query['page'] = (string) $targetPage;
    }

    return 'equipment.php' . (!empty($query) ? '?' . http_build_query($query) : '');
}

$showingFrom = $totalRecords > 0 ? (($currentPageNum - 1) * $perPage) + 1 : 0;
$showingTo = $totalRecords > 0 ? min($totalRecords, $showingFrom + count($equipmentList) - 1) : 0;

$pageTitle = 'Equipment Records';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Inventory Management</div>
                <h2 class="page-title">Equipment Records</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="scan_qr.php" class="btn">
                        <i class="ti ti-qrcode icon me-1" aria-hidden="true"></i>
                        Scan QR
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
        <?php if ($pageError !== ''): ?>
            <div class="alert alert-danger mb-3" role="alert">
                <div class="d-flex align-items-center">
                    <i class="ti ti-alert-triangle icon alert-icon" aria-hidden="true"></i>
                    <div><?= e($pageError) ?></div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Search & Filter Card -->
        <div class="card mb-3 d-print-none">
            <div class="card-body">
                <form method="GET"
                      action="equipment.php"
                      id="equipmentFilterForm"
                      data-server-search="<?= e($search) ?>"
                      data-server-category="<?= $categoryId > 0 ? $categoryId : '' ?>"
                      data-server-condition="<?= e($conditionFilter) ?>"
                      data-server-paginated="<?= $totalPages > 1 ? 'true' : 'false' ?>">
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-4">
                            <label for="equipmentSearch" class="form-label">Search</label>
                            <div class="input-icon">
                                <span class="input-icon-addon">
                                    <i class="ti ti-search icon" aria-hidden="true"></i>
                                </span>
                                <input type="text"
                                       class="form-control"
                                       id="equipmentSearch"
                                       name="search"
                                       value="<?= e($search) ?>"
                                       placeholder="Asset tag, name, serial, location, category...">
                            </div>
                        </div>

                        <div class="col-12 col-sm-6 col-md-3">
                            <label for="categoryFilter" class="form-label">Category</label>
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
                            <label for="conditionFilter" class="form-label">Condition</label>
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

                        <div class="col-12 col-md-2">
                            <div class="btn-list flex-nowrap">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="ti ti-filter icon me-1" aria-hidden="true"></i>
                                    Filter
                                </button>
                                <a href="equipment.php" class="btn" title="Reset filters">
                                    Reset
                                </a>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Equipment Inventory Table Card -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="ti ti-list-details icon me-2 text-primary" aria-hidden="true"></i>
                    Inventory List
                </h3>
                <div class="card-actions">
                    <span id="equipmentRecordCount" class="badge bg-blue-lt">
                        <?= $totalRecords ?> record<?= $totalRecords === 1 ? '' : 's' ?>
                    </span>
                </div>
            </div>

            <?php if (empty($equipmentList)): ?>
                <div class="card-body">
                    <div class="empty">
                        <div class="empty-icon">
                            <i class="ti ti-search icon" aria-hidden="true"></i>
                        </div>
                        <p class="empty-title">No matching equipment records found</p>
                        <p class="empty-subtitle text-secondary">
                            Try adjusting your search keywords or selected filter options.
                        </p>
                        <?php if ($search !== '' || $categoryId > 0 || $conditionFilter !== ''): ?>
                            <div class="empty-action">
                                <a href="equipment.php" class="btn btn-outline-primary">
                                    <i class="ti ti-Filter-off icon me-1" aria-hidden="true"></i>
                                    Clear Filters
                                </a>
                            </div>
                        <?php endif; ?>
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
                                <th>Serial Number</th>
                                <th>Location</th>
                                <th>Condition</th>
                                <th class="w-1 text-end">Actions</th>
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
                                    <td class="text-secondary"><?= e((string) $item['category_name']) ?></td>
                                    <td class="text-secondary">
                                        <?= $item['serial_number'] !== null && $item['serial_number'] !== ''
                                            ? e((string) $item['serial_number'])
                                            : '<span class="fst-italic">N/A</span>' ?>
                                    </td>
                                    <td class="text-secondary"><?= e((string) $item['location']) ?></td>
                                    <td>
                                        <span class="badge <?= e(getConditionBadgeClass((string) $item['condition_status'])) ?>">
                                            <?= e((string) $item['condition_status']) ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <div class="btn-list flex-nowrap justify-content-end">
                                            <a href="view_equipment.php?id=<?= (int) $item['id'] ?>"
                                               class="btn btn-sm"
                                               title="View details &amp; QR code">
                                                <i class="ti ti-eye icon me-1" aria-hidden="true"></i>
                                                View
                                            </a>
                                            <a href="edit_equipment.php?id=<?= (int) $item['id'] ?>"
                                               class="btn btn-sm"
                                               title="Edit equipment">
                                                <i class="ti ti-edit icon me-1" aria-hidden="true"></i>
                                                Edit
                                            </a>
                                            <a href="delete_equipment.php?id=<?= (int) $item['id'] ?>"
                                               class="btn btn-sm btn-outline-danger"
                                               data-delete-equipment
                                               data-equipment-id="<?= (int) $item['id'] ?>"
                                               data-equipment-tag="<?= e((string) $item['asset_tag']) ?>"
                                               data-equipment-name="<?= e((string) $item['name']) ?>"
                                               title="Delete equipment">
                                                <i class="ti ti-trash icon me-1" aria-hidden="true"></i>
                                                Delete
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                            <!-- Shown by assets/js/app.js when live client-side filtering matches 0 rows -->
                            <tr id="emptyFilterRow" class="d-none">
                                <td colspan="7" class="text-center text-secondary py-4">
                                    No equipment records match your current search or filter.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="card-footer d-flex align-items-center">
                    <p id="equipmentPaginationSummary" class="m-0 text-secondary">
                        Showing <span><?= $showingFrom ?></span> to <span><?= $showingTo ?></span>
                        of <span><?= $totalRecords ?></span> entr<?= $totalRecords === 1 ? 'y' : 'ies' ?>
                    </p>
                    <ul class="pagination m-0 ms-auto">
                        <li class="page-item <?= $currentPageNum <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link"
                               href="<?= $currentPageNum > 1 ? e(buildEquipmentPageUrl($currentPageNum - 1, $search, $categoryId, $conditionFilter)) : '#' ?>"
                               <?= $currentPageNum <= 1 ? 'tabindex="-1" aria-disabled="true"' : '' ?>>
                                <i class="ti ti-chevron-left icon" aria-hidden="true"></i>
                                prev
                            </a>
                        </li>
                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <li class="page-item <?= $p === $currentPageNum ? 'active' : '' ?>">
                                <a class="page-link"
                                   href="<?= e(buildEquipmentPageUrl($p, $search, $categoryId, $conditionFilter)) ?>">
                                    <?= $p ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $currentPageNum >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link"
                               href="<?= $currentPageNum < $totalPages ? e(buildEquipmentPageUrl($currentPageNum + 1, $search, $categoryId, $conditionFilter)) : '#' ?>"
                               <?= $currentPageNum >= $totalPages ? 'tabindex="-1" aria-disabled="true"' : '' ?>>
                                next
                                <i class="ti ti-chevron-right icon" aria-hidden="true"></i>
                            </a>
                        </li>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Tabler Delete Equipment Confirmation Modal (Progressive Enhancement over delete_equipment.php) -->
<div class="modal modal-blur fade" id="deleteEquipmentModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
        <div class="modal-content">
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            <div class="modal-status bg-danger"></div>
            <div class="modal-body text-center py-4">
                <i class="ti ti-alert-triangle icon mb-2 text-danger icon-lg" aria-hidden="true"></i>
                <h3>Delete Equipment Record?</h3>
                <div class="text-secondary">
                    You are about to permanently delete
                    <strong id="modalDeleteEquipmentName">this item</strong>
                    (<span id="modalDeleteEquipmentTag" class="font-monospace"></span>).
                    This action cannot be undone.
                </div>
            </div>
            <div class="modal-footer">
                <div class="w-100">
                    <div class="row">
                        <div class="col">
                            <button type="button" class="btn w-100" data-bs-dismiss="modal">
                                Cancel
                            </button>
                        </div>
                        <div class="col">
                            <form method="POST" action="delete_equipment.php" id="modalDeleteEquipmentForm" class="m-0">
                                <?= csrfField() ?>
                                <input type="hidden" name="id" id="modalDeleteEquipmentId" value="">
                                <button type="submit" class="btn btn-danger w-100" data-loading-text="Deleting...">
                                    Confirm Delete
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
