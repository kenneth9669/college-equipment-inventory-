<?php
declare(strict_types=1);

/**
 * QR Code Scanner & Asset Tag Lookup Page
 *
 * File: scan_qr.php
 * Lets the administrator scan an equipment QR code using the browser camera
 * (via html5-qrcode, processed locally in the browser) or enter an Asset Tag
 * manually, then looks up the matching record in MySQL using PDO.
 */

require_once __DIR__ . '/includes/auth.php';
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
                'SELECT e.id, e.asset_tag, e.name, e.serial_number, e.location,
                        e.condition_status, e.notes, e.updated_at,
                        c.name AS category_name
                 FROM equipment_records e
                 INNER JOIN categories c ON e.category_id = c.id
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

if (!function_exists('getConditionBadgeClass')) {
    function getConditionBadgeClass(string $condition): string
    {
        return match ($condition) {
            'Good'         => 'bg-success-subtle text-success border border-success-subtle',
            'Fair'         => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            'Needs Repair' => 'bg-danger-subtle text-danger border border-danger-subtle',
            default        => 'bg-secondary-subtle text-secondary',
        };
    }
}

$pageTitle = 'Scan QR Code';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Scan Equipment QR Code</h1>
        <p class="text-muted small mb-0">
            Use your camera to scan an asset QR label or enter the Asset Tag manually
        </p>
    </div>
    <div>
        <a href="equipment.php" class="btn btn-outline-secondary btn-action">
            <i class="bi bi-arrow-left" aria-hidden="true"></i>
            <span>Back to Equipment List</span>
        </a>
    </div>
</div>

