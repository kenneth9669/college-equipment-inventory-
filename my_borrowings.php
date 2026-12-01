<?php
declare(strict_types=1);

/**
 * My Borrowing Requests Page (Tabler UI — Milestone 3)
 *
 * File: my_borrowings.php
 * Lists borrowing requests submitted by the currently logged-in user,
 * tracks live statuses (including derived `Overdue`), and allows cancelling
 * Pending or Approved (unreleased) own requests via CSRF-protected POST.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';
requireRole(['Student', 'Staff', 'Administrator']);

require_once __DIR__ . '/config/database.php';

$currentUserId = getCurrentUserId();
$allowedStatuses = ['Pending', 'Approved', 'Rejected', 'Released', 'Partially Returned', 'Returned', 'Cancelled', 'Overdue'];

$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireValidCsrfToken();

    $action = isset($_POST['action']) && is_string($_POST['action']) ? trim($_POST['action']) : '';
    $reqId = isset($_POST['id']) && ctype_digit((string) $_POST['id']) ? (int) $_POST['id'] : 0;

    if ($action !== 'cancel' || $reqId <= 0) {
        $errors[] = 'Invalid cancellation request.';
    } else {
        try {
            $chkStmt = $pdo->prepare(
                'SELECT id, reference_no, borrower_id, status, released_qty
                 FROM borrowing_requests
                 WHERE id = :id
                 LIMIT 1'
            );
            $chkStmt->execute([':id' => $reqId]);
            $row = $chkStmt->fetch();

            if (!$row) {
                $errors[] = 'Borrowing request not found.';
            } elseif ((int) $row['borrower_id'] !== $currentUserId) {
                http_response_code(403);
                $errors[] = 'You can only cancel your own borrowing requests.';
            } elseif (!in_array((string) $row['status'], ['Pending', 'Approved'], true) || (int) $row['released_qty'] > 0) {
                $errors[] = 'Only unreleased Pending or Approved requests can be cancelled.';
            } else {
                $updStmt = $pdo->prepare(
                    "UPDATE borrowing_requests
                     SET status = 'Cancelled', cancelled_at = CURRENT_TIMESTAMP
                     WHERE id = :id AND borrower_id = :borrower_id AND status IN ('Pending', 'Approved') AND released_qty = 0
                     LIMIT 1"
                );
                $updStmt->execute([
                    ':id'          => $reqId,
                    ':borrower_id' => $currentUserId,
                ]);

                if ($updStmt->rowCount() > 0) {
                    require_once __DIR__ . '/includes/audit.php';
                    logActivity($pdo, 'borrowing.cancelled', 'borrowing', $reqId, 'Cancelled borrowing request ' . (string) $row['reference_no'] . '.');
                    $_SESSION['flash_success'] = 'Borrowing request ' . (string) $row['reference_no'] . ' was cancelled.';
                    header('Location: my_borrowings.php');
                    exit;
                }
                $errors[] = 'Request could not be cancelled because its status changed.';
            }
        } catch (PDOException $e) {
            error_log('Cancel borrowing request error: ' . $e->getMessage());
            $errors[] = 'Unable to cancel request right now.';
        }
    }
}

$statusFilter = isset($_GET['status']) && is_string($_GET['status']) ? trim($_GET['status']) : '';
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
$search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';

$requests = [];
$statusSql = getBorrowingStatusSqlCase('br');

try {
    $where = ['br.borrower_id = :borrower_id'];
    $params = [':borrower_id' => $currentUserId];

    if ($statusFilter !== '') {
        $where[] = "({$statusSql}) = :status_filter";
        $params[':status_filter'] = $statusFilter;
    }

    if ($search !== '') {
        $like = '%' . escapeLikePattern($search, '!') . '%';
        $where[] = "(br.reference_no LIKE :s_ref ESCAPE '!' OR e.asset_tag LIKE :s_tag ESCAPE '!' OR e.name LIKE :s_name ESCAPE '!' OR br.purpose LIKE :s_purpose ESCAPE '!')";
        $params[':s_ref']     = $like;
        $params[':s_tag']     = $like;
        $params[':s_name']    = $like;
        $params[':s_purpose'] = $like;
    }

    $sql = "SELECT br.id, br.reference_no, br.requested_qty, br.released_qty,
                   br.returned_good_qty, br.returned_damaged_qty, br.returned_incomplete_qty,
                   br.purpose, br.borrow_date, br.expected_return_date, br.status, br.created_at,
                   ({$statusSql}) AS display_status,
                   e.asset_tag, e.name AS equipment_name, d.code AS department_code
            FROM borrowing_requests br
            INNER JOIN equipment_records e ON br.equipment_id = e.id
            INNER JOIN departments d ON e.department_id = d.id
            WHERE " . implode(' AND ', $where) . '
            ORDER BY br.created_at DESC, br.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $requests = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Load my_borrowings error: ' . $e->getMessage());
    $errors[] = 'Unable to load your borrowing requests right now.';
}

$pageTitle = 'My Borrowing Requests';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Borrowing &amp; Returns</div>
                <h2 class="page-title">My Borrowing Requests</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="borrowing_history.php" class="btn">
                        <i class="ti ti-history icon me-1" aria-hidden="true"></i>
                        Borrowing History
                    </a>
                    <a href="submit_borrowing.php" class="btn btn-primary">
                        <i class="ti ti-file-plus icon me-1" aria-hidden="true"></i>
                        Submit Request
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

        <div class="card mb-3">
            <div class="card-body">
                <form method="GET" action="my_borrowings.php">
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-5">
                            <label for="myBorrowSearch" class="form-label">Search</label>
                            <div class="input-icon">
                                <span class="input-icon-addon">
                                    <i class="ti ti-search icon" aria-hidden="true"></i>
                                </span>
                                <input type="text"
                                       class="form-control"
                                       id="myBorrowSearch"
                                       name="search"
                                       value="<?= e($search) ?>"
                                       placeholder="Reference #, asset tag, equipment, purpose...">
                            </div>
                        </div>

                        <div class="col-12 col-sm-6 col-md-4">
                            <label for="myBorrowStatus" class="form-label">Status</label>
                            <select class="form-select" id="myBorrowStatus" name="status">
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
                                <a href="my_borrowings.php" class="btn">Reset</a>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="ti ti-clipboard-list icon me-2 text-primary" aria-hidden="true"></i>
                    Submitted Requests
                </h3>
                <div class="card-actions">
                    <span class="badge bg-blue-lt"><?= count($requests) ?> request<?= count($requests) === 1 ? '' : 's' ?></span>
                </div>
            </div>

            <?php if (empty($requests)): ?>
                <div class="card-body">
                    <div class="empty">
                        <div class="empty-icon">
                            <i class="ti ti-clipboard-off icon" aria-hidden="true"></i>
                        </div>
                        <p class="empty-title">No borrowing requests found</p>
                        <p class="empty-subtitle text-secondary">
                            Submit a borrowing request whenever you need college laboratory or instructional equipment.
                        </p>
                        <div class="empty-action">
                            <a href="submit_borrowing.php" class="btn btn-primary">
                                <i class="ti ti-file-plus icon me-1" aria-hidden="true"></i>
                                Submit Borrowing Request
                            </a>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-vcenter table-hover card-table">
                        <thead>
                            <tr>
                                <th>Reference #</th>
                                <th>Equipment</th>
                                <th class="text-center">Qty (Req / Rel / Out)</th>
                                <th>Schedule</th>
                                <th>Status</th>
                                <th class="w-1 text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($requests as $req): ?>
                                <?php
                                $totalRet = (int) $req['returned_good_qty'] + (int) $req['returned_damaged_qty'] + (int) $req['returned_incomplete_qty'];
                                $outstanding = max(0, (int) $req['released_qty'] - $totalRet);
                                $dispStatus = (string) $req['display_status'];
                                $canCancel = in_array((string) $req['status'], ['Pending', 'Approved'], true) && (int) $req['released_qty'] === 0;
                                ?>
                                <tr>
                                    <td>
                                        <span class="asset-tag-pill"><?= e((string) $req['reference_no']) ?></span>
                                    </td>
                                    <td>
                                        <div class="fw-medium"><?= e((string) $req['equipment_name']) ?></div>
                                        <div class="text-secondary small">
                                            <?= e((string) $req['asset_tag']) ?> &middot; <?= e((string) $req['purpose']) ?>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <span class="fw-semibold"><?= (int) $req['requested_qty'] ?></span>
                                        <span class="text-secondary">/ <?= (int) $req['released_qty'] ?> / <?= $outstanding ?></span>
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
                                                <i class="ti ti-eye icon me-1" aria-hidden="true"></i>
                                                Details
                                            </a>
                                            <?php if ($canCancel): ?>
                                                <form method="POST"
                                                      action="my_borrowings.php"
                                                      class="d-inline m-0"
                                                      data-confirm="Cancel borrowing request <?= e((string) $req['reference_no']) ?>?">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="cancel">
                                                    <input type="hidden" name="id" value="<?= (int) $req['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                                        Cancel
                                                    </button>
                                                </form>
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

<?php
require_once __DIR__ . '/includes/footer.php';
?>
