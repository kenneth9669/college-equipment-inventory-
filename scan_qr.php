<?php
declare(strict_types=1);

/**
 * QR Code Scanner & Asset Tag Lookup Page (Tabler UI — Milestone 2)
 *
 * File: scan_qr.php
 * Scans an equipment QR code via `html5-qrcode` or looks up an Asset Tag
 * manually, displaying department, structured location, quantity, derived
 * availability status, and archive state.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
requireAdminLogin();

require_once __DIR__ . '/config/database.php';

$rawTag = isset($_GET['tag']) && is_string($_GET['tag'])
    ? $_GET['tag']
    : '';
$assetTag = strtoupper(trim($rawTag));

$hasSearch = isset($_GET['tag']);
$lookupError = '';
$equipment = null;

if ($hasSearch) {
    if ($assetTag === '') {
        $lookupError = 'Please scan a QR code or enter an Asset Tag to search.';
    } elseif (mb_strlen($assetTag) > 50 || !preg_match('/^[A-Za-z0-9\-_]+$/', $assetTag)) {
        $lookupError = 'Invalid Asset Tag format. Asset Tags only contain letters, numbers, hyphens (-), and underscores (_).';
    } else {
        try {
            $stmt = $pdo->prepare(
                'SELECT e.id, e.asset_tag, e.name, e.serial_number,
                        e.total_qty, e.available_qty, e.condition_status,
                        e.notes, e.archived_at, e.updated_at,
                        c.name AS category_name,
                        d.code AS department_code, d.name AS department_name,
                        l.building, l.room, l.storage_area
                 FROM equipment_records e
                 INNER JOIN categories c ON e.category_id = c.id
                 INNER JOIN departments d ON e.department_id = d.id
                 INNER JOIN locations l ON e.location_id = l.id
                 WHERE e.asset_tag = :asset_tag
                 LIMIT 1'
            );
            $stmt->execute([':asset_tag' => $assetTag]);
            $row = $stmt->fetch();

            if ($row) {
                $equipment = $row;
            } else {
                $lookupError = 'No equipment record found with Asset Tag "' . $assetTag . '".';
            }
        } catch (PDOException $e) {
            error_log('QR lookup query error in scan_qr.php: ' . $e->getMessage());
            $lookupError = 'Unable to search equipment records right now. Please try again.';
        }
    }
}

$pageTitle = 'Scan QR Code';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Inventory Management</div>
                <h2 class="page-title">Scan Equipment QR Code</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="equipment.php" class="btn">
                        <i class="ti ti-arrow-left icon me-1" aria-hidden="true"></i>
                        Back to Equipment List
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <div class="row row-cards">
            <!-- Left Column: Camera QR Scanner -->
            <div class="col-12 col-lg-6">
                <div class="card h-100">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-camera icon me-2 text-primary" aria-hidden="true"></i>
                            Camera QR Scanner
                        </h3>
                        <div class="card-actions">
                            <span class="badge bg-azure-lt">Local Browser Scan</span>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="btn-list mb-3">
                            <button type="button" id="startScannerBtn" class="btn btn-primary">
                                <i class="ti ti-player-play icon me-1" aria-hidden="true"></i>
                                Start Scanner
                            </button>
                            <button type="button" id="stopScannerBtn" class="btn btn-outline-danger" disabled>
                                <i class="ti ti-player-stop icon me-1" aria-hidden="true"></i>
                                Stop Scanner
                            </button>
                        </div>

                        <div id="scannerStatus" class="alert alert-info small mb-3" role="status">
                            <div class="d-flex align-items-center">
                                <i class="ti ti-info-circle icon alert-icon" aria-hidden="true"></i>
                                <div>
                                    Click <strong>Start Scanner</strong> to request camera permission. Camera access requires
                                    <code>http://localhost</code> or <code>https://</code>.
                                </div>
                            </div>
                        </div>

                        <div id="qr-reader"
                             class="border rounded bg-surface-secondary d-flex align-items-center justify-content-center text-secondary small p-3"
                             style="min-height: 260px;">
                            <span>Camera preview is off. Click &ldquo;Start Scanner&rdquo; to begin.</span>
                        </div>

                        <p class="text-secondary small mt-3 mb-0">
                            <i class="ti ti-shield-check text-green me-1" aria-hidden="true"></i>
                            Privacy note: Camera video stays in your browser and is never uploaded to any external server.
                        </p>
                    </div>
                </div>
            </div>

            <!-- Right Column: Manual Lookup & Search Result -->
            <div class="col-12 col-lg-6">
                <div class="card mb-3">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-keyboard icon me-2 text-primary" aria-hidden="true"></i>
                            Manual Asset Tag Lookup
                        </h3>
                    </div>
                    <div class="card-body">
                        <form id="scanLookupForm" method="GET" action="scan_qr.php" class="needs-validation" novalidate>
                            <label for="assetTagInput" class="form-label required">Asset Tag</label>
                            <div class="row g-2">
                                <div class="col">
                                    <div class="input-icon">
                                        <span class="input-icon-addon">
                                            <i class="ti ti-qrcode icon" aria-hidden="true"></i>
                                        </span>
                                        <input type="text"
                                               class="form-control"
                                               id="assetTagInput"
                                               name="tag"
                                               value="<?= e($assetTag) ?>"
                                               maxlength="50"
                                               pattern="[A-Za-z0-9\-_]+"
                                               placeholder="e.g., CEI-2026-001"
                                               required>
                                        <div class="invalid-feedback">Please enter a valid Asset Tag (letters, numbers, hyphens, and underscores only).</div>
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="ti ti-search icon me-1" aria-hidden="true"></i>
                                        Search
                                    </button>
                                </div>
                            </div>
                            <small class="form-hint mt-2">
                                Useful if your computer does not have a webcam or camera access is blocked.
                            </small>
                        </form>
                    </div>
                </div>

                <!-- Lookup Result Card -->
                <?php if ($hasSearch): ?>
                    <?php if ($lookupError !== ''): ?>
                        <div class="alert alert-danger" role="alert">
                            <div class="d-flex align-items-center">
                                <i class="ti ti-alert-triangle icon alert-icon" aria-hidden="true"></i>
                                <div><?= e($lookupError) ?></div>
                            </div>
                        </div>
                    <?php elseif ($equipment !== null): ?>
                        <?php
                        $isScanArchived = $equipment['archived_at'] !== null;
                        $scanAvail = deriveAvailabilityStatus(
                            (string) $equipment['condition_status'],
                            (int) $equipment['total_qty'],
                            (int) $equipment['available_qty']
                        );
                        ?>
                        <div class="card">
                            <div class="card-status-top <?= $isScanArchived ? 'bg-warning' : 'bg-green' ?>"></div>
                            <div class="card-header">
                                <h3 class="card-title <?= $isScanArchived ? 'text-warning' : 'text-green' ?>">
                                    <i class="ti <?= $isScanArchived ? 'ti-archive' : 'ti-circle-check' ?> icon me-2" aria-hidden="true"></i>
                                    Equipment Found<?= $isScanArchived ? ' (Archived)' : '' ?>
                                </h3>
                                <div class="card-actions d-flex gap-1">
                                    <?php if ($isScanArchived): ?>
                                        <span class="badge bg-secondary-lt">Archived</span>
                                    <?php else: ?>
                                        <span class="badge <?= e(getAvailabilityBadgeClass($scanAvail)) ?>">
                                            <?= e($scanAvail) ?>
                                        </span>
                                    <?php endif; ?>
                                    <span class="badge <?= e(getConditionBadgeClass((string) $equipment['condition_status'])) ?>">
                                        <?= e((string) $equipment['condition_status']) ?>
                                    </span>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="datagrid">
                                    <div class="datagrid-item">
                                        <div class="datagrid-title">Asset Tag</div>
                                        <div class="datagrid-content">
                                            <span class="asset-tag-pill"><?= e((string) $equipment['asset_tag']) ?></span>
                                        </div>
                                    </div>

                                    <div class="datagrid-item">
                                        <div class="datagrid-title">Name</div>
                                        <div class="datagrid-content fw-semibold"><?= e((string) $equipment['name']) ?></div>
                                    </div>

                                    <div class="datagrid-item">
                                        <div class="datagrid-title">Department</div>
                                        <div class="datagrid-content">
                                            <span class="badge bg-azure-lt me-1"><?= e((string) $equipment['department_code']) ?></span>
                                            <?= e((string) $equipment['department_name']) ?>
                                        </div>
                                    </div>

                                    <div class="datagrid-item">
                                        <div class="datagrid-title">Category</div>
                                        <div class="datagrid-content"><?= e((string) $equipment['category_name']) ?></div>
                                    </div>

                                    <div class="datagrid-item">
                                        <div class="datagrid-title">Location</div>
                                        <div class="datagrid-content">
                                            <?= e(formatStructuredLocation(
                                                (string) $equipment['building'],
                                                (string) $equipment['room'],
                                                (string) $equipment['storage_area']
                                            )) ?>
                                        </div>
                                    </div>

                                    <div class="datagrid-item">
                                        <div class="datagrid-title">Quantity (Avail / Total)</div>
                                        <div class="datagrid-content">
                                            <span class="fw-semibold"><?= (int) $equipment['available_qty'] ?></span>
                                            <span class="text-secondary">/ <?= (int) $equipment['total_qty'] ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card-footer">
                                <div class="btn-list">
                                    <a href="view_equipment.php?id=<?= (int) $equipment['id'] ?>"
                                       class="btn btn-primary">
                                        <i class="ti ti-eye icon me-1" aria-hidden="true"></i>
                                        View Equipment Details
                                    </a>
                                    <?php if (isStaffOrAdmin()): ?>
                                        <a href="edit_equipment.php?id=<?= (int) $equipment['id'] ?>"
                                           class="btn">
                                            <i class="ti ti-edit icon me-1" aria-hidden="true"></i>
                                            Edit
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- html5-qrcode Library (CDN) -->
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js" crossorigin="anonymous"></script>

<script>
'use strict';

document.addEventListener('DOMContentLoaded', () => {
    const startBtn = document.getElementById('startScannerBtn');
    const stopBtn = document.getElementById('stopScannerBtn');
    const statusBox = document.getElementById('scannerStatus');
    const readerBox = document.getElementById('qr-reader');
    const assetTagInput = document.getElementById('assetTagInput');
    const lookupForm = document.getElementById('scanLookupForm');

    if (!startBtn || !stopBtn || !statusBox || !readerBox) {
        return;
    }

    let html5QrCode = null;
    let isRunning = false;

    const setStatus = (type, htmlMessage) => {
        statusBox.className = `alert alert-${type} small mb-3`;
        statusBox.innerHTML = htmlMessage;
    };

    const stopScanner = async () => {
        if (!html5QrCode || !isRunning) {
            startBtn.disabled = false;
            stopBtn.disabled = true;
            return;
        }

        try {
            await html5QrCode.stop();
            html5QrCode.clear();
        } catch (err) {
            // Ignore stop errors if stream already closed
        } finally {
            isRunning = false;
            startBtn.disabled = false;
            stopBtn.disabled = true;
            readerBox.innerHTML = '<span>Camera stopped. Click "Start Scanner" to scan again.</span>';
        }
    };

    startBtn.addEventListener('click', async () => {
        if (isRunning) {
            return;
        }

        if (typeof Html5Qrcode === 'undefined') {
            setStatus(
                'warning',
                '<strong>Scanner library unavailable:</strong> Could not load <code>html5-qrcode</code>. Check your internet connection or use the Manual Asset Tag Lookup.'
            );
            return;
        }

        if (!window.isSecureContext) {
            setStatus(
                'warning',
                '<strong>Secure context required:</strong> Browser camera access requires <code>http://localhost</code> or <code>https://</code>. Please use Manual Asset Tag Lookup instead.'
            );
            return;
        }

        startBtn.disabled = true;
        setStatus('info', 'Requesting camera permission...');
        readerBox.innerHTML = '';

        try {
            html5QrCode = new Html5Qrcode('qr-reader');
            isRunning = true;
            stopBtn.disabled = false;

            await html5QrCode.start(
                { facingMode: 'environment' },
                { fps: 10, qrbox: { width: 220, height: 220 } },
                async (decodedText) => {
                    const scannedTag = String(decodedText || '').trim().toUpperCase();
                    await stopScanner();

                    if (assetTagInput && lookupForm) {
                        assetTagInput.value = scannedTag;
                        setStatus('success', 'QR code scanned! Looking up Asset Tag...');
                        lookupForm.submit();
                    }
                },
                () => {}
            );

            setStatus('success', 'Camera active. Point an equipment QR code inside the scan box.');
        } catch (err) {
            isRunning = false;
            startBtn.disabled = false;
            stopBtn.disabled = true;
            readerBox.innerHTML = '<span>Camera unavailable. Use Manual Asset Tag Lookup on the right.</span>';

            const errMsg = err && err.message ? String(err.message) : String(err || 'Permission denied or no camera found');
            statusBox.className = 'alert alert-danger small mb-3';
            statusBox.textContent = '';
            const strongEl = document.createElement('strong');
            strongEl.textContent = 'Could not start camera: ';
            statusBox.appendChild(strongEl);
            statusBox.appendChild(document.createTextNode(`${errMsg}. Please allow camera permission or use Manual Asset Tag Lookup.`));
        }
    });

    stopBtn.addEventListener('click', async () => {
        await stopScanner();
        setStatus('info', 'Camera stopped. Click <strong>Start Scanner</strong> whenever you want to scan again.');
    });

    window.addEventListener('pagehide', () => {
        if (isRunning && html5QrCode) {
            html5QrCode.stop().catch(() => {});
        }
    });
});
</script>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
