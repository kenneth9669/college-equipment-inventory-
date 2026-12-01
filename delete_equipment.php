<?php
declare(strict_types=1);

/**
 * Delete Equipment Confirmation & Handler (Tabler UI)
 *
 * File: delete_equipment.php
 * Displays a confirmation page on GET and safely deletes the equipment record
 * only on a valid CSRF-protected POST request using a PDO prepared statement.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
requireAdminLogin();

require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/config/database.php';

$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

// Read and validate positive integer equipment ID
$rawId = $isPost
    ? ($_POST['id'] ?? $_GET['id'] ?? '')
    : ($_GET['id'] ?? '');

$equipmentId = is_string($rawId) && ctype_digit(trim($rawId))
    ? (int) trim($rawId)
    : 0;

$equipment = null;
$pageError = '';
$deleteError = '';

if ($equipmentId <= 0) {
    http_response_code(400);
    $pageError = 'Invalid equipment ID provided.';
} else {
    try {
        $stmt = $pdo->prepare(
            'SELECT e.id, e.asset_tag, e.name, e.location, e.condition_status,
                    c.name AS category_name
             FROM equipment_records e
             INNER JOIN categories c ON e.category_id = c.id
             WHERE e.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $equipmentId]);
        $row = $stmt->fetch();

        if ($row) {
            $equipment = $row;
        } else {
            http_response_code(404);
            $pageError = 'Equipment record not found. It may have already been deleted.';
        }
    } catch (PDOException $e) {
        error_log('Load equipment in delete_equipment.php failed: ' . $e->getMessage());
        $pageError = 'Unable to load equipment record right now.';
    }
}

// Perform deletion ONLY on POST with a valid CSRF token
if ($isPost) {
    requireValidCsrfToken();

    if ($equipment !== null && $pageError === '') {
        try {
            $deleteStmt = $pdo->prepare(
                'DELETE FROM equipment_records WHERE id = :id LIMIT 1'
            );
            $deleteStmt->execute([':id' => $equipmentId]);

            if ($deleteStmt->rowCount() > 0) {
                $_SESSION['flash_success'] = 'Equipment "' . (string) $equipment['name'] . '" (' . (string) $equipment['asset_tag'] . ') was deleted successfully.';
                header('Location: equipment.php');
                exit;
            }

            $deleteError = 'The equipment record could not be deleted because it no longer exists.';
        } catch (PDOException $e) {
            error_log('Delete equipment error: ' . $e->getMessage());
            if ($e->getCode() === '23000') {
                $deleteError = 'This equipment record cannot be deleted because other records depend on it.';
            } else {
                $deleteError = 'Unable to delete the equipment record right now. Please try again.';
            }
        }
    }
}

$pageTitle = $equipment !== null
    ? 'Delete: ' . (string) $equipment['asset_tag']
    : 'Delete Equipment';

require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Inventory Management</div>
                <h2 class="page-title text-danger">Delete Equipment</h2>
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
            <?php if ($deleteError !== ''): ?>
                <div class="alert alert-danger mb-3" role="alert">
                    <div class="d-flex align-items-center">
                        <i class="ti ti-alert-triangle icon alert-icon" aria-hidden="true"></i>
                        <div><?= e($deleteError) ?></div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="row row-cards">
                <div class="col-12 col-lg-8 col-xl-7">
                    <div class="card">
                        <div class="card-status-top bg-danger"></div>
                        <div class="card-header">
                            <h3 class="card-title text-danger">
                                <i class="ti ti-alert-octagon icon me-2 text-danger" aria-hidden="true"></i>
                                Confirm Permanent Deletion
                            </h3>
                        </div>
                        <div class="card-body">
                            <div class="alert alert-warning mb-4" role="alert">
                                <div class="d-flex align-items-center">
                                    <i class="ti ti-alert-triangle icon alert-icon" aria-hidden="true"></i>
                                    <div>
                                        <strong>Warning:</strong> Deleting this equipment record is permanent and cannot be undone.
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
                                    <div class="datagrid-title">Category</div>
                                    <div class="datagrid-content"><?= e((string) $equipment['category_name']) ?></div>
                                </div>

                                <div class="datagrid-item">
                                    <div class="datagrid-title">Location</div>
                                    <div class="datagrid-content"><?= e((string) $equipment['location']) ?></div>
                                </div>

                                <div class="datagrid-item">
                                    <div class="datagrid-title">Condition</div>
                                    <div class="datagrid-content">
                                        <span class="badge <?= e(getConditionBadgeClass((string) $equipment['condition_status'])) ?>">
                                            <?= e((string) $equipment['condition_status']) ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="card-footer d-flex justify-content-end">
                            <form method="POST"
                                  action="delete_equipment.php?id=<?= (int) $equipment['id'] ?>"
                                  class="btn-list m-0">
                                <?= csrfField() ?>
                                <input type="hidden" name="id" value="<?= (int) $equipment['id'] ?>">

                                <a href="equipment.php" class="btn">Cancel</a>
                                <button type="submit"
                                        class="btn btn-danger"
                                        data-loading-text="Deleting...">
                                    <i class="ti ti-trash icon me-1" aria-hidden="true"></i>
                                    Confirm Delete
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
