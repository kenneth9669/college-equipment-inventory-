<?php
declare(strict_types=1);

/**
 * Borrowing History Page (Tabler UI — Milestone 3)
 *
 * File: borrowing_history.php
 * Displays complete borrowing/return history with filters and pagination.
 * Staff & Administrators view all institutional records; Students strictly view
 * only their own records (enforced server-side).
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
requireRole(['Student', 'Staff', 'Administrator']);

require_once __DIR__ . '/config/database.php';

$currentUserId = getCurrentUserId();
$isStaffAdmin = isStaffOrAdmin();
$allowedStatuses = ['Pending', 'Approved', 'Rejected', 'Released', 'Partially Returned', 'Returned', 'Cancelled', 'Overdue'];
$perPage = 15;

$search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';
$statusFilter = isset($_GET['status']) && is_string($_GET['status']) ? trim($_GET['status']) : '';
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}
$currentPageNum = isset($_GET['page']) && ctype_digit((string) $_GET['page']) && (int) $_GET['page'] > 0
    ? (int) $_GET['page']
    : 1;

$records = [];
$totalRecords = 0;
$totalPages = 1;
$pageError = '';

$statusSql = getBorrowingStatusSqlCase('br');

try {
    $where = [];
    $params = [];

    if (!$isStaffAdmin) {
        $where[] = 'br.borrower_id = :borrower_id';
        $params[':borrower_id'] = $currentUserId;
    }

    if ($statusFilter !== '') {
        $where[] = "({$statusSql}) = :status_filter";
        $params[':status_filter'] = $statusFilter;
    }

    if ($search !== '') {
        $like = '%' . escapeLikePattern($search, '!') . '%';
        $where[] = "(br.reference_no LIKE :s_ref ESCAPE '!' OR e.asset_tag LIKE :s_tag ESCAPE '!' OR e.name LIKE :s_name ESCAPE '!' OR b.full_name LIKE :s_bname ESCAPE '!' OR b.username LIKE :s_buser ESCAPE '!')";
        $params[':s_ref']   = $like;
        $params[':s_tag']   = $like;
        $params[':s_name']  = $like;
        $params[':s_bname'] = $like;
        $params[':s_buser'] = $like;
    }

    $fromSql = ' FROM borrowing_requests br
                 INNER JOIN admins b ON br.borrower_id = b.id
                 INNER JOIN equipment_records e ON br.equipment_id = e.id
                 INNER JOIN departments d ON e.department_id = d.id';
    $whereSql = !empty($where) ? ' WHERE ' . implode(' AND ', $where) : '';

    $cntStmt = $pdo->prepare('SELECT COUNT(*)' . $fromSql . $whereSql);
    $cntStmt->execute($params);
    $totalRecords = (int) $cntStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($totalRecords / $perPage));
    if ($currentPageNum > $totalPages) {
        $currentPageNum = $totalPages;
    }
    $offset = ($currentPageNum - 1) * $perPage;

    $sql = "SELECT br.id, br.reference_no, br.requested_qty, br.released_qty,
                   br.returned_good_qty, br.returned_damaged_qty, br.returned_incomplete_qty,
                   br.borrow_date, br.expected_return_date, br.status, br.released_at, br.completed_at,
                   ({$statusSql}) AS display_status,
                   b.full_name AS borrower_name, b.username AS borrower_username, b.role AS borrower_role,
                   e.asset_tag, e.name AS equipment_name, d.code AS department_code"
         . $fromSql
         . $whereSql
         . ' ORDER BY br.updated_at DESC, br.id DESC
             LIMIT :limit OFFSET :offset';

    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $records = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('Borrowing history query error: ' . $e->getMessage());
    $pageError = 'Unable to load borrowing history right now.';
}

function buildHistoryUrl(int $page, string $search, string $status): string
{
    $q = [];
    if ($search !== '') $q['search'] = $search;
    if ($status !== '') $q['status'] = $status;
    if ($page > 1) $q['page'] = (string) $page;
    return 'borrowing_history.php' . (!empty($q) ? '?' . http_build_query($q) : '');
}

$showingFrom = $totalRecords > 0 ? (($currentPageNum - 1) * $perPage) + 1 : 0;
$showingTo = $totalRecords > 0 ? min($totalRecords, $showingFrom + count($records) - 1) : 0;

$pageTitle = 'Borrowing History';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Borrowing &amp; Returns</div>
                <h2 class="page-title">Borrowing History</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="my_borrowings.php" class="btn">My Requests</a>
                    <?php if ($isStaffAdmin): ?>
                        <a href="manage_borrowings.php" class="btn btn-primary">Borrowing Management</a>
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
        <?php endif; ?>

        <div class="card mb-3">
            <div class="card-body">
                <form method="GET" action="borrowing_history.php">
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-5">
                            <label for="historySearch" class="form-label">Search</label>
                            <div class="input-icon">
                                <span class="input-icon-addon">
                                    <i class="ti ti-search icon" aria-hidden="true"></i>
                                </span>
                                <input type="text"
                                       class="form-control"
                                       id="historySearch"
                                       name="search"
                                       value="<?= e($search) ?>"
                                       placeholder="Reference #, equipment, tag<?= $isStaffAdmin ? ', borrower' : '' ?>...">
                            </div>
                        </div>

                        <div class="col-12 col-sm-6 col-md-4">
                            <label for="historyStatus" class="form-label">Status</label>
                            <select class="form-select" id="historyStatus" name="status">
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
                                <a href="borrowing_history.php" class="btn">Reset</a>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="ti ti-history icon me-2 text-primary" aria-hidden="true"></i>
                    <?= $isStaffAdmin ? 'All Borrowing Transactions' : 'My Borrowing History' ?>
                </h3>
                <div class="card-actions">
                    <span class="badge bg-blue-lt"><?= $totalRecords ?> total</span>
                </div>
            </div>

            <?php if (empty($records)): ?>
                <div class="card-body">
                    <div class="empty py-4">
                        <div class="empty-icon">
                            <i class="ti ti-history-off icon" aria-hidden="true"></i>
                        </div>
                        <p class="empty-title">No borrowing history found</p>
                        <p class="empty-subtitle text-secondary">
                            Borrowing requests, releases, and returns will appear here.
                        </p>
                    </div>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-vcenter table-hover card-table">
                        <thead>
                            <tr>
                                <th>Reference #</th>
                                <?php if ($isStaffAdmin): ?>
                                    <th>Borrower</th>
                                <?php endif; ?>
                                <th>Equipment</th>
                                <th class="text-center">Qty (Rel / Ret)</th>
                                <th>Schedule</th>
                                <th>Status</th>
                                <th class="w-1 text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($records as $rec): ?>
                                <?php
                                $totalRet = (int) $rec['returned_good_qty'] + (int) $rec['returned_damaged_qty'] + (int) $rec['returned_incomplete_qty'];
                                $dispStatus = (string) $rec['display_status'];
                                ?>
                                <tr>
                                    <td><span class="asset-tag-pill"><?= e((string) $rec['reference_no']) ?></span></td>
                                    <?php if ($isStaffAdmin): ?>
                                        <td>
                                            <div class="fw-medium"><?= e((string) ($rec['borrower_name'] ?: $rec['borrower_username'])) ?></div>
                                            <span class="badge <?= e(getRoleBadgeClass((string) $rec['borrower_role'])) ?>">
                                                <?= e((string) $rec['borrower_role']) ?>
                                            </span>
                                        </td>
                                    <?php endif; ?>
                                    <td>
                                        <div class="fw-medium"><?= e((string) $rec['equipment_name']) ?></div>
                                        <div class="text-secondary small">
                                            <?= e((string) $rec['asset_tag']) ?> &middot; <?= e((string) $rec['department_code']) ?>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <?= (int) $rec['released_qty'] ?> / <?= $totalRet ?>
                                        <div class="text-secondary small">Req: <?= (int) $rec['requested_qty'] ?></div>
                                    </td>
                                    <td class="text-secondary small">
                                        <div>Borrow: <?= e((string) $rec['borrow_date']) ?></div>
                                        <div class="<?= $dispStatus === 'Overdue' ? 'text-danger fw-semibold' : '' ?>">
                                            Due: <?= e((string) $rec['expected_return_date']) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge <?= e(getBorrowingStatusBadgeClass($dispStatus)) ?>">
                                            <?= e($dispStatus) ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <a href="view_borrowing.php?id=<?= (int) $rec['id'] ?>" class="btn btn-sm">
                                            <i class="ti ti-eye icon me-1" aria-hidden="true"></i>
                                            Details
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="card-footer d-flex align-items-center">
                    <p class="m-0 text-secondary">
                        Showing <?= $showingFrom ?> to <?= $showingTo ?> of <?= $totalRecords ?> entr<?= $totalRecords === 1 ? 'y' : 'ies' ?>
                    </p>
                    <ul class="pagination m-0 ms-auto">
                        <li class="page-item <?= $currentPageNum <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link"
                               href="<?= $currentPageNum > 1 ? e(buildHistoryUrl($currentPageNum - 1, $search, $statusFilter)) : '#' ?>">
                                <i class="ti ti-chevron-left icon" aria-hidden="true"></i>
                                prev
                            </a>
                        </li>
                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <li class="page-item <?= $p === $currentPageNum ? 'active' : '' ?>">
                                <a class="page-link" href="<?= e(buildHistoryUrl($p, $search, $statusFilter)) ?>"><?= $p ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $currentPageNum >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link"
                               href="<?= $currentPageNum < $totalPages ? e(buildHistoryUrl($currentPageNum + 1, $search, $statusFilter)) : '#' ?>">
                                next
                                <i class="ti ti-chevron-right icon" aria-hidden="true"></i>
                            </a>
                        </li>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
