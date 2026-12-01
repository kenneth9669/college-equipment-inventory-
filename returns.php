<?php
declare(strict_types=1);

/**
 * Returns Management Page (Tabler UI — Milestone 3)
 *
 * File: returns.php
 * Staff & Administrator workflow for recording full or partial equipment returns
 * with return condition (`Good`, `Damaged`, `Incomplete`), transactional row locking,
 * and automatic overdue detection.
 *
 * Inventory Rule:
 * - `Good` returned units increase `available_qty` (capped at `total_qty`).
 * - `Damaged` or `Incomplete` units do NOT automatically become available.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';
requireRole(['Administrator', 'Staff']);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/audit.php';

$currentUserId = getCurrentUserId();
$allowedReturnConditions = ['Good', 'Damaged', 'Incomplete'];
$selectedId = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireValidCsrfToken();

    $reqId = isset($_POST['id']) && ctype_digit((string) $_POST['id']) ? (int) $_POST['id'] : 0;
    $selectedId = $reqId;
    $rawQty = isset($_POST['qty_returned']) && is_string($_POST['qty_returned']) ? trim($_POST['qty_returned']) : '';
    $returnCondition = isset($_POST['return_condition']) && is_string($_POST['return_condition'])
        ? trim($_POST['return_condition'])
        : '';
    $returnRemarks = isset($_POST['return_remarks']) && is_string($_POST['return_remarks'])
        ? trim($_POST['return_remarks'])
        : '';

    $qtyReturned = 0;
    if ($reqId <= 0) {
        $errors[] = 'Invalid borrowing request ID.';
    }
    if ($rawQty === '' || !preg_match('/^\d+$/', $rawQty) || (int) $rawQty < 1) {
        $errors[] = 'Quantity returned must be a whole number of at least 1.';
    } else {
        $qtyReturned = (int) $rawQty;
    }
    if (!in_array($returnCondition, $allowedReturnConditions, true)) {
        $errors[] = 'Please select a valid return condition (Good, Damaged, or Incomplete).';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // 1. Lock borrowing request row
            $reqStmt = $pdo->prepare(
                'SELECT id, reference_no, equipment_id, released_qty,
                        returned_good_qty, returned_damaged_qty, returned_incomplete_qty, status
                 FROM borrowing_requests
                 WHERE id = :id
                 FOR UPDATE'
            );
            $reqStmt->execute([':id' => $reqId]);
            $reqRow = $reqStmt->fetch();

            if (!$reqRow) {
                $pdo->rollBack();
                $errors[] = 'Borrowing request not found.';
            } elseif (!in_array((string) $reqRow['status'], ['Released', 'Partially Returned'], true)) {
                $pdo->rollBack();
                $errors[] = 'Returns can only be processed for Released or Partially Returned requests.';
            } else {
                $alreadyReturned = (int) $reqRow['returned_good_qty']
                    + (int) $reqRow['returned_damaged_qty']
                    + (int) $reqRow['returned_incomplete_qty'];
                $outstanding = (int) $reqRow['released_qty'] - $alreadyReturned;

                if ($outstanding <= 0) {
                    $pdo->rollBack();
                    $errors[] = 'All released units for this request have already been returned.';
                } elseif ($qtyReturned > $outstanding) {
                    $pdo->rollBack();
                    $errors[] = 'Return quantity (' . $qtyReturned . ') exceeds outstanding unreturned quantity (' . $outstanding . ').';
                } else {
                    // 2. Lock equipment record
                    $eqStmt = $pdo->prepare(
                        'SELECT id, asset_tag, total_qty, available_qty
                         FROM equipment_records
                         WHERE id = :eq_id
                         FOR UPDATE'
                    );
                    $eqStmt->execute([':eq_id' => (int) $reqRow['equipment_id']]);
                    $eqRow = $eqStmt->fetch();

                    if (!$eqRow) {
                        $pdo->rollBack();
                        $errors[] = 'Associated equipment record was not found.';
                    } else {
                        // 3. Apply inventory rule: only Good items return to available_qty
                        if ($returnCondition === 'Good') {
                            $newAvailable = (int) $eqRow['available_qty'] + $qtyReturned;
                            if ($newAvailable > (int) $eqRow['total_qty']) {
                                $pdo->rollBack();
                                $errors[] = 'Return would cause available quantity (' . $newAvailable
                                    . ') to exceed total quantity (' . (int) $eqRow['total_qty'] . ').';
                            } else {
                                $updEq = $pdo->prepare(
                                    'UPDATE equipment_records
                                     SET available_qty = available_qty + :qty
                                     WHERE id = :id AND (available_qty + :qty_chk) <= total_qty
                                     LIMIT 1'
                                );
                                $updEq->execute([
                                    ':qty'     => $qtyReturned,
                                    ':id'      => (int) $eqRow['id'],
                                    ':qty_chk' => $qtyReturned,
                                ]);
                            }
                        }

                        if (empty($errors)) {
                            // 4. Insert auditable return log
                            $insRet = $pdo->prepare(
                                'INSERT INTO borrowing_returns
                                    (borrowing_request_id, equipment_id, received_by, qty_returned, return_condition, remarks)
                                 VALUES
                                    (:req_id, :eq_id, :received_by, :qty, :cond, :remarks)'
                            );
                            $insRet->execute([
                                ':req_id'      => $reqId,
                                ':eq_id'       => (int) $eqRow['id'],
                                ':received_by' => $currentUserId,
                                ':qty'         => $qtyReturned,
                                ':cond'        => $returnCondition,
                                ':remarks'     => $returnRemarks !== '' ? $returnRemarks : null,
                            ]);
                            $returnId = (int) $pdo->lastInsertId();

                            // 4b. Auto-create an Open maintenance record for Damaged or Incomplete returns
                            if ($returnCondition !== 'Good') {
                                $maintSource = $returnCondition === 'Damaged' ? 'Damaged Return' : 'Incomplete Return';
                                $maintIssue = 'Auto-logged from borrowing ' . (string) $reqRow['reference_no']
                                    . ' (' . $returnCondition . ', ' . $qtyReturned . ' unit(s)).'
                                    . ($returnRemarks !== '' ? ' Remarks: ' . $returnRemarks : '');

                                $insMaint = $pdo->prepare(
                                    'INSERT INTO maintenance_records
                                        (equipment_id, borrowing_return_id, reported_by, assigned_to, source, affected_qty, issue_description, status)
                                     VALUES
                                        (:eq_id, :ret_id, :reported_by, NULL, :source, :qty, :issue, \'Open\')'
                                );
                                $insMaint->execute([
                                    ':eq_id'       => (int) $eqRow['id'],
                                    ':ret_id'      => $returnId,
                                    ':reported_by' => $currentUserId,
                                    ':source'      => $maintSource,
                                    ':qty'         => $qtyReturned,
                                    ':issue'       => $maintIssue,
                                ]);
                                $maintId = (int) $pdo->lastInsertId();
                            } else {
                                $maintId = null;
                            }

                            // 5. Update borrowing_requests counters and workflow status
                            $goodAdd = $returnCondition === 'Good' ? $qtyReturned : 0;
                            $damagedAdd = $returnCondition === 'Damaged' ? $qtyReturned : 0;
                            $incompleteAdd = $returnCondition === 'Incomplete' ? $qtyReturned : 0;

                            $newOutstanding = $outstanding - $qtyReturned;
                            $newStatus = $newOutstanding === 0 ? 'Returned' : 'Partially Returned';

                            $updReq = $pdo->prepare(
                                "UPDATE borrowing_requests
                                 SET returned_good_qty = returned_good_qty + :good_add,
                                     returned_damaged_qty = returned_damaged_qty + :dmg_add,
                                     returned_incomplete_qty = returned_incomplete_qty + :inc_add,
                                     status = :status,
                                     completed_at = CASE WHEN :is_done = 1 THEN CURRENT_TIMESTAMP ELSE completed_at END
                                 WHERE id = :id
                                 LIMIT 1"
                            );
                            $updReq->execute([
                                ':good_add' => $goodAdd,
                                ':dmg_add'  => $damagedAdd,
                                ':inc_add'  => $incompleteAdd,
                                ':status'   => $newStatus,
                                ':is_done'  => $newOutstanding === 0 ? 1 : 0,
                                ':id'       => $reqId,
                            ]);

                            $pdo->commit();
                            logActivity(
                                $pdo,
                                'borrowing.returned',
                                'borrowing',
                                $reqId,
                                'Recorded ' . $returnCondition . ' return of ' . $qtyReturned . ' unit(s) for '
                                    . (string) $reqRow['reference_no'] . ' (Status: ' . $newStatus . ').'
                            );
                            if ($maintId !== null) {
                                logActivity(
                                    $pdo,
                                    'maintenance.auto_created',
                                    'maintenance',
                                    $maintId,
                                    'Auto-created Open maintenance record from ' . $returnCondition . ' return on '
                                        . (string) $reqRow['reference_no'] . '.'
                                );
                            }
                            $stockNote = $returnCondition === 'Good'
                                ? 'Available inventory updated.'
                                : 'Marked ' . $returnCondition . ' (excluded from available stock; maintenance record #' . $maintId . ' opened).';
                            $_SESSION['flash_success'] = 'Recorded return of ' . $qtyReturned . ' unit(s) for '
                                . (string) $reqRow['reference_no'] . ' (' . $newStatus . '). ' . $stockNote;
                            header('Location: view_borrowing.php?id=' . $reqId);
                            exit;
                        }
                    }
                }
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Equipment return transaction error: ' . $e->getMessage());
            $errors[] = 'Unable to record return right now. Please try again.';
        }
    }
}

$activeLoans = [];
$selectedLoan = null;
$statusSql = getBorrowingStatusSqlCase('br');

try {
    $sql = "SELECT br.id, br.reference_no, br.released_qty,
                   br.returned_good_qty, br.returned_damaged_qty, br.returned_incomplete_qty,
                   br.borrow_date, br.expected_return_date, br.released_at, br.status,
                   ({$statusSql}) AS display_status,
                   b.full_name AS borrower_name, b.username AS borrower_username, b.role AS borrower_role,
                   e.asset_tag, e.name AS equipment_name, e.available_qty, e.total_qty
            FROM borrowing_requests br
            INNER JOIN admins b ON br.borrower_id = b.id
            INNER JOIN equipment_records e ON br.equipment_id = e.id
            WHERE br.status IN ('Released', 'Partially Returned')
              AND (br.released_qty - (br.returned_good_qty + br.returned_damaged_qty + br.returned_incomplete_qty)) > 0
            ORDER BY (({$statusSql}) = 'Overdue') DESC, br.expected_return_date ASC, br.id ASC";
    $activeLoans = $pdo->query($sql)->fetchAll();

    if ($selectedId > 0) {
        foreach ($activeLoans as $loan) {
            if ((int) $loan['id'] === $selectedId) {
                $selectedLoan = $loan;
                break;
            }
        }
        if ($selectedLoan === null && empty($errors)) {
            $errors[] = 'Selected request has no outstanding unreturned units or does not exist.';
        }
    }
} catch (PDOException $e) {
    error_log('Load active loans for returns error: ' . $e->getMessage());
    $errors[] = 'Unable to load active borrowed items right now.';
}

$pageTitle = 'Returns Management';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Borrowing &amp; Returns</div>
                <h2 class="page-title">Returns Management</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="manage_borrowings.php" class="btn">Borrowing Management</a>
                    <a href="borrowing_history.php" class="btn btn-outline-primary">Borrowing History</a>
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

        <?php if ($selectedLoan !== null): ?>
            <?php
            $selRet = (int) $selectedLoan['returned_good_qty'] + (int) $selectedLoan['returned_damaged_qty'] + (int) $selectedLoan['returned_incomplete_qty'];
            $selOutstanding = max(0, (int) $selectedLoan['released_qty'] - $selRet);
            $selDisplayStatus = (string) $selectedLoan['display_status'];
            ?>
            <div class="card mb-3">
                <div class="card-status-top <?= $selDisplayStatus === 'Overdue' ? 'bg-danger' : 'bg-success' ?>"></div>
                <div class="card-header">
                    <h3 class="card-title">
                        <i class="ti ti-package-import icon me-2 text-green" aria-hidden="true"></i>
                        Process Return for <?= e((string) $selectedLoan['reference_no']) ?>
                    </h3>
                    <div class="card-actions d-flex align-items-center gap-2">
                        <span class="badge <?= e(getBorrowingStatusBadgeClass($selDisplayStatus)) ?>"><?= e($selDisplayStatus) ?></span>
                        <a href="returns.php" class="btn btn-sm">Close Form</a>
                    </div>
                </div>
                <form method="POST" action="returns.php?id=<?= (int) $selectedLoan['id'] ?>" class="needs-validation" novalidate>
                    <div class="card-body">
                        <?= csrfField() ?>
                        <input type="hidden" name="id" value="<?= (int) $selectedLoan['id'] ?>">

                        <div class="datagrid mb-4">
                            <div class="datagrid-item">
                                <div class="datagrid-title">Borrower</div>
                                <div class="datagrid-content fw-medium">
                                    <?= e((string) ($selectedLoan['borrower_name'] ?: $selectedLoan['borrower_username'])) ?>
                                </div>
                            </div>
                            <div class="datagrid-item">
                                <div class="datagrid-title">Equipment</div>
                                <div class="datagrid-content fw-semibold">
                                    <?= e((string) $selectedLoan['asset_tag'] . ' — ' . (string) $selectedLoan['equipment_name']) ?>
                                </div>
                            </div>
                            <div class="datagrid-item">
                                <div class="datagrid-title">Released / Returned / Outstanding</div>
                                <div class="datagrid-content">
                                    <?= (int) $selectedLoan['released_qty'] ?> released &middot;
                                    <?= $selRet ?> returned &middot;
                                    <strong class="text-primary"><?= $selOutstanding ?> outstanding</strong>
                                </div>
                            </div>
                            <div class="datagrid-item">
                                <div class="datagrid-title">Expected Return Date</div>
                                <div class="datagrid-content <?= $selDisplayStatus === 'Overdue' ? 'text-danger fw-bold' : '' ?>">
                                    <?= e((string) $selectedLoan['expected_return_date']) ?>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-12 col-md-4">
                                <label for="qty_returned" class="form-label required">Quantity Returned</label>
                                <input type="number"
                                       class="form-control"
                                       id="qty_returned"
                                       name="qty_returned"
                                       value="<?= $selOutstanding ?>"
                                       min="1"
                                       max="<?= $selOutstanding ?>"
                                       step="1"
                                       required>
                                <small class="form-hint">Partial returns allowed (1 to <?= $selOutstanding ?>).</small>
                                <div class="invalid-feedback">Enter a quantity between 1 and <?= $selOutstanding ?>.</div>
                            </div>

                            <div class="col-12 col-md-4">
                                <label for="return_condition" class="form-label required">Return Condition</label>
                                <select class="form-select" id="return_condition" name="return_condition" required>
                                    <option value="Good">Good (Restore to available stock)</option>
                                    <option value="Damaged">Damaged (Hold from available stock)</option>
                                    <option value="Incomplete">Incomplete (Hold from available stock)</option>
                                </select>
                                <div class="invalid-feedback">Select the inspected return condition.</div>
                            </div>

                            <div class="col-12 col-md-4">
                                <label for="return_remarks" class="form-label">Return Remarks</label>
                                <input type="text"
                                       class="form-control"
                                       id="return_remarks"
                                       name="return_remarks"
                                       placeholder="Inspection notes, missing parts, or damage details...">
                            </div>
                        </div>
                    </div>
                    <div class="card-footer d-flex justify-content-end">
                        <div class="btn-list">
                            <a href="returns.php" class="btn">Cancel</a>
                            <button type="submit" class="btn btn-success" data-loading-text="Recording Return...">
                                <i class="ti ti-check icon me-1" aria-hidden="true"></i>
                                Record Return
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="ti ti-package-import icon me-2 text-primary" aria-hidden="true"></i>
                    Outstanding Released &amp; Overdue Equipment
                </h3>
                <div class="card-actions">
                    <span class="badge bg-blue-lt"><?= count($activeLoans) ?> active</span>
                </div>
            </div>

            <?php if (empty($activeLoans)): ?>
                <div class="card-body">
                    <div class="empty py-4">
                        <div class="empty-icon text-green">
                            <i class="ti ti-circle-check icon" aria-hidden="true"></i>
                        </div>
                        <p class="empty-title">No outstanding equipment returns</p>
                        <p class="empty-subtitle text-secondary">
                            All released equipment items have been fully returned.
                        </p>
                    </div>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-vcenter table-hover card-table">
                        <thead>
                            <tr>
                                <th>Reference #</th>
                                <th>Borrower</th>
                                <th>Equipment</th>
                                <th class="text-center">Outstanding / Released</th>
                                <th>Expected Return</th>
                                <th>Status</th>
                                <th class="w-1 text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($activeLoans as $loan): ?>
                                <?php
                                $retSum = (int) $loan['returned_good_qty'] + (int) $loan['returned_damaged_qty'] + (int) $loan['returned_incomplete_qty'];
                                $outQty = max(0, (int) $loan['released_qty'] - $retSum);
                                $dispStatus = (string) $loan['display_status'];
                                ?>
                                <tr>
                                    <td><span class="asset-tag-pill"><?= e((string) $loan['reference_no']) ?></span></td>
                                    <td>
                                        <div class="fw-medium"><?= e((string) ($loan['borrower_name'] ?: $loan['borrower_username'])) ?></div>
                                        <span class="badge <?= e(getRoleBadgeClass((string) $loan['borrower_role'])) ?>">
                                            <?= e((string) $loan['borrower_role']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="fw-medium"><?= e((string) $loan['equipment_name']) ?></div>
                                        <div class="text-secondary small"><?= e((string) $loan['asset_tag']) ?></div>
                                    </td>
                                    <td class="text-center">
                                        <span class="fw-bold text-primary"><?= $outQty ?></span>
                                        <span class="text-secondary">/ <?= (int) $loan['released_qty'] ?></span>
                                    </td>
                                    <td class="<?= $dispStatus === 'Overdue' ? 'text-danger fw-semibold' : 'text-secondary' ?> small">
                                        <?= e((string) $loan['expected_return_date']) ?>
                                    </td>
                                    <td>
                                        <span class="badge <?= e(getBorrowingStatusBadgeClass($dispStatus)) ?>">
                                            <?= e($dispStatus) ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <div class="btn-list flex-nowrap justify-content-end">
                                            <a href="view_borrowing.php?id=<?= (int) $loan['id'] ?>" class="btn btn-sm">Details</a>
                                            <a href="returns.php?id=<?= (int) $loan['id'] ?>" class="btn btn-sm btn-success">
                                                <i class="ti ti-package-import icon me-1" aria-hidden="true"></i>
                                                Receive Return
                                            </a>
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

<?php
require_once __DIR__ . '/includes/footer.php';
?>
