<?php
declare(strict_types=1);

/**
 * Public User Account Registration Verification Suite (CLI Only)
 *
 * File: tests/verify_registration.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/../config/database.php';

$baseUrl = 'http://localhost/equipment_inventory';
$passed = 0;
$failed = 0;

function checkReg(string $name, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$name}" . ($detail !== '' ? " ({$detail})" : '') . PHP_EOL;
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail !== '' ? " ({$detail})" : '') . PHP_EOL;
    }
}

/**
 * @param array<string,string> $cookies
 * @param array<string,string>|null $postFields
 * @return array{status:int, headers:array<string,string>, body:string}
 */
function httpReg(string $method, string $url, array &$cookies, ?array $postFields = null): array
{
    $ch = curl_init($url);
    $respHeaders = [];

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $headerLine) use (&$respHeaders, &$cookies): int {
            $len = strlen($headerLine);
            $parts = explode(':', $headerLine, 2);
            if (count($parts) === 2) {
                $name = strtolower(trim($parts[0]));
                $val = trim($parts[1]);
                if ($name === 'set-cookie') {
                    $cookiePair = explode(';', $val, 2)[0];
                    $kv = explode('=', $cookiePair, 2);
                    if (count($kv) === 2) {
                        if ($kv[1] === '' || stripos($val, 'Max-Age=0') !== false || stripos($val, 'expires=Thu, 01 Jan 1970') !== false) {
                            unset($cookies[trim($kv[0])]);
                        } else {
                            $cookies[trim($kv[0])] = trim($kv[1]);
                        }
                    }
                } else {
                    $respHeaders[$name] = $val;
                }
            }
            return $len;
        },
    ]);

    if (!empty($cookies)) {
        $pairs = [];
        foreach ($cookies as $k => $v) {
            $pairs[] = $k . '=' . $v;
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Cookie: ' . implode('; ', $pairs)]);
    }

    if ($method === 'POST' && $postFields !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields));
    }

    $body = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return ['status' => $status, 'headers' => $respHeaders, 'body' => $body];
}

function csrfReg(string $html): string
{
    return preg_match('/name="csrf_token"\s+value="([a-f0-9]{64})"/i', $html, $m) ? $m[1] : '';
}

$maxLogIdBefore = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM activity_logs')->fetchColumn();
$userCountBefore = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
$regUsername = 'reg.test.student';
$regEmail = 'reg.test.student@college.edu';
$regIdNumber = 'STU-REG-9001';
$regPassword = 'RegPassword!2026';

