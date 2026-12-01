<?php
declare(strict_types=1);

/**
 * Structured Campus Locations Management Page (Tabler UI)
 *
 * File: locations.php
 * Manages structured equipment locations (Building -> Room/Laboratory -> Cabinet/Storage),
 * synchronizes location labels with `equipment_records`, and blocks deletion of
 * locations currently referenced by equipment (`fk_equipment_location`).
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
$buildingFilter = isset($_GET['building']) && is_string($_GET['building'])
    ? trim($_GET['building'])
    : '';

$editId = isset($_GET['edit_id']) && ctype_digit((string) $_GET['edit_id'])
    ? (int) $_GET['edit_id']
    : 0;

$formMode = 'create';
$formData = [
    'id'           => 0,
    'building'     => '',
    'room'         => '',
    'storage_area' => '',
    'notes'        => '',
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
        $formData['building'] = isset($_POST['building']) && is_string($_POST['building'])
            ? trim($_POST['building'])
            : '';
        $formData['room'] = isset($_POST['room']) && is_string($_POST['room'])
            ? trim($_POST['room'])
            : '';
        $formData['storage_area'] = isset($_POST['storage_area']) && is_string($_POST['storage_area'])
            ? trim($_POST['storage_area'])
            : '';
        $formData['notes'] = isset($_POST['notes']) && is_string($_POST['notes'])
            ? trim($_POST['notes'])
            : '';

        if ($action === 'update') {
            $formMode = 'update';
            $editId = $postedId;
            if ($postedId <= 0) {
                $errors[] = 'Invalid location ID for update.';
            }
        }

        if ($formData['building'] === '') {
            $errors[] = 'Building is required.';
        } elseif (mb_strlen($formData['building']) > 100) {
            $errors[] = 'Building must not exceed 100 characters.';
        }

        if ($formData['room'] === '') {
            $errors[] = 'Room / Laboratory is required.';
        } elseif (mb_strlen($formData['room']) > 100) {
            $errors[] = 'Room / Laboratory must not exceed 100 characters.';
        }

        if (mb_strlen($formData['storage_area']) > 100) {
            $errors[] = 'Cabinet / Storage Location must not exceed 100 characters.';
        }

        if (mb_strlen($formData['notes']) > 255) {
            $errors[] = 'Notes must not exceed 255 characters.';
        }

        // Check duplicate (building, room, storage_area) tuple
        if (empty($errors)) {
            try {
                if ($action === 'create') {
                    $dupStmt = $pdo->prepare(
                        'SELECT id FROM locations
                         WHERE building = :building AND room = :room AND storage_area = :storage_area
                         LIMIT 1'
                    );
                    $dupStmt->execute([
                        ':building'     => $formData['building'],
                        ':room'         => $formData['room'],
                        ':storage_area' => $formData['storage_area'],
                    ]);
                } else {
                    $dupStmt = $pdo->prepare(
                        'SELECT id FROM locations
                         WHERE building = :building AND room = :room AND storage_area = :storage_area
                           AND id != :id
                         LIMIT 1'
                    );
                    $dupStmt->execute([
                        ':building'     => $formData['building'],
                        ':room'         => $formData['room'],
                        ':storage_area' => $formData['storage_area'],
                        ':id'           => $postedId,
                    ]);
                }

                if ($dupStmt->fetch()) {
                    $errors[] = 'That exact Building, Room/Laboratory, and Cabinet/Storage combination already exists.';
                }
            } catch (PDOException $e) {
                error_log('Location duplicate check error: ' . $e->getMessage());
                $errors[] = 'Unable to verify location uniqueness right now.';
            }
        }

        if (empty($errors)) {
            $notesVal = $formData['notes'] !== '' ? $formData['notes'] : null;
            $displayLabel = formatStructuredLocation(
                $formData['building'],
                $formData['room'],
                $formData['storage_area'],
                ' > '
            );

            try {
                if ($action === 'create') {
                    $stmt = $pdo->prepare(
                        'INSERT INTO locations (building, room, storage_area, notes)
                         VALUES (:building, :room, :storage_area, :notes)'
                    );
                    $stmt->execute([
                        ':building'     => $formData['building'],
                        ':room'         => $formData['room'],
                        ':storage_area' => $formData['storage_area'],
                        ':notes'        => $notesVal,
                    ]);
                    $newLocId = (int) $pdo->lastInsertId();
                    require_once __DIR__ . '/includes/audit.php';
                    logActivity($pdo, 'location.created', 'location', $newLocId, 'Created location "' . $displayLabel . '".');
                    $_SESSION['flash_success'] = 'Location "' . $displayLabel . '" was added successfully.';
                } else {
                    $pdo->beginTransaction();

                    $stmt = $pdo->prepare(
                        'UPDATE locations
                         SET building = :building, room = :room, storage_area = :storage_area, notes = :notes
                         WHERE id = :id'
                    );
                    $stmt->execute([
                        ':building'     => $formData['building'],
                        ':room'         => $formData['room'],
                        ':storage_area' => $formData['storage_area'],
                        ':notes'        => $notesVal,
                        ':id'           => $postedId,
                    ]);

                    // Keep denormalized `equipment_records.location` synchronized
                    $syncStmt = $pdo->prepare(
                        'UPDATE equipment_records SET location = :location WHERE location_id = :location_id'
                    );
                    $syncStmt->execute([
                        ':location'    => mb_substr($displayLabel, 0, 120),
                        ':location_id' => $postedId,
                    ]);

                    $pdo->commit();
                    require_once __DIR__ . '/includes/audit.php';
                    logActivity($pdo, 'location.updated', 'location', $postedId, 'Updated location "' . $displayLabel . '".');
                    $_SESSION['flash_success'] = 'Location "' . $displayLabel . '" was updated successfully.';
                }

                header('Location: locations.php');
                exit;
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Save location error: ' . $e->getMessage());
                if ($e->getCode() === '23000') {
                    $errors[] = 'That location hierarchy already exists.';
                } else {
                    $errors[] = 'Unable to save location right now. Please try again.';
                }
            }
        }
    } elseif ($action === 'delete') {
        $deleteId = isset($_POST['id']) && ctype_digit((string) $_POST['id'])
            ? (int) $_POST['id']
            : 0;

        if ($deleteId <= 0) {
            $errors[] = 'Invalid location ID selected for deletion.';
        } else {
            try {
                $checkStmt = $pdo->prepare(
                    'SELECT id, building, room, storage_area FROM locations WHERE id = :id LIMIT 1'
                );
                $checkStmt->execute([':id' => $deleteId]);
                $locToDelete = $checkStmt->fetch();

                if (!$locToDelete) {
                    $errors[] = 'Location not found. It may have already been deleted.';
                } else {
                    $locLabel = formatStructuredLocation(
                        (string) $locToDelete['building'],
                        (string) $locToDelete['room'],
                        (string) $locToDelete['storage_area']
                    );

                    $usageStmt = $pdo->prepare(
                        'SELECT COUNT(*) FROM equipment_records WHERE location_id = :location_id'
                    );
                    $usageStmt->execute([':location_id' => $deleteId]);
                    $inUseCount = (int) $usageStmt->fetchColumn();

                    if ($inUseCount > 0) {
                        $errors[] = 'Cannot delete "' . $locLabel . '" because '
                            . $inUseCount . ' equipment record(s) (active or archived) are assigned to this location.';
                    } else {
                        $delStmt = $pdo->prepare('DELETE FROM locations WHERE id = :id LIMIT 1');
                        $delStmt->execute([':id' => $deleteId]);

                        require_once __DIR__ . '/includes/audit.php';
                        logActivity($pdo, 'location.deleted', 'location', $deleteId, 'Deleted location "' . $locLabel . '".');
                        $_SESSION['flash_success'] = 'Location "' . $locLabel . '" was deleted successfully.';
                        header('Location: locations.php');
                        exit;
                    }
                }
            } catch (PDOException $e) {
                error_log('Delete location error: ' . $e->getMessage());
                if ($e->getCode() === '23000') {
                    $errors[] = 'This location cannot be deleted because equipment records still reference it.';
                } else {
                    $errors[] = 'Unable to delete location right now. Please try again.';
                }
            }
        }
    } else {
        $errors[] = 'Invalid action submitted.';
    }
}

if ($editId > 0 && empty($errors) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    try {
        $editStmt = $pdo->prepare(
            'SELECT id, building, room, storage_area, notes FROM locations WHERE id = :id LIMIT 1'
        );
        $editStmt->execute([':id' => $editId]);
        $editRow = $editStmt->fetch();

        if ($editRow) {
            $formMode = 'update';
            $formData = [
                'id'           => (int) $editRow['id'],
                'building'     => (string) $editRow['building'],
                'room'         => (string) $editRow['room'],
                'storage_area' => (string) $editRow['storage_area'],
                'notes'        => (string) ($editRow['notes'] ?? ''),
            ];
        } else {
            $errors[] = 'Requested location to edit was not found.';
        }
    } catch (PDOException $e) {
        error_log('Load location for edit error: ' . $e->getMessage());
        $errors[] = 'Unable to load location details for editing.';
    }
}

$buildings = [];
$locations = [];
try {
    $bStmt = $pdo->query('SELECT DISTINCT building FROM locations ORDER BY building ASC');
    $buildings = $bStmt->fetchAll(PDO::FETCH_COLUMN);

    $where = [];
    $params = [];

    if ($search !== '') {
        $likeValue = '%' . escapeLikePattern($search, '!') . '%';
        $where[] = "(l.building LIKE :s_bldg ESCAPE '!' OR l.room LIKE :s_room ESCAPE '!' OR l.storage_area LIKE :s_storage ESCAPE '!' OR l.notes LIKE :s_notes ESCAPE '!')";
        $params[':s_bldg']    = $likeValue;
        $params[':s_room']    = $likeValue;
        $params[':s_storage'] = $likeValue;
        $params[':s_notes']   = $likeValue;
    }

    if ($buildingFilter !== '') {
        $where[] = 'l.building = :building_filter';
        $params[':building_filter'] = $buildingFilter;
    }

    $sql = 'SELECT l.id, l.building, l.room, l.storage_area, l.notes,
                   COUNT(e.id) AS total_records,
                   COALESCE(SUM(CASE WHEN e.archived_at IS NULL THEN 1 ELSE 0 END), 0) AS active_records,
                   COALESCE(SUM(CASE WHEN e.archived_at IS NOT NULL THEN 1 ELSE 0 END), 0) AS archived_records
            FROM locations l
            LEFT JOIN equipment_records e ON e.location_id = l.id'
         . (!empty($where) ? ' WHERE ' . implode(' AND ', $where) : '')
         . ' GROUP BY l.id, l.building, l.room, l.storage_area, l.notes
             ORDER BY l.building ASC, l.room ASC, l.storage_area ASC';

    $listStmt = $pdo->prepare($sql);
    $listStmt->execute($params);
    $locations = $listStmt->fetchAll();
} catch (PDOException $e) {
    error_log('Load locations list error: ' . $e->getMessage());
    $errors[] = 'Unable to load locations list right now.';
}

$pageTitle = 'Locations';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Inventory Management</div>
                <h2 class="page-title">Structured Locations</h2>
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
            <!-- Left Column: Add or Edit Structured Location -->
            <div class="col-12 col-lg-4">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti <?= $formMode === 'update' ? 'ti-edit' : 'ti-map-pin-plus' ?> icon me-2 text-primary" aria-hidden="true"></i>
                            <?= $formMode === 'update' ? 'Edit Location' : 'Add New Location' ?>
                        </h3>
                    </div>

                    <form method="POST" action="locations.php" class="needs-validation" novalidate>
                        <div class="card-body">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="<?= e($formMode) ?>">
                            <?php if ($formMode === 'update'): ?>
                                <input type="hidden" name="id" value="<?= (int) $formData['id'] ?>">
                            <?php endif; ?>

                            <div class="mb-3">
                                <label for="locationBuilding" class="form-label required">Building</label>
                                <input type="text"
                                       class="form-control"
                                       id="locationBuilding"
                                       name="building"
                                       value="<?= e($formData['building']) ?>"
                                       maxlength="100"
                                       placeholder="e.g., IT Building"
                                       required>
                                <div class="invalid-feedback">Please enter the Building name.</div>
                            </div>

                            <div class="mb-3">
                                <label for="locationRoom" class="form-label required">Room / Laboratory</label>
                                <input type="text"
                                       class="form-control"
                                       id="locationRoom"
                                       name="room"
                                       value="<?= e($formData['room']) ?>"
                                       maxlength="100"
                                       placeholder="e.g., Computer Lab 1"
                                       required>
                                <div class="invalid-feedback">Please enter the Room or Laboratory.</div>
                            </div>

                            <div class="mb-3">
                                <label for="locationStorage" class="form-label">Cabinet / Storage Location</label>
                                <input type="text"
                                       class="form-control"
                                       id="locationStorage"
                                       name="storage_area"
                                       value="<?= e($formData['storage_area']) ?>"
                                       maxlength="100"
                                       placeholder="e.g., Rack 2, Cabinet B, Instructor Desk (optional)">
                                <small class="form-hint">Optional shelf, cabinet, locker, or workstation inside the room.</small>
                            </div>

                            <div class="mb-0">
                                <label for="locationNotes" class="form-label">Notes</label>
                                <textarea class="form-control"
                                          id="locationNotes"
                                          name="notes"
                                          rows="2"
                                          maxlength="255"
                                          placeholder="Optional access or storage notes..."><?= e($formData['notes']) ?></textarea>
                            </div>
                        </div>

                        <div class="card-footer">
                            <div class="btn-list justify-content-end">
                                <?php if ($formMode === 'update'): ?>
                                    <a href="locations.php" class="btn">Cancel Edit</a>
                                <?php endif; ?>
                                <button type="submit"
                                        class="btn btn-primary"
                                        data-loading-text="<?= $formMode === 'update' ? 'Updating...' : 'Adding...' ?>">
                                    <i class="ti ti-check icon me-1" aria-hidden="true"></i>
                                    <?= $formMode === 'update' ? 'Update Location' : 'Add Location' ?>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Right Column: Search/Filter & Structured Locations Table -->
            <div class="col-12 col-lg-8">
                <div class="card mb-3">
                    <div class="card-body">
                        <form method="GET" action="locations.php">
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-sm-5">
                                    <label for="locationSearch" class="form-label">Search</label>
                                    <div class="input-icon">
                                        <span class="input-icon-addon">
                                            <i class="ti ti-search icon" aria-hidden="true"></i>
                                        </span>
                                        <input type="text"
                                               class="form-control"
                                               id="locationSearch"
                                               name="search"
                                               value="<?= e($search) ?>"
                                               placeholder="Building, room, cabinet, notes...">
                                    </div>
                                </div>

                                <div class="col-12 col-sm-4">
                                    <label for="buildingFilter" class="form-label">Building</label>
                                    <select class="form-select" id="buildingFilter" name="building">
                                        <option value="">All Buildings</option>
                                        <?php foreach ($buildings as $bldg): ?>
                                            <option value="<?= e((string) $bldg) ?>"
                                                <?= $buildingFilter === (string) $bldg ? 'selected' : '' ?>>
                                                <?= e((string) $bldg) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="col-12 col-sm-3">
                                    <div class="btn-list flex-nowrap">
                                        <button type="submit" class="btn btn-primary w-100">Filter</button>
                                        <a href="locations.php" class="btn">Reset</a>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-map-pin icon me-2 text-primary" aria-hidden="true"></i>
                            Building &rarr; Room/Lab &rarr; Storage Hierarchy
                        </h3>
                        <div class="card-actions">
                            <span class="badge bg-blue-lt"><?= count($locations) ?> total</span>
                        </div>
                    </div>

                    <?php if (empty($locations)): ?>
                        <div class="card-body">
                            <div class="empty">
                                <div class="empty-icon">
                                    <i class="ti ti-map-pin icon" aria-hidden="true"></i>
                                </div>
                                <p class="empty-title">No locations found</p>
                                <p class="empty-subtitle text-secondary">
                                    Add a structured location on the left or clear your filters.
                                </p>
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-vcenter table-hover card-table">
                                <thead>
                                    <tr>
                                        <th>Building</th>
                                        <th>Room / Laboratory</th>
                                        <th>Cabinet / Storage</th>
                                        <th>Equipment</th>
                                        <th class="w-1 text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($locations as $loc): ?>
                                        <?php
                                        $activeCnt = (int) $loc['active_records'];
                                        $archivedCnt = (int) $loc['archived_records'];
                                        $totalCnt = (int) $loc['total_records'];
                                        $fullLabel = formatStructuredLocation(
                                            (string) $loc['building'],
                                            (string) $loc['room'],
                                            (string) $loc['storage_area']
                                        );
                                        ?>
                                        <tr>
                                            <td class="fw-semibold"><?= e((string) $loc['building']) ?></td>
                                            <td>
                                                <div><?= e((string) $loc['room']) ?></div>
                                                <?php if ($loc['notes'] !== null && $loc['notes'] !== ''): ?>
                                                    <div class="text-secondary small"><?= e((string) $loc['notes']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-secondary">
                                                <?= (string) $loc['storage_area'] !== ''
                                                    ? e((string) $loc['storage_area'])
                                                    : '<span class="fst-italic">Room-level</span>' ?>
                                            </td>
                                            <td>
                                                <a href="equipment.php?location_id=<?= (int) $loc['id'] ?>"
                                                   class="badge bg-blue-lt text-decoration-none">
                                                    <?= $activeCnt ?> active
                                                </a>
                                                <?php if ($archivedCnt > 0): ?>
                                                    <span class="badge bg-secondary-lt ms-1"><?= $archivedCnt ?> archived</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end">
                                                <div class="btn-list flex-nowrap justify-content-end">
                                                    <a href="locations.php?edit_id=<?= (int) $loc['id'] ?>"
                                                       class="btn btn-sm"
                                                       title="Edit location">
                                                        <i class="ti ti-edit icon me-1" aria-hidden="true"></i>
                                                        Edit
                                                    </a>

                                                    <form method="POST"
                                                          action="locations.php"
                                                          class="d-inline m-0"
                                                          data-delete-entity
                                                          data-modal-target="#deleteLocationModal"
                                                          data-entity-id="<?= (int) $loc['id'] ?>"
                                                          data-entity-name="<?= e($fullLabel) ?>"
                                                          data-entity-count="<?= $totalCnt ?>">
                                                        <?= csrfField() ?>
                                                        <input type="hidden" name="action" value="delete">
                                                        <input type="hidden" name="id" value="<?= (int) $loc['id'] ?>">
                                                        <button type="submit"
                                                                class="btn btn-sm btn-outline-danger"
                                                                title="Delete location">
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

<!-- Tabler Delete Location Confirmation Modal -->
<div class="modal modal-blur fade" id="deleteLocationModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
        <div class="modal-content">
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            <div class="modal-status bg-danger"></div>
            <div class="modal-body text-center py-4">
                <i class="ti ti-alert-triangle icon mb-2 text-danger icon-lg" aria-hidden="true"></i>
                <h3>Delete Location?</h3>
                <div class="text-secondary" data-modal-entity-message>
                    Are you sure you want to delete this location?
                </div>
            </div>
            <div class="modal-footer">
                <div class="w-100">
                    <div class="row">
                        <div class="col">
                            <button type="button" class="btn w-100" data-bs-dismiss="modal">Cancel</button>
                        </div>
                        <div class="col">
                            <form method="POST" action="locations.php" id="modalDeleteLocationForm" class="m-0">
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
