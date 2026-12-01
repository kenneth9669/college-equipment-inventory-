<?php
declare(strict_types=1);

/**
 * Administrator Activity Logs Page (Tabler UI — Milestone 4)
 *
 * File: activity_logs.php
 * Admin-only accountability trail with practical filters (search, action,
 * entity type, date range) and server-side pagination (20 per page).
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/config/database.php';

requireAdminLogin();
requireRole(['Administrator']);

$search = trim((string) ($_GET['q'] ?? ''));
$filterAction = trim((string) ($_GET['action'] ?? ''));
$filterEntity = trim((string) ($_GET['entity_type'] ?? ''));
$dateFrom = trim((string) ($_GET['date_from'] ?? ''));
$dateTo = trim((string) ($_GET['date_to'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;

if ($dateFrom !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateFrom)) {
    $dateFrom = '';
}
if ($dateTo !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateTo)) {
    $dateTo = '';
}

$where = [];
$params = [];

if ($search !== '') {
    $escaped = '%' . escapeLikePattern($search) . '%';
    $where[] = "(actor_username LIKE :q ESCAPE '!' OR action LIKE :q ESCAPE '!' OR details LIKE :q ESCAPE '!')";
    $params[':q'] = $escaped;
}
if ($filterAction !== '') {
    $where[] = 'action = :action';
    $params[':action'] = $filterAction;
}
if ($filterEntity !== '') {
    $where[] = 'entity_type = :entity_type';
    $params[':entity_type'] = $filterEntity;
}
if ($dateFrom !== '') {
    $where[] = 'created_at >= :date_from';
    $params[':date_from'] = $dateFrom . ' 00:00:00';
}
if ($dateTo !== '') {
    $where[] = 'created_at <= :date_to';
    $params[':date_to'] = $dateTo . ' 23:59:59';
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$actionOptions = [];
$entityOptions = [];
$logs = [];
$totalRows = 0;

try {
    $actionOptions = $pdo->query('SELECT DISTINCT action FROM activity_logs ORDER BY action ASC')->fetchAll(PDO::FETCH_COLUMN);
    $entityOptions = $pdo->query('SELECT DISTINCT entity_type FROM activity_logs ORDER BY entity_type ASC')->fetchAll(PDO::FETCH_COLUMN);

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM activity_logs {$whereSql}");
    $countStmt->execute($params);
    $totalRows = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $listStmt = $pdo->prepare(
        "SELECT id, actor_id, actor_username, actor_role, action, entity_type, entity_id, details, ip_address, created_at
         FROM activity_logs
         {$whereSql}
         ORDER BY created_at DESC, id DESC
         LIMIT :limit OFFSET :offset"
    );
    foreach ($params as $k => $v) {
        $listStmt->bindValue($k, $v);
    }
    $listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $listStmt->execute();
    $logs = $listStmt->fetchAll();
} catch (PDOException $e) {
    error_log('Activity logs query error: ' . $e->getMessage());
}
$totalPages = max(1, (int) ceil($totalRows / $perPage));

$pageTitle = 'Activity Logs';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Administration &amp; Accountability</div>
                <h2 class="page-title">Activity Logs</h2>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <!-- Filters -->
        <div class="card mb-3">
            <div class="card-body">
                <form method="get" action="activity_logs.php" class="row g-2 align-items-end">
                    <div class="col-12 col-md-6 col-lg-2">
                        <label for="filter-q" class="form-label">Search</label>
                        <input type="text" id="filter-q" name="q" class="form-control"
                               value="<?= e($search) ?>" placeholder="Actor, action, or details">
                    </div>
                    <div class="col-6 col-md-3 col-lg-2">
                        <label for="filter-entity" class="form-label">Entity</label>
                        <select id="filter-entity" name="entity_type" class="form-select">
                            <option value="">All Entities</option>
                            <?php foreach ($entityOptions as $ent): ?>
                                <option value="<?= e((string) $ent) ?>" <?= $filterEntity === (string) $ent ? 'selected' : '' ?>>
                                    <?= e((string) $ent) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-3 col-lg-2">
                        <label for="filter-action" class="form-label">Action</label>
                        <select id="filter-action" name="action" class="form-select">
                            <option value="">All Actions</option>
                            <?php foreach ($actionOptions as $act): ?>
                                <option value="<?= e((string) $act) ?>" <?= $filterAction === (string) $act ? 'selected' : '' ?>>
                                    <?= e((string) $act) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <label for="filter-from" class="form-label">From Date</label>
                        <input type="date" id="filter-from" name="date_from" class="form-control" value="<?= e($dateFrom) ?>">
                    </div>
                    <div class="col-6 col-md-4 col-lg-2">
                        <label for="filter-to" class="form-label">To Date</label>
                        <input type="date" id="filter-to" name="date_to" class="form-control" value="<?= e($dateTo) ?>">
                    </div>
                    <div class="col-12 col-md-4 col-lg-2">
                        <div class="filter-actions">
                            <button type="submit" class="btn btn-primary" title="Apply Filters">Filter</button>
                            <a href="activity_logs.php" class="btn btn-outline-secondary" title="Reset Filters">Reset</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Logs Table -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Audit Trail</h3>
                <div class="card-actions text-secondary small">
                    <?= $totalRows ?> event<?= $totalRows === 1 ? '' : 's' ?>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter table-hover card-table">
                    <thead>
                        <tr>
                            <th>Timestamp</th>
                            <th>Actor</th>
                            <th>Action</th>
                            <th>Entity</th>
                            <th>Details</th>
                            <th>IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($logs)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-secondary py-4">
                                    No activity logs match the current filters.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($logs as $log): ?>
                                <tr>
                                    <td class="text-nowrap small text-secondary">
                                        <?= e((string) $log['created_at']) ?>
                                    </td>
                                    <td>
                                        <span class="fw-medium">@<?= e((string) $log['actor_username']) ?></span>
                                        <?php if (!empty($log['actor_role'])): ?>
                                            <span class="badge <?= e(getRoleBadgeClass((string) $log['actor_role'])) ?> ms-1">
                                                <?= e((string) $log['actor_role']) ?>
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <code><?= e((string) $log['action']) ?></code>
                                    </td>
                                    <td class="text-nowrap">
                                        <span class="badge bg-secondary-lt"><?= e((string) $log['entity_type']) ?></span>
                                        <?php if ($log['entity_id'] !== null): ?>
                                            <span class="text-secondary small ms-1">#<?= (int) $log['entity_id'] ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= e((string) $log['details']) ?></td>
                                    <td class="text-secondary small text-nowrap">
                                        <?= !empty($log['ip_address']) ? e((string) $log['ip_address']) : '—' ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($totalPages > 1): ?>
                <div class="card-footer d-flex align-items-center">
                    <p class="m-0 text-secondary">Page <?= $page ?> of <?= $totalPages ?></p>
                    <ul class="pagination m-0 ms-auto">
                        <?php
                        $queryBase = [
                            'q'           => $search,
                            'action'      => $filterAction,
                            'entity_type' => $filterEntity,
                            'date_from'   => $dateFrom,
                            'date_to'     => $dateTo,
                        ];
                        $queryBase = array_filter($queryBase, static fn ($v) => $v !== '');
                        ?>
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="activity_logs.php?<?= e(http_build_query(array_merge($queryBase, ['page' => max(1, $page - 1)]))) ?>">Prev</a>
                        </li>
                        <?php
                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);
                        for ($p = $startPage; $p <= $endPage; $p++):
                        ?>
                            <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                <a class="page-link" href="activity_logs.php?<?= e(http_build_query(array_merge($queryBase, ['page' => $p]))) ?>"><?= $p ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="activity_logs.php?<?= e(http_build_query(array_merge($queryBase, ['page' => min($totalPages, $page + 1)]))) ?>">Next</a>
                        </li>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
