<?php
declare(strict_types=1);

/**
 * Administrator Login Page (Tabler UI)
 *
 * File: login.php
 * Authenticates an authorized administrator against the `admins` table
 * using PDO prepared statements, password_verify(), and CSRF protection.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/audit.php';

// If the administrator is already logged in, go straight to the dashboard
if (isAdminLoggedIn()) {
    header('Location: dashboard.php');
    exit;
}

$username = '';
$loginError = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // Verify CSRF token before processing any login attempt
    requireValidCsrfToken();

    $username = isset($_POST['username']) && is_string($_POST['username'])
        ? trim($_POST['username'])
        : '';
    $password = isset($_POST['password']) && is_string($_POST['password'])
        ? $_POST['password']
        : '';

    if ($username === '' || $password === '') {
        $loginError = 'Please enter both your username and password.';
    } else {
        try {
            $stmt = $pdo->prepare(
                'SELECT id, username, full_name, role, is_active, must_change_password, password_hash
                 FROM admins
                 WHERE username = :username
                 LIMIT 1'
            );
            $stmt->execute([':username' => $username]);
            $admin = $stmt->fetch();

            if ($admin && password_verify($password, (string) $admin['password_hash'])) {
                if ((int) ($admin['is_active'] ?? 1) !== 1) {
                    $loginError = 'This account has been deactivated. Please contact an administrator.';
                    logActivity(
                        $pdo,
                        'auth.login_blocked',
                        'user',
                        (int) $admin['id'],
                        'Login blocked for deactivated account.',
                        (int) $admin['id'],
                        (string) $admin['username'],
                        (string) ($admin['role'] ?? '')
                    );
                } else {
                    $mustChange = (int) ($admin['must_change_password'] ?? 0) === 1;
                    loginUser(
                        (int) $admin['id'],
                        (string) $admin['username'],
                        (string) ($admin['role'] ?? 'Administrator'),
                        isset($admin['full_name']) ? (string) $admin['full_name'] : null,
                        $mustChange
                    );
                    logActivity(
                        $pdo,
                        'auth.login_success',
                        'user',
                        (int) $admin['id'],
                        $mustChange ? 'User signed in (password change required).' : 'User signed in.',
                        (int) $admin['id'],
                        (string) $admin['username'],
                        (string) ($admin['role'] ?? 'Administrator')
                    );

                    if ($mustChange) {
                        $_SESSION['flash_error'] = 'You must change your temporary password before continuing.';
                        header('Location: profile.php');
                        exit;
                    }

                    $_SESSION['flash_success'] = 'Welcome back, ' . (string) $admin['username'] . '!';
                    header('Location: dashboard.php');
                    exit;
                }
            } else {
                // Generic error message prevents revealing whether the username exists
                $loginError = 'Invalid username or password.';
                logActivity(
                    $pdo,
                    'auth.login_failed',
                    'user',
                    $admin ? (int) $admin['id'] : null,
                    'Failed login attempt for username "' . $username . '".',
                    $admin ? (int) $admin['id'] : null,
                    $username,
                    $admin ? (string) ($admin['role'] ?? '') : ''
                );
            }
        } catch (PDOException $e) {
            error_log('Admin login query error: ' . $e->getMessage());
            $loginError = 'Unable to sign in right now. Please try again later.';
        }
    }
}

$pageTitle = 'Administrator Login';
$requireAuth = false;
require_once __DIR__ . '/includes/header.php';
?>

<main id="main-content" class="container container-tight py-4">
    <div class="text-center mb-4">
        <div class="d-inline-flex align-items-center gap-2 text-decoration-none">
            <span class="avatar avatar-md bg-primary text-white rounded">
                <i class="ti ti-devices-pc fs-2" aria-hidden="true"></i>
            </span>
            <div class="text-start">
                <div class="fw-bold fs-3 text-body lh-sm">College Equipment Inventory</div>
                <div class="text-secondary small">Institutional Asset Management System</div>
            </div>
        </div>
    </div>

    <?php if (!empty($flashSuccess)): ?>
        <div class="alert alert-success alert-dismissible" role="alert">
            <div class="d-flex align-items-center">
                <i class="ti ti-circle-check icon alert-icon" aria-hidden="true"></i>
                <div><?= e((string) $flashSuccess) ?></div>
            </div>
            <a class="btn-close" data-bs-dismiss="alert" aria-label="Close"></a>
        </div>
    <?php endif; ?>

    <?php if (!empty($flashError)): ?>
        <div class="alert alert-danger alert-dismissible" role="alert">
            <div class="d-flex align-items-center">
                <i class="ti ti-alert-triangle icon alert-icon" aria-hidden="true"></i>
                <div><?= e((string) $flashError) ?></div>
            </div>
            <a class="btn-close" data-bs-dismiss="alert" aria-label="Close"></a>
        </div>
    <?php endif; ?>

    <?php if ($loginError !== ''): ?>
        <div class="alert alert-danger" role="alert">
            <div class="d-flex align-items-center">
                <i class="ti ti-alert-circle icon alert-icon" aria-hidden="true"></i>
                <div><?= e($loginError) ?></div>
            </div>
        </div>
    <?php endif; ?>

    <div class="card card-md">
        <div class="card-body">
            <h1 class="h2 text-center mb-2">Account Login</h1>
            <p class="text-secondary text-center small mb-4">
                Sign in with your Administrator, Staff, or Student account
            </p>

            <form method="POST" action="login.php" class="needs-validation" novalidate>
                <?= csrfField() ?>

                <div class="mb-3">
                    <label for="username" class="form-label required">Username</label>
                    <div class="input-icon">
                        <span class="input-icon-addon">
                            <i class="ti ti-user icon" aria-hidden="true"></i>
                        </span>
                        <input type="text"
                               class="form-control"
                               id="username"
                               name="username"
                               value="<?= e($username) ?>"
                               placeholder="Enter your username"
                               autocomplete="username"
                               required
                               autofocus>
                        <div class="invalid-feedback">Please enter your username.</div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label required">Password</label>
                    <div class="input-icon">
                        <span class="input-icon-addon">
                            <i class="ti ti-lock icon" aria-hidden="true"></i>
                        </span>
                        <input type="password"
                               class="form-control"
                               id="password"
                               name="password"
                               placeholder="Enter your password"
                               autocomplete="current-password"
                               required>
                        <div class="invalid-feedback">Please enter your password.</div>
                    </div>
                </div>

                <div class="form-footer">
                    <button type="submit"
                            class="btn btn-primary w-100"
                            data-loading-text="Signing in...">
                        <i class="ti ti-login icon me-1" aria-hidden="true"></i>
                        Sign In
                    </button>
                </div>
            </form>
        </div>
    </div>

<?php
// Note: <main> opened above is closed inside includes/footer.php
require_once __DIR__ . '/includes/footer.php';
?>