try {
    echo '=== USER ACCOUNT REGISTRATION VERIFICATION ===' . PHP_EOL;

    // 1. UI & Navigation links between login.php and register.php
    $anonCookies = [];
    $loginGet = httpReg('GET', $baseUrl . '/login.php', $anonCookies);
    checkReg(
        'login.php renders link to register.php and password toggle',
        $loginGet['status'] === 200
        && strpos($loginGet['body'], 'href="register.php"') !== false
        && strpos($loginGet['body'], 'data-password-toggle="#password"') !== false
    );

    $regGet = httpReg('GET', $baseUrl . '/register.php', $anonCookies);
    checkReg(
        'register.php renders Tabler card, password toggles, loading attribute, and login link',
        $regGet['status'] === 200
        && strpos($regGet['body'], 'card card-md') !== false
        && strpos($regGet['body'], 'data-password-toggle="#newPassword"') !== false
        && strpos($regGet['body'], 'data-password-toggle="#confirmPassword"') !== false
        && strpos($regGet['body'], 'data-loading-text="Creating account..."') !== false
        && strpos($regGet['body'], 'href="login.php"') !== false
    );

    // 2. Missing CSRF rejected with HTTP 403
    $noCsrfCookies = [];
    $noCsrfRes = httpReg('POST', $baseUrl . '/register.php', $noCsrfCookies, [
        'full_name'        => 'CSRF Test',
        'id_number'        => 'STU-CSRF-01',
        'email'            => 'csrf@college.edu',
        'username'         => 'csrftest',
        'password'         => 'ValidPass123!',
        'confirm_password' => 'ValidPass123!',
    ]);
    checkReg('Missing CSRF token rejected on POST /register.php (HTTP 403)', $noCsrfRes['status'] === 403, 'HTTP ' . $noCsrfRes['status']);

    // 3. Server-side validation of invalid inputs
    $regCsrf = csrfReg($regGet['body']);
    $invalidRes = httpReg('POST', $baseUrl . '/register.php', $anonCookies, [
        'csrf_token'       => $regCsrf,
        'full_name'        => '',
        'id_number'        => 'bad id!',
        'email'            => 'not-an-email',
        'username'         => 'bad user!',
        'password'         => 'short',
        'confirm_password' => 'mismatch',
    ]);
    checkReg(
        'Rejects empty name, invalid ID, invalid email, invalid username, short password, and mismatch',
        $invalidRes['status'] === 200
        && strpos($invalidRes['body'], 'Full name is required.') !== false
        && strpos($invalidRes['body'], 'Student or employee ID must be') !== false
        && strpos($invalidRes['body'], 'Please enter a valid email address') !== false
        && strpos($invalidRes['body'], 'Username must be 3') !== false
        && strpos($invalidRes['body'], 'Password must be at least 8 characters.') !== false
        && strpos($invalidRes['body'], 'Password and confirmation do not match.') !== false
    );

    // 4. Successful registration + mass-assignment / role-tampering protection
    $regSuccess = httpReg('POST', $baseUrl . '/register.php', $anonCookies, [
        'csrf_token'       => csrfReg($invalidRes['body']),
        'full_name'        => 'Registered Test Student',
        'id_number'        => 'stu-reg-9001',
        'email'            => 'REG.TEST.STUDENT@COLLEGE.EDU',
        'username'         => $regUsername,
        'password'         => $regPassword,
        'confirm_password' => $regPassword,
        'role'             => 'Administrator', // Tampered browser field — must be ignored!
        'is_active'        => '1',
    ]);
    checkReg(
        'Valid registration redirects to login.php (302)',
        $regSuccess['status'] === 302 && ($regSuccess['headers']['location'] ?? '') === 'login.php'
    );

    $loginAfterReg = httpReg('GET', $baseUrl . '/login.php', $anonCookies);
    checkReg(
        'Redirected login.php displays registration success flash message',
        $loginAfterReg['status'] === 200 && strpos($loginAfterReg['body'], 'created successfully') !== false
    );

    $stmt = $pdo->prepare('SELECT * FROM admins WHERE username = :u LIMIT 1');
    $stmt->execute([':u' => $regUsername]);
    $createdUser = $stmt->fetch();

    checkReg(
        'Account persisted with role=Student despite tampered POST role=Administrator',
        $createdUser !== false && (string) $createdUser['role'] === 'Student',
        'role=' . ($createdUser['role'] ?? 'none')
    );
    checkReg(
        'Password securely hashed with password_hash() and verifies via password_verify()',
        $createdUser !== false
        && str_starts_with((string) $createdUser['password_hash'], '$2y$')
        && (string) $createdUser['password_hash'] !== $regPassword
        && password_verify($regPassword, (string) $createdUser['password_hash'])
    );
    checkReg(
        'Email normalized lowercase, ID normalized uppercase, is_active=1, must_change_password=0',
        $createdUser !== false
        && (string) $createdUser['email'] === $regEmail
        && (string) $createdUser['id_number'] === $regIdNumber
        && (int) $createdUser['is_active'] === 1
        && (int) $createdUser['must_change_password'] === 0
    );

    // Audit log check & secret redaction
    $auditRow = $pdo->query("SELECT action, actor_role, details FROM activity_logs WHERE id > {$maxLogIdBefore} AND action = 'auth.registered' LIMIT 1")->fetch();
    checkReg(
        'Registration recorded in activity_logs without exposing password',
        $auditRow !== false
        && (string) $auditRow['actor_role'] === 'Student'
        && strpos((string) $auditRow['details'], $regPassword) === false
    );

    // 5. Duplicate username, email, and ID number rejections (server validation + DB UNIQUE constraints)
    $dupCookies = [];
    $dupForm = httpReg('GET', $baseUrl . '/register.php', $dupCookies);
    $dupRes = httpReg('POST', $baseUrl . '/register.php', $dupCookies, [
        'csrf_token'       => csrfReg($dupForm['body']),
        'full_name'        => 'Duplicate Attempt',
        'id_number'        => $regIdNumber,
        'email'            => $regEmail,
        'username'         => $regUsername,
        'password'         => 'AnotherValid123!',
        'confirm_password' => 'AnotherValid123!',
    ]);
    checkReg(
        'Server validation rejects duplicate username, duplicate email, and duplicate ID number',
        $dupRes['status'] === 200
        && strpos($dupRes['body'], 'That username is already taken.') !== false
        && strpos($dupRes['body'], 'An account with that email address already exists.') !== false
        && strpos($dupRes['body'], 'An account with that Student or Employee ID already exists.') !== false
    );

    $dbEmailUniqueEnforced = false;
    try {
        $ins = $pdo->prepare("INSERT INTO admins (username, full_name, email, role, id_number, password_hash) VALUES ('unique_u_test', 'Test', :email, 'Student', 'STU-UNIQ-999', :pw)");
        $ins->execute([':email' => $regEmail, ':pw' => password_hash('Test12345!', PASSWORD_DEFAULT)]);
    } catch (PDOException $e) {
        $dbEmailUniqueEnforced = ($e->getCode() === '23000');
    }
    $dbIdUniqueEnforced = false;
    try {
        $ins2 = $pdo->prepare("INSERT INTO admins (username, full_name, email, role, id_number, password_hash) VALUES ('unique_u_test2', 'Test', 'uniq999@college.edu', 'Student', :idn, :pw)");
        $ins2->execute([':idn' => $regIdNumber, ':pw' => password_hash('Test12345!', PASSWORD_DEFAULT)]);
    } catch (PDOException $e) {
        $dbIdUniqueEnforced = ($e->getCode() === '23000');
    }
    checkReg('MariaDB UNIQUE constraints enforce email and id_number uniqueness', $dbEmailUniqueEnforced && $dbIdUniqueEnforced);

    // 6. Login, authenticated redirect on register.php, Student RBAC, and inactive account block
    $stuCookies = [];
    $stuLoginGet = httpReg('GET', $baseUrl . '/login.php', $stuCookies);
    $stuLoginPost = httpReg('POST', $baseUrl . '/login.php', $stuCookies, [
        'csrf_token' => csrfReg($stuLoginGet['body']),
        'username'   => $regUsername,
        'password'   => $regPassword,
    ]);
    checkReg(
        'Newly registered Student logs in cleanly (302 -> dashboard.php)',
        $stuLoginPost['status'] === 302 && ($stuLoginPost['headers']['location'] ?? '') === 'dashboard.php'
    );

    $regWhileLoggedIn = httpReg('GET', $baseUrl . '/register.php', $stuCookies);
    checkReg(
        'Authenticated user visiting register.php redirects to dashboard.php',
        $regWhileLoggedIn['status'] === 302 && ($regWhileLoggedIn['headers']['location'] ?? '') === 'dashboard.php'
    );

    $dashRes = httpReg('GET', $baseUrl . '/dashboard.php', $stuCookies);
    $eqRes = httpReg('GET', $baseUrl . '/equipment.php', $stuCookies);
    $borrowRes = httpReg('GET', $baseUrl . '/submit_borrowing.php', $stuCookies);
    $usersForbidden = httpReg('GET', $baseUrl . '/users.php', $stuCookies);
    $maintForbidden = httpReg('GET', $baseUrl . '/maintenance.php', $stuCookies);
    $manageForbidden = httpReg('GET', $baseUrl . '/manage_borrowings.php', $stuCookies);
    checkReg(
        'Registered Student accesses Student pages (200) and receives HTTP 403 on Staff/Admin pages',
        $dashRes['status'] === 200
        && $eqRes['status'] === 200
        && $borrowRes['status'] === 200
        && $usersForbidden['status'] === 403
        && $maintForbidden['status'] === 403
        && $manageForbidden['status'] === 403
    );

    // Deactivate account and verify protected pages + login are blocked
    $deactStmt = $pdo->prepare('UPDATE admins SET is_active = 0 WHERE username = :u');
    $deactStmt->execute([':u' => $regUsername]);

    $blockedProtected = httpReg('GET', $baseUrl . '/equipment.php', $stuCookies);
    $blockedLoginCookies = [];
    $blGet = httpReg('GET', $baseUrl . '/login.php', $blockedLoginCookies);
    $blPost = httpReg('POST', $baseUrl . '/login.php', $blockedLoginCookies, [
        'csrf_token' => csrfReg($blGet['body']),
        'username'   => $regUsername,
        'password'   => $regPassword,
    ]);
    checkReg(
        'Inactive account immediately kicked from protected pages (302 -> login.php) and blocked at login',
        $blockedProtected['status'] === 302
        && ($blockedProtected['headers']['location'] ?? '') === 'login.php'
        && $blPost['status'] === 200
        && strpos($blPost['body'], 'deactivated') !== false
    );
} finally {
    $pdo->exec("DELETE FROM activity_logs WHERE id > {$maxLogIdBefore}");
    $del = $pdo->prepare('DELETE FROM admins WHERE username IN (:u1, :u2, :u3)');
    $del->execute([
        ':u1' => $regUsername,
        ':u2' => 'unique_u_test',
        ':u3' => 'unique_u_test2',
    ]);
}

$userCountAfter = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
checkReg('Existing accounts preserved cleanly after test cleanup', $userCountAfter === $userCountBefore, "accounts={$userCountAfter}");

echo PHP_EOL . "SUMMARY: {$passed} passed, {$failed} failed." . PHP_EOL;
exit($failed > 0 ? 1 : 0);
