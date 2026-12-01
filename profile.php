<?php
declare(strict_types=1);

/**
 * Administrator Profile Management Page
 *
 * File: profile.php
 * Allows the signed-in administrator to update name and email fields,
 * and securely change the password after verifying the current password.
 */

require_once __DIR__ . '/includes/auth.php';
requireAdminLogin();

require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/config/database.php';

$profileErrors = [];
$passwordErrors = [];
$profile = [
    'id'         => 0,
    'username'   => '',
    'full_name'  => '',
    'email'      => '',
    'created_at' => '',
];

$adminId = (int) $_SESSION['admin_id'];

try {
    $loadStmt = $pdo->prepare(
        'SELECT id, username, full_name, email, created_at
         FROM admins
         WHERE id = :id
         LIMIT 1'
    );
    $loadStmt->execute([':id' => $adminId]);
    $loadedProfile = $loadStmt->fetch();

    if (!$loadedProfile) {
        logoutAdmin();
        header('Location: login.php');
        exit;
    }

    $profile = [
        'id'         => (int) $loadedProfile['id'],
        'username'   => (string) $loadedProfile['username'],
        'full_name'  => (string) ($loadedProfile['full_name'] ?? ''),
        'email'      => (string) ($loadedProfile['email'] ?? ''),
        'created_at' => (string) ($loadedProfile['created_at'] ?? ''),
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

                $_SESSION['flash_success'] = 'Administrator profile was updated successfully.';
                header('Location: profile.php');
                exit;
            } catch (PDOException $e) {
                error_log('Update administrator profile error: ' . $e->getMessage());
                $profileErrors[] = 'Unable to update the profile right now. Please try again.';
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
                             SET password_hash = :password_hash
                             WHERE id = :id
                             LIMIT 1'
                        );
                        $changeStmt->execute([
                            ':password_hash' => $newPasswordHash,
                            ':id'            => $adminId,
                        ]);

                        // Regenerate session ID and rotate CSRF token after password change
                        regenerateAdminSession();

                        $_SESSION['flash_success'] = 'Administrator password was changed successfully.';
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

$pageTitle = 'Administrator Profile';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Administrator Profile</h1>
        <p class="text-muted small mb-0">
            View account details and update administrator profile information
        </p>
    </div>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-4">
        <div class="card h-100">
            <div class="card-header">
                <i class="bi bi-person-circle text-primary me-2" aria-hidden="true"></i>
                Account Information
            </div>
            <div class="card-body text-center p-4">
                <div class="stat-icon mx-auto mb-3">
                    <i class="bi bi-person-fill" aria-hidden="true"></i>
                </div>
                <h2 class="h5 fw-bold mb-1">
                    <?= e($profile['full_name'] !== '' ? $profile['full_name'] : $profile['username']) ?>
                </h2>
                <p class="text-muted mb-4">@<?= e($profile['username']) ?></p>

                <dl class="text-start mb-0">
                    <dt class="text-muted small">Email Address</dt>
                    <dd class="mb-3">
                        <?= $profile['email'] !== '' ? e($profile['email']) : '<span class="text-muted fst-italic">Not set</span>' ?>
                    </dd>

                    <dt class="text-muted small">Administrator ID</dt>
                    <dd class="mb-3"><?= (int) $profile['id'] ?></dd>

                    <dt class="text-muted small">Account Created</dt>
                    <dd class="mb-0">
                        <?php
                        $createdAtRaw = trim((string) ($profile['created_at'] ?? ''));
                        $createdAtTimestamp = $createdAtRaw !== '' ? strtotime($createdAtRaw) : false;
                        ?>
                        <?= $createdAtTimestamp !== false
                            ? e(date('F j, Y', $createdAtTimestamp))
                            : '<span class="text-muted fst-italic">Unavailable</span>' ?>
                    </dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-8">
        <div class="card mb-4">
            <div class="card-header">
                <i class="bi bi-pencil-square text-primary me-2" aria-hidden="true"></i>
                Edit Profile
            </div>
            <div class="card-body p-4">
                <?php if (!empty($profileErrors)): ?>
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($profileErrors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="profile.php" class="needs-validation" novalidate>
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="update_profile">

                    <div class="mb-3">
                        <label for="fullName" class="form-label">
                            Administrator Name <span class="text-danger">*</span>
                        </label>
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

                    <div class="mb-4">
                        <label for="profileEmail" class="form-label">
                            Email Address <span class="text-danger">*</span>
                        </label>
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

                    <div class="d-flex justify-content-end">
                        <button type="submit"
                                class="btn btn-primary btn-action"
                                data-loading-text="Saving...">
                            <i class="bi bi-check-lg" aria-hidden="true"></i>
                            <span>Save Profile</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <i class="bi bi-shield-lock text-primary me-2" aria-hidden="true"></i>
                Change Password
            </div>
            <div class="card-body p-4">
                <?php if (!empty($passwordErrors)): ?>
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($passwordErrors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" action="profile.php" class="needs-validation" novalidate>
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="change_password">

                    <div class="mb-3">
                        <label for="currentPassword" class="form-label">
                            Current Password <span class="text-danger">*</span>
                        </label>
                        <input type="password"
                               class="form-control"
                               id="currentPassword"
                               name="current_password"
                               autocomplete="current-password"
                               required>
                        <div class="invalid-feedback">Please enter the current password.</div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-12 col-md-6">
                            <label for="newPassword" class="form-label">
                                New Password <span class="text-danger">*</span>
                            </label>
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
                            <label for="confirmPassword" class="form-label">
                                Confirm New Password <span class="text-danger">*</span>
                            </label>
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

                    <div class="d-flex justify-content-end">
                        <button type="submit"
                                class="btn btn-primary btn-action"
                                data-loading-text="Changing...">
                            <i class="bi bi-key" aria-hidden="true"></i>
                            <span>Change Password</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
