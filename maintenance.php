<?php
declare(strict_types=1);

/**
 * Equipment Maintenance Records Page (Tabler UI — Milestone 4)
 *
 * File: maintenance.php
 * Staff & Administrator workflow for logging and tracking equipment maintenance
 * issues (`Open`, `In Progress`, `Resolved`), linking to equipment and return
 * records when applicable, while preserving inventory quantity integrity.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/audit.php';

requireAdminLogin();
requireRole(['Administrator', 'Staff']);

$currentUserId = getCurrentUserId();
$allowedStatuses = ['Open', 'In Progress', 'Resolved'];
$allowedSources = ['Manual Inspection', 'Damaged Return', 'Incomplete Return'];

// Load equipment choices (non-archived) & assignable staff/admins
$equipmentOptions = [];
$staffOptions = [];
try {
    $equipmentOptions = $pdo->query(
        'SELECT id, asset_tag, name, total_qty, available_qty
         FROM equipment_records
         WHERE archived_at IS NULL
         ORDER BY name ASC, asset_tag ASC'
    )->fetchAll();

    $staffOptions = $pdo->query(
        "SELECT id, username, full_name, role
         FROM admins
         WHERE is_active = 1 AND role IN ('Administrator', 'Staff')
         ORDER BY FIELD(role, 'Administrator', 'Staff'), username ASC"
    )->fetchAll();
} catch (PDOException $e) {
    error_log('Maintenance dropdown load error: ' . $e->getMessage());
}

$staffMap = [];
foreach ($staffOptions as $s) {
    $staffMap[(int) $s['id']] = $s;
}

// Handle POST actions
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireValidCsrfToken();

    $action = isset($_POST['action']) && is_string($_POST['action']) ? trim($_POST['action']) : '';

    if ($action === 'create_maintenance') {
        $equipmentId = (int) ($_POST['equipment_id'] ?? 0);
        $source = trim((string) ($_POST['source'] ?? 'Manual Inspection'));
        $affectedQty = (int) ($_POST['affected_qty'] ?? 1);
        $assignedTo = isset($_POST['assigned_to']) && $_POST['assigned_to'] !== '' ? (int) $_POST['assigned_to'] : null;
        $issueDescription = trim((string) ($_POST['issue_description'] ?? ''));

        $errors = [];
        if ($equipmentId <= 0) {
            $errors[] = 'Please select an equipment item.';
        }
        if (!in_array($source, $allowedSources, true)) {
            $errors[] = 'Invalid maintenance source selected.';
        }
        if ($affectedQty < 1) {
            $errors[] = 'Affected quantity must be at least 1.';
        }
        if ($assignedTo !== null && !isset($staffMap[$assignedTo])) {
            $errors[] = 'Selected assignee must be an active Staff or Administrator.';
        }
        if ($issueDescription === '' || mb_strlen($issueDescription) > 2000) {
            $errors[] = 'Issue description is required and must not exceed 2000 characters.';
        }

        if (empty($errors)) {
            try {
                $eqStmt = $pdo->prepare(
                    'SELECT id, asset_tag, name, total_qty
                     FROM equipment_records
                     WHERE id = :id
                     LIMIT 1'
                );
                $eqStmt->execute([':id' => $equipmentId]);
                $eqRow = $eqStmt->fetch();

                if (!$eqRow) {
                    $errors[] = 'Selected equipment record does not exist.';
                } elseif ($affectedQty > (int) $eqRow['total_qty']) {
                    $errors[] = 'Affected quantity cannot exceed equipment total quantity (' . (int) $eqRow['total_qty'] . ').';
                } else {
                    $insStmt = $pdo->prepare(
                        'INSERT INTO maintenance_records
                            (equipment_id, borrowing_return_id, reported_by, assigned_to, source, affected_qty, issue_description, status)
                         VALUES
                            (:eq_id, NULL, :reported_by, :assigned_to, :source, :qty, :issue, \'Open\')'
                    );
                    $insStmt->execute([
                        ':eq_id'       => $equipmentId,
                        ':reported_by' => $currentUserId,
                        ':assigned_to' => $assignedTo,
                        ':source'      => $source,
                        ':qty'         => $affectedQty,
                        ':issue'       => $issueDescription,
                    ]);

                    $recordId = (int) $pdo->lastInsertId();
                    logActivity(
                        $pdo,
                        'maintenance.created',
                        'maintenance',
                        $recordId,
                        'Created Open maintenance record for ' . (string) $eqRow['asset_tag']
                            . ' (' . $affectedQty . ' unit(s), Source: ' . $source . ').'
                    );

                    $_SESSION['flash_success'] = 'Maintenance record #' . $recordId . ' created for ' . (string) $eqRow['name'] . '.';
                    header('Location: maintenance.php');
                    exit;
                }
            } catch (PDOException $e) {
                error_log('Create maintenance error: ' . $e->getMessage());
                $errors[] = 'Database error while creating maintenance record.';
            }
        }

        $_SESSION['flash_error'] = implode(' ', $errors);
        header('Location: maintenance.php');
        exit;
    } elseif ($action === 'update_maintenance') {
        $recordId = (int) ($_POST['record_id'] ?? 0);
        $status = trim((string) ($_POST['status'] ?? ''));
        $assignedTo = isset($_POST['assigned_to']) && $_POST['assigned_to'] !== '' ? (int) $_POST['assigned_to'] : null;
        $resolutionNotes = trim((string) ($_POST['resolution_notes'] ?? ''));

        $errors = [];
        if ($recordId <= 0) {
            $errors[] = 'Invalid maintenance record selected.';
        }
        if (!in_array($status, $allowedStatuses, true)) {
            $errors[] = 'Invalid maintenance status selected.';
        }
        if ($assignedTo !== null && !isset($staffMap[$assignedTo])) {
            $errors[] = 'Selected assignee must be an active Staff or Administrator.';
        }
        if ($status === 'Resolved' && $resolutionNotes === '') {
            $errors[] = 'Resolution notes are required when marking a maintenance record as Resolved.';
        }
        if (mb_strlen($resolutionNotes) > 2000) {
            $errors[] = 'Resolution notes must not exceed 2000 characters.';
        }

        if (empty($errors)) {
            try {
                $recStmt = $pdo->prepare(
                    'SELECT mr.id, mr.status, e.asset_tag
                     FROM maintenance_records mr
                     INNER JOIN equipment_records e ON e.id = mr.equipment_id
                     WHERE mr.id = :id
                     LIMIT 1'
                );
                $recStmt->execute([':id' => $recordId]);
                $recRow = $recStmt->fetch();

                if (!$recRow) {
                    $errors[] = 'Maintenance record not found.';
                } else {
                    if ($status === 'Resolved') {
                        $updStmt = $pdo->prepare(
                            'UPDATE maintenance_records
                             SET status = :status,
                                 assigned_to = :assigned_to,
                                 resolution_notes = :notes,
                                 resolved_by = :resolved_by,
                                 resolved_at = COALESCE(resolved_at, CURRENT_TIMESTAMP)
                             WHERE id = :id
                             LIMIT 1'
                        );
                        $updStmt->execute([
                            ':status'      => $status,
                            ':assigned_to' => $assignedTo,
                            ':notes'       => $resolutionNotes,
                            ':resolved_by' => $currentUserId,
                            ':id'          => $recordId,
                        ]);
                    } else {
                        $updStmt = $pdo->prepare(
                            'UPDATE maintenance_records
                             SET status = :status,
                                 assigned_to = :assigned_to,
                                 resolution_notes = :notes,
                                 resolved_by = NULL,
                                 resolved_at = NULL
                             WHERE id = :id
                             LIMIT 1'
                        );
                        $updStmt->execute([
                            ':status'      => $status,
                            ':assigned_to' => $assignedTo,
                            ':notes'       => $resolutionNotes !== '' ? $resolutionNotes : null,
                            ':id'          => $recordId,
                        ]);
                    }

                    $auditAction = $status === 'Resolved' ? 'maintenance.resolved' : 'maintenance.updated';
                    logActivity(
                        $pdo,
                        $auditAction,
                        'maintenance',
                        $recordId,
                        'Updated maintenance #' . $recordId . ' for ' . (string) $recRow['asset_tag']
                            . ' to status "' . $status . '".'
                    );

                    $_SESSION['flash_success'] = 'Maintenance record #' . $recordId . ' updated to ' . $status . '.';
                    header('Location: maintenance.php');
                    exit;
                }
            } catch (PDOException $e) {
                error_log('Update maintenance error: ' . $e->getMessage());
                $errors[] = 'Database error while updating maintenance record.';
            }
        }

        $_SESSION['flash_error'] = implode(' ', $errors);
        header('Location: maintenance.php');
        exit;
    }
}

// Filters & pagination
$search = trim((string) ($_GET['q'] ?? ''));
$filterStatus = trim((string) ($_GET['status'] ?? ''));
$filterSource = trim((string) ($_GET['source'] ?? ''));
$filterAssigned = (int) ($_GET['assigned_to'] ?? 0);
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 15;

$where = [];
$params = [];

if ($search !== '') {
    $escaped = '%' . escapeLikePattern($search) . '%';
    $where[] = "(e.asset_tag LIKE :q ESCAPE '!' OR e.name LIKE :q ESCAPE '!' OR mr.issue_description LIKE :q ESCAPE '!')";
    $params[':q'] = $escaped;
}
if ($filterStatus !== '' && in_array($filterStatus, $allowedStatuses, true)) {
    $where[] = 'mr.status = :status';
    $params[':status'] = $filterStatus;
} else {
    $filterStatus = '';
}
if ($filterSource !== '' && in_array($filterSource, $allowedSources, true)) {
    $where[] = 'mr.source = :source';
    $params[':source'] = $filterSource;
} else {
    $filterSource = '';
}
if ($filterAssigned > 0) {
    $where[] = 'mr.assigned_to = :assigned_to';
    $params[':assigned_to'] = $filterAssigned;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stats = ['total' => 0, 'open' => 0, 'in_progress' => 0, 'resolved' => 0];
$records = [];
$totalRows = 0;

try {
    $statsRow = $pdo->query(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN status = 'Open' THEN 1 ELSE 0 END) AS open_count,
            SUM(CASE WHEN status = 'In Progress' THEN 1 ELSE 0 END) AS in_progress_count,
            SUM(CASE WHEN status = 'Resolved' THEN 1 ELSE 0 END) AS resolved_count
         FROM maintenance_records"
    )->fetch();
    if ($statsRow) {
        $stats = [
            'total'       => (int) ($statsRow['total'] ?? 0),
            'open'        => (int) ($statsRow['open_count'] ?? 0),
            'in_progress' => (int) ($statsRow['in_progress_count'] ?? 0),
            'resolved'    => (int) ($statsRow['resolved_count'] ?? 0),
        ];
    }

    $countStmt = $pdo->prepare(
        "SELECT COUNT(*)
         FROM maintenance_records mr
         INNER JOIN equipment_records e ON e.id = mr.equipment_id
         {$whereSql}"
    );
    $countStmt->execute($params);
    $totalRows = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $listStmt = $pdo->prepare(
        "SELECT mr.id, mr.equipment_id, mr.borrowing_return_id, mr.reported_by, mr.assigned_to,
                mr.source, mr.affected_qty, mr.issue_description, mr.status, mr.resolution_notes,
                mr.resolved_by, mr.resolved_at, mr.created_at,
                e.asset_tag, e.name AS equipment_name, e.available_qty, e.total_qty,
                br.borrowing_request_id, req.reference_no AS borrowing_ref,
                rep.username AS reporter_username, rep.full_name AS reporter_name,
                asg.username AS assignee_username, asg.full_name AS assignee_name
         FROM maintenance_records mr
         INNER JOIN equipment_records e ON e.id = mr.equipment_id
         LEFT JOIN borrowing_returns br ON br.id = mr.borrowing_return_id
         LEFT JOIN borrowing_requests req ON req.id = br.borrowing_request_id
         LEFT JOIN admins rep ON rep.id = mr.reported_by
         LEFT JOIN admins asg ON asg.id = mr.assigned_to
         {$whereSql}
         ORDER BY FIELD(mr.status, 'Open', 'In Progress', 'Resolved'), mr.created_at DESC, mr.id DESC
         LIMIT :limit OFFSET :offset"
    );
    foreach ($params as $k => $v) {
        $listStmt->bindValue($k, $v);
    }
    $listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $listStmt->execute();
    $records = $listStmt->fetchAll();
} catch (PDOException $e) {
    error_log('Maintenance list error: ' . $e->getMessage());
}
$totalPages = max(1, (int) ceil($totalRows / $perPage));

$pageTitle = 'Maintenance Records';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Inventory Operations</div>
                <h2 class="page-title">Maintenance Records</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createMaintenanceModal">
                    <i class="ti ti-tool icon" aria-hidden="true"></i>
                    Log Maintenance Issue
                </button>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <!-- Summary KPI Cards -->
        <div class="row row-deck row-cards mb-3">
            <div class="col-sm-6 col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <div class="subheader">Total Records</div>
                        <div class="h1 mb-0 mt-1"><?= $stats['total'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <div class="subheader">Open</div>
                        <div class="h1 mb-0 mt-1 text-red"><?= $stats['open'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <div class="subheader">In Progress</div>
                        <div class="h1 mb-0 mt-1 text-yellow"><?= $stats['in_progress'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <div class="subheader">Resolved</div>
                        <div class="h1 mb-0 mt-1 text-green"><?= $stats['resolved'] ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="card mb-3">
            <div class="card-body">
                <form method="get" action="maintenance.php" class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label for="filter-q" class="form-label">Search</label>
                        <input type="text" id="filter-q" name="q" class="form-control"
                               value="<?= e($search) ?>" placeholder="Equipment name, property code, or issue">
                    </div>
                    <div class="col-md-2">
                        <label for="filter-status" class="form-label">Status</label>
                        <select id="filter-status" name="status" class="form-select">
                            <option value="">All Statuses</option>
                            <?php foreach ($allowedStatuses as $st): ?>
                                <option value="<?= e($st) ?>" <?= $filterStatus === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label for="filter-source" class="form-label">Source</label>
                        <select id="filter-source" name="source" class="form-select">
                            <option value="">All Sources</option>
                            <?php foreach ($allowedSources as $src): ?>
                                <option value="<?= e($src) ?>" <?= $filterSource === $src ? 'selected' : '' ?>><?= e($src) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label for="filter-assigned" class="form-label">Assigned Staff</label>
                        <select id="filter-assigned" name="assigned_to" class="form-select">
                            <option value="0">Anyone</option>
                            <?php foreach ($staffOptions as $s): ?>
                                <?php $sLabel = trim((string) ($s['full_name'] ?? '')) !== '' ? (string) $s['full_name'] : (string) $s['username']; ?>
                                <option value="<?= (int) $s['id'] ?>" <?= $filterAssigned === (int) $s['id'] ? 'selected' : '' ?>>
                                    <?= e($sLabel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-2">
                        <div class="filter-actions">
                            <button type="submit" class="btn btn-primary">Filter</button>
                            <a href="maintenance.php" class="btn btn-outline-secondary">Reset</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Maintenance Table -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Maintenance Queue</h3>
                <div class="card-actions text-secondary small">
                    <?= $totalRows ?> record<?= $totalRows === 1 ? '' : 's' ?> found
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter table-hover card-table">
                    <thead>
                        <tr>
                            <th>Equipment</th>
                            <th>Source &amp; Link</th>
                            <th>Qty</th>
                            <th>Issue &amp; Resolution</th>
                            <th>Status</th>
                            <th>Assigned To</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($records)): ?>
                            <tr>
                                <td colspan="7" class="text-center text-secondary py-4">
                                    No maintenance records match the current filters.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($records as $rec): ?>
                                <?php
                                $recId = (int) $rec['id'];
                                $assigneeLabel = trim((string) ($rec['assignee_name'] ?? '')) !== ''
                                    ? (string) $rec['assignee_name']
                                    : (string) ($rec['assignee_username'] ?? '');
                                ?>
                                <tr>
                                    <td>
                                        <div class="fw-medium">
                                            <a href="view_equipment.php?id=<?= (int) $rec['equipment_id'] ?>" class="text-reset">
                                                <?= e((string) $rec['equipment_name']) ?>
                                            </a>
                                        </div>
                                        <div class="text-secondary small">
                                            <code><?= e((string) $rec['asset_tag']) ?></code>
                                            &middot; Stock: <?= (int) $rec['available_qty'] ?>/<?= (int) $rec['total_qty'] ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge <?= e(getMaintenanceSourceBadgeClass((string) $rec['source'])) ?>">
                                            <?= e((string) $rec['source']) ?>
                                        </span>
                                        <?php if (!empty($rec['borrowing_request_id']) && !empty($rec['borrowing_ref'])): ?>
                                            <div class="small mt-1">
                                                <a href="view_borrowing.php?id=<?= (int) $rec['borrowing_request_id'] ?>">
                                                    <?= e((string) $rec['borrowing_ref']) ?>
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= (int) $rec['affected_qty'] ?></td>
                                    <td style="max-width: 320px;">
                                        <div class="text-body"><?= e((string) $rec['issue_description']) ?></div>
                                        <?php if (!empty($rec['resolution_notes'])): ?>
                                            <div class="text-secondary small mt-1">
                                                <strong>Resolution:</strong> <?= e((string) $rec['resolution_notes']) ?>
                                            </div>
                                        <?php endif; ?>
                                        <div class="text-secondary small mt-1">
                                            Reported <?= e((string) $rec['created_at']) ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge <?= e(getMaintenanceStatusBadgeClass((string) $rec['status'])) ?>">
                                            <?= e((string) $rec['status']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?= $assigneeLabel !== ''
                                            ? e($assigneeLabel)
                                            : '<span class="text-secondary fst-italic">Unassigned</span>' ?>
                                    </td>
                                    <td class="text-end">
                                        <button type="button"
                                                class="btn btn-sm btn-outline-primary"
                                                data-bs-toggle="modal"
                                                data-bs-target="#updateMaintenanceModal"
                                                data-record-id="<?= $recId ?>"
                                                data-equipment="<?= e((string) $rec['asset_tag'] . ' — ' . (string) $rec['equipment_name']) ?>"
                                                data-status="<?= e((string) $rec['status']) ?>"
                                                data-assigned-to="<?= (int) ($rec['assigned_to'] ?? 0) ?>"
                                                data-resolution-notes="<?= e((string) ($rec['resolution_notes'] ?? '')) ?>">
                                            <i class="ti ti-edit icon" aria-hidden="true"></i>
                                            Update
                                        </button>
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
                            'status'      => $filterStatus,
                            'source'      => $filterSource,
                            'assigned_to' => $filterAssigned > 0 ? $filterAssigned : '',
                        ];
                        $queryBase = array_filter($queryBase, static fn ($v) => $v !== '');
                        ?>
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="maintenance.php?<?= e(http_build_query(array_merge($queryBase, ['page' => max(1, $page - 1)]))) ?>">Prev</a>
                        </li>
                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                <a class="page-link" href="maintenance.php?<?= e(http_build_query(array_merge($queryBase, ['page' => $p]))) ?>"><?= $p ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="maintenance.php?<?= e(http_build_query(array_merge($queryBase, ['page' => min($totalPages, $page + 1)]))) ?>">Next</a>
                        </li>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Create Maintenance Modal -->
<div class="modal modal-blur fade" id="createMaintenanceModal" tabindex="-1" aria-labelledby="createMaintenanceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="maintenance.php">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="create_maintenance">
                <div class="modal-header">
                    <h5 class="modal-title" id="createMaintenanceModalLabel">Log Maintenance Issue</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="maint-equipment" class="form-label required">Equipment</label>
                        <select id="maint-equipment" name="equipment_id" class="form-select" required>
                            <option value="">Select equipment...</option>
                            <?php foreach ($equipmentOptions as $eq): ?>
                                <option value="<?= (int) $eq['id'] ?>">
                                    <?= e((string) $eq['asset_tag'] . ' — ' . (string) $eq['name']) ?>
                                    (Total: <?= (int) $eq['total_qty'] ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="maint-source" class="form-label required">Source</label>
                            <select id="maint-source" name="source" class="form-select" required>
                                <?php foreach ($allowedSources as $src): ?>
                                    <option value="<?= e($src) ?>"><?= e($src) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="maint-qty" class="form-label required">Affected Quantity</label>
                            <input type="number" id="maint-qty" name="affected_qty" class="form-control" min="1" value="1" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="maint-assigned" class="form-label">Assign To</label>
                        <select id="maint-assigned" name="assigned_to" class="form-select">
                            <option value="">Unassigned</option>
                            <?php foreach ($staffOptions as $s): ?>
                                <?php $sLabel = trim((string) ($s['full_name'] ?? '')) !== '' ? (string) $s['full_name'] : (string) $s['username']; ?>
                                <option value="<?= (int) $s['id'] ?>"><?= e($sLabel . ' (' . (string) $s['role'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-0">
                        <label for="maint-issue" class="form-label required">Issue Description</label>
                        <textarea id="maint-issue" name="issue_description" class="form-control" rows="3" required maxlength="2000"
                                  placeholder="Describe the defect, damage, or missing component..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-link link-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Record</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Update Maintenance Modal -->
<div class="modal modal-blur fade" id="updateMaintenanceModal" tabindex="-1" aria-labelledby="updateMaintenanceModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="maintenance.php">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="update_maintenance">
                <input type="hidden" name="record_id" id="upd-record-id" value="">
                <div class="modal-header">
                    <h5 class="modal-title" id="updateMaintenanceModalLabel">Update Maintenance Record</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <div class="form-label">Equipment</div>
                        <div id="upd-equipment-label" class="fw-medium text-body"></div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="upd-status" class="form-label required">Status</label>
                            <select id="upd-status" name="status" class="form-select" required>
                                <?php foreach ($allowedStatuses as $st): ?>
                                    <option value="<?= e($st) ?>"><?= e($st) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="upd-assigned" class="form-label">Assigned To</label>
                            <select id="upd-assigned" name="assigned_to" class="form-select">
                                <option value="">Unassigned</option>
                                <?php foreach ($staffOptions as $s): ?>
                                    <?php $sLabel = trim((string) ($s['full_name'] ?? '')) !== '' ? (string) $s['full_name'] : (string) $s['username']; ?>
                                    <option value="<?= (int) $s['id'] ?>"><?= e($sLabel . ' (' . (string) $s['role'] . ')') ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="mb-0">
                        <label for="upd-notes" class="form-label">Resolution Notes</label>
                        <textarea id="upd-notes" name="resolution_notes" class="form-control" rows="3" maxlength="2000"
                                  placeholder="Required when marking as Resolved..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-link link-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Update</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const updModal = document.getElementById('updateMaintenanceModal');
    if (updModal) {
        updModal.addEventListener('show.bs.modal', function (event) {
            const btn = event.relatedTarget;
            if (!btn) return;
            document.getElementById('upd-record-id').value = btn.getAttribute('data-record-id') || '';
            document.getElementById('upd-equipment-label').textContent = btn.getAttribute('data-equipment') || '';
            document.getElementById('upd-status').value = btn.getAttribute('data-status') || 'Open';
            const assignedId = btn.getAttribute('data-assigned-to') || '0';
            document.getElementById('upd-assigned').value = assignedId === '0' ? '' : assignedId;
            document.getElementById('upd-notes').value = btn.getAttribute('data-resolution-notes') || '';
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
