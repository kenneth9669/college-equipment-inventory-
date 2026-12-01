<?php
declare(strict_types=1);

/**
 * Equipment Release Page (Tabler UI — Milestone 3)
 *
 * File: release_equipment.php
 * Staff & Administrator workflow for physically releasing Approved borrowing
 * requests. Uses InnoDB transactions (`beginTransaction` + `SELECT ... FOR UPDATE`)
 * to prevent concurrent over-borrowing, decrements `available_qty`, and creates
 * an auditable record in `borrowing_releases`.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';
requireRole(['Administrator', 'Staff']);

require_once __DIR__ . '/config/database.php';

$currentUserId = getCurrentUserId();
$selectedId = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireValidCsrfToken();

    $reqId = isset($_POST['id']) && ctype_digit((string) $_POST['id']) ? (int) $_POST['id'] : 0;
    $selectedId = $reqId;
    $rawQty = isset($_POST['qty_released']) && is_string($_POST['qty_released']) ? trim($_POST['qty_released']) : '';
    $releaseRemarks = isset($_POST['release_remarks']) && is_string($_POST['release_remarks'])
        ? trim($_POST['release_remarks'])
        : '';

    $qtyToRelease = 0;
    if ($reqId <= 0) {
        $errors[] = 'Invalid borrowing request ID.';
    }
    if ($rawQty === '' || !preg_match('/^\d+$/', $rawQty) || (int) $rawQty < 1) {
        $errors[] = 'Quantity to release must be a whole number of at least 1.';
    } else {
        $qtyToRelease = (int) $rawQty;
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // 1. Lock the borrowing request row
            $reqLockStmt = $pdo->prepare(
                'SELECT id, reference_no, equipment_id, requested_qty, released_qty, status
                 FROM borrowing_requests
                 WHERE id = :id
                 FOR UPDATE'
            );
            $reqLockStmt->execute([':id' => $reqId]);
            $reqRow = $reqLockStmt->fetch();

            if (!$reqRow) {
                $pdo->rollBack();
                $errors[] = 'Borrowing request not found.';
            } elseif ((string) $reqRow['status'] !== 'Approved' || (int) $reqRow['released_qty'] > 0) {
                $pdo->rollBack();
                $errors[] = 'Only Approved, unreleased requests can be released (current status: ' . (string) $reqRow['status'] . ').';
            } elseif ($qtyToRelease > (int) $reqRow['requested_qty']) {
                $pdo->rollBack();
                $errors[] = 'Release quantity (' . $qtyToRelease . ') cannot exceed requested quantity (' . (int) $reqRow['requested_qty'] . ').';
            } else {
                // 2. Lock the target equipment record row to prevent concurrent over-borrowing
                $eqLockStmt = $pdo->prepare(
                    'SELECT id, asset_tag, name, total_qty, available_qty, condition_status, archived_at
                     FROM equipment_records
                     WHERE id = :eq_id
                     FOR UPDATE'
                );
                $eqLockStmt->execute([':eq_id' => (int) $reqRow['equipment_id']]);
                $eqRow = $eqLockStmt->fetch();

                if (!$eqRow) {
                    $pdo->rollBack();
                    $errors[] = 'Associated equipment record no longer exists.';
                } elseif ($eqRow['archived_at'] !== null) {
                    $pdo->rollBack();
                    $errors[] = 'Cannot release archived equipment.';
                } elseif ((string) $eqRow['condition_status'] === 'Needs Repair') {
                    $pdo->rollBack();
                    $errors[] = 'Cannot release equipment currently marked Needs Repair.';
                } elseif ($qtyToRelease > (int) $eqRow['available_qty']) {
                    $pdo->rollBack();
                    $errors[] = 'Insufficient stock: requested release (' . $qtyToRelease
                        . ') exceeds available quantity (' . (int) $eqRow['available_qty'] . ').';
                } else {
                    // 3. Atomically decrement available_qty
                    $updEqStmt = $pdo->prepare(
                        'UPDATE equipment_records
                         SET available_qty = available_qty - :qty
                         WHERE id = :id AND available_qty >= :qty_check
                         LIMIT 1'
                    );
                    $updEqStmt->execute([
                        ':qty'       => $qtyToRelease,
                        ':id'        => (int) $eqRow['id'],
                        ':qty_check' => $qtyToRelease,
                    ]);

                    if ($updEqStmt->rowCount() !== 1) {
                        $pdo->rollBack();
                        $errors[] = 'Could not reserve stock due to a concurrent update. Please try again.';
                    } else {
                        // 4. Insert auditable release log row
                        $insRelStmt = $pdo->prepare(
                            'INSERT INTO borrowing_releases
                                (borrowing_request_id, equipment_id, released_by, qty_released, remarks)
                             VALUES
                                (:req_id, :eq_id, :released_by, :qty, :remarks)'
                        );
                        $insRelStmt->execute([
                            ':req_id'      => $reqId,
                            ':eq_id'       => (int) $eqRow['id'],
                            ':released_by' => $currentUserId,
                            ':qty'         => $qtyToRelease,
                            ':remarks'     => $releaseRemarks !== '' ? $releaseRemarks : null,
                        ]);

                        // 5. Transition borrowing request to Released
                        $updReqStmt = $pdo->prepare(
                            "UPDATE borrowing_requests
                             SET status = 'Released',
                                 released_qty = :qty,
                                 released_by = :released_by,
                                 released_at = CURRENT_TIMESTAMP,
                                 release_remarks = :remarks
                             WHERE id = :id AND status = 'Approved'
                             LIMIT 1"
                        );
                        $updReqStmt->execute([
                            ':qty'         => $qtyToRelease,
                            ':released_by' => $currentUserId,
                            ':remarks'     => $releaseRemarks !== '' ? $releaseRemarks : null,
                            ':id'          => $reqId,
                        ]);

                        $pdo->commit();
                        require_once __DIR__ . '/includes/audit.php';
                        logActivity(
                            $pdo,
                            'borrowing.released',
                            'borrowing',
                            $reqId,
                            'Released ' . $qtyToRelease . ' unit(s) of ' . (string) $eqRow['asset_tag'] . ' for ' . (string) $reqRow['reference_no'] . '.'
                        );
                        $_SESSION['flash_success'] = 'Released ' . $qtyToRelease . ' unit(s) of '
                            . (string) $eqRow['asset_tag'] . ' for ' . (string) $reqRow['reference_no'] . '.';
                        header('Location: view_borrowing.php?id=' . $reqId);
                        exit;
                    }
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Equipment release transaction error: ' . $e->getMessage());
            $errors[] = 'Unable to complete equipment release right now. Please try again.';
        }
    }
}

$approvedQueue = [];
$selectedRequest = null;

try {
    $qStmt = $pdo->query(
        "SELECT br.id, br.reference_no, br.requested_qty, br.purpose, br.borrow_date, br.expected_return_date,
                b.full_name AS borrower_name, b.username AS borrower_username, b.role AS borrower_role,
                e.id AS equipment_id, e.asset_tag, e.name AS equipment_name, e.available_qty, e.total_qty,
                l.building, l.room, l.storage_area
         FROM borrowing_requests br
         INNER JOIN admins b ON br.borrower_id = b.id
         INNER JOIN equipment_records e ON br.equipment_id = e.id
         INNER JOIN locations l ON e.location_id = l.id
         WHERE br.status = 'Approved'
         ORDER BY br.borrow_date ASC, br.created_at ASC"
    );
    $approvedQueue = $qStmt->fetchAll();

    if ($selectedId > 0) {
        foreach ($approvedQueue as $item) {
            if ((int) $item['id'] === $selectedId) {
                $selectedRequest = $item;
                break;
            }
        }
        if ($selectedRequest === null && empty($errors)) {
            $errors[] = 'Selected request is not in Approved status or does not exist.';
        }
    }
} catch (PDOException $e) {
    error_log('Load approved release queue error: ' . $e->getMessage());
    $errors[] = 'Unable to load approved borrowing requests right now.';
}

$pageTitle = 'Equipment Release';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Borrowing &amp; Returns</div>
                <h2 class="page-title">Equipment Release</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="manage_borrowings.php" class="btn">Borrowing Management</a>
                    <a href="returns.php" class="btn btn-outline-primary">Returns Management</a>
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
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($selectedRequest !== null): ?>
            <?php $maxRelease = min((int) $selectedRequest['requested_qty'], (int) $selectedRequest['available_qty']); ?>
            <div class="card mb-3">
                <div class="card-status-top bg-primary"></div>
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="ti ti-package-export icon me-2 text-primary" aria-hidden="true"></i>
                        Release Equipment for <?= e((string) $selectedRequest['reference_no']) ?>
                    </h3>
                    <div class="card-actions">
                        <a href="release_equipment.php" class="btn btn-sm">Close Form</a>
                    </div>
                </div>
                <form method="POST" action="release_equipment.php?id=<?= (int) $selectedRequest['id'] ?>" class="needs-validation" novalidate>
                    <div class="card-body">
                        <?= csrfField() ?>
                        <input type="hidden" name="id" value="<?= (int) $selectedRequest['id'] ?>">

                        <div class="datagrid mb-4">
                            <div class="datagrid-item">
                                <div class="datagrid-title">Borrower</div>
                                <div class="datagrid-content fw-medium">
                                    <?= e((string) ($selectedRequest['borrower_name'] ?: $selectedRequest['borrower_username'])) ?>
                                    <span class="badge <?= e(getRoleBadgeClass((string) $selectedRequest['borrower_role'])) ?> ms-1">
                                        <?= e((string) $selectedRequest['borrower_role']) ?>
                                    </span>
                                </div>
                            </div>
                            <div class="datagrid-item">
                                <div class="datagrid-title">Equipment</div>
                                <div class="datagrid-content fw-semibold">
                                    <?= e((string) $selectedRequest['asset_tag'] . ' — ' . (string) $selectedRequest['equipment_name']) ?>
                                </div>
                            </div>
                            <div class="datagrid-item">
                                <div class="datagrid-title">Requested / Available</div>
                                <div class="datagrid-content">
                                    <strong><?= (int) $selectedRequest['requested_qty'] ?></strong> requested &middot;
                                    <strong><?= (int) $selectedRequest['available_qty'] ?></strong> available
                                </div>
                            </div>
                            <div class="datagrid-item">
                                <div class="datagrid-title">Expected Return</div>
                                <div class="datagrid-content"><?= e((string) $selectedRequest['expected_return_date']) ?></div>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-md-4">
                                <label for="qty_released" class="form-label required">Quantity to Release</label>
                                <input type="number"
                                       class="form-control"
                                       id="qty_released"
                                       name="qty_released"
                                       value="<?= max(1, $maxRelease) ?>"
                                       min="1"
                                       max="<?= max(1, $maxRelease) ?>"
                                       step="1"
                                       required>
                                <small class="form-hint">Max releasable right now: <?= $maxRelease ?></small>
                                <div class="invalid-feedback">Enter a valid quantity (1 to <?= max(1, $maxRelease) ?>).</div>
                            </div>

                            <div class="col-12 col-md-8">
                                <label for="release_remarks" class="form-label">Release Remarks</label>
                                <input type="text"
                                       class="form-control"
                                       id="release_remarks"
                                       name="release_remarks"
                                       placeholder="Optional serial verification, accessories handed over, or condition notes...">
                            </div>
                        </div>
                    </div>
                    <div class="card-footer d-flex justify-content-end">
                        <div class="btn-list">
                            <a href="release_equipment.php" class="btn">Cancel</a>
                            <button type="submit" class="btn btn-primary" data-loading-text="Releasing...">
                                <i class="ti ti-package-export icon me-1" aria-hidden="true"></i>
                                Confirm Physical Release
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="ti ti-checklist icon me-2 text-primary" aria-hidden="true"></i>
                    Approved Requests Ready for Release
                </h3>
                <div class="card-actions">
                    <span class="badge bg-azure-lt"><?= count($approvedQueue) ?> awaiting release</span>
                </div>
            </div>

            <?php if (empty($approvedQueue)): ?>
                <div class="card-body">
                    <div class="empty py-4">
                        <div class="empty-icon">
                            <i class="ti ti-package-export icon" aria-hidden="true"></i>
                        </div>
                        <p class="empty-title">No approved requests pending release</p>
                        <p class="empty-subtitle text-secondary">
                            Approve pending requests in Borrowing Management to queue them for physical release.
                        </p>
                        <div class="empty-action">
                            <a href="manage_borrowings.php" class="btn btn-primary">Go to Borrowing Management</a>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-vcenter table-hover card-table">
                        <thead>
                            <tr>
                                <th>Reference #</th>
                                <th>Borrower</th>
                                <th>Equipment &amp; Location</th>
                                <th class="text-center">Requested / Avail</th>
                                <th>Schedule</th>
                                <th class="w-1 text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($approvedQueue as $item): ?>
                                <tr>
                                    <td><span class="asset-tag-pill"><?= e((string) $item['reference_no']) ?></span></td>
                                    <td>
                                        <div class="fw-medium"><?= e((string) ($item['borrower_name'] ?: $item['borrower_username'])) ?></div>
                                        <span class="badge <?= e(getRoleBadgeClass((string) $item['borrower_role'])) ?>">
                                            <?= e((string) $item['borrower_role']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="fw-medium"><?= e((string) $item['asset_tag'] . ' — ' . (string) $item['equipment_name']) ?></div>
                                        <div class="text-secondary small">
                                            <?= e(formatStructuredLocation((string) $item['building'], (string) $item['room'], (string) $item['storage_area'])) ?>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <span class="fw-bold"><?= (int) $item['requested_qty'] ?></span>
                                        <span class="text-secondary">/ <?= (int) $item['available_qty'] ?> avail</span>
                                    </td>
                                    <td class="text-secondary small">
                                        <div>Borrow: <?= e((string) $item['borrow_date']) ?></div>
                                        <div>Due: <?= e((string) $item['expected_return_date']) ?></div>
                                    </td>
                                    <td class="text-end">
                                        <a href="release_equipment.php?id=<?= (int) $item['id'] ?>" class="btn btn-sm btn-primary">
                                            <i class="ti ti-package-export icon me-1" aria-hidden="true"></i>
                                            Process Release
                                        </a>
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

<?php
require_once __DIR__ . '/includes/footer.php';
?>
