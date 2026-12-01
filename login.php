<?php
declare(strict_types=1);

/**
 * Administrator Login Page
 *
 * File: login.php
 * Authenticates an authorized administrator against the `admins` table
 * using PDO prepared statements, password_verify(), and CSRF protection.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/config/database.php';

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
                'SELECT id, username, password_hash FROM admins WHERE username = :username LIMIT 1'
            );
            $stmt->execute([':username' => $username]);
            $admin = $stmt->fetch();

            if ($admin && password_verify($password, (string) $admin['password_hash'])) {
                loginAdmin((int) $admin['id'], (string) $admin['username']);
                $_SESSION['flash_success'] = 'Welcome back, ' . (string) $admin['username'] . '!';

                header('Location: dashboard.php');
                exit;
            }

            // Generic error message prevents revealing whether the username exists
            $loginError = 'Invalid username or password.';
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

<main class="col-12 d-flex align-items-center justify-content-center py-5">
    <div class="card login-card shadow-sm">
        <div class="card-body p-4 p-sm-5">
            <div class="text-center mb-4">
                <div class="stat-icon mx-auto mb-3">
                    <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
                </div>
                <h1 class="h4 fw-bold mb-1">Administrator Login</h1>
                <p class="text-muted small mb-0">
                    Sign in to manage college equipment records
                </p>
            </div>

            <?php if (!empty($flashSuccess)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill me-2" aria-hidden="true"></i>
                    <?= e((string) $flashSuccess) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($flashError)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>
                    <?= e((string) $flashError) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php if ($loginError !== ''): ?>
                <div class="alert alert-danger" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>
                    <?= e($loginError) ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php" class="needs-validation" novalidate>
                <?= csrfField() ?>

                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <div class="input-group">
                        <span class="input-group-text">
                            <i class="bi bi-person-fill" aria-hidden="true"></i>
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

                <div class="mb-4">
                    <label for="password" class="form-label">Password</label>
                    <div class="input-group">
                        <span class="input-group-text">
                            <i class="bi bi-lock-fill" aria-hidden="true"></i>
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

                <button type="submit"
                        class="btn btn-primary w-100 py-2 fw-semibold"
                        data-loading-text="Signing in...">
                    <i class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></i>
                    Sign In
                </button>
            </form>
        </div>
    </div>

<?php
// Note: <main> opened above is closed inside includes/footer.php
require_once __DIR__ . '/includes/footer.php';
?>
