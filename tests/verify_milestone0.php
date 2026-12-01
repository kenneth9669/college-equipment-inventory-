<?php
declare(strict_types=1);

/**
 * Milestone 0 Automated Verification Suite (CLI Only)
 *
 * File: tests/verify_milestone0.php
 * Exercises live Apache HTTP endpoints, `.htaccess` direct-access blocks,
 * security headers, HTML structure, CSRF enforcement, session regeneration,
 * POST logout, reversible CRUD, category FK restrictions, QR lookup,
 * reports, and profile/password management against `http://localhost/equipment_inventory`.
 *
 * Run with: C:\xampp\php\php.exe tests\verify_milestone0.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/../config/database.php';

$baseUrl = 'http://localhost/equipment_inventory';
$passed = 0;
$failed = 0;

function recordResult(string $name, bool $condition, string $detail = ''): void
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
 * Simple stateful HTTP client using PHP cURL with an in-memory cookie jar.
 *
 * @param array<string,string> $cookies
 * @param array<string,string>|null $postFields
 * @return array{status:int, headers:array<string,string>, body:string, cookies:array<string,string>}
 */
function httpRequest(
    string $method,
    string $url,
    array &$cookies,
    ?array $postFields = null
): array {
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
                            unset($cookies[$kv[0]]);
                        } else {
                            $cookies[$kv[0]] = $kv[1];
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
            $pairs[] = "{$k}={$v}";
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Cookie: ' . implode('; ', $pairs)]);
    }

    if ($postFields !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postFields));
    }

    $body = (string) curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'status'  => $status,
        'headers' => $respHeaders,
        'body'    => $body,
        'cookies' => $cookies,
    ];
}

function extractCsrf(string $html): string
{
    if (preg_match('/name="csrf_token"\s+value="([a-f0-9]{64})"/i', $html, $m)) {
        return $m[1];
    }
    return '';
}

echo "=== MILESTONE 0 AUTOMATED VERIFICATION ===" . PHP_EOL;

// 1. Database baseline check
$eqCountBefore = (int) $pdo->query('SELECT COUNT(*) FROM equipment_records')->fetchColumn();
$catCountBefore = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
$adminCount = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
recordResult('DB connectivity & baseline counts', $adminCount >= 1 && $catCountBefore === 5 && $eqCountBefore === 5, "accounts={$adminCount}, cats={$catCountBefore}, eq={$eqCountBefore}");

// 2. Direct-access protection checks (.htaccess)
$emptyCookies = [];
$blockedPaths = [
    '/sql/database.sql',
    '/config/database.php',
    '/config/database.local.example.php',
    '/includes/auth.php',
    '/includes/helpers.php',
    '/.git/HEAD',
    '/.htaccess',
    '/.gitignore',
    '/PROJECT_DOCUMENTATION.md',
    '/CURRENT_STATUS.md',
    '/Create-Presentation.ps1',
    '/College_Equipment_Inventory_Presentation.pptx',
    '/tests/verify_milestone0.php',
    '/assets/',
];

foreach ($blockedPaths as $path) {
    $c = [];
    $res = httpRequest('GET', $baseUrl . $path, $c);
    recordResult("Direct HTTP access blocked: {$path}", $res['status'] === 403, "HTTP {$res['status']}");
}

// 3. Static assets remain accessible
$c = [];
$cssRes = httpRequest('GET', $baseUrl . '/assets/css/style.css', $c);
$jsRes = httpRequest('GET', $baseUrl . '/assets/js/app.js', $c);
recordResult('Static CSS & JS remain accessible', $cssRes['status'] === 200 && $jsRes['status'] === 200, "css={$cssRes['status']}, js={$jsRes['status']}");

// 4. Unauthenticated redirect checks
$protectedPages = [
    '/dashboard.php',
    '/equipment.php',
    '/add_equipment.php',
    '/view_equipment.php?id=1',
    '/edit_equipment.php?id=1',
    '/delete_equipment.php?id=1',
    '/categories.php',
    '/reports.php',
    '/scan_qr.php',
    '/profile.php',
];
foreach ($protectedPages as $page) {
    $c = [];
    $res = httpRequest('GET', $baseUrl . $page, $c);
    $loc = $res['headers']['location'] ?? '';
    recordResult("Unauthenticated redirect: {$page}", $res['status'] === 302 && stripos($loc, 'login.php') !== false, "HTTP {$res['status']} -> {$loc}");
}

