<?php
declare(strict_types=1);

/**
 * Milestone 3 Borrowing & Returns Management Verification Suite (CLI Only)
 *
 * File: tests/verify_milestone3.php
 * Verifies:
 * - Multi-role accounts (`Administrator`, `Staff`, `Student`) & server-side 403 enforcement
 * - Borrowing request validation (dates, qty bounds, archived & maintenance blocks, unique ref)
 * - Approval without reducing stock vs. transactional release decrementing `available_qty`
 * - Concurrent/duplicate release protection & over-release rejection
 * - Partial returns, `Good` restoring `available_qty`, `Damaged`/`Incomplete` holding stock
 * - Dynamic `Overdue` detection & dashboard overdue counter
 * - Borrowing ownership checks & history visibility
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/../config/database.php';

$baseUrl = 'http://localhost/equipment_inventory';
$passed = 0;
$failed = 0;

function checkM3(string $name, bool $condition, string $detail = ''): void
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
function httpM3(string $method, string $url, array &$cookies, ?array $postFields = null): array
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

    return ['status' => $status, 'headers' => $respHeaders, 'body' => $body];
}

function csrfM3(string $html): string
{
    return preg_match('/name="csrf_token"\s+value="([a-f0-9]{64})"/i', $html, $m) ? $m[1] : '';
}

function loginAs(string $baseUrl, string $username, string $password): array
{
    $c = [];
    $get = httpM3('GET', $baseUrl . '/login.php', $c);
    $csrf = csrfM3($get['body']);
    $post = httpM3('POST', $baseUrl . '/login.php', $c, [
        'csrf_token' => $csrf,
        'username'   => $username,
        'password'   => $password,
    ]);
    $dash = httpM3('GET', $baseUrl . '/dashboard.php', $c);
    return [
        'loginStatus' => $post['status'],
        'cookies'     => $c,
        'csrf'        => csrfM3($dash['body']),
        'dashBody'    => $dash['body'],
    ];
}

echo "=== MILESTONE 3 BORROWING & RETURNS VERIFICATION ===" . PHP_EOL;

// 1. Seed accounts & schema baseline
$acctCount = (int) $pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
checkM3('Multi-role seed accounts present (Administrator, Staff, Student)', $acctCount >= 3, "accounts={$acctCount}");

// 2. Unauthenticated redirects on all new Milestone 3 pages
foreach (['/submit_borrowing.php', '/my_borrowings.php', '/manage_borrowings.php', '/release_equipment.php', '/returns.php', '/borrowing_history.php', '/view_borrowing.php?id=1'] as $page) {
    $c = [];
    $r = httpM3('GET', $baseUrl . $page, $c);
    checkM3("Unauthenticated redirect: {$page}", $r['status'] === 302);
}

// 3. Log in as Student & Staff
$student = loginAs($baseUrl, 'student', 'Student@123');
$staff   = loginAs($baseUrl, 'staff', 'Staff@123');
checkM3('Student and Staff accounts log in cleanly', $student['loginStatus'] === 302 && $staff['loginStatus'] === 302);

// 4. Server-side RBAC: Student gets HTTP 403 on Staff/Admin pages
$studentForbiddenPages = [
    '/add_equipment.php',
    '/edit_equipment.php?id=1',
    '/delete_equipment.php?id=1',
    '/archived_equipment.php',
    '/categories.php',
    '/departments.php',
    '/locations.php',
    '/reports.php',
    '/manage_borrowings.php',
    '/release_equipment.php',
    '/returns.php',
];
foreach ($studentForbiddenPages as $fPage) {
    $r = httpM3('GET', $baseUrl . $fPage, $student['cookies']);
    checkM3("RBAC blocks Student (HTTP 403): {$fPage}", $r['status'] === 403, "HTTP {$r['status']}");
}

// Student also blocked from POSTing directly to manage_borrowings.php even with a valid CSRF token
$studentPostManage = httpM3('POST', $baseUrl . '/manage_borrowings.php', $student['cookies'], [
    'csrf_token' => $student['csrf'],
    'action'     => 'approve',
    'id'         => '1',
]);
checkM3('RBAC blocks Student POST to manage_borrowings.php (HTTP 403)', $studentPostManage['status'] === 403);

// 5. Create temporary test equipment items:
//    (a) Multi-unit active item (total=5, available=5)
//    (b) Archived active item (archived_at != NULL)
$pdo->prepare(
    "INSERT INTO equipment_records (asset_tag, name, category_id, department_id, location_id, location, total_qty, available_qty, condition_status, archived_at)
     VALUES ('M3-EQ-MULTI', 'M3 Multi-Unit Soldering Kit', 4, 4, 4, 'Engineering Building > Electronics Lab 2 > Instrument Cabinet B', 5, 5, 'Good', NULL)"
)->execute();
$multiEqId = (int) $pdo->lastInsertId();

$pdo->prepare(
    "INSERT INTO equipment_records (asset_tag, name, category_id, department_id, location_id, location, total_qty, available_qty, condition_status, archived_at)
     VALUES ('M3-EQ-ARCH', 'M3 Archived Kit', 4, 4, 4, 'Engineering Building > Electronics Lab 2 > Instrument Cabinet B', 3, 3, 'Good', CURRENT_TIMESTAMP)"
)->execute();
$archEqId = (int) $pdo->lastInsertId();

$today = date('Y-m-d');
$yesterday = date('Y-m-d', strtotime('-1 day'));
$nextWeek = date('Y-m-d', strtotime('+7 days'));

// 6. Borrowing request validation checks (archived, maintenance id=4, invalid date, invalid qty)
$reqArchived = httpM3('POST', $baseUrl . '/submit_borrowing.php', $student['cookies'], [
    'csrf_token'           => $student['csrf'],
    'equipment_id'         => (string) $archEqId,
    'requested_qty'        => '1',
    'borrow_date'          => $today,
    'expected_return_date' => $nextWeek,
    'purpose'              => 'Test archived block',
]);
$reqMaint = httpM3('POST', $baseUrl . '/submit_borrowing.php', $student['cookies'], [
    'csrf_token'           => $student['csrf'],
    'equipment_id'         => '4', // Needs Repair
    'requested_qty'        => '1',
    'borrow_date'          => $today,
    'expected_return_date' => $nextWeek,
    'purpose'              => 'Test maintenance block',
]);
$reqBadDate = httpM3('POST', $baseUrl . '/submit_borrowing.php', $student['cookies'], [
    'csrf_token'           => $student['csrf'],
    'equipment_id'         => (string) $multiEqId,
    'requested_qty'        => '1',
    'borrow_date'          => $today,
    'expected_return_date' => $yesterday,
    'purpose'              => 'Test invalid date',
]);
$reqOverQty = httpM3('POST', $baseUrl . '/submit_borrowing.php', $student['cookies'], [
    'csrf_token'           => $student['csrf'],
    'equipment_id'         => (string) $multiEqId,
    'requested_qty'        => '9',
    'borrow_date'          => $today,
    'expected_return_date' => $nextWeek,
    'purpose'              => 'Test over qty',
]);
checkM3(
    'Rejects archived equipment, maintenance item, return date < borrow date, and qty > available',
    strpos($reqArchived['body'], 'Archived equipment cannot be requested') !== false
    && strpos($reqMaint['body'], 'Needs Repair') !== false
    && strpos($reqBadDate['body'], 'on or after the Borrow Date') !== false
    && strpos($reqOverQty['body'], 'exceeds currently available quantity') !== false
);

// 7. Student submits valid request for 4 units
$reqSubmit = httpM3('POST', $baseUrl . '/submit_borrowing.php', $student['cookies'], [
    'csrf_token'           => $student['csrf'],
    'equipment_id'         => (string) $multiEqId,
    'requested_qty'        => '4',
    'borrow_date'          => $today,
    'expected_return_date' => $nextWeek,
    'purpose'              => 'Electronics Capstone Lab',
    'request_remarks'      => 'Need 4 soldering kits for group work',
]);
preg_match('/id=(\d+)/', $reqSubmit['headers']['location'] ?? '', $rm1);
$reqId1 = isset($rm1[1]) ? (int) $rm1[1] : 0;
$ref1 = (string) $pdo->query("SELECT reference_no FROM borrowing_requests WHERE id = {$reqId1}")->fetchColumn();
checkM3('Student submits valid borrowing request with unique reference', $reqSubmit['status'] === 302 && $reqId1 > 0 && str_starts_with($ref1, 'BRW-'), $ref1);

// 8. Staff submits a second request for 3 units (to test ownership isolation + concurrent stock limits)
$staffSubmit = httpM3('POST', $baseUrl . '/submit_borrowing.php', $staff['cookies'], [
    'csrf_token'           => $staff['csrf'],
    'equipment_id'         => (string) $multiEqId,
    'requested_qty'        => '3',
    'borrow_date'          => $today,
    'expected_return_date' => $nextWeek,
    'purpose'              => 'Staff workshop demo',
]);
preg_match('/id=(\d+)/', $staffSubmit['headers']['location'] ?? '', $rm2);
$reqId2 = isset($rm2[1]) ? (int) $rm2[1] : 0;
checkM3('Staff can also submit borrowing request', $staffSubmit['status'] === 302 && $reqId2 > 0, "id={$reqId2}");

// Ownership check: Student cannot view Staff's request details (HTTP 403)
$studentPeekStaff = httpM3('GET', $baseUrl . '/view_borrowing.php?id=' . $reqId2, $student['cookies']);
checkM3('Ownership enforced: Student blocked from viewing another user request (HTTP 403)', $studentPeekStaff['status'] === 403);

// 9. Staff approves request #1 -> available_qty MUST remain 5!
$approve1 = httpM3('POST', $baseUrl . '/manage_borrowings.php', $staff['cookies'], [
    'csrf_token'     => $staff['csrf'],
    'id'             => (string) $reqId1,
    'action'         => 'approve',
    'review_remarks' => 'Approved for capstone',
]);
$availAfterApprove = (int) $pdo->query("SELECT available_qty FROM equipment_records WHERE id = {$multiEqId}")->fetchColumn();
checkM3('Approval transitions status to Approved WITHOUT reducing available_qty', $approve1['status'] === 302 && $availAfterApprove === 5, "avail={$availAfterApprove}");

// Staff approves request #2 as well (still 5 available, since neither released yet)
httpM3('POST', $baseUrl . '/manage_borrowings.php', $staff['cookies'], [
    'csrf_token'     => $staff['csrf'],
    'id'             => (string) $reqId2,
    'action'         => 'approve',
    'review_remarks' => 'Approved for workshop',
]);

// 10. Staff releases all 4 units of Request #1 -> available_qty drops 5 -> 1; release audit log created
$rel1 = httpM3('POST', $baseUrl . '/release_equipment.php?id=' . $reqId1, $staff['cookies'], [
    'csrf_token'      => $staff['csrf'],
    'id'              => (string) $reqId1,
    'qty_released'    => '4',
    'release_remarks' => 'Handed over in Electronics Lab 2',
]);
$availAfterRel = (int) $pdo->query("SELECT available_qty FROM equipment_records WHERE id = {$multiEqId}")->fetchColumn();
$relLogCount = (int) $pdo->query("SELECT COUNT(*) FROM borrowing_releases WHERE borrowing_request_id = {$reqId1}")->fetchColumn();
checkM3('Physical release decrements available_qty transactionally (5 -> 1) & logs release', $rel1['status'] === 302 && $availAfterRel === 1 && $relLogCount === 1);

// Prevent duplicate release on already-Released Request #1 AND prevent over-release on Approved Request #2 (wants 3, only 1 left!)
$dupRel1 = httpM3('POST', $baseUrl . '/release_equipment.php?id=' . $reqId1, $staff['cookies'], [
    'csrf_token'   => $staff['csrf'],
    'id'           => (string) $reqId1,
    'qty_released' => '1',
]);
$overRel2 = httpM3('POST', $baseUrl . '/release_equipment.php?id=' . $reqId2, $staff['cookies'], [
    'csrf_token'   => $staff['csrf'],
    'id'           => (string) $reqId2,
    'qty_released' => '3',
]);
$availAfterBlocked = (int) $pdo->query("SELECT available_qty FROM equipment_records WHERE id = {$multiEqId}")->fetchColumn();
checkM3(
    'Prevents duplicate release & over-borrowing release beyond available_qty',
    strpos($dupRel1['body'], 'Only Approved, unreleased requests') !== false
    && strpos($overRel2['body'], 'exceeds available quantity') !== false
    && $availAfterBlocked === 1
);

// 11. Partial Returns & Condition Rules:
//     - Return 1 unit Good -> available_qty increases 1 -> 2; status -> Partially Returned
$retGood1 = httpM3('POST', $baseUrl . '/returns.php?id=' . $reqId1, $staff['cookies'], [
    'csrf_token'       => $staff['csrf'],
    'id'               => (string) $reqId1,
    'qty_returned'     => '1',
    'return_condition' => 'Good',
    'return_remarks'   => 'Unit 1 clean',
]);
$availAfterGood1 = (int) $pdo->query("SELECT available_qty FROM equipment_records WHERE id = {$multiEqId}")->fetchColumn();
$statusAfterGood1 = (string) $pdo->query("SELECT status FROM borrowing_requests WHERE id = {$reqId1}")->fetchColumn();
checkM3('Partial Good return increments available_qty (1 -> 2) & sets Partially Returned', $retGood1['status'] === 302 && $availAfterGood1 === 2 && $statusAfterGood1 === 'Partially Returned');

//     - Return 1 unit Damaged -> available_qty MUST stay 2!
$retDamaged = httpM3('POST', $baseUrl . '/returns.php?id=' . $reqId1, $staff['cookies'], [
    'csrf_token'       => $staff['csrf'],
    'id'               => (string) $reqId1,
    'qty_returned'     => '1',
    'return_condition' => 'Damaged',
    'return_remarks'   => 'Soldering tip bent',
]);
$availAfterDmg = (int) $pdo->query("SELECT available_qty FROM equipment_records WHERE id = {$multiEqId}")->fetchColumn();
checkM3('Damaged return does NOT restore available_qty (stays 2)', $retDamaged['status'] === 302 && $availAfterDmg === 2);

//     - Return 1 unit Incomplete -> available_qty MUST stay 2!
$retInc = httpM3('POST', $baseUrl . '/returns.php?id=' . $reqId1, $staff['cookies'], [
    'csrf_token'       => $staff['csrf'],
    'id'               => (string) $reqId1,
    'qty_returned'     => '1',
    'return_condition' => 'Incomplete',
    'return_remarks'   => 'Missing power cord',
]);
$availAfterInc = (int) $pdo->query("SELECT available_qty FROM equipment_records WHERE id = {$multiEqId}")->fetchColumn();
checkM3('Incomplete return does NOT restore available_qty (stays 2)', $retInc['status'] === 302 && $availAfterInc === 2);

//     - Attempt to return 2 units when only 1 outstanding -> MUST be rejected!
$overReturn = httpM3('POST', $baseUrl . '/returns.php?id=' . $reqId1, $staff['cookies'], [
    'csrf_token'       => $staff['csrf'],
    'id'               => (string) $reqId1,
    'qty_returned'     => '2',
    'return_condition' => 'Good',
]);
checkM3('Prevents returning more than outstanding quantity', strpos($overReturn['body'], 'exceeds outstanding unreturned quantity') !== false);

// 12. Dynamic Overdue Detection: set expected_return_date on Request #1 to 2 days ago without touching `status`!
$twoDaysAgo = date('Y-m-d', strtotime('-2 days'));
$pdo->prepare('UPDATE borrowing_requests SET borrow_date = :bd, expected_return_date = :erd WHERE id = :id')
    ->execute([':bd' => date('Y-m-d', strtotime('-5 days')), ':erd' => $twoDaysAgo, ':id' => $reqId1]);

$staffDashOverdue = httpM3('GET', $baseUrl . '/dashboard.php', $staff['cookies'])['body'];
$studentDashOverdue = httpM3('GET', $baseUrl . '/dashboard.php', $student['cookies'])['body'];
$manageOverdue = httpM3('GET', $baseUrl . '/manage_borrowings.php?status=Overdue', $staff['cookies'])['body'];
checkM3(
    'Overdue detected dynamically without manual status change (dashboard & queue)',
    strpos($staffDashOverdue, $ref1) !== false
    && strpos($studentDashOverdue, $ref1) !== false
    && strpos($manageOverdue, $ref1) !== false
);

//     - Final Good return of remaining 1 unit -> available_qty becomes 3, status -> Returned, Overdue clears!
$retFinal = httpM3('POST', $baseUrl . '/returns.php?id=' . $reqId1, $staff['cookies'], [
    'csrf_token'       => $staff['csrf'],
    'id'               => (string) $reqId1,
    'qty_returned'     => '1',
    'return_condition' => 'Good',
    'return_remarks'   => 'Final unit returned clean',
]);
$finalReqRow = $pdo->query("SELECT status, returned_good_qty, returned_damaged_qty, returned_incomplete_qty, completed_at FROM borrowing_requests WHERE id = {$reqId1}")->fetch();
$finalAvail = (int) $pdo->query("SELECT available_qty FROM equipment_records WHERE id = {$multiEqId}")->fetchColumn();
$retLogCount = (int) $pdo->query("SELECT COUNT(*) FROM borrowing_returns WHERE borrowing_request_id = {$reqId1}")->fetchColumn();
checkM3(
    'Final return completes borrowing (Returned, 2 Good + 1 Damaged + 1 Incomplete, avail=3, 4 return logs)',
    $retFinal['status'] === 302
    && (string) $finalReqRow['status'] === 'Returned'
    && (int) $finalReqRow['returned_good_qty'] === 2
    && (int) $finalReqRow['returned_damaged_qty'] === 1
    && (int) $finalReqRow['returned_incomplete_qty'] === 1
    && $finalReqRow['completed_at'] !== null
    && $finalAvail === 3
    && $retLogCount === 4
);

// 13. Student rejects Request #2 via Staff reject action & verify rejection remarks stored
$reject2 = httpM3('POST', $baseUrl . '/manage_borrowings.php', $staff['cookies'], [
    'csrf_token'     => $staff['csrf'],
    'id'             => (string) $reqId2,
    'action'         => 'reject',
    'review_remarks' => 'Should fail because already Approved',
]);
checkM3('Rejecting an already-Approved request is blocked', strpos($reject2['body'], 'Only Pending requests can be approved or rejected') !== false);

// Test cancelling an Approved unreleased request (#2) by owner (Staff)
$cancel2 = httpM3('POST', $baseUrl . '/my_borrowings.php', $staff['cookies'], [
    'csrf_token' => $staff['csrf'],
    'action'     => 'cancel',
    'id'         => (string) $reqId2,
]);
$status2 = (string) $pdo->query("SELECT status FROM borrowing_requests WHERE id = {$reqId2}")->fetchColumn();
checkM3('Owner can cancel unreleased Approved request (status -> Cancelled)', $cancel2['status'] === 302 && $status2 === 'Cancelled');

// Clean up temporary test data & restore exact database baseline
$pdo->exec("DELETE FROM maintenance_records WHERE equipment_id IN ({$multiEqId}, {$archEqId})");
$pdo->exec("DELETE FROM borrowing_requests WHERE id IN ({$reqId1}, {$reqId2})");
$pdo->exec("DELETE FROM equipment_records WHERE id IN ({$multiEqId}, {$archEqId})");
$pdo->exec('ALTER TABLE borrowing_requests AUTO_INCREMENT = 1');
$pdo->exec('ALTER TABLE borrowing_releases AUTO_INCREMENT = 1');
$pdo->exec('ALTER TABLE borrowing_returns AUTO_INCREMENT = 1');
$pdo->exec('ALTER TABLE equipment_records AUTO_INCREMENT = 6');

$remBr = (int) $pdo->query('SELECT COUNT(*) FROM borrowing_requests')->fetchColumn();
$remEq = (int) $pdo->query('SELECT COUNT(*) FROM equipment_records')->fetchColumn();
checkM3('Test data cleaned up cleanly (0 borrowing rows, 5 equipment rows)', $remBr === 0 && $remEq === 5);

echo PHP_EOL . "SUMMARY: {$passed} passed, {$failed} failed." . PHP_EOL;
exit($failed > 0 ? 1 : 0);
