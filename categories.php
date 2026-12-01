<?php
declare(strict_types=1);

/**
 * Equipment Category Management Page
 *
 * File: categories.php
 * Allows the administrator to view, search, add, edit, and safely delete
 * equipment categories while respecting the foreign-key relationship with
 * `equipment_records` (ON DELETE RESTRICT).
 */

require_once __DIR__ . '/includes/auth.php';
requireAdminLogin();

require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/config/database.php';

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
    $sql = 'SELECT c.id, c.name, c.description, c.created_at, COUNT(e.id) AS item_count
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

<div class="page-header">
    <div>
        <h1 class="page-title">Equipment Categories</h1>
        <p class="text-muted small mb-0">
            Organize college equipment into clear categories for filtering and reporting
        </p>
    </div>
    <div>
        <a href="equipment.php" class="btn btn-outline-secondary btn-action">
            <i class="bi bi-box-seam" aria-hidden="true"></i>
            <span>View Equipment</span>
        </a>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-danger" role="alert">
        <div class="fw-semibold mb-1">
            <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>
            Please review the following:
        </div>
        <ul class="mb-0 ps-3">
            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="row g-4">
    <!-- Left Column: Add or Edit Category Form -->
    <div class="col-12 col-lg-4">
        <div class="card">
            <div class="card-header">
                <i class="bi <?= $formMode === 'update' ? 'bi-pencil-square' : 'bi-plus-circle' ?> text-primary me-2" aria-hidden="true"></i>
                <?= $formMode === 'update' ? 'Edit Category' : 'Add New Category' ?>
            </div>
            <div class="card-body p-4">
                <form method="POST" action="categories.php" class="needs-validation" novalidate>
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="<?= e($formMode) ?>">
                    <?php if ($formMode === 'update'): ?>
                        <input type="hidden" name="id" value="<?= (int) $formData['id'] ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label for="categoryName" class="form-label">
                            Category Name <span class="text-danger">*</span>
                        </label>
                        <input type="text"
                               class="form-control"
                               id="categoryName"
                               name="name"
                               value="<?= e($formData['name']) ?>"
                               maxlength="80"
                               placeholder="e.g., Printers & Scanners"
                               required>
                        <div class="invalid-feedback">Please enter a Category Name.</div>
                    </div>

                    <div class="mb-4">
                        <label for="categoryDescription" class="form-label">Description</label>
                        <textarea class="form-control"
                                  id="categoryDescription"
                                  name="description"
                                  rows="3"
                                  maxlength="255"
                                  placeholder="Optional short description of this category..."><?= e($formData['description']) ?></textarea>
                    </div>

                    <div class="d-grid gap-2">
                        <button type="submit"
                                class="btn btn-primary btn-action justify-content-center"
                                data-loading-text="<?= $formMode === 'update' ? 'Updating...' : 'Adding...' ?>">
                            <i class="bi bi-check-lg" aria-hidden="true"></i>
                            <span><?= $formMode === 'update' ? 'Update Category' : 'Add Category' ?></span>
                        </button>
                        <?php if ($formMode === 'update'): ?>
                            <a href="categories.php" class="btn btn-outline-secondary">Cancel Edit</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Right Column: Search & Categories Table -->
    <div class="col-12 col-lg-8">
        <form method="GET" action="categories.php" class="filter-bar">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-sm-8">
                    <label for="categorySearch" class="form-label small mb-1">Search Categories</label>
                    <div class="input-group">
                        <span class="input-group-text">
                            <i class="bi bi-search" aria-hidden="true"></i>
                        </span>
                        <input type="text"
                               class="form-control"
                               id="categorySearch"
                               name="search"
                               value="<?= e($search) ?>"
                               placeholder="Search by category name or description...">
                    </div>
                </div>
                <div class="col-12 col-sm-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">Search</button>
                    <a href="categories.php" class="btn btn-outline-secondary">Reset</a>
                </div>
            </div>
        </form>

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>
                    <i class="bi bi-tags text-primary me-2" aria-hidden="true"></i>
                    Existing Categories
                </span>
                <span class="badge bg-primary-subtle text-primary rounded-pill">
                    <?= count($categories) ?> total
                </span>
            </div>

            <div class="card-body p-0">
                <?php if (empty($categories)): ?>
                    <div class="p-4 text-center text-muted">
                        <i class="bi bi-tags fs-2 d-block mb-2" aria-hidden="true"></i>
                        No categories found.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover table-equipment">
                            <thead>
                                <tr>
                                    <th>Category Name</th>
                                    <th>Description</th>
                                    <th>Equipment</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($categories as $cat): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= e((string) $cat['name']) ?></td>
                                        <td class="text-muted small">
                                            <?= $cat['description'] !== null && $cat['description'] !== ''
                                                ? e((string) $cat['description'])
                                                : '<span class="fst-italic">No description</span>' ?>
                                        </td>
                                        <td>
                                            <a href="equipment.php?category_id=<?= (int) $cat['id'] ?>"
                                               class="badge bg-primary-subtle text-primary text-decoration-none rounded-pill">
                                                <?= (int) $cat['item_count'] ?> item<?= (int) $cat['item_count'] === 1 ? '' : 's' ?>
                                            </a>
                                        </td>
                                        <td class="text-end">
                                            <div class="action-group">
                                                <a href="categories.php?edit_id=<?= (int) $cat['id'] ?>"
                                                   class="btn btn-sm btn-outline-secondary btn-action"
                                                   title="Edit category">
                                                    <i class="bi bi-pencil-square" aria-hidden="true"></i>
                                                    <span>Edit</span>
                                                </a>

                                                <form method="POST"
                                                      action="categories.php"
                                                      class="d-inline"
                                                      data-confirm="Are you sure you want to delete category &quot;<?= e((string) $cat['name']) ?>&quot;?">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                                                    <button type="submit"
                                                            class="btn btn-sm btn-outline-danger btn-action"
                                                            title="Delete category">
                                                        <i class="bi bi-trash" aria-hidden="true"></i>
                                                        <span>Delete</span>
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

<?php
require_once __DIR__ . '/includes/footer.php';
?>