// 5. Login page HTML structure & security headers
$cookies = [];
$loginGet = httpRequest('GET', $baseUrl . '/login.php', $cookies);
$openMainCount = preg_match_all('/<main\b/i', $loginGet['body']);
$closeMainCount = preg_match_all('/<\/main>/i', $loginGet['body']);
recordResult('Login page balanced <main> tag', $loginGet['status'] === 200 && $openMainCount === 1 && $closeMainCount === 1, "open={$openMainCount}, close={$closeMainCount}");
recordResult(
    'HTTP security headers present',
    strtolower($loginGet['headers']['x-frame-options'] ?? '') === 'deny'
    && strtolower($loginGet['headers']['x-content-type-options'] ?? '') === 'nosniff'
    && strtolower($loginGet['headers']['referrer-policy'] ?? '') === 'strict-origin-when-cross-origin',
    json_encode([
        'xfo' => $loginGet['headers']['x-frame-options'] ?? '',
        'xcto' => $loginGet['headers']['x-content-type-options'] ?? '',
        'rp' => $loginGet['headers']['referrer-policy'] ?? '',
    ])
);

$preLoginSessionId = $cookies['PHPSESSID'] ?? '';
$preLoginCsrf = extractCsrf($loginGet['body']);

// 6. SQL injection / invalid login rejected
$badLogin = httpRequest('POST', $baseUrl . '/login.php', $cookies, [
    'csrf_token' => $preLoginCsrf,
    'username'   => "' OR '1'='1' -- ",
    'password'   => "' OR '1'='1' -- ",
]);
recordResult('SQLi login attempt rejected', $badLogin['status'] === 200 && strpos($badLogin['body'], 'Invalid username or password.') !== false);

// 7. Valid login + session ID regeneration + CSRF rotation
$goodLogin = httpRequest('POST', $baseUrl . '/login.php', $cookies, [
    'csrf_token' => $preLoginCsrf,
    'username'   => 'admin',
    'password'   => 'Admin@123',
]);
$postLoginSessionId = $cookies['PHPSESSID'] ?? '';
recordResult('Valid login redirects to dashboard & regenerates session ID', $goodLogin['status'] === 302 && $postLoginSessionId !== '' && $postLoginSessionId !== $preLoginSessionId);

$dashRes = httpRequest('GET', $baseUrl . '/dashboard.php', $cookies);
$postLoginCsrf = extractCsrf($dashRes['body']);
recordResult('Dashboard loads & rotates CSRF token on login', $dashRes['status'] === 200 && $postLoginCsrf !== '' && $postLoginCsrf !== $preLoginCsrf);
recordResult(
    'Desktop duplicate nav fixed & Tabler layout-fluid shell active',
    strpos($dashRes['body'], '<body class="layout-fluid">') !== false
    && strpos($dashRes['body'], 'class="navbar navbar-vertical navbar-expand-lg d-print-none" data-bs-theme="dark"') !== false
    && strpos($dashRes['body'], '<form method="POST" action="logout.php"') !== false
);

// Verify balanced <main> tags and validation attributes across all authenticated pages
$authHtmlPages = [
    '/dashboard.php',
    '/equipment.php',
    '/add_equipment.php',
    '/view_equipment.php?id=1',
    '/edit_equipment.php?id=1',
    '/delete_equipment.php?id=1',
    '/categories.php',
    '/reports.php',
    '/scan_qr.php',
    '/profile.php',
];
foreach ($authHtmlPages as $p) {
    $pageRes = httpRequest('GET', $baseUrl . $p, $cookies);
    $oMain = preg_match_all('/<main\b/i', $pageRes['body']);
    $cMain = preg_match_all('/<\/main>/i', $pageRes['body']);
    recordResult("Authenticated page HTTP 200 & balanced <main>: {$p}", $pageRes['status'] === 200 && $oMain === 1 && $cMain === 1, "open={$oMain}, close={$cMain}");
}

$addFormHtml = httpRequest('GET', $baseUrl . '/add_equipment.php', $cookies)['body'];
$editFormHtml = httpRequest('GET', $baseUrl . '/edit_equipment.php?id=1', $cookies)['body'];
$scanFormHtml = httpRequest('GET', $baseUrl . '/scan_qr.php', $cookies)['body'];
$profFormHtml = httpRequest('GET', $baseUrl . '/profile.php', $cookies)['body'];
recordResult(
    'Client-side validation attributes present (asset_tag pattern & confirmPasswordFeedback)',
    strpos($addFormHtml, 'pattern="[A-Za-z0-9\-_]+"') !== false
    && strpos($editFormHtml, 'pattern="[A-Za-z0-9\-_]+"') !== false
    && strpos($scanFormHtml, 'pattern="[A-Za-z0-9\-_]+"') !== false
    && strpos($profFormHtml, 'id="confirmPasswordFeedback"') !== false
);

// 8. CSRF enforcement on POST endpoints (missing token -> HTTP 403)
foreach (['/add_equipment.php', '/categories.php', '/profile.php', '/logout.php'] as $postTarget) {
    $csrfFail = httpRequest('POST', $baseUrl . $postTarget, $cookies, ['dummy' => '1']);
    recordResult("Missing CSRF rejected on POST {$postTarget}", $csrfFail['status'] === 403, "HTTP {$csrfFail['status']}");
}

