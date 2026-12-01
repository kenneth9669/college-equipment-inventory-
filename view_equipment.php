<?php
declare(strict_types=1);

/**
 * View Equipment Details & QR Code Page
 *
 * File: view_equipment.php
 * Displays full details for a single equipment item and generates its
 * scannable QR code using the QRServer API (encoding only `asset_tag`).
 */

require_once __DIR__ . '/includes/auth.php';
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

if (!function_exists('getConditionBadgeClass')) {
    function getConditionBadgeClass(string $condition): string
    {
        return match ($condition) {
            'Good'         => 'bg-success-subtle text-success border border-success-subtle',
            'Fair'         => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            'Needs Repair' => 'bg-danger-subtle text-danger border border-danger-subtle',
            default        => 'bg-secondary-subtle text-secondary',
        };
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

<div class="page-header no-print">
    <div>
        <h1 class="page-title">Equipment Details</h1>
        <p class="text-muted small mb-0">
            Inspect full equipment record and print its QR identification label
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="equipment.php" class="btn btn-outline-secondary btn-action">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Back to List</span>
        </a>
        <?php if ($equipment !== null): ?>
            <a href="edit_equipment.php?id=<?= (int) $equipment['id'] ?>" class="btn btn-outline-primary btn-action">
                <i class="bi bi-pencil-square" aria-hidden="true"></i>
                <span>Edit</span>
            </a>
            <a href="delete_equipment.php?id=<?= (int) $equipment['id'] ?>" class="btn btn-outline-danger btn-action">
                <i class="bi bi-trash" aria-hidden="true"></i>
                <span>Delete</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($pageError !== ''): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>
        <?= e($pageError) ?>
    </div>
    <a href="equipment.php" class="btn btn-primary">Return to Equipment List</a>
<?php elseif ($equipment !== null): ?>
    <div class="row g-4">
        <!-- Left Column: Equipment Information -->
        <div class="col-12 col-lg-8 no-print">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>
                        <i class="bi bi-info-circle text-primary me-2" aria-hidden="true"></i>
                        Record #<?= (int) $equipment['id'] ?>
                    </span>
                    <span class="badge rounded-pill <?= e(getConditionBadgeClass((string) $equipment['condition_status'])) ?>">
                        <?= e((string) $equipment['condition_status']) ?>
                    </span>
                </div>
                <div class="card-body p-4">
                    <dl class="row mb-0 gy-3">
                        <dt class="col-sm-4 text-muted">Asset Tag</dt>
                        <dd class="col-sm-8">
                            <span class="asset-tag-pill"><?= e((string) $equipment['asset_tag']) ?></span>
                        </dd>

                        <dt class="col-sm-4 text-muted">Equipment Name</dt>
                        <dd class="col-sm-8 fw-semibold"><?= e((string) $equipment['name']) ?></dd>

                        <dt class="col-sm-4 text-muted">Category</dt>
                        <dd class="col-sm-8"><?= e((string) $equipment['category_name']) ?></dd>

                        <dt class="col-sm-4 text-muted">Serial Number</dt>
                        <dd class="col-sm-8">
                            <?= $equipment['serial_number'] !== null && $equipment['serial_number'] !== ''
                                ? e((string) $equipment['serial_number'])
                                : '<span class="text-muted fst-italic">Not provided</span>' ?>
                        </dd>

                        <dt class="col-sm-4 text-muted">Location</dt>
                        <dd class="col-sm-8"><?= e((string) $equipment['location']) ?></dd>

                        <dt class="col-sm-4 text-muted">Condition Status</dt>
                        <dd class="col-sm-8">
                            <span class="badge rounded-pill <?= e(getConditionBadgeClass((string) $equipment['condition_status'])) ?>">
                                <?= e((string) $equipment['condition_status']) ?>
                            </span>
                        </dd>

                        <dt class="col-sm-4 text-muted">Notes</dt>
                        <dd class="col-sm-8">
                            <?= $equipment['notes'] !== null && $equipment['notes'] !== ''
                                ? nl2br(e((string) $equipment['notes']))
                                : '<span class="text-muted fst-italic">No notes recorded.</span>' ?>
                        </dd>

                        <dt class="col-sm-4 text-muted">Created At</dt>
                        <dd class="col-sm-8 text-muted small"><?= e((string) $equipment['created_at']) ?></dd>

                        <dt class="col-sm-4 text-muted">Last Updated</dt>
                        <dd class="col-sm-8 text-muted small mb-0"><?= e((string) $equipment['updated_at']) ?></dd>
                    </dl>
                </div>
            </div>
        </div>

        <!-- Right Column: Printable QR Code Label (QRServer API) -->
        <div class="col-12 col-lg-4">
            <div class="qr-card h-100 d-flex flex-column justify-content-between">
                <div>
                    <h2 class="h6 fw-bold text-uppercase text-muted mb-3">
                        College Equipment Asset Label
                    </h2>

                    <div class="qr-image-box">
                        <div id="qrLoading" class="py-5 px-4 text-muted small">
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
                        <i class="bi bi-wifi-off me-1" aria-hidden="true"></i>
                        Could not load QR image from QRServer API. Check your internet connection and refresh.
                    </div>

                    <div class="qr-asset-tag mt-2"><?= e((string) $equipment['asset_tag']) ?></div>
                    <div class="fw-semibold mt-1"><?= e((string) $equipment['name']) ?></div>
                    <div class="text-muted small"><?= e((string) $equipment['location']) ?></div>
                </div>

                <div class="mt-4 d-grid gap-2 no-print">
                    <button type="button" id="printQrBtn" class="btn btn-primary btn-action justify-content-center">
                        <i class="bi bi-printer" aria-hidden="true"></i>
                        <span>Print QR Code</span>
                    </button>
                    <a href="<?= e($qrCodeUrl) ?>"
                       target="_blank"
                       rel="noopener noreferrer"
                       class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>
                        Open QR Image
                    </a>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
