<?php
declare(strict_types=1);

/**
 * Administrator User Management Page
 *
 * File: users.php
 * Admin-only account listing, creation, editing, activation/deactivation,
 * and safe temporary password reset with mandatory first-login password change.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/audit.php';

requireAdminLogin();
requireRole(['Administrator']);

/**
 * Generates a 12-character temporary password using CSPRNG.
 */
function generateTemporaryPassword(): string
{
    $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower = 'abcdefghijkmnopqrstuvwxyz';
    $digits = '23456789';
    $special = '!@#%*-_';
    $all = $upper . $lower . $digits . $special;

    $chars = [
        $upper[random_int(0, strlen($upper) - 1)],
        $lower[random_int(0, strlen($lower) - 1)],
        $digits[random_int(0, strlen($digits) - 1)],
        $special[random_int(0, strlen($special) - 1)],
    ];

    for ($i = 4; $i < 12; $i++) {
        $chars[] = $all[random_int(0, strlen($all) - 1)];
    }

    // Fisher-Yates shuffle using random_int
    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }

    return implode('', $chars);
}

$currentUserId = getCurrentUserId();
$allowedRoles = ALLOWED_USER_ROLES;

// Load departments for dropdowns
$departments = [];
try {
    $departments = $pdo->query('SELECT id, code, name FROM departments ORDER BY name ASC')->fetchAll();
} catch (PDOException $e) {
    error_log('Users departments load error: ' . $e->getMessage());
}
$deptMap = [];
foreach ($departments as $d) {
    $deptMap[(int) $d['id']] = $d;
}

