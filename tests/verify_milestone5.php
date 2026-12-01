<?php
declare(strict_types=1);

/**
 * Milestone 5 Final QA, Security & Deployment Verification Suite (CLI Only)
 *
 * File: tests/verify_milestone5.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/../config/database.php';

$baseUrl = 'http://localhost/equipment_inventory';
$passed = 0;
$failed = 0;

function checkM5(string $name, bool $condition, string $detail = ''): void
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
 * @return array{status:int, headers:array<string,string>, set_cookies:string[], body:string}
 */
function httpM5(string $method, string $url, array &$cookies, ?array $postFields = null): array
{
    $ch = curl_init($url);
    $respHeaders = [];
    $setCookies = [];

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $headerLine) use (&$respHeaders, &$setCookies, &$cookies): int {
            $len = strlen($headerLine);
            $parts = explode(':', $headerLine, 2);
            if (count($parts) === 2) {
                $name = strtolower(trim($parts[0]));
                $val = trim($parts[1]);
                if ($name === 'set-cookie') {
                    $setCookies[] = $val;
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

    return ['status' => $status, 'headers' => $respHeaders, 'set_cookies' => $setCookies, 'body' => $body];
}

function csrfM5(string $html): string
{
    return preg_match('/name="csrf_token"\s+value="([a-f0-9]{64})"/i', $html, $m) ? $m[1] : '';
}

$maxLogIdBefore = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM activity_logs')->fetchColumn();
$liveUser = 'm5_live_user';
$bfUser = 'm5_bf_user';
$eq1Before = (int) $pdo->query('SELECT available_qty FROM equipment_records WHERE id = 1 LIMIT 1')->fetchColumn();

try {
    echo '=== MILESTONE 5 FINAL QA & SECURITY VERIFICATION ===' . PHP_EOL;

    // 1. Apache .htaccess protection on docs/ and internal files
    $anon = [];
    foreach (['/docs/', '/docs/DEPLOYMENT_GUIDE.md', '/docs/USER_MANUAL.md', '/config/database.php', '/sql/database.sql', '/tests/verify_milestone5.php'] as $path) {
        $r = httpM5('GET', $baseUrl . $path, $anon);
        checkM5("Direct access blocked (HTTP 403): {$path}", $r['status'] === 403, 'HTTP ' . $r['status']);
    }

    // 2. Cookie flags and baseline security headers on login.php
    $cookieJar = [];
    $loginPage = httpM5('GET', $baseUrl . '/login.php', $cookieJar);
    $cookieHeaderJoined = implode(' | ', $loginPage['set_cookies']);
    checkM5(
        'Session cookie includes HttpOnly and SameSite=Lax',
        stripos($cookieHeaderJoined, 'httponly') !== false && stripos($cookieHeaderJoined, 'samesite=lax') !== false
    );
    checkM5(
        'HTTP security headers enforced',
        ($loginPage['headers']['x-frame-options'] ?? '') === 'DENY'
        && ($loginPage['headers']['x-content-type-options'] ?? '') === 'nosniff'
        && ($loginPage['headers']['referrer-policy'] ?? '') === 'strict-origin-when-cross-origin'
    );

    // 3. Create live test user via Admin UI, log them in, and verify active-session invalidation & role sync
    $adminC = [];
    $admGet = httpM5('GET', $baseUrl . '/login.php', $adminC);
    httpM5('POST', $baseUrl . '/login.php', $adminC, [
        'csrf_token' => csrfM5($admGet['body']),
        'username'   => 'admin',
        'password'   => 'Admin@123',
    ]);
    $uPage = httpM5('GET', $baseUrl . '/users.php', $adminC);
    httpM5('POST', $baseUrl . '/users.php', $adminC, [
        'csrf_token' => csrfM5($uPage['body']),
        'action'     => 'create_user',
        'username'   => $liveUser,
        'full_name'  => 'M5 Live Session User',
        'role'       => 'Staff',
    ]);
    $uCreatedPage = httpM5('GET', $baseUrl . '/users.php', $adminC);
    $tempPw = '';
    if (preg_match('/<code[^>]*>([^<]+)<\/code>/', $uCreatedPage['body'], $pm)) {
        $tempPw = html_entity_decode(trim($pm[1]), ENT_QUOTES, 'UTF-8');
    }
    $liveId = (int) $pdo->query("SELECT id FROM admins WHERE username = '{$liveUser}' LIMIT 1")->fetchColumn();
    checkM5('Temporary user created for active-session test', $liveId > 0 && $tempPw !== '');

    // Log in as m5_live_user & satisfy first-login password change
    $liveC = [];
    $lGet = httpM5('GET', $baseUrl . '/login.php', $liveC);
    httpM5('POST', $baseUrl . '/login.php', $liveC, [
        'csrf_token' => csrfM5($lGet['body']),
        'username'   => $liveUser,
        'password'   => $tempPw,
    ]);
    $profGet = httpM5('GET', $baseUrl . '/profile.php', $liveC);
    httpM5('POST', $baseUrl . '/profile.php', $liveC, [
        'csrf_token'       => csrfM5($profGet['body']),
        'action'           => 'change_password',
        'current_password' => $tempPw,
        'new_password'     => 'M5LivePass!2026',
        'confirm_password' => 'M5LivePass!2026',
    ]);
    $staffDash = httpM5('GET', $baseUrl . '/manage_borrowings.php', $liveC);
    checkM5('Live Staff session accesses manage_borrowings.php (200)', $staffDash['status'] === 200);

    // 3a. Admin demotes live user from Staff -> Student while session stays open
    $uPage2 = httpM5('GET', $baseUrl . '/users.php', $adminC);
    httpM5('POST', $baseUrl . '/users.php', $adminC, [
        'csrf_token' => csrfM5($uPage2['body']),
        'action'     => 'edit_user',
        'user_id'    => (string) $liveId,
        'full_name'  => 'M5 Live Session User',
        'role'       => 'Student',
    ]);
    $demotedRes = httpM5('GET', $baseUrl . '/manage_borrowings.php', $liveC);
    checkM5('Active session immediately reflects role demotion (Staff -> Student returns 403)', $demotedRes['status'] === 403, 'HTTP ' . $demotedRes['status']);

    // Verify scan_qr.php hides Edit button for Student but shows for Staff
    $studentScan = httpM5('GET', $baseUrl . '/scan_qr.php?tag=CEI-2026-001', $liveC);
    $staffC = [];
    $sLoginGet = httpM5('GET', $baseUrl . '/login.php', $staffC);
    httpM5('POST', $baseUrl . '/login.php', $staffC, [
        'csrf_token' => csrfM5($sLoginGet['body']),
        'username'   => 'staff',
        'password'   => 'Staff@123',
    ]);
    $staffScan = httpM5('GET', $baseUrl . '/scan_qr.php?tag=CEI-2026-001', $staffC);
    checkM5(
        'scan_qr.php hides Edit button for Student and displays it for Staff',
        $studentScan['status'] === 200
        && strpos($studentScan['body'], 'edit_equipment.php') === false
        && strpos($staffScan['body'], 'edit_equipment.php') !== false
    );

    // 3b. Admin deactivates live user while their session cookie is still active
    $uPage3 = httpM5('GET', $baseUrl . '/users.php', $adminC);
    httpM5('POST', $baseUrl . '/users.php', $adminC, [
        'csrf_token'    => csrfM5($uPage3['body']),
        'action'        => 'toggle_active',
        'user_id'       => (string) $liveId,
        'target_active' => '0',
    ]);
    $kickedRes = httpM5('GET', $baseUrl . '/equipment.php', $liveC);
    checkM5(
        'Deactivated user session immediately forced out on next request (302 -> login.php)',
        $kickedRes['status'] === 302 && ($kickedRes['headers']['location'] ?? '') === 'login.php'
    );
    $afterKickDash = httpM5('GET', $baseUrl . '/dashboard.php', $liveC);
    checkM5('Cleared session stays logged out on follow-up request', $afterKickDash['status'] === 302);

    // 4. Login brute-force throttling (5 failures -> 6th blocked with HTTP 429)
    $bfThrottled = null;
    for ($attempt = 1; $attempt <= 6; $attempt++) {
        $bfCookies = [];
        $bfGet = httpM5('GET', $baseUrl . '/login.php', $bfCookies);
        $res = httpM5('POST', $baseUrl . '/login.php', $bfCookies, [
            'csrf_token' => csrfM5($bfGet['body']),
            'username'   => $bfUser,
            'password'   => 'WrongPassword' . $attempt,
        ]);
        if ($attempt === 6) {
            $bfThrottled = $res;
        }
    }
    $throttledLogged = (int) $pdo->query(
        "SELECT COUNT(*) FROM activity_logs WHERE id > {$maxLogIdBefore} AND action = 'auth.login_throttled' AND actor_username = '{$bfUser}'"
    )->fetchColumn();
    checkM5(
        'Brute-force protection locks after 5 failed attempts (HTTP 429 + audit event)',
        $bfThrottled !== null && $bfThrottled['status'] === 429 && strpos($bfThrottled['body'], 'Too many failed login attempts') !== false && $throttledLogged >= 1
    );

    // 5. DB constraint & transaction rollback integrity
    $constraintRejected = false;
    try {
        $pdo->exec('UPDATE equipment_records SET available_qty = total_qty + 5 WHERE id = 1');
    } catch (PDOException $e) {
        $constraintRejected = true;
    }
    checkM5('Database CHECK constraint prevents available_qty > total_qty', $constraintRejected);

    $pdo->beginTransaction();
    $pdo->exec('UPDATE equipment_records SET available_qty = 0 WHERE id = 1');
    $pdo->rollBack();
    $eq1AfterRollback = (int) $pdo->query('SELECT available_qty FROM equipment_records WHERE id = 1 LIMIT 1')->fetchColumn();
    checkM5('Rolled-back transaction restores exact available_qty', $eq1AfterRollback === $eq1Before);
} finally {
    // Clean up temporary test artifacts without disturbing user data
    $pdo->exec("DELETE FROM activity_logs WHERE id > {$maxLogIdBefore}");
    $delLive = $pdo->prepare('DELETE FROM admins WHERE username = :u');
    $delLive->execute([':u' => $liveUser]);
    $updEq = $pdo->prepare('UPDATE equipment_records SET available_qty = :q WHERE id = 1 LIMIT 1');
    $updEq->execute([':q' => $eq1Before]);
}

echo PHP_EOL . "SUMMARY: {$passed} passed, {$failed} failed." . PHP_EOL;
exit($failed > 0 ? 1 : 0);
