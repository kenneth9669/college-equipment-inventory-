<?php
declare(strict_types=1);

/**
 * Active Equipment Inventory, Search, Multi-Filter & Pagination Page (Tabler UI)
 *
 * File: equipment.php
 * Displays active (`archived_at IS NULL`) equipment records with server-side
 * search, filtering (department, location, category, derived availability, condition),
 * pagination, and soft-archive modal.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';
requireAdminLogin();

require_once __DIR__ . '/config/database.php';

$allowedAvailabilities = ['Available', 'Low Stock', 'All Borrowed', 'Maintenance'];
$allowedConditions = ['Good', 'Fair', 'Needs Repair'];
$perPage = 15;

// Read and sanitize GET search/filter/page parameters
$search = isset($_GET['search']) && is_string($_GET['search'])
    ? trim($_GET['search'])
    : '';
$departmentId = isset($_GET['department_id']) && ctype_digit((string) $_GET['department_id'])
    ? (int) $_GET['department_id']
    : 0;
$locationId = isset($_GET['location_id']) && ctype_digit((string) $_GET['location_id'])
    ? (int) $_GET['location_id']
    : 0;
$categoryId = isset($_GET['category_id']) && ctype_digit((string) $_GET['category_id'])
    ? (int) $_GET['category_id']
    : 0;
$availabilityFilter = isset($_GET['availability']) && is_string($_GET['availability'])
    ? trim($_GET['availability'])
    : '';
$conditionFilter = isset($_GET['condition']) && is_string($_GET['condition'])
    ? trim($_GET['condition'])
    : '';
$currentPageNum = isset($_GET['page']) && ctype_digit((string) $_GET['page']) && (int) $_GET['page'] > 0
    ? (int) $_GET['page']
    : 1;

if (!in_array($availabilityFilter, $allowedAvailabilities, true)) {
    $availabilityFilter = '';
}
if (!in_array($conditionFilter, $allowedConditions, true)) {
    $conditionFilter = '';
}

$departments = [];
$locations = [];
$categories = [];
$equipmentList = [];
$totalRecords = 0;
$archivedTotal = 0;
$totalPages = 1;
$pageError = '';

$availabilityCaseSql = getAvailabilitySqlCase('e');

try {
    // 1. Load filter dropdown options & archived badge count
    $departments = $pdo->query('SELECT id, code, name FROM departments ORDER BY name ASC')->fetchAll();
    $locations = $pdo->query('SELECT id, building, room, storage_area FROM locations ORDER BY building ASC, room ASC, storage_area ASC')->fetchAll();
    $categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
    $archivedTotal = (int) $pdo->query('SELECT COUNT(*) FROM equipment_records WHERE archived_at IS NOT NULL')->fetchColumn();

    // 2. Build dynamic WHERE conditions safely (strictly active inventory: archived_at IS NULL)
    $whereClauses = ['e.archived_at IS NULL'];
    $params = [];

    if ($search !== '') {
        $likeValue = '%' . escapeLikePattern($search, '!') . '%';
        $whereClauses[] = "(
            e.asset_tag LIKE :s_tag ESCAPE '!'
            OR e.name LIKE :s_name ESCAPE '!'
            OR e.serial_number LIKE :s_serial ESCAPE '!'
            OR c.name LIKE :s_cat ESCAPE '!'
            OR d.code LIKE :s_dcode ESCAPE '!'
            OR d.name LIKE :s_dname ESCAPE '!'
            OR l.building LIKE :s_bldg ESCAPE '!'
            OR l.room LIKE :s_room ESCAPE '!'
            OR l.storage_area LIKE :s_storage ESCAPE '!'
        )";
        $params[':s_tag']     = $likeValue;
        $params[':s_name']    = $likeValue;
        $params[':s_serial']  = $likeValue;
        $params[':s_cat']     = $likeValue;
        $params[':s_dcode']   = $likeValue;
        $params[':s_dname']   = $likeValue;
        $params[':s_bldg']    = $likeValue;
        $params[':s_room']    = $likeValue;
        $params[':s_storage'] = $likeValue;
    }

    if ($departmentId > 0) {
        $whereClauses[] = 'e.department_id = :department_id';
        $params[':department_id'] = $departmentId;
    }

    if ($locationId > 0) {
        $whereClauses[] = 'e.location_id = :location_id';
        $params[':location_id'] = $locationId;
    }

    if ($categoryId > 0) {
        $whereClauses[] = 'e.category_id = :category_id';
        $params[':category_id'] = $categoryId;
    }

    if ($availabilityFilter !== '') {
        $whereClauses[] = "({$availabilityCaseSql}) = :availability_status";
        $params[':availability_status'] = $availabilityFilter;
    }

    if ($conditionFilter !== '') {
        $whereClauses[] = 'e.condition_status = :condition_status';
        $params[':condition_status'] = $conditionFilter;
    }

    $fromJoinsSql = ' FROM equipment_records e
                      INNER JOIN categories c ON e.category_id = c.id
                      INNER JOIN departments d ON e.department_id = d.id
                      INNER JOIN locations l ON e.location_id = l.id';
    $whereSql = ' WHERE ' . implode(' AND ', $whereClauses);

    // 3. Count matching active rows for pagination
    $countStmt = $pdo->prepare('SELECT COUNT(*)' . $fromJoinsSql . $whereSql);
    $countStmt->execute($params);
    $totalRecords = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($totalRecords / $perPage));
    if ($currentPageNum > $totalPages) {
        $currentPageNum = $totalPages;
    }
    $offset = ($currentPageNum - 1) * $perPage;

    // 4. Fetch current page records with derived availability
    $sql = "SELECT e.id, e.asset_tag, e.name, e.serial_number,
                   e.category_id, e.department_id, e.location_id,
                   e.total_qty, e.available_qty, e.condition_status,
                   e.created_at, e.updated_at,
                   c.name AS category_name,
                   d.code AS department_code, d.name AS department_name,
                   l.building, l.room, l.storage_area,
                   ({$availabilityCaseSql}) AS availability_status"
         . $fromJoinsSql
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
 * Builds pagination URL preserving all active search and filter parameters.
 */