// Handle POST actions
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireValidCsrfToken();

    $action = isset($_POST['action']) && is_string($_POST['action']) ? trim($_POST['action']) : '';

    if ($action === 'create_user') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $role = trim((string) ($_POST['role'] ?? 'Student'));
        $departmentId = isset($_POST['department_id']) && $_POST['department_id'] !== '' ? (int) $_POST['department_id'] : null;
        $idNumber = trim((string) ($_POST['id_number'] ?? ''));

        $errors = [];
        if ($username === '' || mb_strlen($username) < 3 || mb_strlen($username) > 50 || !preg_match('/^[a-zA-Z0-9._-]+$/', $username)) {
            $errors[] = 'Username must be 3–50 characters and contain only letters, numbers, dots, underscores, or hyphens.';
        }
        if ($fullName === '' || mb_strlen($fullName) > 100) {
            $errors[] = 'Full name is required and must not exceed 100 characters.';
        }
        if ($email !== '' && (mb_strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            $errors[] = 'Please provide a valid email address (max 150 characters).';
        }
        if (!in_array($role, $allowedRoles, true)) {
            $errors[] = 'Invalid user role selected.';
        }
        if ($departmentId !== null && !isset($deptMap[$departmentId])) {
            $errors[] = 'Selected department does not exist.';
        }
        if (mb_strlen($idNumber) > 50) {
            $errors[] = 'ID number must not exceed 50 characters.';
        }

        if (empty($errors)) {
            try {
                $dupStmt = $pdo->prepare('SELECT id FROM admins WHERE username = :username LIMIT 1');
                $dupStmt->execute([':username' => $username]);
                if ($dupStmt->fetch()) {
                    $errors[] = 'That username is already taken.';
                } else {
                    $tempPassword = generateTemporaryPassword();
                    $passwordHash = password_hash($tempPassword, PASSWORD_DEFAULT);

                    $insStmt = $pdo->prepare(
                        'INSERT INTO admins
                            (username, full_name, email, role, department_id, id_number, is_active, must_change_password, password_hash)
                         VALUES
                            (:username, :full_name, :email, :role, :department_id, :id_number, 1, 1, :password_hash)'
                    );
                    $insStmt->execute([
                        ':username'      => $username,
                        ':full_name'     => $fullName,
                        ':email'         => $email !== '' ? $email : null,
                        ':role'          => $role,
                        ':department_id' => $departmentId,
                        ':id_number'     => $idNumber !== '' ? $idNumber : null,
                        ':password_hash' => $passwordHash,
                    ]);

                    $newUserId = (int) $pdo->lastInsertId();
                    logActivity($pdo, 'user.created', 'user', $newUserId, "Created user \"{$username}\" with role {$role}.");

                    $_SESSION['generated_user_credential'] = [
                        'username'      => $username,
                        'temp_password' => $tempPassword,
                        'action'        => 'created',
                    ];
                    $_SESSION['flash_success'] = "User \"{$username}\" created. Share the one-time temporary password securely.";
                    header('Location: users.php');
                    exit;
                }
            } catch (PDOException $e) {
                error_log('Create user error: ' . $e->getMessage());
                if ($e->getCode() === '23000') {
                    $errors[] = 'That username, email address, or ID number is already in use by another account.';
                } else {
                    $errors[] = 'Database error while creating user.';
                }
            }
        }

        $_SESSION['flash_error'] = implode(' ', $errors);
        header('Location: users.php');
        exit;
    } elseif ($action === 'edit_user') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $fullName = trim((string) ($_POST['full_name'] ?? ''));
        $email = trim((string) ($_POST['email'] ?? ''));
        $role = trim((string) ($_POST['role'] ?? ''));
        $departmentId = isset($_POST['department_id']) && $_POST['department_id'] !== '' ? (int) $_POST['department_id'] : null;
        $idNumber = trim((string) ($_POST['id_number'] ?? ''));

        $errors = [];
        if ($userId <= 0) {
            $errors[] = 'Invalid user selected.';
        }
        if ($fullName === '' || mb_strlen($fullName) > 100) {
            $errors[] = 'Full name is required and must not exceed 100 characters.';
        }
        if ($email !== '' && (mb_strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            $errors[] = 'Please provide a valid email address (max 150 characters).';
        }
        if (!in_array($role, $allowedRoles, true)) {
            $errors[] = 'Invalid user role selected.';
        }
        if ($departmentId !== null && !isset($deptMap[$departmentId])) {
            $errors[] = 'Selected department does not exist.';
        }
        if (mb_strlen($idNumber) > 50) {
            $errors[] = 'ID number must not exceed 50 characters.';
        }

        if (empty($errors)) {
            try {
                $targetStmt = $pdo->prepare('SELECT id, username, role, is_active FROM admins WHERE id = :id LIMIT 1');
                $targetStmt->execute([':id' => $userId]);
                $target = $targetStmt->fetch();

                if (!$target) {
                    $errors[] = 'User account not found.';
                } elseif ($userId === $currentUserId && $role !== 'Administrator') {
                    $errors[] = 'You cannot demote your own Administrator role.';
                } elseif ((string) $target['role'] === 'Administrator' && (int) $target['is_active'] === 1 && $role !== 'Administrator') {
                    $activeAdminCount = (int) $pdo->query("SELECT COUNT(*) FROM admins WHERE role = 'Administrator' AND is_active = 1")->fetchColumn();
                    if ($activeAdminCount <= 1) {
                        $errors[] = 'Cannot demote the last active Administrator account.';
                    }
                }

                if (empty($errors)) {
                    $updStmt = $pdo->prepare(
                        'UPDATE admins
                         SET full_name = :full_name,
                             email = :email,
                             role = :role,
                             department_id = :department_id,
                             id_number = :id_number
                         WHERE id = :id
                         LIMIT 1'
                    );
                    $updStmt->execute([
                        ':full_name'     => $fullName,
                        ':email'         => $email !== '' ? $email : null,
                        ':role'          => $role,
                        ':department_id' => $departmentId,
                        ':id_number'     => $idNumber !== '' ? $idNumber : null,
                        ':id'            => $userId,
                    ]);

                    if ($userId === $currentUserId) {
                        $_SESSION['admin_full_name'] = $fullName;
                    }

                    logActivity(
                        $pdo,
                        'user.updated',
                        'user',
                        $userId,
                        "Updated user \"{$target['username']}\" (Role: {$role})."
                    );

                    $_SESSION['flash_success'] = "User \"{$target['username']}\" updated successfully.";
                    header('Location: users.php');
                    exit;
                }
            } catch (PDOException $e) {
                error_log('Edit user error: ' . $e->getMessage());
                if ($e->getCode() === '23000') {
                    $errors[] = 'That email address or ID number is already in use by another account.';
                } else {
                    $errors[] = 'Database error while updating user.';
                }
            }
        }

        $_SESSION['flash_error'] = implode(' ', $errors);
        header('Location: users.php');
        exit;
    } elseif ($action === 'toggle_active') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        $targetActive = isset($_POST['target_active']) && (string) $_POST['target_active'] === '1' ? 1 : 0;

        $errors = [];
        if ($userId <= 0) {
            $errors[] = 'Invalid user selected.';
        } elseif ($userId === $currentUserId && $targetActive === 0) {
            $errors[] = 'You cannot deactivate your own account.';
        }

        if (empty($errors)) {
            try {
                $targetStmt = $pdo->prepare('SELECT id, username, role, is_active FROM admins WHERE id = :id LIMIT 1');
                $targetStmt->execute([':id' => $userId]);
                $target = $targetStmt->fetch();

                if (!$target) {
                    $errors[] = 'User account not found.';
                } elseif ($targetActive === 0 && (string) $target['role'] === 'Administrator' && (int) $target['is_active'] === 1) {
                    $activeAdminCount = (int) $pdo->query("SELECT COUNT(*) FROM admins WHERE role = 'Administrator' AND is_active = 1")->fetchColumn();
                    if ($activeAdminCount <= 1) {
                        $errors[] = 'Cannot deactivate the last active Administrator account.';
                    }
                }

                if (empty($errors)) {
                    $updStmt = $pdo->prepare('UPDATE admins SET is_active = :active WHERE id = :id LIMIT 1');
                    $updStmt->execute([
                        ':active' => $targetActive,
                        ':id'     => $userId,
                    ]);

                    $actionKey = $targetActive === 1 ? 'user.activated' : 'user.deactivated';
                    $verb = $targetActive === 1 ? 'Activated' : 'Deactivated';
                    logActivity($pdo, $actionKey, 'user', $userId, "{$verb} user \"{$target['username']}\".");

                    $_SESSION['flash_success'] = "User \"{$target['username']}\" has been " . strtolower($verb) . '.';
                    header('Location: users.php');
                    exit;
                }
            } catch (PDOException $e) {
                error_log('Toggle user active error: ' . $e->getMessage());
                $errors[] = 'Database error while updating account status.';
            }
        }

        $_SESSION['flash_error'] = implode(' ', $errors);
        header('Location: users.php');
        exit;
    } elseif ($action === 'reset_password') {
        $userId = (int) ($_POST['user_id'] ?? 0);

        if ($userId <= 0) {
            $_SESSION['flash_error'] = 'Invalid user selected.';
            header('Location: users.php');
            exit;
        }

        try {
            $targetStmt = $pdo->prepare('SELECT id, username FROM admins WHERE id = :id LIMIT 1');
            $targetStmt->execute([':id' => $userId]);
            $target = $targetStmt->fetch();

            if (!$target) {
                $_SESSION['flash_error'] = 'User account not found.';
                header('Location: users.php');
                exit;
            }

            $tempPassword = generateTemporaryPassword();
            $passwordHash = password_hash($tempPassword, PASSWORD_DEFAULT);

            $updStmt = $pdo->prepare(
                'UPDATE admins
                 SET password_hash = :password_hash,
                     must_change_password = 1
                 WHERE id = :id
                 LIMIT 1'
            );
            $updStmt->execute([
                ':password_hash' => $passwordHash,
                ':id'            => $userId,
            ]);

            if ($userId === $currentUserId) {
                $_SESSION['must_change_password'] = true;
            }

            logActivity(
                $pdo,
                'user.password_reset',
                'user',
                $userId,
                "Reset password for user \"{$target['username']}\" (password change required on next login)."
            );

            $_SESSION['generated_user_credential'] = [
                'username'      => (string) $target['username'],
                'temp_password' => $tempPassword,
                'action'        => 'reset',
            ];
            $_SESSION['flash_success'] = "Temporary password generated for \"{$target['username']}\".";
            header('Location: users.php');
            exit;
        } catch (PDOException $e) {
            error_log('Reset password error: ' . $e->getMessage());
            $_SESSION['flash_error'] = 'Database error while resetting password.';
            header('Location: users.php');
            exit;
        }
    }
}

