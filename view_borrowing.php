<?php
declare(strict_types=1);

/**
 * Borrowing Request Details Page (Tabler UI — Milestone 3)
 *
 * File: view_borrowing.php
 * Shows full borrower, equipment, approval/rejection, release, and return
 * transaction timeline. Enforces strict ownership for Students (own requests only)
 * while allowing Staff and Administrators to review/process requests.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';
requireRole(['Student', 'Staff', 'Administrator']);

require_once __DIR__ . '/config/database.php';

$currentUserId = getCurrentUserId();
$isStaffAdmin = isStaffOrAdmin();

$requestId = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
$refParam = isset($_GET['ref']) && is_string($_GET['ref']) ? strtoupper(trim($_GET['ref'])) : '';

$request = null;
$releases = [];
$returns = [];
$pageError = '';
$forbidden = false;

if ($requestId <= 0 && $refParam === '') {
    http_response_code(400);
    $pageError = 'No valid borrowing request ID or reference number was provided.';
} else {
    try {
        $statusSql = getBorrowingStatusSqlCase('br');
        $sql = "SELECT br.*,
                       ({$statusSql}) AS display_status,
                       b.username AS borrower_username, b.full_name AS borrower_name,
                       b.email AS borrower_email, b.role AS borrower_role, b.id_number AS borrower_id_number,
                       bd.code AS borrower_dept_code, bd.name AS borrower_dept_name,
                       rev.full_name AS reviewer_name, rev.username AS reviewer_username,
                       rel.full_name AS releaser_name, rel.username AS releaser_username,
                       e.asset_tag, e.name AS equipment_name, e.total_qty, e.available_qty,
                       e.condition_status AS equipment_condition, e.archived_at AS equipment_archived_at,
                       c.name AS category_name,
                       ed.code AS equipment_dept_code, ed.name AS equipment_dept_name,
                       l.building, l.room, l.storage_area
                FROM borrowing_requests br
                INNER JOIN admins b ON br.borrower_id = b.id
                LEFT JOIN departments bd ON b.department_id = bd.id
                LEFT JOIN admins rev ON br.reviewed_by = rev.id
                LEFT JOIN admins rel ON br.released_by = rel.id
                INNER JOIN equipment_records e ON br.equipment_id = e.id
                INNER JOIN categories c ON e.category_id = c.id
                INNER JOIN departments ed ON e.department_id = ed.id
                INNER JOIN locations l ON e.location_id = l.id";

        if ($requestId > 0) {
            $stmt = $pdo->prepare($sql . ' WHERE br.id = :id LIMIT 1');
            $stmt->execute([':id' => $requestId]);
        } else {
            $stmt = $pdo->prepare($sql . ' WHERE br.reference_no = :ref LIMIT 1');
            $stmt->execute([':ref' => $refParam]);
        }

        $row = $stmt->fetch();
        if (!$row) {
            http_response_code(404);
            $pageError = 'Borrowing request not found.';
        } elseif (!$isStaffAdmin && (int) $row['borrower_id'] !== $currentUserId) {
            http_response_code(403);
            $forbidden = true;
            $pageError = 'Access denied: you can only view your own borrowing requests.';
        } else {
            $request = $row;
            $rid = (int) $row['id'];

            $relStmt = $pdo->prepare(
                'SELECT r.*, u.full_name AS staff_name, u.username AS staff_username
                 FROM borrowing_releases r
                 INNER JOIN admins u ON r.released_by = u.id
                 WHERE r.borrowing_request_id = :rid
                 ORDER BY r.released_at DESC, r.id DESC'
            );
            $relStmt->execute([':rid' => $rid]);
            $releases = $relStmt->fetchAll();

            $retStmt = $pdo->prepare(
                'SELECT rt.*, u.full_name AS staff_name, u.username AS staff_username
                 FROM borrowing_returns rt
                 INNER JOIN admins u ON rt.received_by = u.id
                 WHERE rt.borrowing_request_id = :rid
                 ORDER BY rt.returned_at DESC, rt.id DESC'
            );
            $retStmt->execute([':rid' => $rid]);
            $returns = $retStmt->fetchAll();
        }
    } catch (PDOException $e) {
        error_log('View borrowing query error: ' . $e->getMessage());
        $pageError = 'Unable to load borrowing request details right now.';
    }
}

$pageTitle = $request !== null ? 'Request: ' . (string) $request['reference_no'] : 'Borrowing Request Details';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Borrowing &amp; Returns</div>
                <h2 class="page-title">Borrowing Request Details</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="<?= $isStaffAdmin ? 'manage_borrowings.php' : 'my_borrowings.php' ?>" class="btn">
                        <i class="ti ti-arrow-left icon me-1" aria-hidden="true"></i>
                        <?= $isStaffAdmin ? 'Borrowing Management' : 'My Requests' ?>
                    </a>
                    <?php if ($request !== null && $isStaffAdmin): ?>
                        <?php if ((string) $request['status'] === 'Approved'): ?>
                            <a href="release_equipment.php?id=<?= (int) $request['id'] ?>" class="btn btn-primary">
                                <i class="ti ti-package-export icon me-1" aria-hidden="true"></i>
                                Release Equipment
                            </a>
                        <?php endif; ?>
                        <?php
                        $totRetHeader = (int) $request['returned_good_qty'] + (int) $request['returned_damaged_qty'] + (int) $request['returned_incomplete_qty'];
                        $outHeader = max(0, (int) $request['released_qty'] - $totRetHeader);
                        if (in_array((string) $request['status'], ['Released', 'Partially Returned'], true) && $outHeader > 0):
                        ?>
                            <a href="returns.php?id=<?= (int) $request['id'] ?>" class="btn btn-success">
                                <i class="ti ti-package-import icon me-1" aria-hidden="true"></i>
                                Process Return
                            </a>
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
            <a href="dashboard.php" class="btn btn-primary">Return to Dashboard</a>
        <?php elseif ($request !== null): ?>
            <?php
            $dispStatus = (string) $request['display_status'];
            $totalReturned = (int) $request['returned_good_qty'] + (int) $request['returned_damaged_qty'] + (int) $request['returned_incomplete_qty'];
            $outstandingQty = max(0, (int) $request['released_qty'] - $totalReturned);
            ?>

            <?php if ($dispStatus === 'Overdue'): ?>
                <div class="alert alert-danger mb-3" role="alert">
                    <div class="d-flex align-items-center">
                        <i class="ti ti-clock-exclamation icon alert-icon" aria-hidden="true"></i>
                        <div>
                            <strong>Overdue Borrowing:</strong> Expected return date was
                            <strong><?= e((string) $request['expected_return_date']) ?></strong> and
                            <strong><?= $outstandingQty ?> unit(s)</strong> remain unreturned.
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <div class="row row-cards">
                <!-- Request Summary -->
                <div class="col-12 col-lg-8">
                    <div class="card mb-3">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="ti ti-clipboard-text icon me-2 text-primary" aria-hidden="true"></i>
                                <?= e((string) $request['reference_no']) ?>
                            </h3>
                            <div class="card-actions">
                                <span class="badge <?= e(getBorrowingStatusBadgeClass($dispStatus)) ?>">
                                    <?= e($dispStatus) ?>
                                </span>
                            </div>
                        </div>
                        <div class="card-body">
                            <div class="datagrid mb-4">
                                <div class="datagrid-item">
                                    <div class="datagrid-title">Equipment</div>
                                    <div class="datagrid-content fw-semibold">
                                        <a href="view_equipment.php?id=<?= (int) $request['equipment_id'] ?>" class="text-decoration-none">
                                            <?= e((string) $request['asset_tag'] . ' — ' . (string) $request['equipment_name']) ?>
                                        </a>
                                    </div>
                                </div>
                                <div class="datagrid-item">
                                    <div class="datagrid-title">Category &amp; Dept</div>
                                    <div class="datagrid-content">
                                        <span class="badge bg-azure-lt me-1"><?= e((string) $request['equipment_dept_code']) ?></span>
                                        <?= e((string) $request['category_name']) ?>
                                    </div>
                                </div>
                                <div class="datagrid-item">
                                    <div class="datagrid-title">Structured Location</div>
                                    <div class="datagrid-content">
                                        <?= e(formatStructuredLocation(
                                            (string) $request['building'],
                                            (string) $request['room'],
                                            (string) $request['storage_area']
                                        )) ?>
                                    </div>
                                </div>
                                <div class="datagrid-item">
                                    <div class="datagrid-title">Current Stock (Avail / Total)</div>
                                    <div class="datagrid-content">
                                        <?= (int) $request['available_qty'] ?> / <?= (int) $request['total_qty'] ?>
                                    </div>
                                </div>
                                <div class="datagrid-item">
                                    <div class="datagrid-title">Borrow Date</div>
                                    <div class="datagrid-content"><?= e((string) $request['borrow_date']) ?></div>
                                </div>
                                <div class="datagrid-item">
                                    <div class="datagrid-title">Expected Return Date</div>
                                    <div class="datagrid-content <?= $dispStatus === 'Overdue' ? 'text-danger fw-bold' : '' ?>">
                                        <?= e((string) $request['expected_return_date']) ?>
                                    </div>
                                </div>
                                <div class="datagrid-item">
                                    <div class="datagrid-title">Requested Quantity</div>
                                    <div class="datagrid-content fw-bold"><?= (int) $request['requested_qty'] ?></div>
                                </div>
                                <div class="datagrid-item">
                                    <div class="datagrid-title">Released / Outstanding</div>
                                    <div class="datagrid-content">
                                        <span class="fw-bold"><?= (int) $request['released_qty'] ?></span> released &middot;
                                        <span class="fw-bold <?= $outstandingQty > 0 ? 'text-primary' : 'text-green' ?>">
                                            <?= $outstandingQty ?>
                                        </span> outstanding
                                    </div>
                                </div>
                                <div class="datagrid-item">
                                    <div class="datagrid-title">Returned Breakdown</div>
                                    <div class="datagrid-content small">
                                        <span class="text-green">Good: <?= (int) $request['returned_good_qty'] ?></span> &middot;
                                        <span class="text-red">Damaged: <?= (int) $request['returned_damaged_qty'] ?></span> &middot;
                                        <span class="text-orange">Incomplete: <?= (int) $request['returned_incomplete_qty'] ?></span>
                                    </div>
                                </div>
                                <div class="datagrid-item">
                                    <div class="datagrid-title">Submitted At</div>
                                    <div class="datagrid-content text-secondary"><?= e((string) $request['created_at']) ?></div>
                                </div>
                            </div>

                            <div class="border-top pt-3">
                                <div class="text-secondary text-uppercase fw-bold small mb-1">Purpose</div>
                                <div class="mb-3 fw-medium"><?= e((string) $request['purpose']) ?></div>

                                <?php if ($request['request_remarks'] !== null && $request['request_remarks'] !== ''): ?>
                                    <div class="text-secondary text-uppercase fw-bold small mb-1">Borrower Remarks</div>
                                    <div class="mb-3"><?= nl2br(e((string) $request['request_remarks'])) ?></div>
                                <?php endif; ?>

                                <?php if ($request['reviewed_at'] !== null): ?>
                                    <div class="text-secondary text-uppercase fw-bold small mb-1">Review Decision</div>
                                    <div class="mb-3">
                                        Reviewed by <strong><?= e((string) ($request['reviewer_name'] ?: $request['reviewer_username'])) ?></strong>
                                        on <?= e((string) $request['reviewed_at']) ?>
                                        <?php if ($request['review_remarks'] !== null && $request['review_remarks'] !== ''): ?>
                                            <div class="text-secondary small mt-1">
                                                Remarks: <?= nl2br(e((string) $request['review_remarks'])) ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Release & Return Transaction Logs -->
                    <div class="card mb-3">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="ti ti-package-export icon me-2 text-primary" aria-hidden="true"></i>
                                Release Transaction Record
                            </h3>
                        </div>
                        <?php if (empty($releases)): ?>
                            <div class="card-body text-secondary small">Equipment has not been released yet.</div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-vcenter card-table">
                                    <thead>
                                        <tr>
                                            <th>Released At</th>
                                            <th>Released By</th>
                                            <th class="text-center">Qty Released</th>
                                            <th>Remarks</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($releases as $rel): ?>
                                            <tr>
                                                <td class="text-secondary small"><?= e((string) $rel['released_at']) ?></td>
                                                <td><?= e((string) ($rel['staff_name'] ?: $rel['staff_username'])) ?></td>
                                                <td class="text-center fw-bold"><?= (int) $rel['qty_released'] ?></td>
                                                <td class="text-secondary small">
                                                    <?= $rel['remarks'] !== null && $rel['remarks'] !== '' ? e((string) $rel['remarks']) : '&mdash;' ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="ti ti-package-import icon me-2 text-green" aria-hidden="true"></i>
                                Return Transaction History
                            </h3>
                        </div>
                        <?php if (empty($returns)): ?>
                            <div class="card-body text-secondary small">No return transactions recorded yet.</div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-vcenter card-table">
                                    <thead>
                                        <tr>
                                            <th>Returned At</th>
                                            <th>Received By</th>
                                            <th class="text-center">Qty</th>
                                            <th>Condition</th>
                                            <th>Remarks</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($returns as $ret): ?>
                                            <tr>
                                                <td class="text-secondary small"><?= e((string) $ret['returned_at']) ?></td>
                                                <td><?= e((string) ($ret['staff_name'] ?: $ret['staff_username'])) ?></td>
                                                <td class="text-center fw-bold"><?= (int) $ret['qty_returned'] ?></td>
                                                <td>
                                                    <span class="badge <?= e(getReturnConditionBadgeClass((string) $ret['return_condition'])) ?>">
                                                        <?= e((string) $ret['return_condition']) ?>
                                                    </span>
                                                </td>
                                                <td class="text-secondary small">
                                                    <?= $ret['remarks'] !== null && $ret['remarks'] !== '' ? e((string) $ret['remarks']) : '&mdash;' ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Right Column: Borrower Info & Staff Review Actions -->
                <div class="col-12 col-lg-4">
                    <div class="card mb-3">
                        <div class="card-header">
                            <h3 class="card-title">
                                <i class="ti ti-user icon me-2 text-primary" aria-hidden="true"></i>
                                Borrower Information
                            </h3>
                        </div>
                        <div class="card-body">
                            <div class="d-flex align-items-center mb-3">
                                <span class="avatar avatar-md bg-blue-lt text-blue me-3 fw-semibold">
                                    <?= e(getAdminInitials((string) ($request['borrower_name'] ?: $request['borrower_username']))) ?>
                                </span>
                                <div>
                                    <div class="fw-semibold"><?= e((string) ($request['borrower_name'] ?: $request['borrower_username'])) ?></div>
                                    <div class="text-secondary small">
                                        <span class="badge <?= e(getRoleBadgeClass((string) $request['borrower_role'])) ?>">
                                            <?= e((string) $request['borrower_role']) ?>
                                        </span>
                                        @<?= e((string) $request['borrower_username']) ?>
                                    </div>
                                </div>
                            </div>

                            <div class="datagrid">
                                <div class="datagrid-item">
                                    <div class="datagrid-title">ID Number</div>
                                    <div class="datagrid-content">
                                        <?= $request['borrower_id_number'] ? e((string) $request['borrower_id_number']) : '<span class="text-secondary fst-italic">N/A</span>' ?>
                                    </div>
                                </div>
                                <div class="datagrid-item">
                                    <div class="datagrid-title">Department</div>
                                    <div class="datagrid-content">
                                        <?= $request['borrower_dept_name'] ? e((string) $request['borrower_dept_code'] . ' — ' . (string) $request['borrower_dept_name']) : '<span class="text-secondary fst-italic">Unassigned</span>' ?>
                                    </div>
                                </div>
                                <div class="datagrid-item">
                                    <div class="datagrid-title">Email</div>
                                    <div class="datagrid-content">
                                        <?= $request['borrower_email'] ? e((string) $request['borrower_email']) : '<span class="text-secondary fst-italic">N/A</span>' ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if ($isStaffAdmin && (string) $request['status'] === 'Pending'): ?>
                        <div class="card mb-3">
                            <div class="card-header">
                                <h3 class="card-title">
                                    <i class="ti ti-checks icon me-2 text-primary" aria-hidden="true"></i>
                                    Review Decision
                                </h3>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="manage_borrowings.php" class="needs-validation" novalidate>
                                    <?= csrfField() ?>
                                    <input type="hidden" name="id" value="<?= (int) $request['id'] ?>">

                                    <div class="mb-3">
                                        <label for="reviewRemarksDetail" class="form-label">Review Remarks</label>
                                        <textarea class="form-control"
                                                  id="reviewRemarksDetail"
                                                  name="review_remarks"
                                                  rows="3"
                                                  placeholder="Approval note or reason for rejection (required if rejecting)..."></textarea>
                                    </div>

                                    <div class="d-grid gap-2">
                                        <button type="submit" name="action" value="approve" class="btn btn-success">
                                            <i class="ti ti-check icon me-1" aria-hidden="true"></i>
                                            Approve Request
                                        </button>
                                        <button type="submit" name="action" value="reject" class="btn btn-outline-danger">
                                            <i class="ti ti-x icon me-1" aria-hidden="true"></i>
                                            Reject Request
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if ((int) $request['borrower_id'] === $currentUserId && in_array((string) $request['status'], ['Pending', 'Approved'], true) && (int) $request['released_qty'] === 0): ?>
                        <div class="card">
                            <div class="card-body">
                                <form method="POST"
                                      action="my_borrowings.php"
                                      class="m-0"
                                      data-confirm="Cancel borrowing request <?= e((string) $request['reference_no']) ?>?">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="cancel">
                                    <input type="hidden" name="id" value="<?= (int) $request['id'] ?>">
                                    <button type="submit" class="btn btn-outline-danger w-100">
                                        <i class="ti ti-ban icon me-1" aria-hidden="true"></i>
                                        Cancel My Request
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