// 9. GET logout rejected (HTTP 405) and session stays active
$getLogout = httpRequest('GET', $baseUrl . '/logout.php', $cookies);
$stillLoggedIn = httpRequest('GET', $baseUrl . '/dashboard.php', $cookies);
recordResult('GET logout rejected (HTTP 405) & session preserved', $getLogout['status'] === 405 && $stillLoggedIn['status'] === 200, "logout={$getLogout['status']}, dash={$stillLoggedIn['status']}");

// 10. Reversible Equipment CRUD + QR + Category-Name Search + Soft Archive
$addRes = httpRequest('POST', $baseUrl . '/add_equipment.php', $cookies, [
    'csrf_token'       => $postLoginCsrf,
    'asset_tag'        => 'M0-VERIFY-001',
    'name'             => 'Milestone Zero Test Multimeter',
    'category_id'      => '4',
    'department_id'    => '4',
    'location_id'      => '4',
    'serial_number'    => 'SN-M0-999',
    'total_qty'        => '2',
    'available_qty'    => '1',
    'condition_status' => 'Good',
    'notes'            => 'Automated reversible test item.',
]);
$viewLoc = $addRes['headers']['location'] ?? '';
preg_match('/id=(\d+)/', $viewLoc, $idMatch);
$newEqId = isset($idMatch[1]) ? (int) $idMatch[1] : 0;
recordResult('Create equipment record', $addRes['status'] === 302 && $newEqId > 0, "id={$newEqId}");

