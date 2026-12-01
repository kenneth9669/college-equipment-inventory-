<?php
declare(strict_types=1);

/**
 * Add New Equipment Page (Tabler UI — Milestone 2)
 *
 * File: add_equipment.php
 * Registers a new equipment item in `equipment_records` with department,
 * structured location, total/available quantities, and derived availability.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
requireRole(['Administrator', 'Staff']);

require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/config/database.php';

$allowedConditions = ['Good', 'Fair', 'Needs Repair'];

$categories = [];
$departments = [];
$locations = [];
$errors = [];

$formData = [
    'asset_tag'        => '',
    'name'             => '',
    'category_id'      => '',
    'department_id'    => '',
    'location_id'      => '',
    'serial_number'    => '',
    'total_qty'        => '1',
    'available_qty'    => '1',
    'condition_status' => 'Good',
    'notes'            => '',
];

try {
    $categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
    $departments = $pdo->query('SELECT id, code, name FROM departments ORDER BY name ASC')->fetchAll();
    $locations = $pdo->query('SELECT id, building, room, storage_area FROM locations ORDER BY building ASC, room ASC, storage_area ASC')->fetchAll();
} catch (PDOException $e) {
    error_log('Load reference options error in add_equipment.php: ' . $e->getMessage());
    $errors[] = 'Unable to load categories, departments, or locations from the database.';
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
    $formData['department_id'] = isset($_POST['department_id']) && is_string($_POST['department_id'])
        ? trim($_POST['department_id'])
        : '';
    $formData['location_id'] = isset($_POST['location_id']) && is_string($_POST['location_id'])
        ? trim($_POST['location_id'])
        : '';
    $formData['serial_number'] = isset($_POST['serial_number']) && is_string($_POST['serial_number'])
        ? trim($_POST['serial_number'])
        : '';
    $formData['total_qty'] = isset($_POST['total_qty']) && is_string($_POST['total_qty'])
        ? trim($_POST['total_qty'])
        : '';
    $formData['available_qty'] = isset($_POST['available_qty']) && is_string($_POST['available_qty'])
        ? trim($_POST['available_qty'])
        : '';
    $formData['condition_status'] = isset($_POST['condition_status']) && is_string($_POST['condition_status'])
        ? trim($_POST['condition_status'])
        : '';
    $formData['notes'] = isset($_POST['notes']) && is_string($_POST['notes'])
        ? trim($_POST['notes'])
        : '';

    // 1. Validate Asset Tag & Name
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

    // 2. Validate Category, Department, and Structured Location
    $selectedCategoryId = 0;
    if ($formData['category_id'] === '' || !ctype_digit($formData['category_id'])) {
        $errors[] = 'Please select a valid Category.';
    } else {
        $selectedCategoryId = (int) $formData['category_id'];
        $validCatIds = array_map(static fn(array $c): int => (int) $c['id'], $categories);
        if (!in_array($selectedCategoryId, $validCatIds, true)) {
            $errors[] = 'The selected Category does not exist.';
        }
    }

    $selectedDepartmentId = 0;
    if ($formData['department_id'] === '' || !ctype_digit($formData['department_id'])) {
        $errors[] = 'Please select a valid Department.';
    } else {
        $selectedDepartmentId = (int) $formData['department_id'];
        $validDeptIds = array_map(static fn(array $d): int => (int) $d['id'], $departments);
        if (!in_array($selectedDepartmentId, $validDeptIds, true)) {
            $errors[] = 'The selected Department does not exist.';
        }
    }

    $selectedLocationId = 0;
    $selectedLocationLabel = '';
    if ($formData['location_id'] === '' || !ctype_digit($formData['location_id'])) {
        $errors[] = 'Please select a valid Structured Location.';
    } else {
        $selectedLocationId = (int) $formData['location_id'];
        foreach ($locations as $loc) {
            if ((int) $loc['id'] === $selectedLocationId) {
                $selectedLocationLabel = mb_substr(
                    formatStructuredLocation(
                        (string) $loc['building'],
                        (string) $loc['room'],
                        (string) $loc['storage_area'],
                        ' > '
                    ),
                    0,
                    120
                );
                break;
            }
        }
        if ($selectedLocationLabel === '') {
            $errors[] = 'The selected Structured Location does not exist.';
        }
    }

    // 3. Validate Serial Number, Quantities, and Condition
    if (mb_strlen($formData['serial_number']) > 100) {
        $errors[] = 'Serial Number must not exceed 100 characters.';
    }

    $totalQty = 0;
    $availableQty = 0;
    $hasValidTotalQty = false;

    if ($formData['total_qty'] === '' || !preg_match('/^\d+$/', $formData['total_qty'])) {
        $errors[] = 'Total Quantity must be a whole number of at least 1.';
    } else {
        $totalQty = (int) $formData['total_qty'];
        if ($totalQty < 1) {
            $errors[] = 'Total Quantity must be at least 1.';
        } elseif ($totalQty > 100000) {
            $errors[] = 'Total Quantity must not exceed 100,000.';
        } else {
            $hasValidTotalQty = true;
        }
    }

    if ($formData['available_qty'] === '' || !preg_match('/^-?\d+$/', $formData['available_qty'])) {
        $errors[] = 'Available Quantity must be a non-negative whole number.';
    } else {
        $availableQty = (int) $formData['available_qty'];
        if ($availableQty < 0) {
            $errors[] = 'Available Quantity cannot be negative.';
        } elseif ($hasValidTotalQty && $availableQty > $totalQty) {
            $errors[] = 'Available Quantity cannot exceed Total Quantity (' . $totalQty . ').';
        }
    }

    if (!in_array($formData['condition_status'], $allowedConditions, true)) {
        $errors[] = 'Please select a valid Condition Status.';
    }

    // 4. Check duplicate asset_tag across all records (active & archived)
    if (empty($errors)) {
        try {
            $dupStmt = $pdo->prepare(
                'SELECT id, archived_at FROM equipment_records WHERE asset_tag = :asset_tag LIMIT 1'
            );
            $dupStmt->execute([':asset_tag' => $formData['asset_tag']]);
            $dupRow = $dupStmt->fetch();

            if ($dupRow) {
                $stateNote = $dupRow['archived_at'] !== null ? ' (currently in Archived Equipment)' : '';
                $errors[] = 'An equipment record with Asset Tag "' . $formData['asset_tag'] . '" already exists' . $stateNote . '.';
            }
        } catch (PDOException $e) {
            error_log('Duplicate asset_tag check error: ' . $e->getMessage());
            $errors[] = 'Unable to verify Asset Tag uniqueness right now.';
        }
    }

    // 5. Insert record
    if (empty($errors)) {
        try {
            $insertStmt = $pdo->prepare(
                'INSERT INTO equipment_records
                    (asset_tag, name, category_id, department_id, serial_number,
                     location_id, location, total_qty, available_qty, condition_status, notes)
                 VALUES
                    (:asset_tag, :name, :category_id, :department_id, :serial_number,
                     :location_id, :location, :total_qty, :available_qty, :condition_status, :notes)'
            );

            $insertStmt->execute([
                ':asset_tag'        => $formData['asset_tag'],
                ':name'             => $formData['name'],
                ':category_id'      => $selectedCategoryId,
                ':department_id'    => $selectedDepartmentId,
                ':serial_number'    => $formData['serial_number'] !== '' ? $formData['serial_number'] : null,
                ':location_id'      => $selectedLocationId,
                ':location'         => $selectedLocationLabel,
                ':total_qty'        => $totalQty,
                ':available_qty'    => $availableQty,
                ':condition_status' => $formData['condition_status'],
                ':notes'            => $formData['notes'] !== '' ? $formData['notes'] : null,
            ]);

            $newId = (int) $pdo->lastInsertId();
            require_once __DIR__ . '/includes/audit.php';
            logActivity($pdo, 'equipment.created', 'equipment', $newId, 'Added equipment "' . $formData['name'] . '" (' . $formData['asset_tag'] . ', Qty: ' . $availableQty . '/' . $totalQty . ').');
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

$previewTotal = ctype_digit($formData['total_qty']) ? max(1, (int) $formData['total_qty']) : 1;
$previewAvail = ctype_digit($formData['available_qty']) ? (int) $formData['available_qty'] : 1;
$previewCond = in_array($formData['condition_status'], $allowedConditions, true) ? $formData['condition_status'] : 'Good';
$previewAvailability = deriveAvailabilityStatus($previewCond, $previewTotal, min($previewAvail, $previewTotal));

$missingPrerequisites = empty($categories) || empty($departments) || empty($locations);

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
            <div class="col-12 col-lg-10 col-xl-9">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-circle-plus icon me-2 text-primary" aria-hidden="true"></i>
                            Equipment Registration Details
                        </h3>
                        <div class="card-actions">
                            <span class="text-secondary small me-1">Derived Status:</span>
                            <span id="derivedAvailabilityBadge" class="badge <?= e(getAvailabilityBadgeClass($previewAvailability)) ?>">
                                <?= e($previewAvailability) ?>
                            </span>
                        </div>
                    </div>

                    <?php if ($missingPrerequisites): ?>
                        <div class="card-body">
                            <div class="alert alert-warning mb-0" role="alert">
                                <div class="d-flex align-items-center">
                                    <i class="ti ti-info-circle icon alert-icon" aria-hidden="true"></i>
                                    <div>
                                        Before registering equipment, ensure at least one
                                        <a href="categories.php" class="alert-link">Category</a>,
                                        <a href="departments.php" class="alert-link">Department</a>, and
                                        <a href="locations.php" class="alert-link">Structured Location</a> exist.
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
                                        <label for="asset_tag" class="form-label required">Asset Tag / Property Code</label>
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
                                        <div class="d-flex justify-content-between">
                                            <label for="department_id" class="form-label required">Department</label>
                                            <a href="departments.php" class="small text-decoration-none">Manage</a>
                                        </div>
                                        <select class="form-select" id="department_id" name="department_id" required>
                                            <option value="">-- Select Department --</option>
                                            <?php foreach ($departments as $dept): ?>
                                                <option value="<?= (int) $dept['id'] ?>"
                                                    <?= $formData['department_id'] === (string) $dept['id'] ? 'selected' : '' ?>>
                                                    <?= e((string) $dept['code'] . ' — ' . (string) $dept['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="invalid-feedback">Please choose a Department.</div>
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <div class="d-flex justify-content-between">
                                            <label for="category_id" class="form-label required">Category</label>
                                            <a href="categories.php" class="small text-decoration-none">Manage</a>
                                        </div>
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

                                    <div class="col-12 col-md-8">
                                        <div class="d-flex justify-content-between">
                                            <label for="location_id" class="form-label required">Structured Location (Building &rsaquo; Room/Lab &rsaquo; Storage)</label>
                                            <a href="locations.php" class="small text-decoration-none">Manage</a>
                                        </div>
                                        <select class="form-select" id="location_id" name="location_id" required>
                                            <option value="">-- Select Location --</option>
                                            <?php foreach ($locations as $loc): ?>
                                                <?php
                                                $locOptionLabel = formatStructuredLocation(
                                                    (string) $loc['building'],
                                                    (string) $loc['room'],
                                                    (string) $loc['storage_area']
                                                );
                                                ?>
                                                <option value="<?= (int) $loc['id'] ?>"
                                                    <?= $formData['location_id'] === (string) $loc['id'] ? 'selected' : '' ?>>
                                                    <?= e($locOptionLabel) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <div class="invalid-feedback">Please select a Structured Location.</div>
                                    </div>

                                    <div class="col-12 col-md-4">
                                        <label for="serial_number" class="form-label">Serial Number</label>
                                        <input type="text"
                                               class="form-control"
                                               id="serial_number"
                                               name="serial_number"
                                               value="<?= e($formData['serial_number']) ?>"
                                               maxlength="100"
                                               placeholder="Optional manufacturer S/N">
                                    </div>

                                    <div class="col-12 col-sm-4">
                                        <label for="total_qty" class="form-label required">Total Quantity</label>
                                        <input type="number"
                                               class="form-control"
                                               id="total_qty"
                                               name="total_qty"
                                               value="<?= e($formData['total_qty']) ?>"
                                               min="1"
                                               max="100000"
                                               step="1"
                                               required>
                                        <div class="invalid-feedback">Total Quantity must be at least 1.</div>
                                    </div>

                                    <div class="col-12 col-sm-4">
                                        <label for="available_qty" class="form-label required">Available Quantity</label>
                                        <input type="number"
                                               class="form-control"
                                               id="available_qty"
                                               name="available_qty"
                                               value="<?= e($formData['available_qty']) ?>"
                                               min="0"
                                               max="100000"
                                               step="1"
                                               required>
                                        <div id="availableQtyFeedback" class="invalid-feedback">Available Quantity must be between 0 and Total Quantity.</div>
                                    </div>

                                    <div class="col-12 col-sm-4">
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
                                        <small class="form-hint">
                                            <i class="ti ti-info-circle me-1" aria-hidden="true"></i>
                                            Availability Status (<strong>Available</strong>, <strong>Low Stock</strong>, <strong>All Borrowed</strong>, or <strong>Maintenance</strong>) is automatically calculated from Total Quantity, Available Quantity, and Condition Status.
                                        </small>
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
