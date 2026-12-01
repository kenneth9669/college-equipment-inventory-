<?php
declare(strict_types=1);

/**
 * Equipment Category Management Page (Tabler UI)
 *
 * File: categories.php
 * Allows the administrator to view, search, add, edit, and safely delete
 * equipment categories while respecting the foreign-key relationship with
 * `equipment_records` (ON DELETE RESTRICT).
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
    'name'        => '',
    'description' => '',
];

// Handle Add / Update / Delete POST actions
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
                $errors[] = 'Invalid category ID for update.';
            }
        }

        if ($formData['name'] === '') {
            $errors[] = 'Category Name is required.';
        } elseif (mb_strlen($formData['name']) > 80) {
            $errors[] = 'Category Name must not exceed 80 characters.';
        }

        if (mb_strlen($formData['description']) > 255) {
            $errors[] = 'Description must not exceed 255 characters.';
        }

        // Check duplicate category name
        if (empty($errors)) {
            try {
                if ($action === 'create') {
                    $dupStmt = $pdo->prepare(
                        'SELECT id FROM categories WHERE name = :name LIMIT 1'
                    );
                    $dupStmt->execute([':name' => $formData['name']]);
                } else {
                    $dupStmt = $pdo->prepare(
                        'SELECT id FROM categories WHERE name = :name AND id != :id LIMIT 1'
                    );
                    $dupStmt->execute([
                        ':name' => $formData['name'],
                        ':id'   => $postedId,
                    ]);
                }

                if ($dupStmt->fetch()) {
                    $errors[] = 'A category named "' . $formData['name'] . '" already exists.';
                }
            } catch (PDOException $e) {
                error_log('Category duplicate check error: ' . $e->getMessage());
                $errors[] = 'Unable to verify category name right now.';
            }
        }

        // Save new or updated category
        if (empty($errors)) {
            try {
                $descriptionValue = $formData['description'] !== '' ? $formData['description'] : null;

                if ($action === 'create') {
                    $stmt = $pdo->prepare(
                        'INSERT INTO categories (name, description) VALUES (:name, :description)'
                    );
                    $stmt->execute([
                        ':name'        => $formData['name'],
                        ':description' => $descriptionValue,
                    ]);
                    $newCatId = (int) $pdo->lastInsertId();
                    require_once __DIR__ . '/includes/audit.php';
                    logActivity($pdo, 'category.created', 'category', $newCatId, 'Created category "' . $formData['name'] . '".');
                    $_SESSION['flash_success'] = 'Category "' . $formData['name'] . '" was added successfully.';
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE categories SET name = :name, description = :description WHERE id = :id'
                    );
                    $stmt->execute([
                        ':name'        => $formData['name'],
                        ':description' => $descriptionValue,
                        ':id'          => $postedId,
                    ]);
                    require_once __DIR__ . '/includes/audit.php';
                    logActivity($pdo, 'category.updated', 'category', $postedId, 'Updated category "' . $formData['name'] . '".');
                    $_SESSION['flash_success'] = 'Category "' . $formData['name'] . '" was updated successfully.';
                }

                header('Location: categories.php');
                exit;
            } catch (PDOException $e) {
                error_log('Save category error: ' . $e->getMessage());
                if ($e->getCode() === '23000') {
                    $errors[] = 'That category name already exists.';
                } else {
                    $errors[] = 'Unable to save category right now. Please try again.';
                }
            }
        }
    } elseif ($action === 'delete') {
        $deleteId = isset($_POST['id']) && ctype_digit((string) $_POST['id'])
            ? (int) $_POST['id']
            : 0;

        if ($deleteId <= 0) {
            $errors[] = 'Invalid category ID selected for deletion.';
        } else {
            try {
                // Verify the category exists
                $catCheckStmt = $pdo->prepare('SELECT id, name FROM categories WHERE id = :id LIMIT 1');
                $catCheckStmt->execute([':id' => $deleteId]);
                $categoryToDelete = $catCheckStmt->fetch();

                if (!$categoryToDelete) {
                    $errors[] = 'Category not found. It may have already been deleted.';
                } else {
                    // Check fk_equipment_category restriction before deleting
                    $usageStmt = $pdo->prepare(
                        'SELECT COUNT(*) FROM equipment_records WHERE category_id = :category_id'
                    );
                    $usageStmt->execute([':category_id' => $deleteId]);
                    $inUseCount = (int) $usageStmt->fetchColumn();

                    if ($inUseCount > 0) {
                        $errors[] = 'Cannot delete "' . (string) $categoryToDelete['name'] . '" because '
                            . $inUseCount . ' equipment record(s) still belong to this category.';
                    } else {
                        $delStmt = $pdo->prepare('DELETE FROM categories WHERE id = :id LIMIT 1');
                        $delStmt->execute([':id' => $deleteId]);

                        require_once __DIR__ . '/includes/audit.php';
                        logActivity($pdo, 'category.deleted', 'category', $deleteId, 'Deleted category "' . (string) $categoryToDelete['name'] . '".');
                        $_SESSION['flash_success'] = 'Category "' . (string) $categoryToDelete['name'] . '" was deleted successfully.';
                        header('Location: categories.php');
                        exit;
                    }
                }
            } catch (PDOException $e) {
                error_log('Delete category error: ' . $e->getMessage());
                if ($e->getCode() === '23000') {
                    $errors[] = 'This category cannot be deleted because equipment records still reference it.';
                } else {
                    $errors[] = 'Unable to delete category right now. Please try again.';
                }
            }
        }
    } else {
        $errors[] = 'Invalid action submitted.';
    }
}

// If editing via GET (?edit_id=...) and no POST validation error is replacing formData
if ($editId > 0 && empty($errors) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    try {
        $editStmt = $pdo->prepare('SELECT id, name, description FROM categories WHERE id = :id LIMIT 1');
        $editStmt->execute([':id' => $editId]);
        $editRow = $editStmt->fetch();

        if ($editRow) {
            $formMode = 'update';
            $formData = [
                'id'          => (int) $editRow['id'],
                'name'        => (string) $editRow['name'],
                'description' => (string) ($editRow['description'] ?? ''),
            ];
        } else {
            $errors[] = 'Requested category to edit was not found.';
        }
    } catch (PDOException $e) {
        error_log('Load category for edit error: ' . $e->getMessage());
        $errors[] = 'Unable to load category details for editing.';
    }
}

// Fetch categories list with optional search and equipment counts
$categories = [];
try {
    $sql = 'SELECT c.id, c.name, c.description, c.created_at,
                   COUNT(e.id) AS item_count,
                   COALESCE(SUM(CASE WHEN e.archived_at IS NULL THEN 1 ELSE 0 END), 0) AS active_count,
                   COALESCE(SUM(CASE WHEN e.archived_at IS NOT NULL THEN 1 ELSE 0 END), 0) AS archived_count
            FROM categories c
            LEFT JOIN equipment_records e ON e.category_id = c.id';
    $params = [];

    if ($search !== '') {
        $likeValue = '%' . escapeLikePattern($search, '!') . '%';
        $sql .= " WHERE (c.name LIKE :search_name ESCAPE '!' OR c.description LIKE :search_desc ESCAPE '!')";
        $params[':search_name'] = $likeValue;
        $params[':search_desc'] = $likeValue;
    }

    $sql .= ' GROUP BY c.id, c.name, c.description, c.created_at
              ORDER BY c.name ASC';

    $listStmt = $pdo->prepare($sql);
    $listStmt->execute($params);
    $categories = $listStmt->fetchAll();
} catch (PDOException $e) {
    error_log('Load categories list error: ' . $e->getMessage());
    $errors[] = 'Unable to load categories list right now.';
}

$pageTitle = 'Categories';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Inventory Management</div>
                <h2 class="page-title">Equipment Categories</h2>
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
            <!-- Left Column: Add or Edit Category Card -->
            <div class="col-12 col-lg-4">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti <?= $formMode === 'update' ? 'ti-edit' : 'ti-circle-plus' ?> icon me-2 text-primary" aria-hidden="true"></i>
                            <?= $formMode === 'update' ? 'Edit Category' : 'Add New Category' ?>
                        </h3>
                    </div>

                    <form method="POST" action="categories.php" class="needs-validation" novalidate>
                        <div class="card-body">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="<?= e($formMode) ?>">
                            <?php if ($formMode === 'update'): ?>
                                <input type="hidden" name="id" value="<?= (int) $formData['id'] ?>">
                            <?php endif; ?>

                            <div class="mb-3">
                                <label for="categoryName" class="form-label required">Category Name</label>
                                <input type="text"
                                       class="form-control"
                                       id="categoryName"
                                       name="name"
                                       value="<?= e($formData['name']) ?>"
                                       maxlength="80"
                                       placeholder="e.g., Printers &amp; Scanners"
                                       required>
                                <div class="invalid-feedback">Please enter a Category Name.</div>
                            </div>

                            <div class="mb-0">
                                <label for="categoryDescription" class="form-label">Description</label>
                                <textarea class="form-control"
                                          id="categoryDescription"
                                          name="description"
                                          rows="3"
                                          maxlength="255"
                                          placeholder="Optional short description of this category..."><?= e($formData['description']) ?></textarea>
                            </div>
                        </div>

                        <div class="card-footer">
                            <div class="btn-list justify-content-end">
                                <?php if ($formMode === 'update'): ?>
                                    <a href="categories.php" class="btn">Cancel Edit</a>
                                <?php endif; ?>
                                <button type="submit"
                                        class="btn btn-primary"
                                        data-loading-text="<?= $formMode === 'update' ? 'Updating...' : 'Adding...' ?>">
                                    <i class="ti ti-check icon me-1" aria-hidden="true"></i>
                                    <?= $formMode === 'update' ? 'Update Category' : 'Add Category' ?>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Right Column: Search & Categories Table -->
            <div class="col-12 col-lg-8">
                <div class="card mb-3">
                    <div class="card-body">
                        <form method="GET" action="categories.php">
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-sm-8">
                                    <label for="categorySearch" class="form-label">Search Categories</label>
                                    <div class="input-icon">
                                        <span class="input-icon-addon">
                                            <i class="ti ti-search icon" aria-hidden="true"></i>
                                        </span>
                                        <input type="text"
                                               class="form-control"
                                               id="categorySearch"
                                               name="search"
                                               value="<?= e($search) ?>"
                                               placeholder="Search by category name or description...">
                                    </div>
                                </div>
                                <div class="col-12 col-sm-4">
                                    <div class="btn-list flex-nowrap">
                                        <button type="submit" class="btn btn-primary w-100">
                                            <i class="ti ti-search icon me-1" aria-hidden="true"></i>
                                            Search
                                        </button>
                                        <a href="categories.php" class="btn">Reset</a>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-category icon me-2 text-primary" aria-hidden="true"></i>
                            Existing Categories
                        </h3>
                        <div class="card-actions">
                            <span class="badge bg-blue-lt">
                                <?= count($categories) ?> total
                            </span>
                        </div>
                    </div>

                    <?php if (empty($categories)): ?>
                        <div class="card-body">
                            <div class="empty">
                                <div class="empty-icon">
                                    <i class="ti ti-category icon" aria-hidden="true"></i>
                                </div>
                                <p class="empty-title">No categories found</p>
                                <p class="empty-subtitle text-secondary">
                                    Create a category using the form on the left or clear your search filter.
                                </p>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-vcenter table-hover card-table">
                                <thead>
                                    <tr>
                                        <th>Category Name</th>
                                        <th>Description</th>
                                        <th>Equipment</th>
                                        <th class="w-1 text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($categories as $cat): ?>
                                        <tr>
                                            <td class="fw-semibold"><?= e((string) $cat['name']) ?></td>
                                            <td class="text-secondary">
                                                <?= $cat['description'] !== null && $cat['description'] !== ''
                                                    ? e((string) $cat['description'])
                                                    : '<span class="fst-italic">No description</span>' ?>
                                            </td>
                                            <td>
                                                <a href="equipment.php?category_id=<?= (int) $cat['id'] ?>"
                                                   class="badge bg-blue-lt text-decoration-none">
                                                    <?= (int) $cat['active_count'] ?> active
                                                </a>
                                                <?php if ((int) $cat['archived_count'] > 0): ?>
                                                    <span class="badge bg-secondary-lt ms-1"><?= (int) $cat['archived_count'] ?> archived</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end">
                                                <div class="btn-list flex-nowrap justify-content-end">
                                                    <a href="categories.php?edit_id=<?= (int) $cat['id'] ?>"
                                                       class="btn btn-sm"
                                                       title="Edit category">
                                                        <i class="ti ti-edit icon me-1" aria-hidden="true"></i>
                                                        Edit
                                                    </a>

                                                    <form method="POST"
                                                          action="categories.php"
                                                          class="d-inline m-0"
                                                          data-delete-category
                                                          data-category-id="<?= (int) $cat['id'] ?>"
                                                          data-category-name="<?= e((string) $cat['name']) ?>"
                                                          data-category-count="<?= (int) $cat['item_count'] ?>">
                                                        <?= csrfField() ?>
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                                                        <button type="submit"
                                                                class="btn btn-sm btn-outline-danger"
                                                                title="Delete category">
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

<!-- Tabler Delete Category Confirmation Modal -->
<div class="modal modal-blur fade" id="deleteCategoryModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
        <div class="modal-content">
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            <div class="modal-status bg-danger"></div>
            <div class="modal-body text-center py-4">
                <i class="ti ti-alert-triangle icon mb-2 text-danger icon-lg" aria-hidden="true"></i>
                <h3>Delete Category?</h3>
                <div class="text-secondary" id="modalDeleteCategoryMessage">
                    Are you sure you want to delete <strong id="modalDeleteCategoryName">this category</strong>?
                </div>
            </div>
            <div class="modal-footer">
                <div class="w-100">
                    <div class="row">
                        <div class="col">
                            <button type="button" class="btn w-100" data-bs-dismiss="modal">Cancel</button>
                        </div>
                        <div class="col">
                            <form method="POST" action="categories.php" id="modalDeleteCategoryForm" class="m-0">
                                <?= csrfField() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" id="modalDeleteCategoryId" value="">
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