$viewRes = httpRequest('GET', $baseUrl . '/view_equipment.php?id=' . $newEqId, $cookies);
$hasQrUrl = strpos($viewRes['body'], 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&amp;data=M0-VERIFY-001') !== false;
recordResult('View equipment & QRServer label URL', $viewRes['status'] === 200 && $hasQrUrl);

$editRes = httpRequest('POST', $baseUrl . '/edit_equipment.php?id=' . $newEqId, $cookies, [
    'csrf_token'       => $postLoginCsrf,
    'asset_tag'        => 'M0-VERIFY-001',
    'name'             => 'Milestone Zero Test Multimeter Updated',
    'category_id'      => '4',
    'department_id'    => '4',
    'location_id'      => '4',
    'serial_number'    => 'SN-M0-999-UPD',
    'total_qty'        => '2',
    'available_qty'    => '1',
    'condition_status' => 'Fair',
    'notes'            => 'Updated note.',
]);
recordResult('Edit equipment record', $editRes['status'] === 302);

// Search by category name on server (synchronized in equipment.php)
$searchCatRes = httpRequest('GET', $baseUrl . '/equipment.php?search=Laboratory+Instruments&condition=Fair', $cookies);
recordResult('Server search + condition filter synchronized (matches category name)', $searchCatRes['status'] === 200 && strpos($searchCatRes['body'], 'M0-VERIFY-001') !== false);

// QR manual lookup (found & not found)
$qrFound = httpRequest('GET', $baseUrl . '/scan_qr.php?tag=M0-VERIFY-001', $cookies);
$qrMissing = httpRequest('GET', $baseUrl . '/scan_qr.php?tag=DOES-NOT-EXIST-999', $cookies);
recordResult('QR tag lookup (found & missing states)', strpos($qrFound['body'], 'Equipment Found') !== false && strpos($qrMissing['body'], 'No equipment record found') !== false);

// Archive temporary equipment via delete_equipment.php, verify active count restored, then clean up test row
$delRes = httpRequest('POST', $baseUrl . '/delete_equipment.php?id=' . $newEqId, $cookies, [
    'csrf_token' => $postLoginCsrf,
    'id'         => (string) $newEqId,
]);
$activeCountAfter = (int) $pdo->query('SELECT COUNT(*) FROM equipment_records WHERE archived_at IS NULL')->fetchColumn();
$pdo->prepare('DELETE FROM equipment_records WHERE id = :id')->execute([':id' => $newEqId]);
recordResult('Archive temporary equipment & restore active count', $delRes['status'] === 302 && $activeCountAfter === $eqCountBefore, "active={$activeCountAfter}");

// 11. Reversible Category CRUD + FK Delete Restriction
$catCreate = httpRequest('POST', $baseUrl . '/categories.php', $cookies, [
    'csrf_token'  => $postLoginCsrf,
    'action'      => 'create',
    'name'        => 'M0 Temporary Category',
    'description' => 'Created by automated test',
]);
$tempCatId = (int) $pdo->query("SELECT id FROM categories WHERE name = 'M0 Temporary Category'")->fetchColumn();
recordResult('Create category', $catCreate['status'] === 302 && $tempCatId > 0, "id={$tempCatId}");

$catUpdate = httpRequest('POST', $baseUrl . '/categories.php', $cookies, [
    'csrf_token'  => $postLoginCsrf,
    'action'      => 'update',
    'id'          => (string) $tempCatId,
    'name'        => 'M0 Temporary Category Edited',
    'description' => 'Updated description',
]);
recordResult('Update category', $catUpdate['status'] === 302);

$catInUseDel = httpRequest('POST', $baseUrl . '/categories.php', $cookies, [
    'csrf_token' => $postLoginCsrf,
    'action'     => 'delete',
    'id'         => '1',
]);
recordResult('In-use category deletion blocked', $catInUseDel['status'] === 200 && strpos($catInUseDel['body'], 'equipment record(s) still belong') !== false);

$catDel = httpRequest('POST', $baseUrl . '/categories.php', $cookies, [
    'csrf_token' => $postLoginCsrf,
    'action'     => 'delete',
    'id'         => (string) $tempCatId,
]);
$catCountAfter = (int) $pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
recordResult('Delete empty category & restore count', $catDel['status'] === 302 && $catCountAfter === $catCountBefore, "count={$catCountAfter}");

// 12. Reports page check (no inline <style media="print">, HTTP 200)
$repRes = httpRequest('GET', $baseUrl . '/reports.php', $cookies);
recordResult('Reports page renders & inline print style removed', $repRes['status'] === 200 && stripos($repRes['body'], '<style media="print">') === false && strpos($repRes['body'], 'Digital Oscilloscope DS1054Z') !== false);

// 13. Reversible Profile & Password Change + Session Regeneration on Password Change
$origProfile = $pdo->query('SELECT full_name, email, password_hash FROM admins WHERE id = 1')->fetch();
$badEmailRes = httpRequest('POST', $baseUrl . '/profile.php', $cookies, [
    'csrf_token' => $postLoginCsrf,
    'action'     => 'update_profile',
    'full_name'  => 'System Administrator',
    'email'      => 'not-an-email',
]);
recordResult('Profile rejects invalid email', $badEmailRes['status'] === 200 && strpos($badEmailRes['body'], 'valid email address') !== false);

$updProfile = httpRequest('POST', $baseUrl . '/profile.php', $cookies, [
    'csrf_token' => $postLoginCsrf,
    'action'     => 'update_profile',
    'full_name'  => 'M0 Verified Admin',
    'email'      => 'verified.admin@college.edu',
]);
$restoreProfile = httpRequest('POST', $baseUrl . '/profile.php', $cookies, [
    'csrf_token' => $postLoginCsrf,
    'action'     => 'update_profile',
    'full_name'  => (string) $origProfile['full_name'],
    'email'      => (string) $origProfile['email'],
]);
recordResult('Profile update & clean restore', $updProfile['status'] === 302 && $restoreProfile['status'] === 302);

$sessBeforePw = $cookies['PHPSESSID'] ?? '';
$pwChange = httpRequest('POST', $baseUrl . '/profile.php', $cookies, [
    'csrf_token'       => $postLoginCsrf,
    'action'           => 'change_password',
    'current_password' => 'Admin@123',
    'new_password'     => 'TempPass#2026',
    'confirm_password' => 'TempPass#2026',
]);
$sessAfterPw = $cookies['PHPSESSID'] ?? '';
recordResult('Password change succeeds & regenerates session ID', $pwChange['status'] === 302 && $sessAfterPw !== '' && $sessAfterPw !== $sessBeforePw);

// Fetch new rotated CSRF token after password change
$profAfterPw = httpRequest('GET', $baseUrl . '/profile.php', $cookies);
$rotatedCsrf = extractCsrf($profAfterPw['body']);
recordResult('CSRF token rotated after password change', $rotatedCsrf !== '' && $rotatedCsrf !== $postLoginCsrf);

// Restore original password hash cleanly so seed credentials remain intact
$restoreHashStmt = $pdo->prepare('UPDATE admins SET password_hash = :hash WHERE id = 1');
$restoreHashStmt->execute([':hash' => (string) $origProfile['password_hash']]);

// 14. POST + CSRF Logout
$postLogout = httpRequest('POST', $baseUrl . '/logout.php', $cookies, [
    'csrf_token' => $rotatedCsrf,
]);
$afterLogoutDash = httpRequest('GET', $baseUrl . '/dashboard.php', $cookies);
recordResult('POST + CSRF logout destroys session & blocks protected pages', $postLogout['status'] === 302 && $afterLogoutDash['status'] === 302);

echo PHP_EOL . "SUMMARY: {$passed} passed, {$failed} failed." . PHP_EOL;
exit($failed > 0 ? 1 : 0);
