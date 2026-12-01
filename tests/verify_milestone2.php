<?php
declare(strict_types=1);

/**
 * Milestone 2 Core Inventory Enhancements Verification Suite (CLI Only)
 *
 * File: tests/verify_milestone2.php
 * Tests DB migration preservation, CHECK/FK constraints, Departments CRUD,
 * Structured Locations CRUD & label sync, Quantity bounds validation,
 * Derived Availability Statuses (Available, Low Stock, All Borrowed, Maintenance),
 * Soft Archiving & Restoration, Multi-Criteria Filtering, and Server Pagination.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/../config/database.php';

$baseUrl = 'http://localhost/equipment_inventory';
$passed = 0;
$failed = 0;

function checkM2(string $name, bool $condition, string $detail = ''): void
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
function httpM2(string $method, string $url, array &$cookies, ?array $postFields = null): array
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

function csrfM2(string $html): string
{
    return preg_match('/name="csrf_token"\s+value="([a-f0-9]{64})"/i', $html, $m) ? $m[1] : '';
}

echo "=== MILESTONE 2 CORE INVENTORY VERIFICATION ===" . PHP_EOL;

// 1. Verify migrated schema & preserved baseline rows
$deptCount = (int) $pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn();
$locCount  = (int) $pdo->query('SELECT COUNT(*) FROM locations')->fetchColumn();
$eqActive  = (int) $pdo->query('SELECT COUNT(*) FROM equipment_records WHERE archived_at IS NULL')->fetchColumn();
checkM2('Baseline migrated tables & records intact', $deptCount === 5 && $locCount === 5 && $eqActive === 5, "depts={$deptCount}, locs={$locCount}, active_eq={$eqActive}");

// 2. Verify DB-level CHECK constraint on quantities (available_qty > total_qty rejected by MariaDB)
$dbCheckRejected = false;
try {
    $badStmt = $pdo->prepare(
        "INSERT INTO equipment_records (asset_tag, name, category_id, department_id, location_id, location, total_qty, available_qty, condition_status)
         VALUES ('DB-CHK-FAIL', 'Invalid Qty', 1, 1, 1, 'Test', 2, 5, 'Good')"
    );
    $badStmt->execute();
} catch (PDOException $e) {
    $dbCheckRejected = true;
}
checkM2('MariaDB CHECK constraint rejects available_qty > total_qty', $dbCheckRejected);

// 3. Verify unauthenticated redirects & CSRF blocks on new Milestone 2 endpoints
foreach (['/departments.php', '/locations.php', '/archived_equipment.php'] as $newPage) {
    $c = [];
    $r = httpM2('GET', $baseUrl . $newPage, $c);
    checkM2("Unauthenticated redirect on {$newPage}", $r['status'] === 302);
}

// Login
$cookies = [];
$loginGet = httpM2('GET', $baseUrl . '/login.php', $cookies);
$csrf = csrfM2($loginGet['body']);
httpM2('POST', $baseUrl . '/login.php', $cookies, [
    'csrf_token' => $csrf,
    'username'   => 'admin',
    'password'   => 'Admin@123',
]);
$dashGet = httpM2('GET', $baseUrl . '/dashboard.php', $cookies);
$csrf = csrfM2($dashGet['body']);

foreach (['/departments.php', '/locations.php', '/archived_equipment.php'] as $newPost) {
    $r = httpM2('POST', $baseUrl . $newPost, $cookies, ['action' => 'delete', 'id' => '1']);
    checkM2("Missing CSRF rejected (HTTP 403) on {$newPost}", $r['status'] === 403);
}

// 4. Departments CRUD + in-use delete protection
$deptCreate = httpM2('POST', $baseUrl . '/departments.php', $cookies, [
    'csrf_token'  => $csrf,
    'action'      => 'create',
    'code'        => 'M2BIO',
    'name'        => 'Biology Laboratory Dept',
    'description' => 'Temp test dept',
]);
$tempDeptId = (int) $pdo->query("SELECT id FROM departments WHERE code = 'M2BIO'")->fetchColumn();
checkM2('Create department', $deptCreate['status'] === 302 && $tempDeptId > 0, "id={$tempDeptId}");

$deptEdit = httpM2('POST', $baseUrl . '/departments.php', $cookies, [
    'csrf_token'  => $csrf,
    'action'      => 'update',
    'id'          => (string) $tempDeptId,
    'code'        => 'M2BIO',
    'name'        => 'Biology & Life Sciences Dept',
    'description' => 'Updated description',
]);
$deptSearch = httpM2('GET', $baseUrl . '/departments.php?search=Life+Sciences', $cookies);
checkM2('Update & search department', $deptEdit['status'] === 302 && strpos($deptSearch['body'], 'M2BIO') !== false);

$deptInUseDel = httpM2('POST', $baseUrl . '/departments.php', $cookies, [
    'csrf_token' => $csrf,
    'action'     => 'delete',
    'id'         => '1',
]);
checkM2('Prevent deleting in-use department', $deptInUseDel['status'] === 200 && strpos($deptInUseDel['body'], 'Cannot delete') !== false);

// 5. Structured Locations CRUD + transactional label sync + in-use delete protection
$locCreate = httpM2('POST', $baseUrl . '/locations.php', $cookies, [
    'csrf_token'   => $csrf,
    'action'       => 'create',
    'building'     => 'Science Annex',
    'room'         => 'Biology Lab 102',
    'storage_area' => 'Specimen Cabinet A',
    'notes'        => 'Temp structured location',
]);
$tempLocId = (int) $pdo->query("SELECT id FROM locations WHERE building = 'Science Annex' AND room = 'Biology Lab 102'")->fetchColumn();
checkM2('Create structured location (Building -> Room -> Cabinet)', $locCreate['status'] === 302 && $tempLocId > 0, "id={$tempLocId}");

$locInUseDel = httpM2('POST', $baseUrl . '/locations.php', $cookies, [
    'csrf_token' => $csrf,
    'action'     => 'delete',
    'id'         => '1',
]);
checkM2('Prevent deleting in-use structured location', $locInUseDel['status'] === 200 && strpos($locInUseDel['body'], 'Cannot delete') !== false);

// 6. Quantity Validation (negative & exceeding total rejected)
$negQtyRes = httpM2('POST', $baseUrl . '/add_equipment.php', $cookies, [
    'csrf_token'       => $csrf,
    'asset_tag'        => 'M2-BADQTY-01',
    'name'             => 'Negative Qty Item',
    'category_id'      => '4',
    'department_id'    => (string) $tempDeptId,
    'location_id'      => (string) $tempLocId,
    'total_qty'        => '5',
    'available_qty'    => '-1',
    'condition_status' => 'Good',
]);
$overQtyRes = httpM2('POST', $baseUrl . '/add_equipment.php', $cookies, [
    'csrf_token'       => $csrf,
    'asset_tag'        => 'M2-BADQTY-02',
    'name'             => 'Exceeding Qty Item',
    'category_id'      => '4',
    'department_id'    => (string) $tempDeptId,
    'location_id'      => (string) $tempLocId,
    'total_qty'        => '5',
    'available_qty'    => '6',
    'condition_status' => 'Good',
]);
checkM2(
    'Server rejects negative available_qty and available_qty > total_qty',
    strpos($negQtyRes['body'], 'cannot be negative') !== false
    && strpos($overQtyRes['body'], 'cannot exceed Total Quantity') !== false
);

// 7. Create Equipment & test Derived Availability Statuses (Available -> Low Stock -> All Borrowed -> Maintenance)
$createEq = httpM2('POST', $baseUrl . '/add_equipment.php', $cookies, [
    'csrf_token'       => $csrf,
    'asset_tag'        => 'M2-TEST-100',
    'name'             => 'Compound Microscope Set',
    'category_id'      => '4',
    'department_id'    => (string) $tempDeptId,
    'location_id'      => (string) $tempLocId,
    'serial_number'    => 'BIO-MIC-100',
    'total_qty'        => '10',
    'available_qty'    => '8',
    'condition_status' => 'Good',
    'notes'            => '10-unit lab kit',
]);
preg_match('/id=(\d+)/', $createEq['headers']['location'] ?? '', $eqMatch);
$m2EqId = isset($eqMatch[1]) ? (int) $eqMatch[1] : 0;
checkM2('Create multi-quantity equipment with dept & structured location', $createEq['status'] === 302 && $m2EqId > 0, "id={$m2EqId}");

// Update location and verify equipment_records.location synchronizes transactionally
httpM2('POST', $baseUrl . '/locations.php', $cookies, [
    'csrf_token'   => $csrf,
    'action'       => 'update',
    'id'           => (string) $tempLocId,
    'building'     => 'Science Annex',
    'room'         => 'Biology Lab 102B',
    'storage_area' => 'Cabinet A2',
    'notes'        => 'Updated room',
]);
$syncedLocStr = (string) $pdo->query("SELECT location FROM equipment_records WHERE id = {$m2EqId}")->fetchColumn();
checkM2('Location update synchronizes equipment location summary', $syncedLocStr === 'Science Annex > Biology Lab 102B > Cabinet A2', $syncedLocStr);

// 7a. Derived Available (8 of 10, Good)
$fAvail = httpM2('GET', $baseUrl . '/equipment.php?availability=Available&department_id=' . $tempDeptId, $cookies);
checkM2('Derived Availability = Available (8/10 Good)', strpos($fAvail['body'], 'M2-TEST-100') !== false);

// 7b. Derived Low Stock (2 of 10, Good)
httpM2('POST', $baseUrl . '/edit_equipment.php?id=' . $m2EqId, $cookies, [
    'csrf_token'       => $csrf,
    'asset_tag'        => 'M2-TEST-100',
    'name'             => 'Compound Microscope Set',
    'category_id'      => '4',
    'department_id'    => (string) $tempDeptId,
    'location_id'      => (string) $tempLocId,
    'serial_number'    => 'BIO-MIC-100',
    'total_qty'        => '10',
    'available_qty'    => '2',
    'condition_status' => 'Good',
    'notes'            => '',
]);
$fLow = httpM2('GET', $baseUrl . '/equipment.php?availability=Low+Stock&location_id=' . $tempLocId, $cookies);
checkM2('Derived Availability = Low Stock (2/10 Good) + location filter', strpos($fLow['body'], 'M2-TEST-100') !== false);

// 7c. Derived All Borrowed (0 of 10, Good)
httpM2('POST', $baseUrl . '/edit_equipment.php?id=' . $m2EqId, $cookies, [
    'csrf_token'       => $csrf,
    'asset_tag'        => 'M2-TEST-100',
    'name'             => 'Compound Microscope Set',
    'category_id'      => '4',
    'department_id'    => (string) $tempDeptId,
    'location_id'      => (string) $tempLocId,
    'serial_number'    => 'BIO-MIC-100',
    'total_qty'        => '10',
    'available_qty'    => '0',
    'condition_status' => 'Good',
    'notes'            => '',
]);
$fBorrowed = httpM2('GET', $baseUrl . '/equipment.php?availability=All+Borrowed', $cookies);
checkM2('Derived Availability = All Borrowed (0/10 Good)', strpos($fBorrowed['body'], 'M2-TEST-100') !== false);

// 7d. Derived Maintenance (Needs Repair overrides stock)
httpM2('POST', $baseUrl . '/edit_equipment.php?id=' . $m2EqId, $cookies, [
    'csrf_token'       => $csrf,
    'asset_tag'        => 'M2-TEST-100',
    'name'             => 'Compound Microscope Set',
    'category_id'      => '4',
    'department_id'    => (string) $tempDeptId,
    'location_id'      => (string) $tempLocId,
    'serial_number'    => 'BIO-MIC-100',
    'total_qty'        => '10',
    'available_qty'    => '5',
    'condition_status' => 'Needs Repair',
    'notes'            => 'Optics alignment required',
]);
$fMaint = httpM2('GET', $baseUrl . '/equipment.php?availability=Maintenance', $cookies);
checkM2('Derived Availability = Maintenance (Needs Repair)', strpos($fMaint['body'], 'M2-TEST-100') !== false);

// 8. Soft Archiving & Historical Preservation + Restoration
$archPost = httpM2('POST', $baseUrl . '/delete_equipment.php?id=' . $m2EqId, $cookies, [
    'csrf_token' => $csrf,
    'id'         => (string) $m2EqId,
]);
$activeListHtml = httpM2('GET', $baseUrl . '/equipment.php', $cookies)['body'];
$archListHtml   = httpM2('GET', $baseUrl . '/archived_equipment.php', $cookies)['body'];
$activeTableStart = (int) strpos($activeListHtml, '<tbody id="equipmentTableBody">');
$activeTableSlice = $activeTableStart > 0 ? substr($activeListHtml, $activeTableStart) : $activeListHtml;
$archTableStart = (int) strpos($archListHtml, '<tbody>');
$archTableSlice = $archTableStart > 0 ? substr($archListHtml, $archTableStart) : $archListHtml;
checkM2(
    'Archiving hides equipment from active list & displays it in Archived Equipment',
    $archPost['status'] === 302
    && strpos($activeTableSlice, 'M2-TEST-100') === false
    && strpos($archTableSlice, 'M2-TEST-100') !== false
);

// Verify department referenced ONLY by an archived item still cannot be deleted (historical integrity!)
$delDeptWithArch = httpM2('POST', $baseUrl . '/departments.php', $cookies, [
    'csrf_token' => $csrf,
    'action'     => 'delete',
    'id'         => (string) $tempDeptId,
]);
checkM2('Department referenced by archived historical equipment cannot be deleted', strpos($delDeptWithArch['body'], 'Cannot delete') !== false);

// Restore from archive
$restorePost = httpM2('POST', $baseUrl . '/archived_equipment.php', $cookies, [
    'csrf_token' => $csrf,
    'action'     => 'restore',
    'id'         => (string) $m2EqId,
]);
$activeAfterRestore = httpM2('GET', $baseUrl . '/equipment.php?search=M2-TEST-100', $cookies)['body'];
$archAfterRestore   = httpM2('GET', $baseUrl . '/archived_equipment.php', $cookies)['body'];
$archAfterTableStart = strpos($archAfterRestore, '<tbody>');
$archAfterSlice = $archAfterTableStart !== false ? substr($archAfterRestore, (int) $archAfterTableStart) : '';
checkM2(
    'Restoring equipment returns it to active inventory & removes it from archive',
    $restorePost['status'] === 302
    && strpos($activeAfterRestore, 'M2-TEST-100') !== false
    && ($archAfterSlice === '' || strpos($archAfterSlice, 'M2-TEST-100') === false)
);

// 9. Server-Side Pagination + Filter Preservation Across Pages (> 15 items)
$bulkIds = [];
$bulkIns = $pdo->prepare(
    "INSERT INTO equipment_records (asset_tag, name, category_id, department_id, location_id, location, total_qty, available_qty, condition_status)
     VALUES (:tag, :name, 4, :dept, :loc, 'Science Annex > Biology Lab 102B > Cabinet A2', 3, 3, 'Good')"
);
for ($i = 1; $i <= 16; $i++) {
    $tag = sprintf('M2-PAGE-%03d', $i);
    $bulkIns->execute([
        ':tag'  => $tag,
        ':name' => "Pagination Test Item {$i}",
        ':dept' => $tempDeptId,
        ':loc'  => $tempLocId,
    ]);
    $bulkIds[] = (int) $pdo->lastInsertId();
}

$page1Res = httpM2('GET', $baseUrl . '/equipment.php?department_id=' . $tempDeptId . '&availability=Available', $cookies);
$page2UrlExpected = 'department_id=' . $tempDeptId . '&amp;availability=Available&amp;page=2';
$page2Res = httpM2('GET', $baseUrl . '/equipment.php?department_id=' . $tempDeptId . '&availability=Available&page=2', $cookies);
checkM2(
    'Server pagination splits >15 records across pages & preserves filter query params',
    strpos($page1Res['body'], $page2UrlExpected) !== false
    && preg_match('/Showing\s+<span>16<\/span>\s+to\s+<span>16<\/span>\s+of\s+<span>16<\/span>/', $page2Res['body']) === 1
);

// 10. Clean up temporary test records & verify unused department/location deletion works cleanly
$allTempEqIds = array_merge([$m2EqId], $bulkIds);
$inPlaceholders = implode(',', array_map('intval', $allTempEqIds));
$pdo->exec("DELETE FROM equipment_records WHERE id IN ({$inPlaceholders})");

$delTempLoc = httpM2('POST', $baseUrl . '/locations.php', $cookies, [
    'csrf_token' => $csrf,
    'action'     => 'delete',
    'id'         => (string) $tempLocId,
]);
$delTempDept = httpM2('POST', $baseUrl . '/departments.php', $cookies, [
    'csrf_token' => $csrf,
    'action'     => 'delete',
    'id'         => (string) $tempDeptId,
]);

$finalDeptCnt = (int) $pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn();
$finalLocCnt  = (int) $pdo->query('SELECT COUNT(*) FROM locations')->fetchColumn();
$finalEqCnt   = (int) $pdo->query('SELECT COUNT(*) FROM equipment_records')->fetchColumn();
checkM2(
    'Unused temporary location & department deleted cleanly and baseline counts restored',
    $delTempLoc['status'] === 302 && $delTempDept['status'] === 302
    && $finalDeptCnt === 5 && $finalLocCnt === 5 && $finalEqCnt === 5,
    "depts={$finalDeptCnt}, locs={$finalLocCnt}, eq={$finalEqCnt}"
);

// Reset AUTO_INCREMENT cleanly
$pdo->exec('ALTER TABLE departments AUTO_INCREMENT = 6');
$pdo->exec('ALTER TABLE locations AUTO_INCREMENT = 6');
$pdo->exec('ALTER TABLE equipment_records AUTO_INCREMENT = 6');

echo PHP_EOL . "SUMMARY: {$passed} passed, {$failed} failed." . PHP_EOL;
exit($failed > 0 ? 1 : 0);
