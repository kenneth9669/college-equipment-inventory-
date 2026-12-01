<?php
declare(strict_types=1);

/**
 * College Department Management Page (Tabler UI)
 *
 * File: departments.php
 * Allows the administrator to create, view, search, edit, and safely delete
 * academic/administrative departments while preventing deletion of departments
 * currently referenced by equipment records (`fk_equipment_department`).
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
requireRole(['Administrator', 'Staff']);

require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/config/database.php';

$errors = [];
$search = isset($_GET['search']) && is_string($_GET['search'])
    ? trim($_GET['search'])
    : '';

$editId = isset($_GET['edit_id']) && ctype_digit((string) $_GET['edit_id'])
    ? (int) $_GET['edit_id']
    : 0;

$formMode = 'create';
$formData = [
    'id'          => 0,
    'code'        => '',
    'name'        => '',
    'description' => '',
];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireValidCsrfToken();

    $action = isset($_POST['action']) && is_string($_POST['action'])
        ? trim($_POST['action'])
        : '';

    if ($action === 'create' || $action === 'update') {
        $postedId = isset($_POST['id']) && ctype_digit((string) $_POST['id'])
            ? (int) $_POST['id']
            : 0;

        $formData['id'] = $postedId;
        $formData['code'] = isset($_POST['code']) && is_string($_POST['code'])
            ? strtoupper(trim($_POST['code']))
            : '';
        $formData['name'] = isset($_POST['name']) && is_string($_POST['name'])
            ? trim($_POST['name'])
            : '';
        $formData['description'] = isset($_POST['description']) && is_string($_POST['description'])
            ? trim($_POST['description'])
            : '';

        if ($action === 'update') {
            $formMode = 'update';
            $editId = $postedId;
            if ($postedId <= 0) {
                $errors[] = 'Invalid department ID for update.';
            }
        }

        if ($formData['code'] === '') {
            $errors[] = 'Department Code is required.';
        } elseif (mb_strlen($formData['code']) > 20) {
            $errors[] = 'Department Code must not exceed 20 characters.';
        } elseif (!preg_match('/^[A-Za-z0-9\-_]+$/', $formData['code'])) {
            $errors[] = 'Department Code may only contain letters, numbers, hyphens (-), and underscores (_).';
        }

        if ($formData['name'] === '') {
            $errors[] = 'Department Name is required.';
        } elseif (mb_strlen($formData['name']) > 120) {
            $errors[] = 'Department Name must not exceed 120 characters.';
        }

        if (mb_strlen($formData['description']) > 255) {
            $errors[] = 'Description must not exceed 255 characters.';
        }

        // Check duplicate code or name
        if (empty($errors)) {
            try {
                if ($action === 'create') {
                    $dupStmt = $pdo->prepare(
                        'SELECT code, name FROM departments WHERE code = :code OR name = :name LIMIT 1'
                    );
                    $dupStmt->execute([
                        ':code' => $formData['code'],
                        ':name' => $formData['name'],
                    ]);
                } else {
                    $dupStmt = $pdo->prepare(
                        'SELECT code, name FROM departments WHERE (code = :code OR name = :name) AND id != :id LIMIT 1'
                    );
                    $dupStmt->execute([
                        ':code' => $formData['code'],
                        ':name' => $formData['name'],
                        ':id'   => $postedId,
                    ]);
                }

                $dupRow = $dupStmt->fetch();
                if ($dupRow) {
                    if (strcasecmp((string) $dupRow['code'], $formData['code']) === 0) {
                        $errors[] = 'Department Code "' . $formData['code'] . '" is already in use.';
                    } else {
                        $errors[] = 'A department named "' . $formData['name'] . '" already exists.';
                    }
                }
            } catch (PDOException $e) {
                error_log('Department duplicate check error: ' . $e->getMessage());
                $errors[] = 'Unable to verify department uniqueness right now.';
            }
        }

        if (empty($errors)) {
            try {
                $descVal = $formData['description'] !== '' ? $formData['description'] : null;

                if ($action === 'create') {
                    $stmt = $pdo->prepare(
                        'INSERT INTO departments (code, name, description) VALUES (:code, :name, :description)'
                    );
                    $stmt->execute([
                        ':code'        => $formData['code'],
                        ':name'        => $formData['name'],
                        ':description' => $descVal,
                    ]);
                    $newDeptId = (int) $pdo->lastInsertId();
                    require_once __DIR__ . '/includes/audit.php';
                    logActivity($pdo, 'department.created', 'department', $newDeptId, 'Created department "' . $formData['name'] . '" (' . $formData['code'] . ').');
                    $_SESSION['flash_success'] = 'Department "' . $formData['name'] . '" (' . $formData['code'] . ') was added successfully.';
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE departments SET code = :code, name = :name, description = :description WHERE id = :id'
                    );
                    $stmt->execute([
                        ':code'        => $formData['code'],
                        ':name'        => $formData['name'],
                        ':description' => $descVal,
                        ':id'          => $postedId,
                    ]);
                    require_once __DIR__ . '/includes/audit.php';
                    logActivity($pdo, 'department.updated', 'department', $postedId, 'Updated department "' . $formData['name'] . '" (' . $formData['code'] . ').');
                    $_SESSION['flash_success'] = 'Department "' . $formData['name'] . '" (' . $formData['code'] . ') was updated successfully.';
                }

                header('Location: departments.php');
                exit;
            } catch (PDOException $e) {
                error_log('Save department error: ' . $e->getMessage());
                if ($e->getCode() === '23000') {
                    $errors[] = 'That department code or name already exists.';
                } else {
                    $errors[] = 'Unable to save department right now. Please try again.';
                }
            }
        }
    } elseif ($action === 'delete') {
        $deleteId = isset($_POST['id']) && ctype_digit((string) $_POST['id'])
            ? (int) $_POST['id']
            : 0;

        if ($deleteId <= 0) {
            $errors[] = 'Invalid department ID selected for deletion.';
        } else {
            try {
                $checkStmt = $pdo->prepare('SELECT id, code, name FROM departments WHERE id = :id LIMIT 1');
                $checkStmt->execute([':id' => $deleteId]);
                $deptToDelete = $checkStmt->fetch();

                if (!$deptToDelete) {
                    $errors[] = 'Department not found. It may have already been deleted.';
                } else {
                    $usageStmt = $pdo->prepare(
                        'SELECT COUNT(*) FROM equipment_records WHERE department_id = :department_id'
                    );
                    $usageStmt->execute([':department_id' => $deleteId]);
                    $inUseCount = (int) $usageStmt->fetchColumn();

                    if ($inUseCount > 0) {
                        $errors[] = 'Cannot delete "' . (string) $deptToDelete['name'] . '" because '
                            . $inUseCount . ' equipment record(s) (active or archived) belong to this department.';
                    } else {
                        $delStmt = $pdo->prepare('DELETE FROM departments WHERE id = :id LIMIT 1');
                        $delStmt->execute([':id' => $deleteId]);

                        require_once __DIR__ . '/includes/audit.php';
                        logActivity($pdo, 'department.deleted', 'department', $deleteId, 'Deleted department "' . (string) $deptToDelete['name'] . '" (' . (string) $deptToDelete['code'] . ').');
                        $_SESSION['flash_success'] = 'Department "' . (string) $deptToDelete['name'] . '" was deleted successfully.';
                        header('Location: departments.php');
                        exit;
                    }
                }
            } catch (PDOException $e) {
                error_log('Delete department error: ' . $e->getMessage());
                if ($e->getCode() === '23000') {
                    $errors[] = 'This department cannot be deleted because equipment records still reference it.';
                } else {
                    $errors[] = 'Unable to delete department right now. Please try again.';
                }
            }
        }
    } else {
        $errors[] = 'Invalid action submitted.';
    }
}

if ($editId > 0 && empty($errors) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    try {
        $editStmt = $pdo->prepare('SELECT id, code, name, description FROM departments WHERE id = :id LIMIT 1');
        $editStmt->execute([':id' => $editId]);
        $editRow = $editStmt->fetch();

        if ($editRow) {
            $formMode = 'update';
            $formData = [
                'id'          => (int) $editRow['id'],
                'code'        => (string) $editRow['code'],
                'name'        => (string) $editRow['name'],
                'description' => (string) ($editRow['description'] ?? ''),
            ];
        } else {
            $errors[] = 'Requested department to edit was not found.';
        }
    } catch (PDOException $e) {
        error_log('Load department for edit error: ' . $e->getMessage());
        $errors[] = 'Unable to load department details for editing.';
    }
}

$departments = [];
try {
    $sql = 'SELECT d.id, d.code, d.name, d.description,
                   COUNT(e.id) AS total_records,
                   COALESCE(SUM(CASE WHEN e.archived_at IS NULL THEN 1 ELSE 0 END), 0) AS active_records,
                   COALESCE(SUM(CASE WHEN e.archived_at IS NOT NULL THEN 1 ELSE 0 END), 0) AS archived_records
            FROM departments d
            LEFT JOIN equipment_records e ON e.department_id = d.id';
    $params = [];

    if ($search !== '') {
        $likeValue = '%' . escapeLikePattern($search, '!') . '%';
        $sql .= " WHERE (d.code LIKE :search_code ESCAPE '!' OR d.name LIKE :search_name ESCAPE '!' OR d.description LIKE :search_desc ESCAPE '!')";
        $params[':search_code'] = $likeValue;
        $params[':search_name'] = $likeValue;
        $params[':search_desc'] = $likeValue;
    }

    $sql .= ' GROUP BY d.id, d.code, d.name, d.description
              ORDER BY d.name ASC';

    $listStmt = $pdo->prepare($sql);
    $listStmt->execute($params);
    $departments = $listStmt->fetchAll();
} catch (PDOException $e) {
    error_log('Load departments list error: ' . $e->getMessage());
    $errors[] = 'Unable to load departments list right now.';
}

$pageTitle = 'Departments';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Inventory Management</div>
                <h2 class="page-title">College Departments</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="equipment.php" class="btn">
                        <i class="ti ti-packages icon me-1" aria-hidden="true"></i>
                        View Equipment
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
                    <div>
                        <h4 class="alert-title">Please review the following:</h4>
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="row row-cards">
            <!-- Left Column: Add or Edit Department -->
            <div class="col-12 col-lg-4">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti <?= $formMode === 'update' ? 'ti-edit' : 'ti-circle-plus' ?> icon me-2 text-primary" aria-hidden="true"></i>
                            <?= $formMode === 'update' ? 'Edit Department' : 'Add New Department' ?>
                        </h3>
                    </div>

                    <form method="POST" action="departments.php" class="needs-validation" novalidate>
                        <div class="card-body">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="<?= e($formMode) ?>">
                            <?php if ($formMode === 'update'): ?>
                                <input type="hidden" name="id" value="<?= (int) $formData['id'] ?>">
                            <?php endif; ?>

                            <div class="mb-3">
                                <label for="departmentCode" class="form-label required">Department Code</label>
                                <input type="text"
                                       class="form-control"
                                       id="departmentCode"
                                       name="code"
                                       value="<?= e($formData['code']) ?>"
                                       maxlength="20"
                                       pattern="[A-Za-z0-9\-_]+"
                                       placeholder="e.g., IT, ENGSCI, LIB"
                                       required>
                                <small class="form-hint">Short institutional code (letters, numbers, hyphens, underscores).</small>
                                <div class="invalid-feedback">Please enter a valid Department Code.</div>
                            </div>

                            <div class="mb-3">
                                <label for="departmentName" class="form-label required">Department Name</label>
                                <input type="text"
                                       class="form-control"
                                       id="departmentName"
                                       name="name"
                                       value="<?= e($formData['name']) ?>"
                                       maxlength="120"
                                       placeholder="e.g., Information Technology Department"
                                       required>
                                <div class="invalid-feedback">Please enter a Department Name.</div>
                            </div>

                            <div class="mb-0">
                                <label for="departmentDescription" class="form-label">Description</label>
                                <textarea class="form-control"
                                          id="departmentDescription"
                                          name="description"
                                          rows="3"
                                          maxlength="255"
                                          placeholder="Optional responsibilities or scope..."><?= e($formData['description']) ?></textarea>
                            </div>
                        </div>

                        <div class="card-footer">
                            <div class="btn-list justify-content-end">
                                <?php if ($formMode === 'update'): ?>
                                    <a href="departments.php" class="btn">Cancel Edit</a>
                                <?php endif; ?>
                                <button type="submit"
                                        class="btn btn-primary"
                                        data-loading-text="<?= $formMode === 'update' ? 'Updating...' : 'Adding...' ?>">
                                    <i class="ti ti-check icon me-1" aria-hidden="true"></i>
                                    <?= $formMode === 'update' ? 'Update Department' : 'Add Department' ?>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Right Column: Search & Departments Table -->
            <div class="col-12 col-lg-8">
                <div class="card mb-3">
                    <div class="card-body">
                        <form method="GET" action="departments.php">
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-sm-8">
                                    <label for="departmentSearch" class="form-label">Search Departments</label>
                                    <div class="input-icon">
                                        <span class="input-icon-addon">
                                            <i class="ti ti-search icon" aria-hidden="true"></i>
                                        </span>
                                        <input type="text"
                                               class="form-control"
                                               id="departmentSearch"
                                               name="search"
                                               value="<?= e($search) ?>"
                                               placeholder="Search by code, department name, or description...">
                                    </div>
                                </div>
                                <div class="col-12 col-sm-4">
                                    <div class="btn-list flex-nowrap">
                                        <button type="submit" class="btn btn-primary w-100">
                                            <i class="ti ti-search icon me-1" aria-hidden="true"></i>
                                            Search
                                        </button>
                                        <a href="departments.php" class="btn">Reset</a>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-building icon me-2 text-primary" aria-hidden="true"></i>
                            Registered Departments
                        </h3>
                        <div class="card-actions">
                            <span class="badge bg-blue-lt"><?= count($departments) ?> total</span>
                        </div>
                    </div>

                    <?php if (empty($departments)): ?>
                        <div class="card-body">
                            <div class="empty">
                                <div class="empty-icon">
                                    <i class="ti ti-building icon" aria-hidden="true"></i>
                                </div>
                                <p class="empty-title">No departments found</p>
                                <p class="empty-subtitle text-secondary">
                                    Add a department on the left or clear your search filter.
                                </p>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-vcenter table-hover card-table">
                                <thead>
                                    <tr>
                                        <th>Code</th>
                                        <th>Department Name</th>
                                        <th>Description</th>
                                        <th>Equipment</th>
                                        <th class="w-1 text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($departments as $dept): ?>
                                        <?php
                                        $activeCnt = (int) $dept['active_records'];
                                        $archivedCnt = (int) $dept['archived_records'];
                                        $totalCnt = (int) $dept['total_records'];
                                        ?>
                                        <tr>
                                            <td>
                                                <span class="asset-tag-pill"><?= e((string) $dept['code']) ?></span>
                                            </td>
                                            <td class="fw-semibold"><?= e((string) $dept['name']) ?></td>
                                            <td class="text-secondary small">
                                                <?= $dept['description'] !== null && $dept['description'] !== ''
                                                    ? e((string) $dept['description'])
                                                    : '<span class="fst-italic">No description</span>' ?>
                                            </td>
                                            <td>
                                                <a href="equipment.php?department_id=<?= (int) $dept['id'] ?>"
                                                   class="badge bg-blue-lt text-decoration-none">
                                                    <?= $activeCnt ?> active
                                                </a>
                                                <?php if ($archivedCnt > 0): ?>
                                                    <span class="badge bg-secondary-lt ms-1"><?= $archivedCnt ?> archived</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end">
                                                <div class="btn-list flex-nowrap justify-content-end">
                                                    <a href="departments.php?edit_id=<?= (int) $dept['id'] ?>"
                                                       class="btn btn-sm"
                                                       title="Edit department">
                                                        <i class="ti ti-edit icon me-1" aria-hidden="true"></i>
                                                        Edit
                                                    </a>

                                                    <form method="POST"
                                                          action="departments.php"
                                                          class="d-inline m-0"
                                                          data-delete-entity
                                                          data-modal-target="#deleteDepartmentModal"
                                                          data-entity-id="<?= (int) $dept['id'] ?>"
                                                          data-entity-name="<?= e((string) $dept['name']) ?>"
                                                          data-entity-count="<?= $totalCnt ?>">
                                                        <?= csrfField() ?>
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="id" value="<?= (int) $dept['id'] ?>">
                                                        <button type="submit"
                                                                class="btn btn-sm btn-outline-danger"
                                                                title="Delete department">
                                                            <i class="ti ti-trash icon me-1" aria-hidden="true"></i>
                                                            Delete
                                                        </button>
                                                    </form>
                                                </div>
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

<!-- Tabler Delete Department Confirmation Modal -->
<div class="modal modal-blur fade" id="deleteDepartmentModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
        <div class="modal-content">
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            <div class="modal-status bg-danger"></div>
            <div class="modal-body text-center py-4">
                <i class="ti ti-alert-triangle icon mb-2 text-danger icon-lg" aria-hidden="true"></i>
                <h3>Delete Department?</h3>
                <div class="text-secondary" data-modal-entity-message>
                    Are you sure you want to delete this department?
                </div>
            </div>
            <div class="modal-footer">
                <div class="w-100">
                    <div class="row">
                        <div class="col">
                            <button type="button" class="btn w-100" data-bs-dismiss="modal">Cancel</button>
                        </div>
                        <div class="col">
                            <form method="POST" action="departments.php" id="modalDeleteDepartmentForm" class="m-0">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" data-modal-entity-id value="">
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
