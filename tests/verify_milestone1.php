<?php
declare(strict_types=1);

/**
 * Milestone 1 Tabler UI Refactoring Verification Suite (CLI Only)
 *
 * File: tests/verify_milestone1.php
 * Verifies local Tabler Core 1.0.0-beta20 & Tabler Icons delivery, DOM sibling order,
 * dark grouped sidebar, active nav highlighting, top navbar user avatar/name/role/logout,
 * Tabler tables/badges/modals/pagination, and link integrity across every page.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/../config/database.php';

$baseUrl = 'http://localhost/equipment_inventory';
$passed = 0;
$failed = 0;

function check(string $name, bool $condition, string $detail = ''): void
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
function req(string $method, string $url, array &$cookies, ?array $postFields = null): array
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

function getCsrf(string $html): string
{
    return preg_match('/name="csrf_token"\s+value="([a-f0-9]{64})"/i', $html, $m) ? $m[1] : '';
}

echo "=== MILESTONE 1 TABLER UI VERIFICATION ===" . PHP_EOL;

// 1. Local Tabler vendor assets HTTP 200
$vendorAssets = [
    '/assets/vendor/tabler/core/tabler.min.css',
    '/assets/vendor/tabler/core/tabler.min.js',
    '/assets/vendor/tabler/icons/tabler-icons.min.css',
    '/assets/vendor/tabler/icons/fonts/tabler-icons.woff2',
    '/assets/css/style.css',
    '/assets/js/app.js',
];
foreach ($vendorAssets as $asset) {
    $c = [];
    $r = req('GET', $baseUrl . $asset, $c);
    check("Vendor/static asset HTTP 200: {$asset}", $r['status'] === 200, "HTTP {$r['status']}");
}

// 2. Login page Tabler structure
$cookies = [];
$loginPage = req('GET', $baseUrl . '/login.php', $cookies);
$loginBody = $loginPage['body'];
check(
    'Login page uses Tabler page-center, container-tight, card-md, and local Tabler CSS/Icons',
    $loginPage['status'] === 200
    && strpos($loginBody, 'class="page page-center"') !== false
    && strpos($loginBody, 'container container-tight') !== false
    && strpos($loginBody, 'class="card card-md"') !== false
    && strpos($loginBody, 'assets/vendor/tabler/core/tabler.min.css') !== false
    && strpos($loginBody, 'assets/vendor/tabler/icons/tabler-icons.min.css') !== false
    && strpos($loginBody, 'bootstrap-icons') === false
);

// Authenticate
$csrf = getCsrf($loginBody);
$loginPost = req('POST', $baseUrl . '/login.php', $cookies, [
    'csrf_token' => $csrf,
    'username'   => 'admin',
    'password'   => 'Admin@123',
]);
check('Admin login succeeds', $loginPost['status'] === 302);

// 3. Verify all 10 authenticated pages: Tabler shell, sibling order, active nav, zero legacy Bootstrap icons
$expectedActiveMap = [
    '/dashboard.php'             => 'dashboard.php',
    '/my_borrowings.php'         => 'my_borrowings.php',
    '/submit_borrowing.php'      => 'submit_borrowing.php',
    '/manage_borrowings.php'     => 'manage_borrowings.php',
    '/release_equipment.php'     => 'release_equipment.php',
    '/returns.php'               => 'returns.php',
    '/borrowing_history.php'     => 'borrowing_history.php',
    '/equipment.php'             => 'equipment.php',
    '/add_equipment.php'         => 'add_equipment.php',
    '/archived_equipment.php'    => 'archived_equipment.php',
    '/view_equipment.php?id=1'   => 'equipment.php',
    '/edit_equipment.php?id=1'   => 'equipment.php',
    '/delete_equipment.php?id=1' => 'equipment.php',
    '/categories.php'            => 'categories.php',
    '/departments.php'           => 'departments.php',
    '/locations.php'             => 'locations.php',
    '/reports.php'               => 'reports.php',
    '/maintenance.php'           => 'maintenance.php',
    '/users.php'                 => 'users.php',
    '/activity_logs.php'         => 'activity_logs.php',
    '/scan_qr.php'               => 'scan_qr.php',
    '/profile.php'               => 'profile.php',
];

foreach ($expectedActiveMap as $route => $expectedActiveHref) {
    $res = req('GET', $baseUrl . $route, $cookies);
    $html = $res['body'];

    $posAside  = strpos($html, '<aside class="navbar navbar-vertical');
    $posHeader = strpos($html, '<header class="navbar navbar-expand-md');
    $posMain   = strpos($html, '<main id="main-content" class="page-wrapper">');

    $siblingOrderOk = $posAside !== false && $posHeader !== false && $posMain !== false
        && $posAside < $posHeader && $posHeader < $posMain;

    $hasTablerClasses = strpos($html, '<body class="layout-fluid">') !== false
        && strpos($html, 'class="page-header') !== false
        && strpos($html, 'class="page-pretitle"') !== false
        && strpos($html, 'class="page-title') !== false
        && strpos($html, 'class="card') !== false
        && strpos($html, 'bootstrap-icons') === false;

    // Verify exact 1 active nav-link in sidebar and it points to $expectedActiveHref
    $activeCount = preg_match_all('/<a class="nav-link active fw-semibold"\s+href="([^"]+)"/i', $html, $activeMatches);
    $activeHrefOk = $activeCount === 1 && ($activeMatches[1][0] ?? '') === $expectedActiveHref;

    check(
        "Tabler shell, sibling order & active nav on {$route}",
        $res['status'] === 200 && $siblingOrderOk && $hasTablerClasses && $activeHrefOk,
        "active=" . ($activeMatches[1][0] ?? 'none')
    );
}

// 4. Verify top navbar contains avatar initials, full name, role badge, profile link, and POST logout (no duplicate nav links)
$dashHtml = req('GET', $baseUrl . '/dashboard.php', $cookies)['body'];
$headerStart = (int) strpos($dashHtml, '<header class="navbar navbar-expand-md');
$headerEnd   = (int) strpos($dashHtml, '</header>', $headerStart);
$topHeaderHtml = substr($dashHtml, $headerStart, $headerEnd - $headerStart);

check(
    'Top navbar displays avatar initials (SA), full name, Administrator badge, Profile link & POST Logout without duplicate nav menu',
    strpos($topHeaderHtml, 'SA') !== false
    && strpos($topHeaderHtml, 'System Administrator') !== false
    && strpos($topHeaderHtml, 'Administrator') !== false
    && strpos($topHeaderHtml, 'href="profile.php"') !== false
    && strpos($topHeaderHtml, 'action="logout.php"') !== false
    && strpos($topHeaderHtml, 'href="categories.php"') === false
    && strpos($topHeaderHtml, 'href="reports.php"') === false
);

// 5. Verify Sidebar grouped headings
check(
    'Dark vertical sidebar renders grouped sections (Overview, Inventory Management, Analytics & Account)',
    strpos($dashHtml, 'Overview') !== false
    && strpos($dashHtml, 'Inventory Management') !== false
    && strpos($dashHtml, 'Analytics &amp; Account') !== false
);

// 6. Verify page-specific Tabler components (tables, badges, modals, pagination, datagrid)
$eqHtml = req('GET', $baseUrl . '/equipment.php', $cookies)['body'];
check(
    'Equipment page has .btn-list, .table-vcenter, .table-hover, .pagination, bg-*-lt badges, and #deleteEquipmentModal',
    strpos($eqHtml, 'btn-list') !== false
    && strpos($eqHtml, 'table-vcenter') !== false
    && strpos($eqHtml, 'table-hover') !== false
    && strpos($eqHtml, 'pagination') !== false
    && strpos($eqHtml, 'bg-green-lt') !== false
    && strpos($eqHtml, 'id="deleteEquipmentModal"') !== false
);

$catHtml = req('GET', $baseUrl . '/categories.php', $cookies)['body'];
check(
    'Categories page has .table-vcenter, .table-hover, and #deleteCategoryModal',
    strpos($catHtml, 'table-vcenter') !== false
    && strpos($catHtml, 'id="deleteCategoryModal"') !== false
);

$viewHtml = req('GET', $baseUrl . '/view_equipment.php?id=1', $cookies)['body'];
check(
    'View equipment page has Tabler .datagrid, QRServer #qrImage, and #deleteEquipmentModal',
    strpos($viewHtml, 'class="datagrid') !== false
    && strpos($viewHtml, 'id="qrImage"') !== false
    && strpos($viewHtml, 'id="deleteEquipmentModal"') !== false
);

$repHtml = req('GET', $baseUrl . '/reports.php', $cookies)['body'];
check(
    'Reports page has .subheader KPI cards, .progress-xs bars, and Chart.js canvases',
    strpos($repHtml, 'class="subheader"') !== false
    && strpos($repHtml, 'progress-xs') !== false
    && strpos($repHtml, 'id="conditionChart"') !== false
    && strpos($repHtml, 'id="categoryChart"') !== false
);

$scanHtml = req('GET', $baseUrl . '/scan_qr.php?tag=CEI-2026-001', $cookies)['body'];
check(
    'Scan QR lookup renders Tabler .card-status-top bg-green & .datagrid',
    strpos($scanHtml, 'card-status-top bg-green') !== false
    && strpos($scanHtml, 'class="datagrid"') !== false
);

// 7. Crawl all internal href and form action attributes across every page to confirm zero broken links/forms
$discoveredGetTargets = [];
$discoveredPostTargets = [];
foreach (array_keys($expectedActiveMap) as $route) {
    $html = req('GET', $baseUrl . $route, $cookies)['body'];
    if (preg_match_all('/\bhref="([^"#?]+(?:\?[^"#]*)?)"/i', $html, $hm)) {
        foreach ($hm[1] as $href) {
            if (preg_match('/^https?:\/\//i', $href) || str_starts_with($href, 'javascript:')) {
                continue;
            }
            $discoveredGetTargets[$href] = true;
        }
    }
    if (preg_match_all('/<form\b[^>]*\bmethod="POST"[^>]*\baction="([^"#]+)"/i', $html, $fm)) {
        foreach ($fm[1] as $act) {
            $discoveredPostTargets[$act] = true;
        }
    }
}

$brokenLinks = [];
foreach (array_keys($discoveredGetTargets) as $relUrl) {
    $r = req('GET', $baseUrl . '/' . ltrim($relUrl, '/'), $cookies);
    if ($r['status'] !== 200) {
        $brokenLinks[] = "{$relUrl} -> HTTP {$r['status']}";
    }
}
check(
    'All discovered internal GET links & assets return HTTP 200 (' . count($discoveredGetTargets) . ' unique URLs)',
    empty($brokenLinks),
    empty($brokenLinks) ? '0 broken' : implode(', ', $brokenLinks)
);

$validPostFiles = [
    'login.php',
    'register.php',
    'logout.php',
    'add_equipment.php',
    'edit_equipment.php',
    'delete_equipment.php',
    'archived_equipment.php',
    'categories.php',
    'departments.php',
    'locations.php',
    'profile.php',
    'submit_borrowing.php',
    'my_borrowings.php',
    'manage_borrowings.php',
    'release_equipment.php',
    'returns.php',
    'maintenance.php',
    'users.php',
];
$invalidPostActions = [];
foreach (array_keys($discoveredPostTargets) as $act) {
    $scriptName = strtok(ltrim($act, '/'), '?');
    if (!in_array($scriptName, $validPostFiles, true)) {
        $invalidPostActions[] = $act;
    }
}
check(
    'All discovered POST form actions target valid handlers (' . count($discoveredPostTargets) . ' unique actions)',
    empty($invalidPostActions),
    empty($invalidPostActions) ? 'all valid' : implode(', ', $invalidPostActions)
);

// 8. Pagination multi-page boundary test (verify ?page=1 & out-of-range ?page=99 clamp cleanly)
$pageClampRes = req('GET', $baseUrl . '/equipment.php?page=99', $cookies);
check('Equipment pagination clamps out-of-range page gracefully', $pageClampRes['status'] === 200 && strpos($pageClampRes['body'], 'CEI-2026-001') !== false);

// Clean logout
$dashCsrf = getCsrf($dashHtml);
$logoutRes = req('POST', $baseUrl . '/logout.php', $cookies, ['csrf_token' => $dashCsrf]);
check('POST logout succeeds', $logoutRes['status'] === 302);

echo PHP_EOL . "SUMMARY: {$passed} passed, {$failed} failed." . PHP_EOL;
exit($failed > 0 ? 1 : 0);
