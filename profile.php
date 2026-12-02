<?php
declare(strict_types=1);

/**
 * Administrator Profile Management Page (Tabler UI)
 *
 * File: profile.php
 * Allows the signed-in administrator to update name and email fields,
 * and securely change the password after verifying the current password.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
requireAdminLogin();

require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/config/database.php';

$profileErrors = [];
$passwordErrors = [];
$profile = [
    'id'              => 0,
    'username'        => '',
    'full_name'       => '',
    'email'           => '',
    'role'            => 'Administrator',
    'id_number'       => '',
    'department_name' => '',
    'created_at'      => '',
];

$adminId = (int) $_SESSION['admin_id'];

try {
    $loadStmt = $pdo->prepare(
        'SELECT a.id, a.username, a.full_name, a.email, a.role, a.id_number, a.created_at,
                d.code AS department_code, d.name AS department_name
         FROM admins a
         LEFT JOIN departments d ON a.department_id = d.id
         WHERE a.id = :id
         LIMIT 1'
    );
    $loadStmt->execute([':id' => $adminId]);
    $loadedProfile = $loadStmt->fetch();

    if (!$loadedProfile) {
        logoutAdmin();
        header('Location: login.php');
        exit;
    }

    $deptDisplay = '';
    if (!empty($loadedProfile['department_name'])) {
        $deptDisplay = (string) $loadedProfile['department_code'] . ' — ' . (string) $loadedProfile['department_name'];
    }

    $profile = [
        'id'              => (int) $loadedProfile['id'],
        'username'        => (string) $loadedProfile['username'],
        'full_name'       => (string) ($loadedProfile['full_name'] ?? ''),
        'email'           => (string) ($loadedProfile['email'] ?? ''),
        'role'            => (string) ($loadedProfile['role'] ?? 'Administrator'),
        'id_number'       => (string) ($loadedProfile['id_number'] ?? ''),
        'department_name' => $deptDisplay,
        'created_at'      => (string) ($loadedProfile['created_at'] ?? ''),
    ];
} catch (PDOException $e) {
    error_log('Load administrator profile error: ' . $e->getMessage());
    $profileErrors[] = 'Unable to load the administrator profile right now.';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireValidCsrfToken();

    $action = isset($_POST['action']) && is_string($_POST['action'])
        ? trim($_POST['action'])
        : '';

    if ($action === 'update_profile') {
        $fullName = isset($_POST['full_name']) && is_string($_POST['full_name'])
            ? trim($_POST['full_name'])
            : '';
        $email = isset($_POST['email']) && is_string($_POST['email'])
            ? trim($_POST['email'])
            : '';

        $profile['full_name'] = $fullName;
        $profile['email'] = $email;

        if ($fullName === '') {
            $profileErrors[] = 'Administrator name is required.';
        } elseif (mb_strlen($fullName) > 100) {
            $profileErrors[] = 'Administrator name must not exceed 100 characters.';
        }

        if ($email === '') {
            $profileErrors[] = 'Email address is required.';
        } elseif (mb_strlen($email) > 150) {
            $profileErrors[] = 'Email address must not exceed 150 characters.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $profileErrors[] = 'Please enter a valid email address.';
        }

        if (empty($profileErrors)) {
            try {
                $updateStmt = $pdo->prepare(
                    'UPDATE admins
                     SET full_name = :full_name, email = :email
                     WHERE id = :id
                     LIMIT 1'
                );
                $updateStmt->execute([
                    ':full_name' => $fullName,
                    ':email'     => $email,
                    ':id'        => $adminId,
                ]);

                $_SESSION['admin_full_name'] = $fullName;
                require_once __DIR__ . '/includes/audit.php';
                logActivity($pdo, 'profile.updated', 'user', $adminId, 'Updated own profile details.');
                $_SESSION['flash_success'] = 'Administrator profile was updated successfully.';
                header('Location: profile.php');
                exit;
            } catch (PDOException $e) {
                error_log('Update administrator profile error: ' . $e->getMessage());
                if ($e->getCode() === '23000') {
                    $profileErrors[] = 'That email address is already associated with another account.';
                } else {
                    $profileErrors[] = 'Unable to update the profile right now. Please try again.';
                }
            }
        }
    } elseif ($action === 'change_password') {
        $currentPassword = isset($_POST['current_password']) && is_string($_POST['current_password'])
            ? $_POST['current_password']
            : '';
        $newPassword = isset($_POST['new_password']) && is_string($_POST['new_password'])
            ? $_POST['new_password']
            : '';
        $confirmPassword = isset($_POST['confirm_password']) && is_string($_POST['confirm_password'])
            ? $_POST['confirm_password']
            : '';

        if ($currentPassword === '') {
            $passwordErrors[] = 'Current password is required.';
        }

        if ($newPassword === '') {
            $passwordErrors[] = 'New password is required.';
        } elseif (mb_strlen($newPassword) < 8) {
            $passwordErrors[] = 'New password must be at least 8 characters.';
        } elseif (strlen($newPassword) > 72) {
            $passwordErrors[] = 'New password must not exceed 72 characters.';
        }

        if ($confirmPassword === '') {
            $passwordErrors[] = 'Please confirm the new password.';
        } elseif ($newPassword !== $confirmPassword) {
            $passwordErrors[] = 'New password and confirmation do not match.';
        }

        if (empty($passwordErrors)) {
            try {
                $passwordStmt = $pdo->prepare(
                    'SELECT password_hash FROM admins WHERE id = :id LIMIT 1'
                );
                $passwordStmt->execute([':id' => $adminId]);
                $passwordRow = $passwordStmt->fetch();

                if (
                    !$passwordRow ||
                    !password_verify($currentPassword, (string) $passwordRow['password_hash'])
                ) {
                    $passwordErrors[] = 'The current password is incorrect.';
                } else {
                    $newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);

                    if (!is_string($newPasswordHash) || $newPasswordHash === '') {
                        $passwordErrors[] = 'Unable to secure the new password.';
                    } else {
                        $changeStmt = $pdo->prepare(
                            'UPDATE admins
                             SET password_hash = :password_hash,
                                 must_change_password = 0
                             WHERE id = :id
                             LIMIT 1'
                        );
                        $changeStmt->execute([
                            ':password_hash' => $newPasswordHash,
                            ':id'            => $adminId,
                        ]);

                        // Regenerate session ID and rotate CSRF token after password change
                        regenerateAdminSession();
                        $_SESSION['must_change_password'] = false;

                        require_once __DIR__ . '/includes/audit.php';
                        logActivity($pdo, 'auth.password_changed', 'user', $adminId, 'Changed account password.');

                        $_SESSION['flash_success'] = 'Password was changed successfully.';
                        header('Location: profile.php');
                        exit;
                    }
                }
            } catch (PDOException $e) {
                error_log('Change administrator password error: ' . $e->getMessage());
                $passwordErrors[] = 'Unable to change the password right now. Please try again.';
            }
        }
    } else {
        $profileErrors[] = 'Invalid profile action.';
    }
}

$displayTitleName = $profile['full_name'] !== '' ? $profile['full_name'] : $profile['username'];
$profileInitials = getAdminInitials($displayTitleName);

$pageTitle = 'Administrator Profile';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Account &amp; Security</div>
                <h2 class="page-title">Administrator Profile</h2>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <?php if (mustChangePassword()): ?>
            <div class="alert alert-warning mb-3" role="alert">
                <div class="d-flex">
                    <div><i class="ti ti-alert-triangle icon alert-icon" aria-hidden="true"></i></div>
                    <div>
                        <h4 class="alert-title">Password Change Required</h4>
                        <div class="text-secondary">
                            Your account is using a temporary password. Please set a new password below before accessing other pages.
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        <div class="row row-cards">
            <!-- Left Column: Account Summary Card -->
            <div class="col-12 col-lg-4">
                <div class="card">
                    <div class="card-body text-center py-4">
                        <span class="avatar avatar-xl bg-blue-lt text-blue mb-3 fw-semibold">
                            <?= e($profileInitials) ?>
                        </span>
                        <h3 class="m-0 mb-1"><?= e($displayTitleName) ?></h3>
                        <div class="text-secondary mb-2">@<?= e($profile['username']) ?></div>
                        <span class="badge <?= e(getRoleBadgeClass($profile['role'])) ?>"><?= e($profile['role']) ?></span>
                    </div>

                    <div class="card-body border-top">
                        <div class="datagrid">
                            <div class="datagrid-item">
                                <div class="datagrid-title">Email Address</div>
                                <div class="datagrid-content">
                                    <?= $profile['email'] !== ''
                                        ? e($profile['email'])
                                        : '<span class="text-secondary fst-italic">Not set</span>' ?>
                                </div>
                            </div>
                            <div class="datagrid-item">
                                <div class="datagrid-title">ID Number</div>
                                <div class="datagrid-content">
                                    <?= $profile['id_number'] !== ''
                                        ? e($profile['id_number'])
                                        : '<span class="text-secondary fst-italic">Not assigned</span>' ?>
                                </div>
                            </div>
                            <div class="datagrid-item">
                                <div class="datagrid-title">Department</div>
                                <div class="datagrid-content">
                                    <?= $profile['department_name'] !== ''
                                        ? e($profile['department_name'])
                                        : '<span class="text-secondary fst-italic">Unassigned</span>' ?>
                                </div>
                            </div>
                            <div class="datagrid-item">
                                <div class="datagrid-title">Account ID</div>
                                <div class="datagrid-content">#<?= (int) $profile['id'] ?></div>
                            </div>
                            <div class="datagrid-item">
                                <div class="datagrid-title">Account Created</div>
                                <div class="datagrid-content">
                                    <?php
                                    $createdAtRaw = trim((string) ($profile['created_at'] ?? ''));
                                    $createdAtTimestamp = $createdAtRaw !== '' ? strtotime($createdAtRaw) : false;
                                    ?>
                                    <?= $createdAtTimestamp !== false
                                        ? e(date('F j, Y', $createdAtTimestamp))
                                        : '<span class="text-secondary fst-italic">Unavailable</span>' ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Edit Profile & Change Password -->
            <div class="col-12 col-lg-8">
                <div class="card mb-3">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-user-edit icon me-2 text-primary" aria-hidden="true"></i>
                            Edit Profile Details
                        </h3>
                    </div>

                    <form method="POST" action="profile.php" class="needs-validation" novalidate>
                        <div class="card-body">
                            <?php if (!empty($profileErrors)): ?>
                                <div class="alert alert-danger" role="alert">
                                    <div class="d-flex">
                                        <i class="ti ti-alert-circle icon alert-icon" aria-hidden="true"></i>
                                        <ul class="mb-0 ps-3">
                                            <?php foreach ($profileErrors as $error): ?>
                                                <li><?= e($error) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="update_profile">

                            <div class="mb-3">
                                <label for="fullName" class="form-label required">Administrator Name</label>
                                <input type="text"
                                       class="form-control"
                                       id="fullName"
                                       name="full_name"
                                       value="<?= e($profile['full_name']) ?>"
                                       maxlength="100"
                                       autocomplete="name"
                                       required>
                                <div class="invalid-feedback">Please enter the administrator name.</div>
                            </div>

                            <div class="mb-0">
                                <label for="profileEmail" class="form-label required">Email Address</label>
                                <input type="email"
                                       class="form-control"
                                       id="profileEmail"
                                       name="email"
                                       value="<?= e($profile['email']) ?>"
                                       maxlength="150"
                                       autocomplete="email"
                                       required>
                                <div class="invalid-feedback">Please enter a valid email address.</div>
                            </div>
                        </div>

                        <div class="card-footer text-end">
                            <button type="submit"
                                    class="btn btn-primary"
                                    data-loading-text="Saving...">
                                <i class="ti ti-device-floppy icon me-1" aria-hidden="true"></i>
                                Save Profile
                            </button>
                        </div>
                    </form>
                </div>

                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-lock-cog icon me-2 text-primary" aria-hidden="true"></i>
                            Change Password
                        </h3>
                    </div>

                    <form method="POST" action="profile.php" class="needs-validation" novalidate>
                        <div class="card-body">
                            <?php if (!empty($passwordErrors)): ?>
                                <div class="alert alert-danger" role="alert">
                                    <div class="d-flex">
                                        <i class="ti ti-alert-circle icon alert-icon" aria-hidden="true"></i>
                                        <ul class="mb-0 ps-3">
                                            <?php foreach ($passwordErrors as $error): ?>
                                                <li><?= e($error) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="change_password">

                            <div class="mb-3">
                                <label for="currentPassword" class="form-label required">Current Password</label>
                                <input type="password"
                                       class="form-control"
                                       id="currentPassword"
                                       name="current_password"
                                       autocomplete="current-password"
                                       required>
                                <div class="invalid-feedback">Please enter the current password.</div>
                            </div>

                            <div class="row g-3">
                                <div class="col-12 col-md-6">
                                    <label for="newPassword" class="form-label required">New Password</label>
                                    <input type="password"
                                           class="form-control"
                                           id="newPassword"
                                           name="new_password"
                                           minlength="8"
                                           maxlength="72"
                                           autocomplete="new-password"
                                           required>
                                    <div class="invalid-feedback">New password must be between 8 and 72 characters.</div>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="confirmPassword" class="form-label required">Confirm New Password</label>
                                    <input type="password"
                                           class="form-control"
                                           id="confirmPassword"
                                           name="confirm_password"
                                           minlength="8"
                                           maxlength="72"
                                           autocomplete="new-password"
                                           required>
                                    <div id="confirmPasswordFeedback" class="invalid-feedback">Please confirm the new password.</div>
                                </div>
                            </div>
                        </div>

                        <div class="card-footer text-end">
                            <button type="submit"
                                    class="btn btn-primary"
                                    data-loading-text="Changing...">
                                <i class="ti ti-key icon me-1" aria-hidden="true"></i>
                                Change Password
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