// One-time temporary credential display
$generatedCredential = null;
if (isset($_SESSION['generated_user_credential']) && is_array($_SESSION['generated_user_credential'])) {
    $generatedCredential = $_SESSION['generated_user_credential'];
    unset($_SESSION['generated_user_credential']);
}

// Filters & pagination
$search = trim((string) ($_GET['q'] ?? ''));
$filterRole = trim((string) ($_GET['role'] ?? ''));
$filterStatus = trim((string) ($_GET['status'] ?? ''));
$filterDept = (int) ($_GET['department_id'] ?? 0);
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 15;

$where = [];
$params = [];

if ($search !== '') {
    $escaped = '%' . escapeLikePattern($search) . '%';
    $where[] = "(a.username LIKE :q ESCAPE '!' OR a.full_name LIKE :q ESCAPE '!' OR a.email LIKE :q ESCAPE '!' OR a.id_number LIKE :q ESCAPE '!')";
    $params[':q'] = $escaped;
}
if ($filterRole !== '' && in_array($filterRole, $allowedRoles, true)) {
    $where[] = 'a.role = :role';
    $params[':role'] = $filterRole;
} else {
    $filterRole = '';
}
if ($filterStatus === 'active') {
    $where[] = 'a.is_active = 1';
} elseif ($filterStatus === 'inactive') {
    $where[] = 'a.is_active = 0';
} else {
    $filterStatus = '';
}
if ($filterDept > 0) {
    $where[] = 'a.department_id = :dept_id';
    $params[':dept_id'] = $filterDept;
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stats = ['total' => 0, 'active' => 0, 'pending_pw' => 0, 'admins' => 0];
$users = [];
$totalRows = 0;

try {
    $statsRow = $pdo->query(
        "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS active,
            SUM(CASE WHEN must_change_password = 1 THEN 1 ELSE 0 END) AS pending_pw,
            SUM(CASE WHEN role = 'Administrator' AND is_active = 1 THEN 1 ELSE 0 END) AS admins
         FROM admins"
    )->fetch();
    if ($statsRow) {
        $stats = [
            'total'      => (int) ($statsRow['total'] ?? 0),
            'active'     => (int) ($statsRow['active'] ?? 0),
            'pending_pw' => (int) ($statsRow['pending_pw'] ?? 0),
            'admins'     => (int) ($statsRow['admins'] ?? 0),
        ];
    }

    $countStmt = $pdo->prepare("SELECT COUNT(*) FROM admins a {$whereSql}");
    $countStmt->execute($params);
    $totalRows = (int) $countStmt->fetchColumn();

    $totalPages = max(1, (int) ceil($totalRows / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $perPage;

    $listStmt = $pdo->prepare(
        "SELECT a.id, a.username, a.full_name, a.email, a.role, a.department_id, a.id_number,
                a.is_active, a.must_change_password, a.created_at,
                d.code AS department_code, d.name AS department_name
         FROM admins a
         LEFT JOIN departments d ON d.id = a.department_id
         {$whereSql}
         ORDER BY a.is_active DESC, FIELD(a.role, 'Administrator', 'Staff', 'Student'), a.username ASC
         LIMIT :limit OFFSET :offset"
    );
    foreach ($params as $k => $v) {
        $listStmt->bindValue($k, $v);
    }
    $listStmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $listStmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $listStmt->execute();
    $users = $listStmt->fetchAll();
} catch (PDOException $e) {
    error_log('Users list error: ' . $e->getMessage());
}
$totalPages = max(1, (int) ceil($totalRows / $perPage));

$pageTitle = 'User Management';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Administration</div>
                <h2 class="page-title">User Management</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createUserModal">
                    <i class="ti ti-user-plus icon" aria-hidden="true"></i>
                    New User
                </button>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <?php if ($generatedCredential !== null): ?>
            <div class="alert alert-info alert-dismissible mb-3" role="alert">
                <div class="d-flex">
                    <div><i class="ti ti-key icon alert-icon" aria-hidden="true"></i></div>
                    <div>
                        <h4 class="alert-title">
                            One-Time Temporary Password (<?= $generatedCredential['action'] === 'created' ? 'New Account' : 'Password Reset' ?>)
                        </h4>
                        <div class="text-secondary">
                            Account <strong>@<?= e((string) $generatedCredential['username']) ?></strong> has temporary password:
                            <code class="ms-1 user-select-all"><?= e((string) $generatedCredential['temp_password']) ?></code>
                            <br>
                            This password is shown only once. The user will be required to change it on first login.
                        </div>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Summary KPI Cards -->
        <div class="row row-deck row-cards mb-3">
            <div class="col-sm-6 col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <div class="subheader">Total Accounts</div>
                        <div class="h1 mb-0 mt-1"><?= $stats['total'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <div class="subheader">Active Accounts</div>
                        <div class="h1 mb-0 mt-1 text-green"><?= $stats['active'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <div class="subheader">Active Administrators</div>
                        <div class="h1 mb-0 mt-1 text-red"><?= $stats['admins'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-lg-3">
                <div class="card">
                    <div class="card-body">
                        <div class="subheader">Password Change Pending</div>
                        <div class="h1 mb-0 mt-1 text-yellow"><?= $stats['pending_pw'] ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="card mb-3">
            <div class="card-body">
                <form method="get" action="users.php" class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label for="filter-q" class="form-label">Search</label>
                        <input type="text" id="filter-q" name="q" class="form-control"
                               value="<?= e($search) ?>" placeholder="Username, full name, email, or ID number">
                    </div>
                    <div class="col-md-2">
                        <label for="filter-role" class="form-label">Role</label>
                        <select id="filter-role" name="role" class="form-select">
                            <option value="">All Roles</option>
                            <?php foreach ($allowedRoles as $r): ?>
                                <option value="<?= e($r) ?>" <?= $filterRole === $r ? 'selected' : '' ?>><?= e($r) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label for="filter-status" class="form-label">Status</label>
                        <select id="filter-status" name="status" class="form-select">
                            <option value="">All Statuses</option>
                            <option value="active" <?= $filterStatus === 'active' ? 'selected' : '' ?>>Active</option>
                            <option value="inactive" <?= $filterStatus === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label for="filter-dept" class="form-label">Department</label>
                        <select id="filter-dept" name="department_id" class="form-select">
                            <option value="0">All Departments</option>
                            <?php foreach ($departments as $d): ?>
                                <option value="<?= (int) $d['id'] ?>" <?= $filterDept === (int) $d['id'] ? 'selected' : '' ?>>
                                    <?= e((string) $d['code'] . ' — ' . (string) $d['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-2">
                        <div class="filter-actions">
                            <button type="submit" class="btn btn-primary">Filter</button>
                            <a href="users.php" class="btn btn-outline-secondary">Reset</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Users Table -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">System Accounts</h3>
                <div class="card-actions text-secondary small">
                    <?= $totalRows ?> account<?= $totalRows === 1 ? '' : 's' ?> found
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-vcenter table-hover card-table">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Role</th>
                            <th>Department</th>
                            <th>ID Number</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($users)): ?>
                            <tr>
                                <td colspan="6" class="text-center text-secondary py-4">
                                    No user accounts match the current filters.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($users as $u): ?>
                                <?php
                                $uid = (int) $u['id'];
                                $isSelf = ($uid === $currentUserId);
                                $isActive = ((int) $u['is_active'] === 1);
                                $mustChange = ((int) $u['must_change_password'] === 1);
                                $displayName = trim((string) ($u['full_name'] ?? '')) !== '' ? (string) $u['full_name'] : (string) $u['username'];
                                ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <span class="avatar avatar-sm bg-blue-lt text-blue me-2 fw-semibold">
                                                <?= e(getAdminInitials($displayName)) ?>
                                            </span>
                                            <div>
                                                <div class="fw-medium">
                                                    <?= e($displayName) ?>
                                                    <?php if ($isSelf): ?>
                                                        <span class="badge bg-blue-lt ms-1">You</span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-secondary small">
                                                    @<?= e((string) $u['username']) ?>
                                                    <?= !empty($u['email']) ? ' &middot; ' . e((string) $u['email']) : '' ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge <?= e(getRoleBadgeClass((string) $u['role'])) ?>">
                                            <?= e((string) $u['role']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if (!empty($u['department_name'])): ?>
                                            <span class="text-body"><?= e((string) $u['department_code']) ?></span>
                                            <div class="text-secondary small"><?= e((string) $u['department_name']) ?></div>
                                        <?php else: ?>
                                            <span class="text-secondary fst-italic">Unassigned</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= !empty($u['id_number']) ? e((string) $u['id_number']) : '<span class="text-secondary">—</span>' ?>
                                    </td>
                                    <td>
                                        <?php if ($isActive): ?>
                                            <span class="badge bg-green-lt">Active</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-lt">Inactive</span>
                                        <?php endif; ?>
                                        <?php if ($mustChange): ?>
                                            <span class="badge bg-yellow-lt ms-1">Must Change Password</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="btn-list table-action-list">
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-primary"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#editUserModal"
                                                    data-user-id="<?= $uid ?>"
                                                    data-username="<?= e((string) $u['username']) ?>"
                                                    data-full-name="<?= e((string) ($u['full_name'] ?? '')) ?>"
                                                    data-email="<?= e((string) ($u['email'] ?? '')) ?>"
                                                    data-role="<?= e((string) $u['role']) ?>"
                                                    data-department-id="<?= (int) ($u['department_id'] ?? 0) ?>"
                                                    data-id-number="<?= e((string) ($u['id_number'] ?? '')) ?>">Edit</button>

                                            <form method="post" action="users.php" class="d-inline m-0"
                                                  onsubmit="return confirm('Generate a new temporary password for <?= e((string) $u['username']) ?>? They will be required to change it on next login.');">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="action" value="reset_password">
                                                <input type="hidden" name="user_id" value="<?= $uid ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-warning">Reset Password</button>
                                            </form>

                                            <?php if (!$isSelf): ?>
                                                <form method="post" action="users.php" class="d-inline m-0"
                                                      onsubmit="return confirm('<?= $isActive ? 'Deactivate' : 'Activate' ?> account @<?= e((string) $u['username']) ?>?');">
                                                    <?= csrfField() ?>
                                                    <input type="hidden" name="action" value="toggle_active">
                                                    <input type="hidden" name="user_id" value="<?= $uid ?>">
                                                    <input type="hidden" name="target_active" value="<?= $isActive ? '0' : '1' ?>">
                                                    <button type="submit" class="btn btn-sm <?= $isActive ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                                        <?php if (!$isActive): ?>
                                                            <i class="ti ti-user-check icon" aria-hidden="true"></i>
                                                        <?php endif; ?>
                                                        <?= $isActive ? 'Deactivate' : 'Activate' ?>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($totalPages > 1): ?>
                <div class="card-footer d-flex align-items-center">
                    <p class="m-0 text-secondary">
                        Page <?= $page ?> of <?= $totalPages ?>
                    </p>
                    <ul class="pagination m-0 ms-auto">
                        <?php
                        $queryBase = [
                            'q'             => $search,
                            'role'          => $filterRole,
                            'status'        => $filterStatus,
                            'department_id' => $filterDept > 0 ? $filterDept : '',
                        ];
                        $queryBase = array_filter($queryBase, static fn ($v) => $v !== '');
                        ?>
                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                            <a class="page-link" href="users.php?<?= e(http_build_query(array_merge($queryBase, ['page' => max(1, $page - 1)]))) ?>">Prev</a>
                        </li>
                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                                <a class="page-link" href="users.php?<?= e(http_build_query(array_merge($queryBase, ['page' => $p]))) ?>"><?= $p ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                            <a class="page-link" href="users.php?<?= e(http_build_query(array_merge($queryBase, ['page' => min($totalPages, $page + 1)]))) ?>">Next</a>
                        </li>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Create User Modal -->
<div class="modal modal-blur fade" id="createUserModal" tabindex="-1" aria-labelledby="createUserModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="users.php">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="create_user">
                <div class="modal-header">
                    <h5 class="modal-title" id="createUserModalLabel">Create New User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="create-username" class="form-label required">Username</label>
                        <input type="text" id="create-username" name="username" class="form-control" required maxlength="50"
                               pattern="[A-Za-z0-9._-]+" placeholder="e.g. jdoe.student">
                    </div>
                    <div class="mb-3">
                        <label for="create-full-name" class="form-label required">Full Name</label>
                        <input type="text" id="create-full-name" name="full_name" class="form-control" required maxlength="100">
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="create-role" class="form-label required">Role</label>
                            <select id="create-role" name="role" class="form-select" required>
                                <?php foreach ($allowedRoles as $r): ?>
                                    <option value="<?= e($r) ?>" <?= $r === 'Student' ? 'selected' : '' ?>><?= e($r) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="create-id-number" class="form-label">ID Number</label>
                            <input type="text" id="create-id-number" name="id_number" class="form-control" maxlength="50" placeholder="Optional">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="create-department" class="form-label">Department</label>
                        <select id="create-department" name="department_id" class="form-select">
                            <option value="">Unassigned</option>
                            <?php foreach ($departments as $d): ?>
                                <option value="<?= (int) $d['id'] ?>"><?= e((string) $d['code'] . ' — ' . (string) $d['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-0">
                        <label for="create-email" class="form-label">Email Address</label>
                        <input type="email" id="create-email" name="email" class="form-control" maxlength="150" placeholder="Optional">
                    </div>
                    <div class="form-hint mt-3">
                        A secure temporary password will be generated automatically and shown once. The user must change it upon first login.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-link link-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Create Account</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Edit User Modal -->
<div class="modal modal-blur fade" id="editUserModal" tabindex="-1" aria-labelledby="editUserModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="users.php">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="edit_user">
                <input type="hidden" name="user_id" id="edit-user-id" value="">
                <div class="modal-header">
                    <h5 class="modal-title" id="editUserModalLabel">Edit User: <span id="edit-username-label"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="edit-full-name" class="form-label required">Full Name</label>
                        <input type="text" id="edit-full-name" name="full_name" class="form-control" required maxlength="100">
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label for="edit-role" class="form-label required">Role</label>
                            <select id="edit-role" name="role" class="form-select" required>
                                <?php foreach ($allowedRoles as $r): ?>
                                    <option value="<?= e($r) ?>"><?= e($r) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label for="edit-id-number" class="form-label">ID Number</label>
                            <input type="text" id="edit-id-number" name="id_number" class="form-control" maxlength="50">
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="edit-department" class="form-label">Department</label>
                        <select id="edit-department" name="department_id" class="form-select">
                            <option value="">Unassigned</option>
                            <?php foreach ($departments as $d): ?>
                                <option value="<?= (int) $d['id'] ?>"><?= e((string) $d['code'] . ' — ' . (string) $d['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-0">
                        <label for="edit-email" class="form-label">Email Address</label>
                        <input type="email" id="edit-email" name="email" class="form-control" maxlength="150">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-link link-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const editModal = document.getElementById('editUserModal');
    if (editModal) {
        editModal.addEventListener('show.bs.modal', function (event) {
            const btn = event.relatedTarget;
            if (!btn) return;
            document.getElementById('edit-user-id').value = btn.getAttribute('data-user-id') || '';
            document.getElementById('edit-username-label').textContent = '@' + (btn.getAttribute('data-username') || '');
            document.getElementById('edit-full-name').value = btn.getAttribute('data-full-name') || '';
            document.getElementById('edit-email').value = btn.getAttribute('data-email') || '';
            document.getElementById('edit-role').value = btn.getAttribute('data-role') || 'Student';
            const deptId = btn.getAttribute('data-department-id') || '0';
            document.getElementById('edit-department').value = deptId === '0' ? '' : deptId;
            document.getElementById('edit-id-number').value = btn.getAttribute('data-id-number') || '';
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
