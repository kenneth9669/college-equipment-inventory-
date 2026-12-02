<?php
declare(strict_types=1);

/**
 * Public User Account Registration Page (Tabler UI)
 *
 * File: register.php
 * Allows students/new users to self-register an active `Student` account
 * using PDO prepared statements, CSRF protection, uniqueness checks, and
 * `password_hash()`. Administrator and Staff roles can never be self-assigned.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/audit.php';

// Redirect already-authenticated users straight to the dashboard
if (isAdminLoggedIn()) {
    header('Location: dashboard.php');
    exit;
}

$formData = [
    'full_name' => '',
    'id_number' => '',
    'email'     => '',
    'username'  => '',
];
$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireValidCsrfToken();

    $formData['full_name'] = isset($_POST['full_name']) && is_string($_POST['full_name'])
        ? trim($_POST['full_name'])
        : '';
    $formData['id_number'] = isset($_POST['id_number']) && is_string($_POST['id_number'])
        ? strtoupper(trim($_POST['id_number']))
        : '';
    $formData['email'] = isset($_POST['email']) && is_string($_POST['email'])
        ? mb_strtolower(trim($_POST['email']))
        : '';
    $formData['username'] = isset($_POST['username']) && is_string($_POST['username'])
        ? trim($_POST['username'])
        : '';

    $password = isset($_POST['password']) && is_string($_POST['password'])
        ? $_POST['password']
        : '';
    $confirmPassword = isset($_POST['confirm_password']) && is_string($_POST['confirm_password'])
        ? $_POST['confirm_password']
        : '';

    // 1. Validate Full Name
    if ($formData['full_name'] === '') {
        $errors[] = 'Full name is required.';
    } elseif (mb_strlen($formData['full_name']) < 2 || mb_strlen($formData['full_name']) > 100) {
        $errors[] = 'Full name must be between 2 and 100 characters.';
    }

    // 2. Validate Student / Employee ID
    if ($formData['id_number'] === '') {
        $errors[] = 'Student or employee ID is required.';
    } elseif (mb_strlen($formData['id_number']) < 3 || mb_strlen($formData['id_number']) > 50 || !preg_match('/^[A-Za-z0-9._-]+$/', $formData['id_number'])) {
        $errors[] = 'Student or employee ID must be 3–50 characters (letters, numbers, hyphens, dots, or underscores).';
    }

    // 3. Validate Email Address
    if ($formData['email'] === '') {
        $errors[] = 'Email address is required.';
    } elseif (mb_strlen($formData['email']) > 150 || !filter_var($formData['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address (max 150 characters).';
    }

    // 4. Validate Username
    if ($formData['username'] === '') {
        $errors[] = 'Username is required.';
    } elseif (mb_strlen($formData['username']) < 3 || mb_strlen($formData['username']) > 50 || !preg_match('/^[A-Za-z0-9._-]+$/', $formData['username'])) {
        $errors[] = 'Username must be 3–50 characters and contain only letters, numbers, dots, underscores, or hyphens.';
    }

    // 5. Validate Password & Confirmation
    if ($password === '') {
        $errors[] = 'Password is required.';
    } elseif (mb_strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters.';
    } elseif (strlen($password) > 72) {
        $errors[] = 'Password must not exceed 72 characters.';
    }

    if ($confirmPassword === '') {
        $errors[] = 'Please confirm your password.';
    } elseif ($password !== '' && !hash_equals($password, $confirmPassword)) {
        $errors[] = 'Password and confirmation do not match.';
    }

    if (empty($errors)) {
        try {
            // Rate-limit automated registration bursts per IP (max 10 registrations per 10 minutes)
            $clientIp = isset($_SERVER['REMOTE_ADDR']) ? mb_substr(trim((string) $_SERVER['REMOTE_ADDR']), 0, 45) : '';
            if ($clientIp !== '') {
                $rateStmt = $pdo->prepare(
                    "SELECT COUNT(*)
                     FROM activity_logs
                     WHERE action = 'auth.registered'
                       AND ip_address = :ip
                       AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)"
                );
                $rateStmt->execute([':ip' => $clientIp]);
                if ((int) $rateStmt->fetchColumn() >= 10) {
                    http_response_code(429);
                    $errors[] = 'Too many registration attempts from this network. Please wait a few minutes and try again.';
                }
            }

            if (empty($errors)) {
                // Check uniqueness across username, email, and id_number
                $dupStmt = $pdo->prepare(
                    'SELECT username, email, id_number
                     FROM admins
                     WHERE username = :username
                        OR email = :email
                        OR id_number = :id_number'
                );
                $dupStmt->execute([
                    ':username'  => $formData['username'],
                    ':email'     => $formData['email'],
                    ':id_number' => $formData['id_number'],
                ]);
                $duplicates = $dupStmt->fetchAll();

                $dupUser = false;
                $dupEmail = false;
                $dupIdNum = false;
                foreach ($duplicates as $dup) {
                    if (strcasecmp((string) ($dup['username'] ?? ''), $formData['username']) === 0) {
                        $dupUser = true;
                    }
                    if (strcasecmp((string) ($dup['email'] ?? ''), $formData['email']) === 0) {
                        $dupEmail = true;
                    }
                    if (strcasecmp((string) ($dup['id_number'] ?? ''), $formData['id_number']) === 0) {
                        $dupIdNum = true;
                    }
                }

                if ($dupUser) {
                    $errors[] = 'That username is already taken.';
                }
                if ($dupEmail) {
                    $errors[] = 'An account with that email address already exists.';
                }
                if ($dupIdNum) {
                    $errors[] = 'An account with that Student or Employee ID already exists.';
                }
            }

            if (empty($errors)) {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                if (!is_string($passwordHash) || $passwordHash === '') {
                    $errors[] = 'Unable to secure your password right now. Please try again.';
                } else {
                    // Role is strictly hardcoded to 'Student'; browser role inputs are never trusted
                    $insStmt = $pdo->prepare(
                        "INSERT INTO admins
                            (username, full_name, email, role, department_id, id_number, is_active, must_change_password, password_hash)
                         VALUES
                            (:username, :full_name, :email, 'Student', NULL, :id_number, 1, 0, :password_hash)"
                    );
                    $insStmt->execute([
                        ':username'      => $formData['username'],
                        ':full_name'     => $formData['full_name'],
                        ':email'         => $formData['email'],
                        ':id_number'     => $formData['id_number'],
                        ':password_hash' => $passwordHash,
                    ]);

                    $newUserId = (int) $pdo->lastInsertId();
                    logActivity(
                        $pdo,
                        'auth.registered',
                        'user',
                        $newUserId,
                        'Self-registered new Student account "' . $formData['username'] . '".',
                        $newUserId,
                        $formData['username'],
                        'Student'
                    );

                    // Rotate session CSRF before redirecting to login
                    regenerateAdminSession();
                    $_SESSION['flash_success'] = 'Account "@' . $formData['username'] . '" created successfully! Please sign in with your new credentials.';
                    header('Location: login.php');
                    exit;
                }
            }
        } catch (PDOException $e) {
            error_log('Account registration error: ' . $e->getMessage());
            if ($e->getCode() === '23000') {
                $errors[] = 'An account with that username, email address, or ID number already exists.';
            } else {
                $errors[] = 'Unable to complete registration right now. Please try again later.';
            }
        }
    }
}

$pageTitle = 'Create Account';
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

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger" role="alert">
            <div class="d-flex">
                <div><i class="ti ti-alert-circle icon alert-icon" aria-hidden="true"></i></div>
                <div>
                    <h4 class="alert-title">Please fix the following:</h4>
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="card card-md">
        <div class="card-body">
            <h1 class="h2 text-center mb-2">Create Account</h1>
            <p class="text-secondary text-center small mb-4">
                Register a Student borrower account to browse and request equipment
            </p>

            <form method="POST" action="register.php" class="needs-validation" novalidate>
                <?= csrfField() ?>

                <div class="mb-3">
                    <label for="full_name" class="form-label required">Full Name</label>
                    <div class="input-icon">
                        <span class="input-icon-addon">
                            <i class="ti ti-id-badge-2 icon" aria-hidden="true"></i>
                        </span>
                        <input type="text"
                               class="form-control"
                               id="full_name"
                               name="full_name"
                               value="<?= e($formData['full_name']) ?>"
                               minlength="2"
                               maxlength="100"
                               placeholder="e.g., Maria Clara Santos"
                               autocomplete="name"
                               required
                               autofocus>
                        <div class="invalid-feedback">Please enter your full name (2–100 characters).</div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="id_number" class="form-label required">Student or Employee ID</label>
                    <div class="input-icon">
                        <span class="input-icon-addon">
                            <i class="ti ti-id icon" aria-hidden="true"></i>
                        </span>
                        <input type="text"
                               class="form-control"
                               id="id_number"
                               name="id_number"
                               value="<?= e($formData['id_number']) ?>"
                               minlength="3"
                               maxlength="50"
                               pattern="[A-Za-z0-9._-]+"
                               placeholder="e.g., STU-2026-104"
                               required>
                        <div class="invalid-feedback">Enter a valid ID number (3–50 letters, numbers, hyphens, dots, or underscores).</div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="email" class="form-label required">Email Address</label>
                    <div class="input-icon">
                        <span class="input-icon-addon">
                            <i class="ti ti-mail icon" aria-hidden="true"></i>
                        </span>
                        <input type="email"
                               class="form-control"
                               id="email"
                               name="email"
                               value="<?= e($formData['email']) ?>"
                               maxlength="150"
                               placeholder="you@college.edu"
                               autocomplete="email"
                               required>
                        <div class="invalid-feedback">Please enter a valid email address.</div>
                    </div>
                </div>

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
                               value="<?= e($formData['username']) ?>"
                               minlength="3"
                               maxlength="50"
                               pattern="[A-Za-z0-9._-]+"
                               placeholder="Choose a username"
                               autocomplete="username"
                               required>
                        <div class="invalid-feedback">Username must be 3–50 characters (letters, numbers, dots, underscores, or hyphens).</div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="newPassword" class="form-label required">Password</label>
                    <div class="input-group input-group-flat">
                        <input type="password"
                               class="form-control"
                               id="newPassword"
                               name="password"
                               minlength="8"
                               maxlength="72"
                               placeholder="At least 8 characters"
                               autocomplete="new-password"
                               required>
                        <span class="input-group-text">
                            <button type="button"
                                    class="btn btn-link link-secondary p-0 border-0"
                                    data-password-toggle="#newPassword"
                                    aria-label="Show password"
                                    title="Show password">
                                <i class="ti ti-eye icon" aria-hidden="true"></i>
                            </button>
                        </span>
                        <div class="invalid-feedback">Password must be between 8 and 72 characters.</div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="confirmPassword" class="form-label required">Confirm Password</label>
                    <div class="input-group input-group-flat">
                        <input type="password"
                               class="form-control"
                               id="confirmPassword"
                               name="confirm_password"
                               minlength="8"
                               maxlength="72"
                               placeholder="Re-enter your password"
                               autocomplete="new-password"
                               required>
                        <span class="input-group-text">
                            <button type="button"
                                    class="btn btn-link link-secondary p-0 border-0"
                                    data-password-toggle="#confirmPassword"
                                    aria-label="Show password confirmation"
                                    title="Show password">
                                <i class="ti ti-eye icon" aria-hidden="true"></i>
                            </button>
                        </span>
                        <div id="confirmPasswordFeedback" class="invalid-feedback">Please confirm your password.</div>
                    </div>
                </div>

                <div class="form-footer">
                    <button type="submit"
                            class="btn btn-primary w-100"
                            data-loading-text="Creating account...">
                        <i class="ti ti-user-plus icon me-1" aria-hidden="true"></i>
                        Create Student Account
                    </button>
                </div>
            </form>
        </div>
    </div>

    <div class="text-center text-secondary mt-3">
        Already have an account? <a href="login.php">Sign in</a>
    </div>

<?php
// Note: <main> opened above is closed inside includes/footer.php
require_once __DIR__ . '/includes/footer.php';
?>
