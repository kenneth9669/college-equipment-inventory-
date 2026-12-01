<?php
declare(strict_types=1);

/**
 * Delete Equipment Confirmation & Handler
 *
 * File: delete_equipment.php
 * Displays a confirmation page on GET and safely deletes the equipment record
 * only on a valid CSRF-protected POST request using a PDO prepared statement.
 */

require_once __DIR__ . '/includes/auth.php';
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

<div class="page-header">
    <div>
        <h1 class="page-title text-danger">Delete Equipment</h1>
        <p class="text-muted small mb-0">
            Review the equipment details carefully before confirming deletion
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($equipment !== null): ?>
            <a href="view_equipment.php?id=<?= (int) $equipment['id'] ?>" class="btn btn-outline-primary btn-action">
                <i class="bi bi-eye" aria-hidden="true"></i>
                <span>Back to Equipment Details</span>
            </a>
        <?php endif; ?>
        <a href="equipment.php" class="btn btn-outline-secondary btn-action">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Back to List</span>
        </a>
    </div>
</div>

<?php if ($pageError !== ''): ?>
    <div class="alert alert-danger" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>
        <?= e($pageError) ?>
    </div>
    <a href="equipment.php" class="btn btn-primary">Return to Equipment List</a>
<?php elseif ($equipment !== null): ?>
    <?php if ($deleteError !== ''): ?>
        <div class="alert alert-danger" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>
            <?= e($deleteError) ?>
        </div>
    <?php endif; ?>

    <div class="card form-card border-danger">
        <div class="card-header bg-danger-subtle text-danger fw-semibold">
            <i class="bi bi-exclamation-octagon-fill me-2" aria-hidden="true"></i>
            Confirm Permanent Deletion
        </div>
        <div class="card-body p-4">
            <div class="alert alert-warning" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>
                <strong>Warning:</strong> Deleting this equipment record is permanent and cannot be undone.
            </div>

            <dl class="row mb-4 gy-2">
                <dt class="col-sm-4 text-muted">Asset Tag</dt>
                <dd class="col-sm-8">
                    <span class="asset-tag-pill"><?= e((string) $equipment['asset_tag']) ?></span>
                </dd>

                <dt class="col-sm-4 text-muted">Equipment Name</dt>
                <dd class="col-sm-8 fw-semibold"><?= e((string) $equipment['name']) ?></dd>

                <dt class="col-sm-4 text-muted">Category</dt>
                <dd class="col-sm-8"><?= e((string) $equipment['category_name']) ?></dd>

                <dt class="col-sm-4 text-muted">Location</dt>
                <dd class="col-sm-8 mb-0"><?= e((string) $equipment['location']) ?></dd>
            </dl>

            <form method="POST"
                  action="delete_equipment.php?id=<?= (int) $equipment['id'] ?>"
                  class="d-flex flex-wrap gap-2">
                <?= csrfField() ?>
                <input type="hidden" name="id" value="<?= (int) $equipment['id'] ?>">

                <button type="submit"
                        class="btn btn-danger btn-action"
                        data-loading-text="Deleting...">
                    <i class="bi bi-trash-fill" aria-hidden="true"></i>
                    <span>Confirm Delete</span>
                </button>
                <a href="equipment.php" class="btn btn-outline-secondary">Cancel</a>
                <a href="view_equipment.php?id=<?= (int) $equipment['id'] ?>" class="btn btn-link text-decoration-none">
                    Back to Equipment Details
                </a>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
