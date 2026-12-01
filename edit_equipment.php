<?php
declare(strict_types=1);

/**
 * Edit Equipment Page (Tabler UI)
 *
 * File: edit_equipment.php
 * Loads an existing equipment record by positive integer ID, pre-fills the form,
 * validates updates (allowing the record's own asset_tag while rejecting duplicates
 * from other records), and saves changes using PDO prepared statements.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
requireAdminLogin();

require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/config/database.php';

$allowedConditions = ['Good', 'Fair', 'Needs Repair'];

$equipmentId = isset($_GET['id']) && ctype_digit((string) $_GET['id'])
    ? (int) $_GET['id']
    : 0;

$categories = [];
$errors = [];
$notFoundError = '';
$formData = [
    'asset_tag'        => '',
    'name'             => '',
    'category_id'      => '',
    'serial_number'    => '',
    'location'         => '',
    'condition_status' => 'Good',
    'notes'            => '',
];

if ($equipmentId <= 0) {
    http_response_code(400);
    $notFoundError = 'Invalid equipment ID provided.';
} else {
    try {
        // Load categories for the dropdown
        $catStmt = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC');
        $categories = $catStmt->fetchAll();

        // Load existing equipment record
        $eqStmt = $pdo->prepare(
            'SELECT id, asset_tag, name, category_id, serial_number,
                    location, condition_status, notes
             FROM equipment_records
             WHERE id = :id
             LIMIT 1'
        );
        $eqStmt->execute([':id' => $equipmentId]);
        $existing = $eqStmt->fetch();

        if (!$existing) {
            http_response_code(404);
            $notFoundError = 'Equipment record not found. It may have been deleted.';
        } else {
            $formData = [
                'asset_tag'        => (string) $existing['asset_tag'],
                'name'             => (string) $existing['name'],
                'category_id'      => (string) $existing['category_id'],
                'serial_number'    => (string) ($existing['serial_number'] ?? ''),
                'location'         => (string) $existing['location'],
                'condition_status' => (string) $existing['condition_status'],
                'notes'            => (string) ($existing['notes'] ?? ''),
            ];
        }
    } catch (PDOException $e) {
        error_log('Load equipment in edit_equipment.php failed: ' . $e->getMessage());
        $notFoundError = 'Unable to load equipment record right now.';
    }
}

if ($notFoundError === '' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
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

    // Server-side validation matching sql/database.sql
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

    // Ensure asset_tag is not used by any OTHER record
    if (empty($errors)) {
        try {
            $dupStmt = $pdo->prepare(
                'SELECT id FROM equipment_records
                 WHERE asset_tag = :asset_tag AND id != :id
                 LIMIT 1'
            );
            $dupStmt->execute([
                ':asset_tag' => $formData['asset_tag'],
                ':id'        => $equipmentId,
            ]);

            if ($dupStmt->fetch()) {
                $errors[] = 'Another equipment record already uses Asset Tag "' . $formData['asset_tag'] . '".';
            }
        } catch (PDOException $e) {
            error_log('Duplicate asset_tag check error in edit_equipment.php: ' . $e->getMessage());
            $errors[] = 'Unable to verify Asset Tag uniqueness right now.';
        }
    }

    // Update record in MySQL
    if (empty($errors)) {
        try {
            $updateStmt = $pdo->prepare(
                'UPDATE equipment_records
                 SET asset_tag = :asset_tag,
                     name = :name,
                     category_id = :category_id,
                     serial_number = :serial_number,
                     location = :location,
                     condition_status = :condition_status,
                     notes = :notes
                 WHERE id = :id'
            );

            $updateStmt->execute([
                ':asset_tag'        => $formData['asset_tag'],
                ':name'             => $formData['name'],
                ':category_id'      => $selectedCategoryId,
                ':serial_number'    => $formData['serial_number'] !== '' ? $formData['serial_number'] : null,
                ':location'         => $formData['location'],
                ':condition_status' => $formData['condition_status'],
                ':notes'            => $formData['notes'] !== '' ? $formData['notes'] : null,
                ':id'               => $equipmentId,
            ]);

            $_SESSION['flash_success'] = 'Equipment "' . $formData['name'] . '" (' . $formData['asset_tag'] . ') was updated successfully.';

            header('Location: view_equipment.php?id=' . $equipmentId);
            exit;
        } catch (PDOException $e) {
            error_log('Update equipment error: ' . $e->getMessage());
            if ($e->getCode() === '23000') {
                $errors[] = 'That Asset Tag is already in use by another item.';
            } else {
                $errors[] = 'Unable to update the equipment record right now. Please try again.';
            }
        }
    }
}

$pageTitle = $notFoundError === ''
    ? 'Edit: ' . $formData['asset_tag']
    : 'Edit Equipment';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Inventory Management</div>
                <h2 class="page-title">Edit Equipment</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <?php if ($notFoundError === ''): ?>
                        <a href="view_equipment.php?id=<?= $equipmentId ?>" class="btn">
                            <i class="ti ti-eye icon me-1" aria-hidden="true"></i>
                            View Details
                        </a>
                    <?php endif; ?>
                    <a href="equipment.php" class="btn">
                        <i class="ti ti-arrow-left icon me-1" aria-hidden="true"></i>
                        Back to List
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <?php if ($notFoundError !== ''): ?>
            <div class="alert alert-danger mb-3" role="alert">
                <div class="d-flex align-items-center">
                    <i class="ti ti-alert-triangle icon alert-icon" aria-hidden="true"></i>
                    <div><?= e($notFoundError) ?></div>
                </div>
            </div>
            <a href="equipment.php" class="btn btn-primary">Return to Equipment List</a>
        <?php else: ?>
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
                                <i class="ti ti-edit icon me-2 text-primary" aria-hidden="true"></i>
                                Update Record #<?= $equipmentId ?>
                            </h3>
                        </div>

                        <form method="POST"
                              action="edit_equipment.php?id=<?= $equipmentId ?>"
                              class="needs-validation"
                              novalidate>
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
                                    <a href="view_equipment.php?id=<?= $equipmentId ?>" class="btn">Cancel</a>
                                    <button type="submit"
                                            class="btn btn-primary"
                                            data-loading-text="Updating Equipment...">
                                        <i class="ti ti-check icon me-1" aria-hidden="true"></i>
                                        Update Equipment
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
