<?php
declare(strict_types=1);

/**
 * View Equipment Details & QR Code Page (Tabler UI)
 *
 * File: view_equipment.php
 * Displays full details for a single equipment item and generates its
 * scannable QR code using the QRServer API (encoding only `asset_tag`).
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
        if ($equipmentId > 0) {
            $stmt = $pdo->prepare(
                'SELECT e.id, e.asset_tag, e.name, e.category_id, e.serial_number,
                        e.location, e.condition_status, e.notes, e.created_at, e.updated_at,
                        c.name AS category_name
                 FROM equipment_records e
                 INNER JOIN categories c ON e.category_id = c.id
                 WHERE e.id = :id
                 LIMIT 1'
            );
            $stmt->execute([':id' => $equipmentId]);
        } else {
            $stmt = $pdo->prepare(
                'SELECT e.id, e.asset_tag, e.name, e.category_id, e.serial_number,
                        e.location, e.condition_status, e.notes, e.created_at, e.updated_at,
                        c.name AS category_name
                 FROM equipment_records e
                 INNER JOIN categories c ON e.category_id = c.id
                 WHERE e.asset_tag = :asset_tag
                 LIMIT 1'
            );
            $stmt->execute([':asset_tag' => $assetTagParam]);
        }

        $row = $stmt->fetch();
        if ($row) {
            $equipment = $row;
        } else {
            http_response_code(404);
            $pageError = 'Equipment record not found. It may have been deleted.';
        }
    } catch (PDOException $e) {
        error_log('View equipment query error: ' . $e->getMessage());
        $pageError = 'Unable to load equipment details right now.';
    }
}

// Build QRServer API URL encoding ONLY the non-sensitive asset_tag
$qrCodeUrl = '';
if ($equipment !== null) {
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
                    <a href="equipment.php" class="btn">
                        <i class="ti ti-arrow-left icon me-1" aria-hidden="true"></i>
                        Back to List
                    </a>
                    <?php if ($equipment !== null): ?>
                        <a href="edit_equipment.php?id=<?= (int) $equipment['id'] ?>" class="btn btn-primary">
                            <i class="ti ti-edit icon me-1" aria-hidden="true"></i>
                            Edit
                        </a>
                        <a href="delete_equipment.php?id=<?= (int) $equipment['id'] ?>"
                           class="btn btn-outline-danger"
                           data-delete-equipment
                           data-equipment-id="<?= (int) $equipment['id'] ?>"
                           data-equipment-tag="<?= e((string) $equipment['asset_tag']) ?>"
                           data-equipment-name="<?= e((string) $equipment['name']) ?>">
                            <i class="ti ti-trash icon me-1" aria-hidden="true"></i>
                            Delete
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
            <a href="equipment.php" class="btn btn-primary">Return to Equipment List</a>
        <?php elseif ($equipment !== null): ?>
            <div class="row row-cards">
                <!-- Left Column: Equipment Information -->
                <div class="col-12 col-lg-8 d-print-none no-print">
                    <div class="card h-100">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="ti ti-info-circle icon me-2 text-primary" aria-hidden="true"></i>
                                Record #<?= (int) $equipment['id'] ?>
                            </h3>
                            <div class="card-actions">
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
                                    <div class="datagrid-title">Category</div>
                                    <div class="datagrid-content"><?= e((string) $equipment['category_name']) ?></div>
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
                                    <div class="datagrid-title">Location</div>
                                    <div class="datagrid-content"><?= e((string) $equipment['location']) ?></div>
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
                                    <div class="datagrid-title">Created At</div>
                                    <div class="datagrid-content text-secondary"><?= e((string) $equipment['created_at']) ?></div>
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
                                <div class="text-secondary small"><?= e((string) $equipment['location']) ?></div>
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

<?php if ($equipment !== null): ?>
    <!-- Tabler Delete Equipment Confirmation Modal -->
    <div class="modal modal-blur fade" id="deleteEquipmentModal" tabindex="-1" role="dialog" aria-hidden="true">
        <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
            <div class="modal-content">
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                <div class="modal-status bg-danger"></div>
                <div class="modal-body text-center py-4">
                    <i class="ti ti-alert-triangle icon mb-2 text-danger icon-lg" aria-hidden="true"></i>
                    <h3>Delete Equipment Record?</h3>
                    <div class="text-secondary">
                        You are about to permanently delete
                        <strong id="modalDeleteEquipmentName"><?= e((string) $equipment['name']) ?></strong>
                        (<span id="modalDeleteEquipmentTag" class="font-monospace"><?= e((string) $equipment['asset_tag']) ?></span>).
                        This action cannot be undone.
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
<?php endif; ?>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
