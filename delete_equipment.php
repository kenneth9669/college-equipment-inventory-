<?php
declare(strict_types=1);

/**
 * Archive Equipment Confirmation & Handler (Tabler UI — Milestone 2)
 *
 * File: delete_equipment.php
 * Replaces permanent deletion with non-destructive soft-archiving
 * (`archived_at = CURRENT_TIMESTAMP`) on CSRF-protected POST requests,
 * preserving historical equipment data while removing the item from active lists.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
requireRole(['Administrator', 'Staff']);

require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/config/database.php';

$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

$rawId = $isPost
    ? ($_POST['id'] ?? $_GET['id'] ?? '')
    : ($_GET['id'] ?? '');

$equipmentId = is_string($rawId) && ctype_digit(trim($rawId))
    ? (int) trim($rawId)
    : 0;

$equipment = null;
$pageError = '';
$archiveError = '';

if ($equipmentId <= 0) {
    http_response_code(400);
    $pageError = 'Invalid equipment ID provided.';
} else {
    try {
        $stmt = $pdo->prepare(
            'SELECT e.id, e.asset_tag, e.name, e.total_qty, e.available_qty,
                    e.condition_status, e.archived_at,
                    c.name AS category_name,
                    d.code AS department_code, d.name AS department_name,
                    l.building, l.room, l.storage_area
             FROM equipment_records e
             INNER JOIN categories c ON e.category_id = c.id
             INNER JOIN departments d ON e.department_id = d.id
             INNER JOIN locations l ON e.location_id = l.id
             WHERE e.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $equipmentId]);
        $row = $stmt->fetch();

        if ($row) {
            $equipment = $row;
        } else {
            http_response_code(404);
            $pageError = 'Equipment record not found.';
        }
    } catch (PDOException $e) {
        error_log('Load equipment in delete_equipment.php failed: ' . $e->getMessage());
        $pageError = 'Unable to load equipment record right now.';
    }
}

// Perform soft-archiving ONLY on POST with a valid CSRF token
if ($isPost) {
    requireValidCsrfToken();

    if ($equipment !== null && $pageError === '') {
        if ($equipment['archived_at'] !== null) {
            $_SESSION['flash_success'] = 'Equipment "' . (string) $equipment['name'] . '" (' . (string) $equipment['asset_tag'] . ') is already archived.';
            header('Location: archived_equipment.php');
            exit;
        }

        try {
            $archiveStmt = $pdo->prepare(
                'UPDATE equipment_records
                 SET archived_at = CURRENT_TIMESTAMP
                 WHERE id = :id AND archived_at IS NULL
                 LIMIT 1'
            );
            $archiveStmt->execute([':id' => $equipmentId]);

            if ($archiveStmt->rowCount() > 0) {
                require_once __DIR__ . '/includes/audit.php';
                logActivity($pdo, 'equipment.archived', 'equipment', $equipmentId, 'Archived equipment "' . (string) $equipment['name'] . '" (' . (string) $equipment['asset_tag'] . ').');
                $_SESSION['flash_success'] = 'Equipment "' . (string) $equipment['name'] . '" (' . (string) $equipment['asset_tag'] . ') was archived and hidden from active inventory.';
                header('Location: equipment.php');
                exit;
            }

            $archiveError = 'The equipment record could not be archived because its status changed.';
        } catch (PDOException $e) {
            error_log('Archive equipment error: ' . $e->getMessage());
            $archiveError = 'Unable to archive the equipment record right now. Please try again.';
        }
    }
}

$pageTitle = $equipment !== null
    ? 'Archive: ' . (string) $equipment['asset_tag']
    : 'Archive Equipment';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Inventory Management</div>
                <h2 class="page-title">Archive Equipment</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <?php if ($equipment !== null): ?>
                        <a href="view_equipment.php?id=<?= (int) $equipment['id'] ?>" class="btn">
                            <i class="ti ti-eye icon me-1" aria-hidden="true"></i>
                            Back to Details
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
        <?php if ($pageError !== ''): ?>
            <div class="alert alert-danger mb-3" role="alert">
                <div class="d-flex align-items-center">
                    <i class="ti ti-alert-triangle icon alert-icon" aria-hidden="true"></i>
                    <div><?= e($pageError) ?></div>
                </div>
            </div>
            <a href="equipment.php" class="btn btn-primary">Return to Equipment List</a>
        <?php elseif ($equipment !== null): ?>
            <?php if ($archiveError !== ''): ?>
                <div class="alert alert-danger mb-3" role="alert">
                    <div class="d-flex align-items-center">
                        <i class="ti ti-alert-triangle icon alert-icon" aria-hidden="true"></i>
                        <div><?= e($archiveError) ?></div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="row row-cards">
                <div class="col-12 col-lg-8 col-xl-7">
                    <div class="card">
                        <div class="card-status-top bg-warning"></div>
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="ti ti-archive icon me-2 text-warning" aria-hidden="true"></i>
                                Confirm Equipment Archiving
                            </h3>
                        </div>
                        <div class="card-body">
                            <div class="alert alert-info mb-4" role="alert">
                                <div class="d-flex align-items-center">
                                    <i class="ti ti-info-circle icon alert-icon" aria-hidden="true"></i>
                                    <div>
                                        Archiving removes this item from active inventory lists and stock counts while
                                        <strong>preserving its complete historical record</strong>. You can restore it anytime from
                                        <a href="archived_equipment.php" class="alert-link">Archived Equipment</a>.
                                    </div>
                                </div>
                            </div>

                            <div class="datagrid">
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
                                    <div class="datagrid-title">Location</div>
                                    <div class="datagrid-content">
                                        <?= e(formatStructuredLocation(
                                            (string) $equipment['building'],
                                            (string) $equipment['room'],
                                            (string) $equipment['storage_area']
                                        )) ?>
                                    </div>
                                </div>

                                <div class="datagrid-item">
                                    <div class="datagrid-title">Quantity</div>
                                    <div class="datagrid-content">
                                        <?= (int) $equipment['available_qty'] ?> / <?= (int) $equipment['total_qty'] ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <form method="POST"
                              action="delete_equipment.php?id=<?= (int) $equipment['id'] ?>"
                              class="m-0">
                            <?= csrfField() ?>
                            <input type="hidden" name="id" value="<?= (int) $equipment['id'] ?>">
                            <div class="card-footer d-flex justify-content-end">
                                <div class="btn-list">
                                    <a href="equipment.php" class="btn">Cancel</a>
                                    <button type="submit"
                                            class="btn btn-warning"
                                            data-loading-text="Archiving...">
                                        <i class="ti ti-archive icon me-1" aria-hidden="true"></i>
                                        Confirm Archive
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