function buildEquipmentPageUrl(
    int $targetPage,
    string $search,
    int $departmentId,
    int $locationId,
    int $categoryId,
    string $availability,
    string $condition
): string {
    $query = [];
    if ($search !== '') {
        $query['search'] = $search;
    }
    if ($departmentId > 0) {
        $query['department_id'] = (string) $departmentId;
    }
    if ($locationId > 0) {
        $query['location_id'] = (string) $locationId;
    }
    if ($categoryId > 0) {
        $query['category_id'] = (string) $categoryId;
    }
    if ($availability !== '') {
        $query['availability'] = $availability;
    }
    if ($condition !== '') {
        $query['condition'] = $condition;
    }
    if ($targetPage > 1) {
        $query['page'] = (string) $targetPage;
    }

    return 'equipment.php' . (!empty($query) ? '?' . http_build_query($query) : '');
}

$hasActiveFilters = $search !== ''
    || $departmentId > 0
    || $locationId > 0
    || $categoryId > 0
    || $availabilityFilter !== ''
    || $conditionFilter !== '';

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
                    <?php if (isStaffOrAdmin()): ?>
                        <a href="archived_equipment.php" class="btn">
                            <i class="ti ti-archive icon me-1" aria-hidden="true"></i>
                            Archived
                            <?php if ($archivedTotal > 0): ?>
                                <span class="badge bg-secondary-lt ms-1"><?= $archivedTotal ?></span>
                            <?php endif; ?>
                        </a>
                    <?php endif; ?>
                    <a href="scan_qr.php" class="btn">
                        <i class="ti ti-qrcode icon me-1" aria-hidden="true"></i>
                        Scan QR
                    </a>
                    <a href="submit_borrowing.php" class="btn btn-outline-primary">
                        <i class="ti ti-file-plus icon me-1" aria-hidden="true"></i>
                        Request Borrow
                    </a>
                    <?php if (isStaffOrAdmin()): ?>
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
        <?php if ($pageError !== ''): ?>
            <div class="alert alert-danger mb-3" role="alert">
                <div class="d-flex align-items-center">
                    <i class="ti ti-alert-triangle icon alert-icon" aria-hidden="true"></i>
                    <div><?= e($pageError) ?></div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Search & Multi-Filter Card -->
        <div class="card mb-3 d-print-none">
            <div class="card-body">
                <form method="GET"
                      action="equipment.php"
                      id="equipmentFilterForm"
                      data-server-search="<?= e($search) ?>"
                      data-server-department="<?= $departmentId > 0 ? $departmentId : '' ?>"
                      data-server-location="<?= $locationId > 0 ? $locationId : '' ?>"
                      data-server-category="<?= $categoryId > 0 ? $categoryId : '' ?>"
                      data-server-availability="<?= e($availabilityFilter) ?>"
                      data-server-condition="<?= e($conditionFilter) ?>"
                      data-server-paginated="<?= $totalPages > 1 ? 'true' : 'false' ?>">
                    <?php if ($conditionFilter !== ''): ?>
                        <input type="hidden" name="condition" id="conditionFilter" value="<?= e($conditionFilter) ?>">
                    <?php endif; ?>

                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-lg-3">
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
                                       placeholder="Asset tag, name, serial, room...">
                            </div>
                        </div>

                        <div class="col-12 col-sm-6 col-lg-2">
                            <label for="departmentFilter" class="form-label">Department</label>
                            <select class="form-select" id="departmentFilter" name="department_id">
                                <option value="">All Departments</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?= (int) $dept['id'] ?>"
                                        <?= $departmentId === (int) $dept['id'] ? 'selected' : '' ?>>
                                        <?= e((string) $dept['code'] . ' — ' . (string) $dept['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 col-sm-6 col-lg-3">
                            <label for="locationFilter" class="form-label">Location</label>
                            <select class="form-select" id="locationFilter" name="location_id">
                                <option value="">All Locations</option>
                                <?php foreach ($locations as $loc): ?>
                                    <?php
                                    $locOptionLabel = formatStructuredLocation(
                                        (string) $loc['building'],
                                        (string) $loc['room'],
                                        (string) $loc['storage_area']
                                    );
                                    ?>
                                    <option value="<?= (int) $loc['id'] ?>"
                                        <?= $locationId === (int) $loc['id'] ? 'selected' : '' ?>>
                                        <?= e($locOptionLabel) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 col-sm-6 col-lg-2">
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

                        <div class="col-12 col-sm-6 col-lg-2">
                            <label for="availabilityFilter" class="form-label">Availability</label>
                            <select class="form-select" id="availabilityFilter" name="availability">
                                <option value="">All Statuses</option>
                                <?php foreach ($allowedAvailabilities as $avail): ?>
                                    <option value="<?= e($avail) ?>"
                                        <?= $availabilityFilter === $avail ? 'selected' : '' ?>>
                                        <?= e($avail) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 d-flex justify-content-between align-items-center pt-1">
                            <div class="small text-secondary">
                                <?php if ($conditionFilter !== ''): ?>
                                    Condition filter active:
                                    <span class="badge <?= e(getConditionBadgeClass($conditionFilter)) ?>"><?= e($conditionFilter) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="btn-list">
                                <a href="equipment.php" class="btn btn-sm" title="Reset all filters">Reset</a>
                                <button type="submit" class="btn btn-sm btn-primary">
                                    <i class="ti ti-filter icon me-1" aria-hidden="true"></i>
                                    Apply Filters
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Active Equipment Table Card -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="ti ti-list-details icon me-2 text-primary" aria-hidden="true"></i>
                    Active Inventory List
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
                        <p class="empty-title">No matching active equipment found</p>
                        <p class="empty-subtitle text-secondary">
                            Adjust your search or filters, or check Archived Equipment for retired records.
                        </p>
                        <?php if ($hasActiveFilters): ?>
                            <div class="empty-action">
                                <a href="equipment.php" class="btn btn-outline-primary">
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
                                <th>Equipment</th>
                                <th>Dept &amp; Category</th>
                                <th>Structured Location</th>
                                <th class="text-center">Quantity</th>
                                <th>Availability &amp; Condition</th>
                                <th class="w-1 text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody id="equipmentTableBody">
                            <?php foreach ($equipmentList as $item): ?>
                                <?php
                                $totalQty = (int) $item['total_qty'];
                                $availQty = (int) $item['available_qty'];
                                $condStatus = (string) $item['condition_status'];
                                $availStatus = deriveAvailabilityStatus($condStatus, $totalQty, $availQty);

                                $searchIndex = strtolower(
                                    (string) $item['asset_tag'] . ' ' .
                                    (string) $item['name'] . ' ' .
                                    (string) ($item['serial_number'] ?? '') . ' ' .
                                    (string) $item['category_name'] . ' ' .
                                    (string) $item['department_code'] . ' ' .
                                    (string) $item['department_name'] . ' ' .
                                    (string) $item['building'] . ' ' .
                                    (string) $item['room'] . ' ' .
                                    (string) $item['storage_area']
                                );
                                ?>
                                <tr data-search="<?= e($searchIndex) ?>"
                                    data-department="<?= (int) $item['department_id'] ?>"
                                    data-location="<?= (int) $item['location_id'] ?>"
                                    data-category="<?= (int) $item['category_id'] ?>"
                                    data-availability="<?= e($availStatus) ?>"
                                    data-condition="<?= e($condStatus) ?>">
                                    <td>
                                        <span class="asset-tag-pill">
                                            <?= e((string) $item['asset_tag']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="fw-medium"><?= e((string) $item['name']) ?></div>
                                        <div class="text-secondary small">
                                            <?= $item['serial_number'] !== null && $item['serial_number'] !== ''
                                                ? 'S/N: ' . e((string) $item['serial_number'])
                                                : 'No serial number' ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div>
                                            <span class="badge bg-azure-lt"><?= e((string) $item['department_code']) ?></span>
                                        </div>
                                        <div class="text-secondary small mt-1"><?= e((string) $item['category_name']) ?></div>
                                    </td>
                                    <td>
                                        <div class="fw-medium">
                                            <?= e((string) $item['building']) ?> &rsaquo; <?= e((string) $item['room']) ?>
                                        </div>
                                        <?php if ((string) $item['storage_area'] !== ''): ?>
                                            <div class="text-secondary small">
                                                <i class="ti ti-archive icon me-1" aria-hidden="true" style="font-size: 0.9rem;"></i><?= e((string) $item['storage_area']) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="fw-bold"><?= $availQty ?></span>
                                        <span class="text-secondary">/ <?= $totalQty ?></span>
                                        <div class="text-secondary small">avail</div>
                                    </td>
                                    <td>
                                        <div>
                                            <span class="badge <?= e(getAvailabilityBadgeClass($availStatus)) ?>">
                                                <?= e($availStatus) ?>
                                            </span>
                                        </div>
                                        <div class="small text-secondary mt-1">
                                            Condition: <?= e($condStatus) ?>
                                        </div>
                                    </td>
                                    <td class="text-end">
                                        <div class="btn-list flex-nowrap justify-content-end">
                                            <a href="view_equipment.php?id=<?= (int) $item['id'] ?>"
                                               class="btn btn-sm"
                                               title="View details &amp; QR code">
                                                <i class="ti ti-eye icon me-1" aria-hidden="true"></i>
                                                View
                                            </a>
                                            <?php if ($availQty > 0 && $condStatus !== 'Needs Repair'): ?>
                                                <a href="submit_borrowing.php?equipment_id=<?= (int) $item['id'] ?>"
                                                   class="btn btn-sm btn-outline-primary"
                                                   title="Submit borrowing request">
                                                    <i class="ti ti-file-plus icon me-1" aria-hidden="true"></i>
                                                    Borrow
                                                </a>
                                            <?php endif; ?>
                                            <?php if (isStaffOrAdmin()): ?>
                                                <a href="edit_equipment.php?id=<?= (int) $item['id'] ?>"
                                                   class="btn btn-sm"
                                                   title="Edit equipment">
                                                    <i class="ti ti-edit icon me-1" aria-hidden="true"></i>
                                                    Edit
                                                </a>
                                                <a href="delete_equipment.php?id=<?= (int) $item['id'] ?>"
                                                   class="btn btn-sm btn-outline-warning"
                                                   data-delete-equipment
                                                   data-equipment-id="<?= (int) $item['id'] ?>"
                                                   data-equipment-tag="<?= e((string) $item['asset_tag']) ?>"
                                                   data-equipment-name="<?= e((string) $item['name']) ?>"
                                                   title="Archive equipment">
                                                    <i class="ti ti-archive icon me-1" aria-hidden="true"></i>
                                                    Archive
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>

                            <tr id="emptyFilterRow" class="d-none">
                                <td colspan="7" class="text-center text-secondary py-4">
                                    No active equipment records match your current search or filter.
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
                               href="<?= $currentPageNum > 1 ? e(buildEquipmentPageUrl($currentPageNum - 1, $search, $departmentId, $locationId, $categoryId, $availabilityFilter, $conditionFilter)) : '#' ?>"
                               <?= $currentPageNum <= 1 ? 'tabindex="-1" aria-disabled="true"' : '' ?>>
                                <i class="ti ti-chevron-left icon" aria-hidden="true"></i>
                                prev
                            </a>
                        </li>
                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <li class="page-item <?= $p === $currentPageNum ? 'active' : '' ?>">
                                <a class="page-link"
                                   href="<?= e(buildEquipmentPageUrl($p, $search, $departmentId, $locationId, $categoryId, $availabilityFilter, $conditionFilter)) ?>">
                                    <?= $p ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $currentPageNum >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link"
                               href="<?= $currentPageNum < $totalPages ? e(buildEquipmentPageUrl($currentPageNum + 1, $search, $departmentId, $locationId, $categoryId, $availabilityFilter, $conditionFilter)) : '#' ?>"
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

<!-- Tabler Archive Equipment Confirmation Modal -->
<div class="modal modal-blur fade" id="deleteEquipmentModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
        <div class="modal-content">
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            <div class="modal-status bg-warning"></div>
            <div class="modal-body text-center py-4">
                <i class="ti ti-archive icon mb-2 text-warning icon-lg" aria-hidden="true"></i>
                <h3>Archive Equipment Record?</h3>
                <div class="text-secondary">
                    Archive <strong id="modalDeleteEquipmentName">this item</strong>
                    (<span id="modalDeleteEquipmentTag" class="font-monospace"></span>)?
                    It will be hidden from active inventory while preserving its history and can be restored anytime.
                </div>
            </div>
            <div class="modal-footer">
                <div class="w-100">
                    <div class="row">
                        <div class="col">
                            <button type="button" class="btn w-100" data-bs-dismiss="modal">Cancel</button>
                        </div>
                        <div class="col">
                            <form method="POST" action="delete_equipment.php" id="modalDeleteEquipmentForm" class="m-0">
                                <?= csrfField() ?>
                                <input type="hidden" name="id" id="modalDeleteEquipmentId" value="">
                                <button type="submit" class="btn btn-warning w-100" data-loading-text="Archiving...">
                                    Archive Record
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
