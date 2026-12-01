<?php
declare(strict_types=1);

/**
 * Archived Equipment Viewing & Restoration Page (Tabler UI — Milestone 2)
 *
 * File: archived_equipment.php
 * Lists archived (`archived_at IS NOT NULL`) equipment records with search,
 * department/category filtering, pagination, and CSRF-protected restoration.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';
requireRole(['Administrator', 'Staff']);

require_once __DIR__ . '/config/database.php';

$errors = [];
$perPage = 15;

// Handle Restore POST action
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireValidCsrfToken();

    $action = isset($_POST['action']) && is_string($_POST['action'])
        ? trim($_POST['action'])
        : '';
    $restoreId = isset($_POST['id']) && ctype_digit((string) $_POST['id'])
        ? (int) $_POST['id']
        : 0;

    if ($action !== 'restore' || $restoreId <= 0) {
        $errors[] = 'Invalid restoration request.';
    } else {
        try {
            $findStmt = $pdo->prepare(
                'SELECT id, asset_tag, name, archived_at
                 FROM equipment_records
                 WHERE id = :id
                 LIMIT 1'
            );
            $findStmt->execute([':id' => $restoreId]);
            $target = $findStmt->fetch();

            if (!$target) {
                $errors[] = 'Equipment record not found.';
            } elseif ($target['archived_at'] === null) {
                $_SESSION['flash_success'] = 'Equipment "' . (string) $target['name'] . '" (' . (string) $target['asset_tag'] . ') is already active.';
                header('Location: equipment.php');
                exit;
            } else {
                $resStmt = $pdo->prepare(
                    'UPDATE equipment_records
                     SET archived_at = NULL
                     WHERE id = :id AND archived_at IS NOT NULL
                     LIMIT 1'
                );
                $resStmt->execute([':id' => $restoreId]);

                require_once __DIR__ . '/includes/audit.php';
                logActivity($pdo, 'equipment.restored', 'equipment', $restoreId, 'Restored equipment "' . (string) $target['name'] . '" (' . (string) $target['asset_tag'] . ') from archive.');
                $_SESSION['flash_success'] = 'Equipment "' . (string) $target['name'] . '" (' . (string) $target['asset_tag'] . ') was restored to active inventory.';
                header('Location: archived_equipment.php');
                exit;
            }
        } catch (PDOException $e) {
            error_log('Restore equipment error: ' . $e->getMessage());
            $errors[] = 'Unable to restore equipment right now. Please try again.';
        }
    }
}

$search = isset($_GET['search']) && is_string($_GET['search'])
    ? trim($_GET['search'])
    : '';
$departmentId = isset($_GET['department_id']) && ctype_digit((string) $_GET['department_id'])
    ? (int) $_GET['department_id']
    : 0;
$categoryId = isset($_GET['category_id']) && ctype_digit((string) $_GET['category_id'])
    ? (int) $_GET['category_id']
    : 0;
$currentPageNum = isset($_GET['page']) && ctype_digit((string) $_GET['page']) && (int) $_GET['page'] > 0
    ? (int) $_GET['page']
    : 1;

$departments = [];
$categories = [];
$archivedList = [];
$totalRecords = 0;
$totalPages = 1;

try {
    $departments = $pdo->query('SELECT id, code, name FROM departments ORDER BY name ASC')->fetchAll();
    $categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();

    $where = ['e.archived_at IS NOT NULL'];
    $params = [];

    if ($search !== '') {
        $likeValue = '%' . escapeLikePattern($search, '!') . '%';
        $where[] = "(
            e.asset_tag LIKE :s_tag ESCAPE '!'
            OR e.name LIKE :s_name ESCAPE '!'
            OR e.serial_number LIKE :s_serial ESCAPE '!'
            OR c.name LIKE :s_cat ESCAPE '!'
            OR d.code LIKE :s_dcode ESCAPE '!'
            OR d.name LIKE :s_dname ESCAPE '!'
            OR l.building LIKE :s_bldg ESCAPE '!'
            OR l.room LIKE :s_room ESCAPE '!'
        )";
        $params[':s_tag']    = $likeValue;
        $params[':s_name']   = $likeValue;
        $params[':s_serial'] = $likeValue;
        $params[':s_cat']    = $likeValue;
        $params[':s_dcode']  = $likeValue;
        $params[':s_dname']  = $likeValue;
        $params[':s_bldg']   = $likeValue;
        $params[':s_room']   = $likeValue;
    }

    if ($departmentId > 0) {
        $where[] = 'e.department_id = :department_id';
        $params[':department_id'] = $departmentId;
    }

    if ($categoryId > 0) {
        $where[] = 'e.category_id = :category_id';
        $params[':category_id'] = $categoryId;
    }

    $fromSql = ' FROM equipment_records e
                 INNER JOIN categories c ON e.category_id = c.id
                 INNER JOIN departments d ON e.department_id = d.id
                 INNER JOIN locations l ON e.location_id = l.id';
    $whereSql = ' WHERE ' . implode(' AND ', $where);

    $cntStmt = $pdo->prepare('SELECT COUNT(*)' . $fromSql . $whereSql);
    $cntStmt->execute($params);
    $totalRecords = (int) $cntStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($totalRecords / $perPage));
    if ($currentPageNum > $totalPages) {
        $currentPageNum = $totalPages;
    }
    $offset = ($currentPageNum - 1) * $perPage;

    $sql = 'SELECT e.id, e.asset_tag, e.name, e.serial_number,
                   e.total_qty, e.available_qty, e.condition_status, e.archived_at,
                   c.name AS category_name,
                   d.code AS department_code, d.name AS department_name,
                   l.building, l.room, l.storage_area'
         . $fromSql
         . $whereSql
         . ' ORDER BY e.archived_at DESC, e.id DESC
             LIMIT :limit OFFSET :offset';

    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $archivedList = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Archived equipment query error: ' . $e->getMessage());
    $errors[] = 'Unable to load archived equipment records right now.';
}

function buildArchivedPageUrl(int $targetPage, string $search, int $departmentId, int $categoryId): string
{
    $query = [];
    if ($search !== '') {
        $query['search'] = $search;
    }
    if ($departmentId > 0) {
        $query['department_id'] = (string) $departmentId;
    }
    if ($categoryId > 0) {
        $query['category_id'] = (string) $categoryId;
    }
    if ($targetPage > 1) {
        $query['page'] = (string) $targetPage;
    }

    return 'archived_equipment.php' . (!empty($query) ? '?' . http_build_query($query) : '');
}

$showingFrom = $totalRecords > 0 ? (($currentPageNum - 1) * $perPage) + 1 : 0;
$showingTo = $totalRecords > 0 ? min($totalRecords, $showingFrom + count($archivedList) - 1) : 0;

$pageTitle = 'Archived Equipment';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Inventory Management</div>
                <h2 class="page-title">Archived Equipment</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="equipment.php" class="btn btn-primary">
                        <i class="ti ti-packages icon me-1" aria-hidden="true"></i>
                        Active Equipment
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger mb-3" role="alert">
                <div class="d-flex">
                    <i class="ti ti-alert-triangle icon alert-icon" aria-hidden="true"></i>
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>

        <!-- Search & Filter Card -->
        <div class="card mb-3">
            <div class="card-body">
                <form method="GET" action="archived_equipment.php">
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-4">
                            <label for="archivedSearch" class="form-label">Search Archived</label>
                            <div class="input-icon">
                                <span class="input-icon-addon">
                                    <i class="ti ti-search icon" aria-hidden="true"></i>
                                </span>
                                <input type="text"
                                       class="form-control"
                                       id="archivedSearch"
                                       name="search"
                                       value="<?= e($search) ?>"
                                       placeholder="Asset tag, name, serial, location...">
                            </div>
                        </div>

                        <div class="col-12 col-sm-6 col-md-3">
                            <label for="archivedDepartmentFilter" class="form-label">Department</label>
                            <select class="form-select" id="archivedDepartmentFilter" name="department_id">
                                <option value="">All Departments</option>
                                <?php foreach ($departments as $dept): ?>
                                    <option value="<?= (int) $dept['id'] ?>"
                                        <?= $departmentId === (int) $dept['id'] ? 'selected' : '' ?>>
                                        <?= e((string) $dept['code'] . ' — ' . (string) $dept['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 col-sm-6 col-md-3">
                            <label for="archivedCategoryFilter" class="form-label">Category</label>
                            <select class="form-select" id="archivedCategoryFilter" name="category_id">
                                <option value="">All Categories</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int) $cat['id'] ?>"
                                        <?= $categoryId === (int) $cat['id'] ? 'selected' : '' ?>>
                                        <?= e((string) $cat['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 col-md-2">
                            <div class="btn-list flex-nowrap">
                                <button type="submit" class="btn btn-primary w-100">Filter</button>
                                <a href="archived_equipment.php" class="btn">Reset</a>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Archived Records Table Card -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="ti ti-archive icon me-2 text-secondary" aria-hidden="true"></i>
                    Historical Archived Records
                </h3>
                <div class="card-actions">
                    <span class="badge bg-secondary-lt">
                        <?= $totalRecords ?> archived
                    </span>
                </div>
            </div>

            <?php if (empty($archivedList)): ?>
                <div class="card-body">
                    <div class="empty">
                        <div class="empty-icon">
                            <i class="ti ti-archive icon" aria-hidden="true"></i>
                        </div>
                        <p class="empty-title">No archived equipment records</p>
                        <p class="empty-subtitle text-secondary">
                            Archived equipment items are stored here safely and excluded from active inventory lists.
                        </p>
                        <div class="empty-action">
                            <a href="equipment.php" class="btn btn-primary">
                                Return to Active Inventory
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
                                <th>Dept &amp; Category</th>
                                <th>Last Location</th>
                                <th class="text-center">Qty</th>
                                <th>Archived At</th>
                                <th class="w-1 text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($archivedList as $item): ?>
                                <tr>
                                    <td>
                                        <span class="asset-tag-pill"><?= e((string) $item['asset_tag']) ?></span>
                                    </td>
                                    <td>
                                        <div class="fw-medium"><?= e((string) $item['name']) ?></div>
                                        <div class="text-secondary small">
                                            Condition: <?= e((string) $item['condition_status']) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-azure-lt"><?= e((string) $item['department_code']) ?></span>
                                        <div class="text-secondary small mt-1"><?= e((string) $item['category_name']) ?></div>
                                    </td>
                                    <td class="text-secondary">
                                        <?= e(formatStructuredLocation(
                                            (string) $item['building'],
                                            (string) $item['room'],
                                            (string) $item['storage_area']
                                        )) ?>
                                    </td>
                                    <td class="text-center">
                                        <?= (int) $item['available_qty'] ?> / <?= (int) $item['total_qty'] ?>
                                    </td>
                                    <td class="text-secondary small">
                                        <?= e((string) $item['archived_at']) ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="btn-list flex-nowrap justify-content-end">
                                            <a href="view_equipment.php?id=<?= (int) $item['id'] ?>"
                                               class="btn btn-sm">
                                                <i class="ti ti-eye icon me-1" aria-hidden="true"></i>
                                                View
                                            </a>

                                            <form method="POST"
                                                  action="archived_equipment.php"
                                                  class="d-inline m-0"
                                                  data-restore-equipment
                                                  data-equipment-id="<?= (int) $item['id'] ?>"
                                                  data-equipment-tag="<?= e((string) $item['asset_tag']) ?>"
                                                  data-equipment-name="<?= e((string) $item['name']) ?>">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="restore">
                                                <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-success">
                                                    <i class="ti ti-archive-off icon me-1" aria-hidden="true"></i>
                                                    Restore
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="card-footer d-flex align-items-center">
                    <p class="m-0 text-secondary">
                        Showing <?= $showingFrom ?> to <?= $showingTo ?> of <?= $totalRecords ?> archived entr<?= $totalRecords === 1 ? 'y' : 'ies' ?>
                    </p>
                    <ul class="pagination m-0 ms-auto">
                        <li class="page-item <?= $currentPageNum <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link"
                               href="<?= $currentPageNum > 1 ? e(buildArchivedPageUrl($currentPageNum - 1, $search, $departmentId, $categoryId)) : '#' ?>"
                               <?= $currentPageNum <= 1 ? 'tabindex="-1" aria-disabled="true"' : '' ?>>
                                <i class="ti ti-chevron-left icon" aria-hidden="true"></i>
                                prev
                            </a>
                        </li>
                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <li class="page-item <?= $p === $currentPageNum ? 'active' : '' ?>">
                                <a class="page-link"
                                   href="<?= e(buildArchivedPageUrl($p, $search, $departmentId, $categoryId)) ?>">
                                    <?= $p ?>
                                </a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $currentPageNum >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link"
                               href="<?= $currentPageNum < $totalPages ? e(buildArchivedPageUrl($currentPageNum + 1, $search, $departmentId, $categoryId)) : '#' ?>"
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

<!-- Tabler Restore Equipment Confirmation Modal -->
<div class="modal modal-blur fade" id="restoreEquipmentModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
        <div class="modal-content">
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            <div class="modal-status bg-success"></div>
            <div class="modal-body text-center py-4">
                <i class="ti ti-archive-off icon mb-2 text-success icon-lg" aria-hidden="true"></i>
                <h3>Restore Equipment?</h3>
                <div class="text-secondary">
                    Restore <strong id="modalRestoreEquipmentName">this item</strong>
                    (<span id="modalRestoreEquipmentTag" class="font-monospace"></span>)
                    back into active inventory?
                </div>
            </div>
            <div class="modal-footer">
                <div class="w-100">
                    <div class="row">
                        <div class="col">
                            <button type="button" class="btn w-100" data-bs-dismiss="modal">Cancel</button>
                        </div>
                        <div class="col">
                            <form method="POST" action="archived_equipment.php" id="modalRestoreEquipmentForm" class="m-0">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="restore">
                                <input type="hidden" name="id" id="modalRestoreEquipmentId" value="">
                                <button type="submit" class="btn btn-success w-100" data-loading-text="Restoring...">
                                    Confirm Restore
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
