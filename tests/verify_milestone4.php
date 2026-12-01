<?php
declare(strict_types=1);

/**
 * Milestone 4 Administration, Maintenance & Activity Logging Verification Suite (CLI Only)
 *
 * File: tests/verify_milestone4.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/../config/database.php';

$baseUrl = 'http://localhost/equipment_inventory';
$passed = 0;
$failed = 0;

function checkM4(string $name, bool $condition, string $detail = ''): void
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
function httpM4(string $method, string $url, array &$cookies, ?array $postFields = null): array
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

function extractCsrfM4(string $html): string
{
    if (preg_match('/name="csrf_token"\s+value="([a-f0-9]{64})"/i', $html, $m)) {
        return $m[1];
    }
    return '';
}

function loginAsM4(string $baseUrl, string $username, string $password): array
{
    $cookies = [];
    $loginPage = httpM4('GET', $baseUrl . '/login.php', $cookies);
    $csrf = extractCsrfM4($loginPage['body']);
    $res = httpM4('POST', $baseUrl . '/login.php', $cookies, [
        'csrf_token' => $csrf,
        'username'   => $username,
        'password'   => $password,
    ]);
    return ['cookies' => $cookies, 'res' => $res];
}

// Baseline snapshot for cleanup
$maxLogIdBefore = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM activity_logs')->fetchColumn();
$maxMaintIdBefore = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM maintenance_records')->fetchColumn();
$maxReqIdBefore = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM borrowing_requests')->fetchColumn();
$eq1Before = $pdo->query('SELECT available_qty, total_qty FROM equipment_records WHERE id = 1 LIMIT 1')->fetch();
$testUsername = 'm4_test_user';
$secretSamples = [];

try {
    // 1. Direct access guard on includes/audit.php
    $tmpCookies = [];
    $auditDirect = httpM4('GET', $baseUrl . '/includes/audit.php', $tmpCookies);
    checkM4('Direct access to includes/audit.php returns 403', $auditDirect['status'] === 403, 'HTTP ' . $auditDirect['status']);

    // 2. Role-based 403 enforcement
    $staffLogin = loginAsM4($baseUrl, 'staff', 'Staff@123');
    checkM4('Staff login succeeds (302 -> dashboard)', $staffLogin['res']['status'] === 302);
    $staffCookies = $staffLogin['cookies'];

    $staffUsersRes = httpM4('GET', $baseUrl . '/users.php', $staffCookies);
    $staffLogsRes = httpM4('GET', $baseUrl . '/activity_logs.php', $staffCookies);
    $staffMaintRes = httpM4('GET', $baseUrl . '/maintenance.php', $staffCookies);
    checkM4('Staff blocked from users.php with 403', $staffUsersRes['status'] === 403, 'HTTP ' . $staffUsersRes['status']);
    checkM4('Staff blocked from activity_logs.php with 403', $staffLogsRes['status'] === 403, 'HTTP ' . $staffLogsRes['status']);
    checkM4('Staff allowed on maintenance.php with 200', $staffMaintRes['status'] === 200, 'HTTP ' . $staffMaintRes['status']);

    $studentLogin = loginAsM4($baseUrl, 'student', 'Student@123');
    checkM4('Student login succeeds (302 -> dashboard)', $studentLogin['res']['status'] === 302);
    $studentCookies = $studentLogin['cookies'];

    $studentUsersRes = httpM4('GET', $baseUrl . '/users.php', $studentCookies);
    $studentLogsRes = httpM4('GET', $baseUrl . '/activity_logs.php', $studentCookies);
    $studentMaintRes = httpM4('GET', $baseUrl . '/maintenance.php', $studentCookies);
    checkM4('Student blocked from users.php with 403', $studentUsersRes['status'] === 403, 'HTTP ' . $studentUsersRes['status']);
    checkM4('Student blocked from activity_logs.php with 403', $studentLogsRes['status'] === 403, 'HTTP ' . $studentLogsRes['status']);
    checkM4('Student blocked from maintenance.php with 403', $studentMaintRes['status'] === 403, 'HTTP ' . $studentMaintRes['status']);

    // 3. Admin User Management
    $adminLogin = loginAsM4($baseUrl, 'admin', 'Admin@123');
    checkM4('Admin login succeeds', $adminLogin['res']['status'] === 302);
    $adminCookies = $adminLogin['cookies'];

    $usersPage = httpM4('GET', $baseUrl . '/users.php', $adminCookies);
    checkM4('Admin accesses users.php (200)', $usersPage['status'] === 200);
    checkM4('users.php never exposes password hashes', strpos($usersPage['body'], '$2y$') === false);
    $adminCsrf = extractCsrfM4($usersPage['body']);

    // 3a. Create user
    $createRes = httpM4('POST', $baseUrl . '/users.php', $adminCookies, [
        'csrf_token'    => $adminCsrf,
        'action'        => 'create_user',
        'username'      => $testUsername,
        'full_name'     => 'Milestone Four Test User',
        'email'         => 'm4test@example.edu',
        'role'          => 'Student',
        'department_id' => '1',
        'id_number'     => 'M4-100',
    ]);
    checkM4('Create user redirects cleanly', $createRes['status'] === 302);
    $afterCreate = httpM4('GET', $baseUrl . '/users.php', $adminCookies);
    $tempPw1 = '';
    if (preg_match('/<code[^>]*>([^<]+)<\/code>/', $afterCreate['body'], $pm)) {
        $tempPw1 = html_entity_decode(trim($pm[1]), ENT_QUOTES, 'UTF-8');
    }
    checkM4('One-time temporary password displayed once on users.php', $tempPw1 !== '' && strlen($tempPw1) >= 12);
    if ($tempPw1 !== '') {
        $secretSamples[] = $tempPw1;
    }

    // Verify one-time display disappears on refresh
    $afterRefresh = httpM4('GET', $baseUrl . '/users.php', $adminCookies);
    checkM4('Temporary password is NOT shown on subsequent GET', strpos($afterRefresh['body'], $tempPw1) === false);

    $testUserRow = $pdo->prepare('SELECT id, role, is_active, must_change_password FROM admins WHERE username = :u LIMIT 1');
    $testUserRow->execute([':u' => $testUsername]);
    $uRow = $testUserRow->fetch();
    $testUserId = (int) ($uRow['id'] ?? 0);
    checkM4('New user persisted with must_change_password=1', $testUserId > 0 && (int) $uRow['must_change_password'] === 1);

    // 3b. Self-deactivation & self-demotion protection
    $adminId = (int) $pdo->query("SELECT id FROM admins WHERE username = 'admin' LIMIT 1")->fetchColumn();
    $csrfNow = extractCsrfM4($afterRefresh['body']);
    httpM4('POST', $baseUrl . '/users.php', $adminCookies, [
        'csrf_token'    => $csrfNow,
        'action'        => 'toggle_active',
        'user_id'       => (string) $adminId,
        'target_active' => '0',
    ]);
    $adminActiveAfter = (int) $pdo->query("SELECT is_active FROM admins WHERE id = {$adminId}")->fetchColumn();
    checkM4('Self-deactivation blocked', $adminActiveAfter === 1);

    httpM4('POST', $baseUrl . '/users.php', $adminCookies, [
        'csrf_token' => $csrfNow,
        'action'     => 'edit_user',
        'user_id'    => (string) $adminId,
        'full_name'  => 'System Administrator',
        'role'       => 'Staff',
    ]);
    $adminRoleAfter = (string) $pdo->query("SELECT role FROM admins WHERE id = {$adminId}")->fetchColumn();
    checkM4('Self-demotion blocked', $adminRoleAfter === 'Administrator');

    // 3c. Edit, Deactivate, Reactivate test user
    httpM4('POST', $baseUrl . '/users.php', $adminCookies, [
        'csrf_token'    => $csrfNow,
        'action'        => 'edit_user',
        'user_id'       => (string) $testUserId,
        'full_name'     => 'M4 Updated User',
        'email'         => 'm4updated@example.edu',
        'role'          => 'Staff',
        'department_id' => '1',
        'id_number'     => 'M4-200',
    ]);
    $editedRole = (string) $pdo->query("SELECT role FROM admins WHERE id = {$testUserId}")->fetchColumn();
    checkM4('Edit user updates role in DB', $editedRole === 'Staff');

    httpM4('POST', $baseUrl . '/users.php', $adminCookies, [
        'csrf_token'    => $csrfNow,
        'action'        => 'toggle_active',
        'user_id'       => (string) $testUserId,
        'target_active' => '0',
    ]);
    $deactLogin = loginAsM4($baseUrl, $testUsername, $tempPw1);
    checkM4('Deactivated user cannot log in (stays on login.php 200)', $deactLogin['res']['status'] === 200 && strpos($deactLogin['res']['body'], 'deactivated') !== false);

    httpM4('POST', $baseUrl . '/users.php', $adminCookies, [
        'csrf_token'    => $csrfNow,
        'action'        => 'toggle_active',
        'user_id'       => (string) $testUserId,
        'target_active' => '1',
    ]);

    // 4. First-login forced password change
    $firstLogin = loginAsM4($baseUrl, $testUsername, $tempPw1);
    checkM4(
        'First login with temp password redirects to profile.php',
        $firstLogin['res']['status'] === 302 && ($firstLogin['res']['headers']['location'] ?? '') === 'profile.php'
    );
    $uCookies = $firstLogin['cookies'];

    $blockedDash = httpM4('GET', $baseUrl . '/dashboard.php', $uCookies);
    checkM4(
        'User with must_change_password=1 is redirected from dashboard.php to profile.php',
        $blockedDash['status'] === 302 && ($blockedDash['headers']['location'] ?? '') === 'profile.php'
    );

    $profGet = httpM4('GET', $baseUrl . '/profile.php', $uCookies);
    checkM4('profile.php shows Password Change Required warning', strpos($profGet['body'], 'Password Change Required') !== false);
    $profCsrf = extractCsrfM4($profGet['body']);

    $newPw = 'M4NewPass!2026';
    $secretSamples[] = $newPw;
    $pwChangeRes = httpM4('POST', $baseUrl . '/profile.php', $uCookies, [
        'csrf_token'       => $profCsrf,
        'action'           => 'change_password',
        'current_password' => $tempPw1,
        'new_password'     => $newPw,
        'confirm_password' => $newPw,
    ]);
    checkM4('Password change on profile.php redirects cleanly', $pwChangeRes['status'] === 302);
    $mustFlagAfter = (int) $pdo->query("SELECT must_change_password FROM admins WHERE id = {$testUserId}")->fetchColumn();
    checkM4('must_change_password cleared to 0 after change', $mustFlagAfter === 0);

    $allowedDash = httpM4('GET', $baseUrl . '/dashboard.php', $uCookies);
    checkM4('User can access dashboard.php after changing password (200)', $allowedDash['status'] === 200);

    // 4b. Admin password reset sets must_change_password=1 again
    $usersBeforeReset = httpM4('GET', $baseUrl . '/users.php', $adminCookies);
    $resetCsrf = extractCsrfM4($usersBeforeReset['body']);
    httpM4('POST', $baseUrl . '/users.php', $adminCookies, [
        'csrf_token' => $resetCsrf,
        'action'     => 'reset_password',
        'user_id'    => (string) $testUserId,
    ]);
    $afterReset = httpM4('GET', $baseUrl . '/users.php', $adminCookies);
    $tempPw2 = '';
    if (preg_match('/<code[^>]*>([^<]+)<\/code>/', $afterReset['body'], $pm2)) {
        $tempPw2 = html_entity_decode(trim($pm2[1]), ENT_QUOTES, 'UTF-8');
    }
    if ($tempPw2 !== '') {
        $secretSamples[] = $tempPw2;
    }
    $mustFlagReset = (int) $pdo->query("SELECT must_change_password FROM admins WHERE id = {$testUserId}")->fetchColumn();
    checkM4('Admin password reset sets must_change_password=1 and generates new temp password', $mustFlagReset === 1 && $tempPw2 !== '' && $tempPw2 !== $tempPw1);

    // 5. Maintenance Records & Damaged Return Integration
    $subGet = httpM4('GET', $baseUrl . '/submit_borrowing.php', $studentCookies);
    $subCsrf = extractCsrfM4($subGet['body']);
    $today = date('Y-m-d');
    $tomorrow = date('Y-m-d', strtotime('+1 day'));
    httpM4('POST', $baseUrl . '/submit_borrowing.php', $studentCookies, [
        'csrf_token'           => $subCsrf,
        'equipment_id'         => '1',
        'requested_qty'        => '1',
        'purpose'              => 'M4 Maintenance Integration Test',
        'borrow_date'          => $today,
        'expected_return_date' => $tomorrow,
    ]);
    $m4ReqId = (int) $pdo->query("SELECT MAX(id) FROM borrowing_requests WHERE id > {$maxReqIdBefore}")->fetchColumn();
    checkM4('Borrowing request created for M4 return test', $m4ReqId > 0);

    // Approve
    $mgrGet = httpM4('GET', $baseUrl . '/manage_borrowings.php', $staffCookies);
    $mgrCsrf = extractCsrfM4($mgrGet['body']);
    httpM4('POST', $baseUrl . '/manage_borrowings.php', $staffCookies, [
        'csrf_token'     => $mgrCsrf,
        'action'         => 'approve',
        'id'             => (string) $m4ReqId,
        'review_remarks' => 'M4 approved',
    ]);

    // Release
    $relGet = httpM4('GET', $baseUrl . '/release_equipment.php?id=' . $m4ReqId, $staffCookies);
    $relCsrf = extractCsrfM4($relGet['body']);
    httpM4('POST', $baseUrl . '/release_equipment.php?id=' . $m4ReqId, $staffCookies, [
        'csrf_token'      => $relCsrf,
        'id'              => (string) $m4ReqId,
        'qty_released'    => '1',
        'release_remarks' => 'M4 released',
    ]);
    $eq1AfterRelease = (int) $pdo->query('SELECT available_qty FROM equipment_records WHERE id = 1')->fetchColumn();
    checkM4('Release decremented available_qty by 1', $eq1AfterRelease === ((int) $eq1Before['available_qty'] - 1));

    // Return as Damaged
    $retGet = httpM4('GET', $baseUrl . '/returns.php?id=' . $m4ReqId, $staffCookies);
    $retCsrf = extractCsrfM4($retGet['body']);
    httpM4('POST', $baseUrl . '/returns.php?id=' . $m4ReqId, $staffCookies, [
        'csrf_token'       => $retCsrf,
        'id'               => (string) $m4ReqId,
        'qty_returned'     => '1',
        'return_condition' => 'Damaged',
        'return_remarks'   => 'M4 cracked lens',
    ]);
    $eq1AfterDamagedReturn = (int) $pdo->query('SELECT available_qty FROM equipment_records WHERE id = 1')->fetchColumn();
    checkM4('Damaged return did NOT restore available_qty', $eq1AfterDamagedReturn === $eq1AfterRelease);

    $autoMaint = $pdo->query(
        "SELECT id, source, status, affected_qty, borrowing_return_id
         FROM maintenance_records
         WHERE id > {$maxMaintIdBefore} AND equipment_id = 1
         ORDER BY id DESC LIMIT 1"
    )->fetch();
    checkM4(
        'Damaged return auto-created Open maintenance record linked to return',
        $autoMaint && $autoMaint['source'] === 'Damaged Return' && $autoMaint['status'] === 'Open' && (int) $autoMaint['borrowing_return_id'] > 0
    );

    // Manual maintenance create & update lifecycle
    $maintGet = httpM4('GET', $baseUrl . '/maintenance.php', $staffCookies);
    $maintCsrf = extractCsrfM4($maintGet['body']);
    httpM4('POST', $baseUrl . '/maintenance.php', $staffCookies, [
        'csrf_token'        => $maintCsrf,
        'action'            => 'create_maintenance',
        'equipment_id'      => '1',
        'source'            => 'Manual Inspection',
        'affected_qty'      => '1',
        'assigned_to'       => (string) $adminId,
        'issue_description' => 'M4 routine calibration check',
    ]);
    $manualMaintId = (int) $pdo->query("SELECT MAX(id) FROM maintenance_records WHERE id > {$maxMaintIdBefore}")->fetchColumn();
    checkM4('Manual maintenance record created', $manualMaintId > (int) ($autoMaint['id'] ?? 0));

    $maintGet2 = httpM4('GET', $baseUrl . '/maintenance.php', $staffCookies);
    $maintCsrf2 = extractCsrfM4($maintGet2['body']);
    httpM4('POST', $baseUrl . '/maintenance.php', $staffCookies, [
        'csrf_token'       => $maintCsrf2,
        'action'           => 'update_maintenance',
        'record_id'        => (string) $manualMaintId,
        'status'           => 'Resolved',
        'assigned_to'      => (string) $adminId,
        'resolution_notes' => 'M4 calibrated and verified',
    ]);
    $resolvedRow = $pdo->query("SELECT status, resolved_by, resolved_at FROM maintenance_records WHERE id = {$manualMaintId}")->fetch();
    $eq1AfterResolve = (int) $pdo->query('SELECT available_qty FROM equipment_records WHERE id = 1')->fetchColumn();
    checkM4(
        'Maintenance Resolved sets resolved_by/resolved_at and preserves available_qty',
        $resolvedRow && $resolvedRow['status'] === 'Resolved' && (int) $resolvedRow['resolved_by'] > 0 && $resolvedRow['resolved_at'] !== null && $eq1AfterResolve === $eq1AfterDamagedReturn
    );

    // 6. Activity Logs & Secret Redaction
    $logsRes = httpM4('GET', $baseUrl . '/activity_logs.php?entity_type=maintenance', $adminCookies);
    checkM4('Admin accesses activity_logs.php with filter (200)', $logsRes['status'] === 200 && strpos($logsRes['body'], 'maintenance.resolved') !== false);

    $recentActions = $pdo->query("SELECT DISTINCT action FROM activity_logs WHERE id > {$maxLogIdBefore}")->fetchAll(PDO::FETCH_COLUMN);
    $expectedActions = [
        'auth.login_success',
        'user.created',
        'user.updated',
        'user.deactivated',
        'user.activated',
        'user.password_reset',
        'auth.password_changed',
        'borrowing.submitted',
        'borrowing.approved',
        'borrowing.released',
        'borrowing.returned',
        'maintenance.auto_created',
        'maintenance.created',
        'maintenance.resolved',
    ];
    $missingActions = array_diff($expectedActions, $recentActions);
    checkM4('All expected Milestone 4 audit actions recorded', empty($missingActions), empty($missingActions) ? '14/14 present' : 'Missing: ' . implode(', ', $missingActions));

    // Ensure no passwords or hashes leaked into activity_logs
    $allDetails = $pdo->query("SELECT details FROM activity_logs WHERE id > {$maxLogIdBefore}")->fetchAll(PDO::FETCH_COLUMN);
    $joinedDetails = implode("\n", $allDetails);
    $leaked = strpos($joinedDetails, '$2y$') !== false;
    foreach ($secretSamples as $sec) {
        if ($sec !== '' && strpos($joinedDetails, $sec) !== false) {
            $leaked = true;
        }
    }
    checkM4('No passwords or hashes leaked into activity_logs', !$leaked);
} finally {
    // Restore baseline DB state
    $pdo->exec("DELETE FROM maintenance_records WHERE id > {$maxMaintIdBefore}");
    $pdo->exec("DELETE FROM borrowing_returns WHERE borrowing_request_id > {$maxReqIdBefore}");
    $pdo->exec("DELETE FROM borrowing_releases WHERE borrowing_request_id > {$maxReqIdBefore}");
    $pdo->exec("DELETE FROM borrowing_requests WHERE id > {$maxReqIdBefore}");
    $pdo->exec("DELETE FROM activity_logs WHERE id > {$maxLogIdBefore}");
    if ($eq1Before) {
        $restoreEq = $pdo->prepare('UPDATE equipment_records SET available_qty = :avail WHERE id = 1 LIMIT 1');
        $restoreEq->execute([':avail' => (int) $eq1Before['available_qty']]);
    }
    $delUser = $pdo->prepare('DELETE FROM admins WHERE username = :u');
    $delUser->execute([':u' => $testUsername]);
}

echo PHP_EOL . "Summary: {$passed} passed, {$failed} failed." . PHP_EOL;
exit($failed > 0 ? 1 : 0);
