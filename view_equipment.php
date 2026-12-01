<?php

declare(strict_types=1);

/**
 * View Equipment Details & QR Code Page (Tabler UI — Milestone 2)
 *
 * File: view_equipment.php
 * Displays full details for an equipment record (active or archived), including
 * department, structured location, quantities, derived availability status,
 * printable QRServer label, and Archive / Restore controls.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';
requireAdminLogin();

require_once __DIR__ . '/config/database.php';

$equipmentId = isset($_GET['id']) && ctype_digit((string) $_GET['id'])
    ? (int) $_GET['id']
    : 0;
$assetTagParam = isset($_GET['tag']) && is_string($_GET['tag'])
    ? strtoupper(trim($_GET['tag']))
    : '';

$equipment = null;
$pageError = '';

if ($equipmentId <= 0 && $assetTagParam === '') {
    $pageError = 'No valid equipment ID or Asset Tag was provided.';
} else {
    try {
        $baseSelect = 'SELECT e.id, e.asset_tag, e.name, e.category_id, e.department_id,
                              e.location_id, e.serial_number, e.total_qty, e.available_qty,
                              e.condition_status, e.notes, e.archived_at, e.created_at, e.updated_at,
                              c.name AS category_name,
                              d.code AS department_code, d.name AS department_name,
                              l.building, l.room, l.storage_area
                       FROM equipment_records e
                       INNER JOIN categories c ON e.category_id = c.id
                       INNER JOIN departments d ON e.department_id = d.id
                       INNER JOIN locations l ON e.location_id = l.id';

        if ($equipmentId > 0) {
            $stmt = $pdo->prepare($baseSelect . ' WHERE e.id = :id LIMIT 1');
            $stmt->execute([':id' => $equipmentId]);
        } else {
            $stmt = $pdo->prepare($baseSelect . ' WHERE e.asset_tag = :asset_tag LIMIT 1');
            $stmt->execute([':asset_tag' => $assetTagParam]);
        }

        $row = $stmt->fetch();
        if ($row) {
            $equipment = $row;
        } else {
            http_response_code(404);
            $pageError = 'Equipment record not found.';
        }
    } catch (PDOException $e) {
        error_log('View equipment query error: ' . $e->getMessage());
        $pageError = 'Unable to load equipment details right now.';
    }
}

$isArchived = $equipment !== null && $equipment['archived_at'] !== null;
$derivedAvailability = '';
$structuredLocLabel = '';
$qrCodeUrl = '';

if ($equipment !== null) {
    $derivedAvailability = deriveAvailabilityStatus(
        (string) $equipment['condition_status'],
        (int) $equipment['total_qty'],
        (int) $equipment['available_qty']
    );
    $structuredLocLabel = formatStructuredLocation(
        (string) $equipment['building'],
        (string) $equipment['room'],
        (string) $equipment['storage_area']
    );
    $qrData = rawurlencode((string) $equipment['asset_tag']);
    $qrCodeUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=' . $qrData;
}

$pageTitle = $equipment !== null
    ? 'Equipment: ' . (string) $equipment['asset_tag']
    : 'Equipment Not Found';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none no-print">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Inventory Management</div>
                <h2 class="page-title">Equipment Details</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="<?= ($isArchived && isStaffOrAdmin()) ? 'archived_equipment.php' : 'equipment.php' ?>" class="btn">
                        <i class="ti ti-arrow-left icon me-1" aria-hidden="true"></i>
                        <?= ($isArchived && isStaffOrAdmin()) ? 'Back to Archived' : 'Back to List' ?>
                    </a>
                    <?php if ($equipment !== null): ?>
                        <?php if (!$isArchived && (int) $equipment['available_qty'] > 0 && (string) $equipment['condition_status'] !== 'Needs Repair'): ?>
                            <a href="submit_borrowing.php?equipment_id=<?= (int) $equipment['id'] ?>" class="btn btn-outline-primary">
                                <i class="ti ti-file-plus icon me-1" aria-hidden="true"></i>
                                Request Borrow
                            </a>
                        <?php endif; ?>
                        <?php if (isStaffOrAdmin()): ?>
                            <a href="edit_equipment.php?id=<?= (int) $equipment['id'] ?>" class="btn btn-primary">
                                <i class="ti ti-edit icon me-1" aria-hidden="true"></i>
                                Edit
                            </a>
                            <?php if ($isArchived): ?>
                                <form method="POST" action="archived_equipment.php" class="d-inline m-0">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="restore">
                                    <input type="hidden" name="id" value="<?= (int) $equipment['id'] ?>">
                                    <button type="submit" class="btn btn-success" data-loading-text="Restoring...">
                                        <i class="ti ti-archive-off icon me-1" aria-hidden="true"></i>
                                        Restore Equipment
                                    </button>
                                </form>
                            <?php else: ?>
                                <a href="delete_equipment.php?id=<?= (int) $equipment['id'] ?>"
                                   class="btn btn-outline-warning"
                                   data-delete-equipment
                                   data-equipment-id="<?= (int) $equipment['id'] ?>"
                                   data-equipment-tag="<?= e((string) $equipment['asset_tag']) ?>"
                                   data-equipment-name="<?= e((string) $equipment['name']) ?>">
                                    <i class="ti ti-archive icon me-1" aria-hidden="true"></i>
                                    Archive
                                </a>
                            <?php endif; ?>
                        <?php endif; ?>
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
            <a href="equipment.php" class="btn btn-primary">Return to Equipment List</a>
        <?php elseif ($equipment !== null): ?>
            <?php if ($isArchived): ?>
                <div class="alert alert-warning mb-3 d-print-none no-print" role="alert">
                    <div class="d-flex align-items-center">
                        <i class="ti ti-archive icon alert-icon" aria-hidden="true"></i>
                        <div>
                            <strong>Archived Record:</strong> This item was archived on
                            <?= e((string) $equipment['archived_at']) ?> and is excluded from active inventory lists.
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="row row-cards">
                <!-- Left Column: Equipment Information -->
                <div class="col-12 col-lg-8 d-print-none no-print">
                    <div class="card h-100">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="ti ti-info-circle icon me-2 text-primary" aria-hidden="true"></i>
                                Record #<?= (int) $equipment['id'] ?>
                            </h3>
                            <div class="card-actions d-flex align-items-center gap-2">
                                <?php if ($isArchived): ?>
                                    <span class="badge bg-secondary-lt">Archived</span>
                                <?php else: ?>
                                    <span class="badge <?= e(getAvailabilityBadgeClass($derivedAvailability)) ?>">
                                        <?= e($derivedAvailability) ?>
                                    </span>
                                <?php endif; ?>
                                <span class="badge <?= e(getConditionBadgeClass((string) $equipment['condition_status'])) ?>">
                                    <?= e((string) $equipment['condition_status']) ?>
                                </span>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="datagrid mb-4">
                                <div class="datagrid-item">
                                    <div class="datagrid-title">Asset Tag</div>
                                    <div class="datagrid-content">
                                        <span class="asset-tag-pill"><?= e((string) $equipment['asset_tag']) ?></span>
                                    </div>
                                </div>

                                <div class="datagrid-item">
                                    <div class="datagrid-title">Equipment Name</div>
                                    <div class="datagrid-content fw-semibold"><?= e((string) $equipment['name']) ?></div>
                                </div>

                                <div class="datagrid-item">
                                    <div class="datagrid-title">Department</div>
                                    <div class="datagrid-content">
                                        <span class="badge bg-azure-lt me-1"><?= e((string) $equipment['department_code']) ?></span>
                                        <?= e((string) $equipment['department_name']) ?>
                                    </div>
                                </div>

                                <div class="datagrid-item">
                                    <div class="datagrid-title">Category</div>
                                    <div class="datagrid-content"><?= e((string) $equipment['category_name']) ?></div>
                                </div>

                                <div class="datagrid-item">
                                    <div class="datagrid-title">Building</div>
                                    <div class="datagrid-content"><?= e((string) $equipment['building']) ?></div>
                                </div>

                                <div class="datagrid-item">
                                    <div class="datagrid-title">Room / Laboratory</div>
                                    <div class="datagrid-content"><?= e((string) $equipment['room']) ?></div>
                                </div>

                                <div class="datagrid-item">
                                    <div class="datagrid-title">Cabinet / Storage</div>
                                    <div class="datagrid-content">
                                        <?= (string) $equipment['storage_area'] !== ''
                                            ? e((string) $equipment['storage_area'])
                                            : '<span class="text-secondary fst-italic">Room-level</span>' ?>
                                    </div>
                                </div>

                                <div class="datagrid-item">
                                    <div class="datagrid-title">Serial Number</div>
                                    <div class="datagrid-content">
                                        <?= $equipment['serial_number'] !== null && $equipment['serial_number'] !== ''
                                            ? e((string) $equipment['serial_number'])
                                            : '<span class="text-secondary fst-italic">Not provided</span>' ?>
                                    </div>
                                </div>

                                <div class="datagrid-item">
                                    <div class="datagrid-title">Quantity (Avail / Total)</div>
                                    <div class="datagrid-content">
                                        <span class="fw-bold"><?= (int) $equipment['available_qty'] ?></span>
                                        <span class="text-secondary">of <?= (int) $equipment['total_qty'] ?> unit<?= (int) $equipment['total_qty'] === 1 ? '' : 's' ?></span>
                                    </div>
                                </div>

                                <div class="datagrid-item">
                                    <div class="datagrid-title">Availability Status</div>
                                    <div class="datagrid-content">
                                        <span class="badge <?= e(getAvailabilityBadgeClass($derivedAvailability)) ?>">
                                            <?= e($derivedAvailability) ?>
                                        </span>
                                    </div>
                                </div>

                                <div class="datagrid-item">
                                    <div class="datagrid-title">Condition Status</div>
                                    <div class="datagrid-content">
                                        <span class="badge <?= e(getConditionBadgeClass((string) $equipment['condition_status'])) ?>">
                                            <?= e((string) $equipment['condition_status']) ?>
                                        </span>
                                    </div>
                                </div>

                                <div class="datagrid-item">
                                    <div class="datagrid-title">Last Updated</div>
                                    <div class="datagrid-content text-secondary"><?= e((string) $equipment['updated_at']) ?></div>
                                </div>
                            </div>

                            <div class="border-top pt-3">
                                <div class="text-secondary text-uppercase fw-bold small mb-2">Notes &amp; Maintenance Remarks</div>
                                <div>
                                    <?= $equipment['notes'] !== null && $equipment['notes'] !== ''
                                        ? nl2br(e((string) $equipment['notes']))
                                        : '<span class="text-secondary fst-italic">No notes recorded.</span>' ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Printable QR Code Label (QRServer API) -->
                <div class="col-12 col-lg-4">
                    <div class="card qr-card h-100">
                        <div class="card-body d-flex flex-column justify-content-between text-center">
                            <div>
                                <div class="subheader mb-3">College Equipment Asset Label</div>

                                <div class="qr-image-box">
                                    <div id="qrLoading" class="py-5 px-4 text-secondary small">
                                        <div class="spinner-border spinner-border-sm text-primary mb-2" role="status" aria-hidden="true"></div>
                                        <div>Loading QR Code...</div>
                                    </div>

                                    <img id="qrImage"
                                        src="<?= e($qrCodeUrl) ?>"
                                        alt="QR code for asset tag <?= e((string) $equipment['asset_tag']) ?>"
                                        class="d-none"
                                        width="200"
                                        height="200">
                                </div>

                                <div id="qrError" class="alert alert-warning small d-none text-start mt-2" role="alert">
                                    <i class="ti ti-wifi-off icon me-1" aria-hidden="true"></i>
                                    Could not load QR image from QRServer API. Check your internet connection and refresh.
                                </div>

                                <div class="qr-asset-tag mt-2"><?= e((string) $equipment['asset_tag']) ?></div>
                                <div class="fw-semibold mt-1"><?= e((string) $equipment['name']) ?></div>
                                <div class="text-secondary small"><?= e($structuredLocLabel) ?></div>
                            </div>

                            <div class="mt-4 d-grid gap-2 d-print-none no-print">
                                <button type="button" id="printQrBtn" class="btn btn-primary">
                                    <i class="ti ti-printer icon me-1" aria-hidden="true"></i>
                                    Print QR Code
                                </button>
                                <a href="<?= e($qrCodeUrl) ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="btn btn-sm">
                                    <i class="ti ti-external-link icon me-1" aria-hidden="true"></i>
                                    Open QR Image
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($equipment !== null && !$isArchived): ?>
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
                        Archive <strong id="modalDeleteEquipmentName"><?= e((string) $equipment['name']) ?></strong>
                        (<span id="modalDeleteEquipmentTag" class="font-monospace"><?= e((string) $equipment['asset_tag']) ?></span>)?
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
                                <form method="POST"
                                    action="delete_equipment.php?id=<?= (int) $equipment['id'] ?>"
                                    id="modalDeleteEquipmentForm"
                                    class="m-0">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id" id="modalDeleteEquipmentId" value="<?= (int) $equipment['id'] ?>">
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
<?php endif; ?>

<?php
require_once __DIR__ . '/includes/footer.php';
?>