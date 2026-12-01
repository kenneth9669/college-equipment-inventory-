<?php
declare(strict_types=1);

/**
 * Borrowing Requests Management & Approval Page (Tabler UI — Milestone 3)
 *
 * File: manage_borrowings.php
 * Staff & Administrator workspace for reviewing borrowing requests, approving
 * or rejecting Pending requests (without reducing stock on approval), and
 * surfacing overdue borrowing counters.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';
requireRole(['Administrator', 'Staff']);

require_once __DIR__ . '/config/database.php';

$currentUserId = getCurrentUserId();
$allowedStatuses = ['Pending', 'Approved', 'Overdue', 'Released', 'Partially Returned', 'Returned', 'Rejected', 'Cancelled'];
$errors = [];

// Handle Approve / Reject POST actions
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireValidCsrfToken();

    $action = isset($_POST['action']) && is_string($_POST['action']) ? trim($_POST['action']) : '';
    $reqId = isset($_POST['id']) && ctype_digit((string) $_POST['id']) ? (int) $_POST['id'] : 0;
    $reviewRemarks = isset($_POST['review_remarks']) && is_string($_POST['review_remarks'])
        ? trim($_POST['review_remarks'])
        : '';

    if (!in_array($action, ['approve', 'reject'], true) || $reqId <= 0) {
        $errors[] = 'Invalid review action submitted.';
    } elseif ($action === 'reject' && $reviewRemarks === '') {
        $errors[] = 'Please provide rejection remarks explaining why the request was declined.';
    } else {
        try {
            $pdo->beginTransaction();

            $lockStmt = $pdo->prepare(
                'SELECT br.id, br.reference_no, br.requested_qty, br.status,
                        e.asset_tag, e.name AS equipment_name, e.available_qty, e.condition_status, e.archived_at
                 FROM borrowing_requests br
                 INNER JOIN equipment_records e ON br.equipment_id = e.id
                 WHERE br.id = :id
                 FOR UPDATE'
            );
            $lockStmt->execute([':id' => $reqId]);
            $row = $lockStmt->fetch();

            if (!$row) {
                $pdo->rollBack();
                $errors[] = 'Borrowing request not found.';
            } elseif ((string) $row['status'] !== 'Pending') {
                $pdo->rollBack();
                $errors[] = 'Only Pending requests can be approved or rejected (current status: ' . (string) $row['status'] . ').';
            } elseif ($action === 'approve' && $row['archived_at'] !== null) {
                $pdo->rollBack();
                $errors[] = 'Cannot approve request because the equipment has been archived.';
            } elseif ($action === 'approve' && (string) $row['condition_status'] === 'Needs Repair') {
                $pdo->rollBack();
                $errors[] = 'Cannot approve request because the equipment is marked Needs Repair.';
            } elseif ($action === 'approve' && (int) $row['requested_qty'] > (int) $row['available_qty']) {
                $pdo->rollBack();
                $errors[] = 'Cannot approve: requested quantity (' . (int) $row['requested_qty']
                    . ') exceeds currently available stock (' . (int) $row['available_qty'] . ').';
            } else {
                $newStatus = $action === 'approve' ? 'Approved' : 'Rejected';
                $updStmt = $pdo->prepare(
                    "UPDATE borrowing_requests
                     SET status = :status,
                         reviewed_by = :reviewed_by,
                         reviewed_at = CURRENT_TIMESTAMP,
                         review_remarks = :review_remarks
                     WHERE id = :id AND status = 'Pending'
                     LIMIT 1"
                );
                $updStmt->execute([
                    ':status'         => $newStatus,
                    ':reviewed_by'    => $currentUserId,
                    ':review_remarks' => $reviewRemarks !== '' ? $reviewRemarks : null,
                    ':id'             => $reqId,
                ]);

                $pdo->commit();
                require_once __DIR__ . '/includes/audit.php';
                logActivity(
                    $pdo,
                    $action === 'approve' ? 'borrowing.approved' : 'borrowing.rejected',
                    'borrowing',
                    $reqId,
                    ($action === 'approve' ? 'Approved' : 'Rejected') . ' borrowing request ' . (string) $row['reference_no'] . '.'
                );
                $_SESSION['flash_success'] = 'Borrowing request ' . (string) $row['reference_no']
                    . ' was ' . ($newStatus === 'Approved' ? 'approved and is ready for release.' : 'rejected.');
                header('Location: manage_borrowings.php');
                exit;
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Review borrowing request error: ' . $e->getMessage());
            $errors[] = 'Unable to process review decision right now.';
        }
    }
}

$statusFilter = isset($_GET['status']) && is_string($_GET['status']) ? trim($_GET['status']) : '';
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
$search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';

$counts = [
    'pending'  => 0,
    'approved' => 0,
    'active'   => 0,
    'overdue'  => 0,
];
$requests = [];
$statusSql = getBorrowingStatusSqlCase('br');

try {
    $cntStmt = $pdo->query(
        "SELECT
            COALESCE(SUM(CASE WHEN ({$statusSql}) = 'Pending' THEN 1 ELSE 0 END), 0) AS pending_cnt,
            COALESCE(SUM(CASE WHEN ({$statusSql}) = 'Approved' THEN 1 ELSE 0 END), 0) AS approved_cnt,
            COALESCE(SUM(CASE WHEN ({$statusSql}) IN ('Released', 'Partially Returned', 'Overdue') THEN 1 ELSE 0 END), 0) AS active_cnt,
            COALESCE(SUM(CASE WHEN ({$statusSql}) = 'Overdue' THEN 1 ELSE 0 END), 0) AS overdue_cnt
         FROM borrowing_requests br"
    );
    $cntRow = $cntStmt->fetch();
    if ($cntRow) {
        $counts['pending']  = (int) $cntRow['pending_cnt'];
        $counts['approved'] = (int) $cntRow['approved_cnt'];
        $counts['active']   = (int) $cntRow['active_cnt'];
        $counts['overdue']  = (int) $cntRow['overdue_cnt'];
    }

    $where = [];
    $params = [];

    if ($statusFilter !== '') {
        $where[] = "({$statusSql}) = :status_filter";
        $params[':status_filter'] = $statusFilter;
    }

    if ($search !== '') {
        $like = '%' . escapeLikePattern($search, '!') . '%';
        $where[] = "(br.reference_no LIKE :s_ref ESCAPE '!' OR b.full_name LIKE :s_bname ESCAPE '!' OR b.username LIKE :s_buser ESCAPE '!' OR e.asset_tag LIKE :s_tag ESCAPE '!' OR e.name LIKE :s_ename ESCAPE '!')";
        $params[':s_ref']   = $like;
        $params[':s_bname'] = $like;
        $params[':s_buser'] = $like;
        $params[':s_tag']   = $like;
        $params[':s_ename'] = $like;
    }

    $sql = "SELECT br.id, br.reference_no, br.requested_qty, br.released_qty,
                   br.returned_good_qty, br.returned_damaged_qty, br.returned_incomplete_qty,
                   br.purpose, br.borrow_date, br.expected_return_date, br.status, br.created_at,
                   ({$statusSql}) AS display_status,
                   b.full_name AS borrower_name, b.username AS borrower_username, b.role AS borrower_role,
                   e.asset_tag, e.name AS equipment_name, e.available_qty, d.code AS department_code
            FROM borrowing_requests br
            INNER JOIN admins b ON br.borrower_id = b.id
            INNER JOIN equipment_records e ON br.equipment_id = e.id
            INNER JOIN departments d ON e.department_id = d.id"
         . (!empty($where) ? ' WHERE ' . implode(' AND ', $where) : '')
         . " ORDER BY FIELD(({$statusSql}), 'Overdue', 'Pending', 'Approved', 'Released', 'Partially Returned', 'Returned', 'Rejected', 'Cancelled'), br.created_at DESC, br.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $requests = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Manage borrowings query error: ' . $e->getMessage());
    $errors[] = 'Unable to load borrowing requests right now.';
}

$pageTitle = 'Borrowing Management';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Borrowing &amp; Returns</div>
                <h2 class="page-title">Borrowing Requests Management</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="release_equipment.php" class="btn">
                        <i class="ti ti-package-export icon me-1" aria-hidden="true"></i>
                        Equipment Release
                    </a>
                    <a href="returns.php" class="btn btn-primary">
                        <i class="ti ti-package-import icon me-1" aria-hidden="true"></i>
                        Returns Management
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
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>

        <!-- Borrowing Workflow KPI Cards -->
        <div class="row row-deck row-cards mb-3">
            <div class="col-6 col-lg-3">
                <a href="manage_borrowings.php?status=Pending" class="card card-sm text-decoration-none text-reset">
                    <div class="card-body">
                        <div class="subheader">Pending Review</div>
                        <div class="h1 mb-0 mt-1 text-yellow"><?= $counts['pending'] ?></div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-lg-3">
                <a href="manage_borrowings.php?status=Approved" class="card card-sm text-decoration-none text-reset">
                    <div class="card-body">
                        <div class="subheader">Approved (Ready)</div>
                        <div class="h1 mb-0 mt-1 text-azure"><?= $counts['approved'] ?></div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-lg-3">
                <a href="manage_borrowings.php?status=Released" class="card card-sm text-decoration-none text-reset">
                    <div class="card-body">
                        <div class="subheader">Active Out</div>
                        <div class="h1 mb-0 mt-1 text-blue"><?= $counts['active'] ?></div>
                    </div>
                </a>
            </div>
            <div class="col-6 col-lg-3">
                <a href="manage_borrowings.php?status=Overdue" class="card card-sm text-decoration-none text-reset">
                    <div class="card-body">
                        <div class="subheader">Overdue Loans</div>
                        <div class="h1 mb-0 mt-1 text-red"><?= $counts['overdue'] ?></div>
                    </div>
                </a>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="card mb-3">
            <div class="card-body">
                <form method="GET" action="manage_borrowings.php">
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-5">
                            <label for="manageBorrowSearch" class="form-label">Search</label>
                            <div class="input-icon">
                                <span class="input-icon-addon">
                                    <i class="ti ti-search icon" aria-hidden="true"></i>
                                </span>
                                <input type="text"
                                       class="form-control"
                                       id="manageBorrowSearch"
                                       name="search"
                                       value="<?= e($search) ?>"
                                       placeholder="Reference #, borrower, equipment, asset tag...">
                            </div>
                        </div>

                        <div class="col-12 col-sm-6 col-md-4">
                            <label for="manageBorrowStatus" class="form-label">Status</label>
                            <select class="form-select" id="manageBorrowStatus" name="status">
                                <option value="">All Statuses</option>
                                <?php foreach ($allowedStatuses as $st): ?>
                                    <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>>
                                        <?= e($st) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 col-sm-6 col-md-3">
                            <div class="btn-list flex-nowrap">
                                <button type="submit" class="btn btn-primary w-100">Filter</button>
                                <a href="manage_borrowings.php" class="btn">Reset</a>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Requests Table -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="ti ti-checks icon me-2 text-primary" aria-hidden="true"></i>
                    Borrowing Queue
                </h3>
                <div class="card-actions">
                    <span class="badge bg-blue-lt"><?= count($requests) ?> record<?= count($requests) === 1 ? '' : 's' ?></span>
                </div>
            </div>

            <?php if (empty($requests)): ?>
                <div class="card-body">
                    <div class="empty py-4">
                        <div class="empty-icon">
                            <i class="ti ti-clipboard-check icon" aria-hidden="true"></i>
                        </div>
                        <p class="empty-title">No borrowing requests match your filter</p>
                        <p class="empty-subtitle text-secondary">
                            Submitted requests from Students and Staff will appear here for review and processing.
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
                                <th class="text-center">Qty (Req / Avail)</th>
                                <th>Schedule</th>
                                <th>Status</th>
                                <th class="w-1 text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($requests as $req): ?>
                                <?php
                                $dispStatus = (string) $req['display_status'];
                                $totalRet = (int) $req['returned_good_qty'] + (int) $req['returned_damaged_qty'] + (int) $req['returned_incomplete_qty'];
                                $outstanding = max(0, (int) $req['released_qty'] - $totalRet);
                                ?>
                                <tr>
                                    <td><span class="asset-tag-pill"><?= e((string) $req['reference_no']) ?></span></td>
                                    <td>
                                        <div class="fw-medium"><?= e((string) ($req['borrower_name'] ?: $req['borrower_username'])) ?></div>
                                        <span class="badge <?= e(getRoleBadgeClass((string) $req['borrower_role'])) ?>">
                                            <?= e((string) $req['borrower_role']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="fw-medium"><?= e((string) $req['equipment_name']) ?></div>
                                        <div class="text-secondary small">
                                            <?= e((string) $req['asset_tag']) ?> &middot; <?= e((string) $req['purpose']) ?>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <span class="fw-bold"><?= (int) $req['requested_qty'] ?></span>
                                        <span class="text-secondary">/ <?= (int) $req['available_qty'] ?> avail</span>
                                        <?php if ($outstanding > 0): ?>
                                            <div class="text-secondary small"><?= $outstanding ?> out</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-secondary small">
                                        <div>Borrow: <?= e((string) $req['borrow_date']) ?></div>
                                        <div class="<?= $dispStatus === 'Overdue' ? 'text-danger fw-semibold' : '' ?>">
                                            Due: <?= e((string) $req['expected_return_date']) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge <?= e(getBorrowingStatusBadgeClass($dispStatus)) ?>">
                                            <?= e($dispStatus) ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <div class="btn-list flex-nowrap justify-content-end">
                                            <a href="view_borrowing.php?id=<?= (int) $req['id'] ?>" class="btn btn-sm">
                                                Details
                                            </a>
                                            <?php if ((string) $req['status'] === 'Pending'): ?>
                                                <form method="POST" action="manage_borrowings.php" class="d-inline m-0">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="id" value="<?= (int) $req['id'] ?>">
                                                    <input type="hidden" name="action" value="approve">
                                                    <button type="submit" class="btn btn-sm btn-success">Approve</button>
                                                </form>
                                                <button type="button"
                                                        class="btn btn-sm btn-outline-danger"
                                                        data-reject-borrowing
                                                        data-request-id="<?= (int) $req['id'] ?>"
                                                        data-request-ref="<?= e((string) $req['reference_no']) ?>">
                                                    Reject
                                                </button>
                                            <?php elseif ((string) $req['status'] === 'Approved'): ?>
                                                <a href="release_equipment.php?id=<?= (int) $req['id'] ?>" class="btn btn-sm btn-primary">
                                                    Release
                                                </a>
                                            <?php elseif (in_array((string) $req['status'], ['Released', 'Partially Returned'], true) && $outstanding > 0): ?>
                                                <a href="returns.php?id=<?= (int) $req['id'] ?>" class="btn btn-sm btn-outline-success">
                                                    Return
                                                </a>
                                            <?php endif; ?>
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

<!-- Tabler Reject Request Modal -->
<div class="modal modal-blur fade" id="rejectBorrowingModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered" role="document">
        <div class="modal-content">
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            <div class="modal-status bg-danger"></div>
            <form method="POST" action="manage_borrowings.php" id="modalRejectBorrowingForm" class="needs-validation m-0" novalidate>
                <?= csrfField() ?>
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="id" id="modalRejectBorrowingId" value="">
                <div class="modal-body py-4">
                    <h3 class="text-center">Reject Request <span id="modalRejectBorrowingRef" class="font-monospace"></span>?</h3>
                    <div class="mb-0 mt-3">
                        <label for="modalRejectRemarks" class="form-label required">Rejection Remarks</label>
                        <textarea class="form-control"
                                  id="modalRejectRemarks"
                                  name="review_remarks"
                                  rows="3"
                                  placeholder="Explain why this request is declined..."
                                  required></textarea>
                        <div class="invalid-feedback">Please provide a reason for rejection.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <div class="w-100">
                        <div class="row">
                            <div class="col">
                                <button type="button" class="btn w-100" data-bs-dismiss="modal">Cancel</button>
                            </div>
                            <div class="col">
                                <button type="submit" class="btn btn-danger w-100" data-loading-text="Rejecting...">
                                    Confirm Reject
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
