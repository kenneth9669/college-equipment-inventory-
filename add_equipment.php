<?php
declare(strict_types=1);

/**
 * Add New Equipment Page (Tabler UI)
 *
 * File: add_equipment.php
 * Allows the administrator to register a new equipment item in `equipment_records`
 * using only supported database columns, PDO prepared statements, CSRF protection,
 * and server-side validation.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
requireAdminLogin();

require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/config/database.php';

$allowedConditions = ['Good', 'Fair', 'Needs Repair'];

$categories = [];
$errors = [];
$formData = [
    'asset_tag'        => '',
    'name'             => '',
    'category_id'      => '',
    'serial_number'    => '',
    'location'         => '',
    'condition_status' => 'Good',
    'notes'            => '',
];

try {
    // Load categories dynamically from the `categories` table
    $catStmt = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC');
    $categories = $catStmt->fetchAll();
} catch (PDOException $e) {
    error_log('Load categories error in add_equipment.php: ' . $e->getMessage());
    $errors[] = 'Unable to load equipment categories from the database.';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireValidCsrfToken();

    $formData['asset_tag'] = isset($_POST['asset_tag']) && is_string($_POST['asset_tag'])
        ? strtoupper(trim($_POST['asset_tag']))
        : '';
    $formData['name'] = isset($_POST['name']) && is_string($_POST['name'])
        ? trim($_POST['name'])
        : '';
    $formData['category_id'] = isset($_POST['category_id']) && is_string($_POST['category_id'])
        ? trim($_POST['category_id'])
        : '';
    $formData['serial_number'] = isset($_POST['serial_number']) && is_string($_POST['serial_number'])
        ? trim($_POST['serial_number'])
        : '';
    $formData['location'] = isset($_POST['location']) && is_string($_POST['location'])
        ? trim($_POST['location'])
        : '';
    $formData['condition_status'] = isset($_POST['condition_status']) && is_string($_POST['condition_status'])
        ? trim($_POST['condition_status'])
        : '';
    $formData['notes'] = isset($_POST['notes']) && is_string($_POST['notes'])
        ? trim($_POST['notes'])
        : '';

    // Server-side validation matching column constraints in sql/database.sql
    if ($formData['asset_tag'] === '') {
        $errors[] = 'Asset Tag is required.';
    } elseif (mb_strlen($formData['asset_tag']) > 50) {
        $errors[] = 'Asset Tag must not exceed 50 characters.';
    } elseif (!preg_match('/^[A-Za-z0-9\-_]+$/', $formData['asset_tag'])) {
        $errors[] = 'Asset Tag may only contain letters, numbers, hyphens (-), and underscores (_).';
    }

    if ($formData['name'] === '') {
        $errors[] = 'Equipment Name is required.';
    } elseif (mb_strlen($formData['name']) > 150) {
        $errors[] = 'Equipment Name must not exceed 150 characters.';
    }

    $selectedCategoryId = 0;
    if ($formData['category_id'] === '' || !ctype_digit($formData['category_id'])) {
        $errors[] = 'Please select a valid Category.';
    } else {
        $selectedCategoryId = (int) $formData['category_id'];
        $validCategoryIds = array_map(static fn(array $c): int => (int) $c['id'], $categories);
        if (!in_array($selectedCategoryId, $validCategoryIds, true)) {
            $errors[] = 'The selected Category does not exist.';
        }
    }

    if (mb_strlen($formData['serial_number']) > 100) {
        $errors[] = 'Serial Number must not exceed 100 characters.';
    }

    if ($formData['location'] === '') {
        $errors[] = 'Location is required.';
    } elseif (mb_strlen($formData['location']) > 120) {
        $errors[] = 'Location must not exceed 120 characters.';
    }

    if (!in_array($formData['condition_status'], $allowedConditions, true)) {
        $errors[] = 'Please select a valid Condition Status.';
    }

    // Check duplicate asset_tag before inserting
    if (empty($errors)) {
        try {
            $dupStmt = $pdo->prepare(
                'SELECT id FROM equipment_records WHERE asset_tag = :asset_tag LIMIT 1'
            );
            $dupStmt->execute([':asset_tag' => $formData['asset_tag']]);

            if ($dupStmt->fetch()) {
                $errors[] = 'An equipment record with Asset Tag "' . $formData['asset_tag'] . '" already exists.';
            }
        } catch (PDOException $e) {
            error_log('Duplicate asset_tag check error: ' . $e->getMessage());
            $errors[] = 'Unable to verify Asset Tag uniqueness right now.';
        }
    }

    // Insert the validated equipment record
    if (empty($errors)) {
        try {
            $insertStmt = $pdo->prepare(
                'INSERT INTO equipment_records
                    (asset_tag, name, category_id, serial_number, location, condition_status, notes)
                 VALUES
                    (:asset_tag, :name, :category_id, :serial_number, :location, :condition_status, :notes)'
            );

            $insertStmt->execute([
                ':asset_tag'        => $formData['asset_tag'],
                ':name'             => $formData['name'],
                ':category_id'      => $selectedCategoryId,
                ':serial_number'    => $formData['serial_number'] !== '' ? $formData['serial_number'] : null,
                ':location'         => $formData['location'],
                ':condition_status' => $formData['condition_status'],
                ':notes'            => $formData['notes'] !== '' ? $formData['notes'] : null,
            ]);

            $newId = (int) $pdo->lastInsertId();
            $_SESSION['flash_success'] = 'Equipment "' . $formData['name'] . '" (' . $formData['asset_tag'] . ') was added successfully.';

            header('Location: view_equipment.php?id=' . $newId);
            exit;
        } catch (PDOException $e) {
            error_log('Insert equipment error: ' . $e->getMessage());
            if ($e->getCode() === '23000') {
                $errors[] = 'That Asset Tag is already in use. Please enter a unique Asset Tag.';
            } else {
                $errors[] = 'Unable to save the equipment record right now. Please try again.';
            }
        }
    }
}

$pageTitle = 'Add Equipment';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Inventory Management</div>
                <h2 class="page-title">Add New Equipment</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="equipment.php" class="btn">
                        <i class="ti ti-arrow-left icon me-1" aria-hidden="true"></i>
                        Back to Equipment List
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
                        <h4 class="alert-title">Please fix the following errors:</h4>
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
            <div class="col-12 col-lg-9 col-xl-8">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-circle-plus icon me-2 text-primary" aria-hidden="true"></i>
                            Equipment Information
                        </h3>
                    </div>

                    <?php if (empty($categories)): ?>
                        <div class="card-body">
                            <div class="alert alert-warning mb-0" role="alert">
                                <div class="d-flex align-items-center">
                                    <i class="ti ti-info-circle icon alert-icon" aria-hidden="true"></i>
                                    <div>
                                        No categories exist yet. Please create at least one category in
                                        <a href="categories.php" class="alert-link">Categories</a> before adding equipment.
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <form method="POST" action="add_equipment.php" class="needs-validation" novalidate>
                            <div class="card-body">
                                <?= csrfField() ?>

                                <div class="row g-3">
                                    <div class="col-12 col-md-6">
                                        <label for="asset_tag" class="form-label required">Asset Tag</label>
                                        <input type="text"
                                               class="form-control"
                                               id="asset_tag"
                                               name="asset_tag"
                                               value="<?= e($formData['asset_tag']) ?>"
                                               maxlength="50"
                                               pattern="[A-Za-z0-9\-_]+"
                                               placeholder="e.g., CEI-2026-006"
                                               required>
                                        <small class="form-hint">Unique identifier encoded in the equipment's QR code.</small>
                                        <div class="invalid-feedback">Please enter a valid Asset Tag (letters, numbers, hyphens, and underscores only).</div>
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="name" class="form-label required">Equipment Name</label>
                                        <input type="text"
                                               class="form-control"
                                               id="name"
                                               name="name"
                                               value="<?= e($formData['name']) ?>"
                                               maxlength="150"
                                               placeholder="e.g., HP ProBook 450 G10"
                                               required>
                                        <div class="invalid-feedback">Please enter the Equipment Name.</div>
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="category_id" class="form-label required">Category</label>
                                        <select class="form-select" id="category_id" name="category_id" required>
                                            <option value="">-- Select Category --</option>
                                            <?php foreach ($categories as $cat): ?>
                                                <option value="<?= (int) $cat['id'] ?>"
                                                    <?= $formData['category_id'] === (string) $cat['id'] ? 'selected' : '' ?>>
                                                    <?= e((string) $cat['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="invalid-feedback">Please choose a Category.</div>
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="serial_number" class="form-label">Serial Number</label>
                                        <input type="text"
                                               class="form-control"
                                               id="serial_number"
                                               name="serial_number"
                                               value="<?= e($formData['serial_number']) ?>"
                                               maxlength="100"
                                               placeholder="Optional manufacturer serial number">
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="location" class="form-label required">Location</label>
                                        <input type="text"
                                               class="form-control"
                                               id="location"
                                               name="location"
                                               value="<?= e($formData['location']) ?>"
                                               maxlength="120"
                                               placeholder="e.g., Computer Lab 2"
                                               required>
                                        <div class="invalid-feedback">Please enter the equipment Location.</div>
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="condition_status" class="form-label required">Condition Status</label>
                                        <select class="form-select" id="condition_status" name="condition_status" required>
                                            <?php foreach ($allowedConditions as $cond): ?>
                                                <option value="<?= e($cond) ?>"
                                                    <?= $formData['condition_status'] === $cond ? 'selected' : '' ?>>
                                                    <?= e($cond) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="invalid-feedback">Please select a Condition Status.</div>
                                    </div>

                                    <div class="col-12">
                                        <label for="notes" class="form-label">Notes</label>
                                        <textarea class="form-control"
                                                  id="notes"
                                                  name="notes"
                                                  rows="3"
                                                  placeholder="Optional description, accessories included, or maintenance notes..."><?= e($formData['notes']) ?></textarea>
                                    </div>
                                </div>
                            </div>

                            <div class="card-footer d-flex justify-content-end">
                                <div class="btn-list">
                                    <a href="equipment.php" class="btn">Cancel</a>
                                    <button type="submit"
                                            class="btn btn-primary"
                                            data-loading-text="Saving Equipment...">
                                        <i class="ti ti-check icon me-1" aria-hidden="true"></i>
                                        Save Equipment
                                    </button>
                                </div>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