<div class="row g-4">
    <!-- Left Column: Camera QR Scanner -->
    <div class="col-12 col-lg-6">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>
                    <i class="bi bi-camera-video text-primary me-2" aria-hidden="true"></i>
                    Camera QR Scanner
                </span>
                <span class="badge bg-light text-muted border">Local Browser Scan</span>
            </div>
            <div class="card-body p-4">
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <button type="button" id="startScannerBtn" class="btn btn-primary btn-action">
                        <i class="bi bi-play-fill" aria-hidden="true"></i>
                        <span>Start Scanner</span>
                    </button>
                    <button type="button" id="stopScannerBtn" class="btn btn-outline-danger btn-action" disabled>
                        <i class="bi bi-stop-fill" aria-hidden="true"></i>
                        <span>Stop Scanner</span>
                    </button>
                </div>

                <div id="scannerStatus" class="alert alert-info small mb-3" role="status">
                    <i class="bi bi-info-circle-fill me-1" aria-hidden="true"></i>
                    Click <strong>Start Scanner</strong> to request camera permission. Camera access requires
                    <code>http://localhost</code> or <code>https://</code>.
                </div>

                <!-- QR Scanner Viewport -->
                <div id="qr-reader"
                     class="border rounded bg-light d-flex align-items-center justify-content-center text-muted small"
                     style="min-height: 260px;">
                    <span>Camera preview is off. Click "Start Scanner" to begin.</span>
                </div>

                <p class="text-muted small mt-3 mb-0">
                    <i class="bi bi-shield-check text-success me-1" aria-hidden="true"></i>
                    Privacy note: Camera video stays in your browser and is never uploaded to any external server.
                </p>
            </div>
        </div>
    </div>

    <!-- Right Column: Manual Lookup & Search Result -->
    <div class="col-12 col-lg-6">
        <div class="card mb-4">
            <div class="card-header">
                <i class="bi bi-keyboard text-primary me-2" aria-hidden="true"></i>
                Manual Asset Tag Lookup
            </div>
            <div class="card-body p-4">
                <form id="scanLookupForm" method="GET" action="scan_qr.php" class="needs-validation" novalidate>
                    <label for="assetTagInput" class="form-label">Asset Tag</label>
                    <div class="input-group">
                        <span class="input-group-text">
                            <i class="bi bi-upc-scan" aria-hidden="true"></i>
                        </span>
                        <input type="text"
                               class="form-control"
                               id="assetTagInput"
                               name="tag"
                               value="<?= e($assetTag) ?>"
                               maxlength="50"
                               placeholder="e.g., CEI-2026-001"
                               required>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-search me-1" aria-hidden="true"></i>
                            Search
                        </button>
                        <div class="invalid-feedback">Please enter an Asset Tag.</div>
                    </div>
                    <div class="form-text">
                        Useful if your computer does not have a webcam or camera access is blocked.
                    </div>
                </form>
            </div>
        </div>

        <!-- Lookup Result Card -->
        <?php if ($hasSearch): ?>
            <?php if ($lookupError !== ''): ?>
                <div class="alert alert-danger" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>
                    <?= e($lookupError) ?>
                </div>
            <?php elseif ($equipment !== null): ?>
                <div class="card border-success">
                    <div class="card-header bg-success-subtle text-success fw-semibold d-flex justify-content-between align-items-center">
                        <span>
                            <i class="bi bi-check-circle-fill me-2" aria-hidden="true"></i>
                            Equipment Found
                        </span>
                        <span class="badge rounded-pill <?= e(getConditionBadgeClass((string) $equipment['condition_status'])) ?>">
                            <?= e((string) $equipment['condition_status']) ?>
                        </span>
                    </div>
                    <div class="card-body p-4">
                        <dl class="row mb-3 gy-2">
                            <dt class="col-sm-4 text-muted">Asset Tag</dt>
                            <dd class="col-sm-8">
                                <span class="asset-tag-pill"><?= e((string) $equipment['asset_tag']) ?></span>
                            </dd>

                            <dt class="col-sm-4 text-muted">Name</dt>
                            <dd class="col-sm-8 fw-semibold"><?= e((string) $equipment['name']) ?></dd>

                            <dt class="col-sm-4 text-muted">Category</dt>
                            <dd class="col-sm-8"><?= e((string) $equipment['category_name']) ?></dd>

                            <dt class="col-sm-4 text-muted">Location</dt>
                            <dd class="col-sm-8"><?= e((string) $equipment['location']) ?></dd>

                            <dt class="col-sm-4 text-muted">Serial Number</dt>
                            <dd class="col-sm-8 mb-0">
                                <?= $equipment['serial_number'] !== null && $equipment['serial_number'] !== ''
                                    ? e((string) $equipment['serial_number'])
                                    : '<span class="text-muted fst-italic">Not provided</span>' ?>
                            </dd>
                        </dl>

                        <div class="d-flex flex-wrap gap-2">
                            <a href="view_equipment.php?id=<?= (int) $equipment['id'] ?>"
                               class="btn btn-primary btn-action">
                                <i class="bi bi-eye" aria-hidden="true"></i>
                                <span>View Equipment Details</span>
                            </a>
                            <a href="edit_equipment.php?id=<?= (int) $equipment['id'] ?>"
                               class="btn btn-outline-secondary btn-action">
                                <i class="bi bi-pencil-square" aria-hidden="true"></i>
                                <span>Edit</span>
                            </a>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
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
                () => {
                    // Per-frame scan miss; keep scanning quietly
                }
            );

            setStatus('success', 'Camera active. Point an equipment QR code inside the scan box.');
        } catch (err) {
            isRunning = false;
            startBtn.disabled = false;
            stopBtn.disabled = true;
            readerBox.innerHTML = '<span>Camera unavailable. Use Manual Asset Tag Lookup on the right.</span>';

            const errMsg = err && err.message ? err.message : String(err || 'Permission denied or no camera found');
            setStatus(
                'danger',
                `<strong>Could not start camera:</strong> ${errMsg.replace(/[<>&"]/g, '')}. Please allow camera permission or use Manual Asset Tag Lookup.`
            );
        }
    });

    stopBtn.addEventListener('click', async () => {
        await stopScanner();
        setStatus('info', 'Camera stopped. Click <strong>Start Scanner</strong> whenever you want to scan again.');
    });

    // Stop camera cleanly if administrator leaves or reloads the page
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
