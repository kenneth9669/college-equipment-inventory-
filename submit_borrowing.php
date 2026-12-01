<?php
declare(strict_types=1);

/**
 * Submit Borrowing Request Page (Tabler UI — Milestone 3)
 *
 * File: submit_borrowing.php
 * Allows authenticated Students, Staff, and Administrators to submit equipment
 * borrowing requests with date, quantity, archived-status, and availability checks.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';
requireRole(['Student', 'Staff', 'Administrator']);

require_once __DIR__ . '/config/database.php';

$currentUserId = getCurrentUserId();
$preselectedEqId = isset($_GET['equipment_id']) && ctype_digit((string) $_GET['equipment_id'])
    ? (string) (int) $_GET['equipment_id']
    : '';

$todayDate = date('Y-m-d');
$defaultReturnDate = date('Y-m-d', strtotime('+3 days'));

$errors = [];
$availableEquipment = [];

$formData = [
    'equipment_id'         => $preselectedEqId,
    'requested_qty'        => '1',
    'borrow_date'          => $todayDate,
    'expected_return_date' => $defaultReturnDate,
    'purpose'              => '',
    'request_remarks'      => '',
];

try {
    // Load active, borrowable equipment (archived_at IS NULL, available_qty > 0, not Needs Repair)
    $eqStmt = $pdo->query(
        "SELECT e.id, e.asset_tag, e.name, e.total_qty, e.available_qty, e.condition_status,
                d.code AS department_code, c.name AS category_name,
                l.building, l.room, l.storage_area
         FROM equipment_records e
         INNER JOIN departments d ON e.department_id = d.id
         INNER JOIN categories c ON e.category_id = c.id
         INNER JOIN locations l ON e.location_id = l.id
         WHERE e.archived_at IS NULL
           AND e.available_qty > 0
           AND e.condition_status != 'Needs Repair'
         ORDER BY e.name ASC, e.asset_tag ASC"
    );
    $availableEquipment = $eqStmt->fetchAll();
} catch (PDOException $e) {
    error_log('Load borrowable equipment error: ' . $e->getMessage());
    $errors[] = 'Unable to load available equipment options right now.';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    requireValidCsrfToken();

    $formData['equipment_id'] = isset($_POST['equipment_id']) && is_string($_POST['equipment_id'])
        ? trim($_POST['equipment_id'])
        : '';
    $formData['requested_qty'] = isset($_POST['requested_qty']) && is_string($_POST['requested_qty'])
        ? trim($_POST['requested_qty'])
        : '';
    $formData['borrow_date'] = isset($_POST['borrow_date']) && is_string($_POST['borrow_date'])
        ? trim($_POST['borrow_date'])
        : '';
    $formData['expected_return_date'] = isset($_POST['expected_return_date']) && is_string($_POST['expected_return_date'])
        ? trim($_POST['expected_return_date'])
        : '';
    $formData['purpose'] = isset($_POST['purpose']) && is_string($_POST['purpose'])
        ? trim($_POST['purpose'])
        : '';
    $formData['request_remarks'] = isset($_POST['request_remarks']) && is_string($_POST['request_remarks'])
        ? trim($_POST['request_remarks'])
        : '';

    $selectedEquipmentId = 0;
    if ($formData['equipment_id'] === '' || !ctype_digit($formData['equipment_id'])) {
        $errors[] = 'Please select an equipment item to borrow.';
    } else {
        $selectedEquipmentId = (int) $formData['equipment_id'];
    }

    $requestedQty = 0;
    if ($formData['requested_qty'] === '' || !preg_match('/^\d+$/', $formData['requested_qty'])) {
        $errors[] = 'Requested quantity must be a whole number of at least 1.';
    } else {
        $requestedQty = (int) $formData['requested_qty'];
        if ($requestedQty < 1) {
            $errors[] = 'Requested quantity must be at least 1.';
        }
    }

    $borrowDt = DateTimeImmutable::createFromFormat('Y-m-d', $formData['borrow_date']);
    $returnDt = DateTimeImmutable::createFromFormat('Y-m-d', $formData['expected_return_date']);

    if (!$borrowDt || $borrowDt->format('Y-m-d') !== $formData['borrow_date']) {
        $errors[] = 'Please enter a valid Borrow Date (YYYY-MM-DD).';
    } elseif ($formData['borrow_date'] < $todayDate) {
        $errors[] = 'Borrow Date cannot be in the past.';
    }

    if (!$returnDt || $returnDt->format('Y-m-d') !== $formData['expected_return_date']) {
        $errors[] = 'Please enter a valid Expected Return Date (YYYY-MM-DD).';
    } elseif ($borrowDt && $formData['expected_return_date'] < $formData['borrow_date']) {
        $errors[] = 'Expected Return Date must be on or after the Borrow Date.';
    }

    if ($formData['purpose'] === '') {
        $errors[] = 'Purpose of borrowing is required.';
    } elseif (mb_strlen($formData['purpose']) > 255) {
        $errors[] = 'Purpose must not exceed 255 characters.';
    }

    // Re-query target equipment directly to reject archived/maintenance/out-of-stock requests
    if (empty($errors)) {
        try {
            $targetStmt = $pdo->prepare(
                'SELECT id, asset_tag, name, total_qty, available_qty, condition_status, archived_at
                 FROM equipment_records
                 WHERE id = :id
                 LIMIT 1'
            );
            $targetStmt->execute([':id' => $selectedEquipmentId]);
            $targetEq = $targetStmt->fetch();

            if (!$targetEq) {
                $errors[] = 'Selected equipment record does not exist.';
            } elseif ($targetEq['archived_at'] !== null) {
                $errors[] = 'Archived equipment cannot be requested for borrowing.';
            } elseif ((string) $targetEq['condition_status'] === 'Needs Repair') {
                $errors[] = 'Equipment currently under Maintenance (Needs Repair) cannot be borrowed.';
            } elseif ((int) $targetEq['available_qty'] <= 0) {
                $errors[] = 'This equipment currently has 0 units available.';
            } elseif ($requestedQty > (int) $targetEq['available_qty']) {
                $errors[] = 'Requested quantity (' . $requestedQty . ') exceeds currently available quantity (' . (int) $targetEq['available_qty'] . ').';
            }
        } catch (PDOException $e) {
            error_log('Validate equipment for borrowing error: ' . $e->getMessage());
            $errors[] = 'Unable to validate equipment availability right now.';
        }
    }

    if (empty($errors)) {
        try {
            $refNo = generateBorrowingReference($pdo);

            $insStmt = $pdo->prepare(
                'INSERT INTO borrowing_requests
                    (reference_no, borrower_id, equipment_id, requested_qty,
                     purpose, borrow_date, expected_return_date, request_remarks, status)
                 VALUES
                    (:reference_no, :borrower_id, :equipment_id, :requested_qty,
                     :purpose, :borrow_date, :expected_return_date, :request_remarks, \'Pending\')'
            );
            $insStmt->execute([
                ':reference_no'         => $refNo,
                ':borrower_id'          => $currentUserId,
                ':equipment_id'         => $selectedEquipmentId,
                ':requested_qty'        => $requestedQty,
                ':purpose'              => $formData['purpose'],
                ':borrow_date'          => $formData['borrow_date'],
                ':expected_return_date' => $formData['expected_return_date'],
                ':request_remarks'      => $formData['request_remarks'] !== '' ? $formData['request_remarks'] : null,
            ]);

            $newReqId = (int) $pdo->lastInsertId();
            require_once __DIR__ . '/includes/audit.php';
            logActivity($pdo, 'borrowing.submitted', 'borrowing', $newReqId, 'Submitted borrowing request ' . $refNo . ' for ' . $requestedQty . ' unit(s).');
            $_SESSION['flash_success'] = 'Borrowing request ' . $refNo . ' submitted and is now Pending review.';
            header('Location: view_borrowing.php?id=' . $newReqId);
            exit;
        } catch (PDOException $e) {
            error_log('Insert borrowing request error: ' . $e->getMessage());
            $errors[] = 'Unable to submit your borrowing request right now. Please try again.';
        }
    }
}

$pageTitle = 'Submit Borrowing Request';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/sidebar.php';
?>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Borrowing &amp; Returns</div>
                <h2 class="page-title">Submit Borrowing Request</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="my_borrowings.php" class="btn">
                        <i class="ti ti-clipboard-list icon me-1" aria-hidden="true"></i>
                        My Requests
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger mb-3" role="alert">
                <div class="d-flex">
                    <i class="ti ti-alert-triangle icon alert-icon" aria-hidden="true"></i>
                    <div>
                        <h4 class="alert-title">Please fix the following errors:</h4>
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $error): ?>
                                <li><?= e($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="row row-cards">
            <div class="col-12 col-lg-9 col-xl-8">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <i class="ti ti-file-plus icon me-2 text-primary" aria-hidden="true"></i>
                            Equipment Borrowing Form
                        </h3>
                    </div>

                    <?php if (empty($availableEquipment)): ?>
                        <div class="card-body">
                            <div class="empty py-4">
                                <div class="empty-icon">
                                    <i class="ti ti-package-off icon" aria-hidden="true"></i>
                                </div>
                                <p class="empty-title">No borrowable equipment currently available</p>
                                <p class="empty-subtitle text-secondary">
                                    All active equipment items are either checked out, under maintenance, or archived.
                                </p>
                                <div class="empty-action">
                                    <a href="equipment.php" class="btn btn-primary">Browse Inventory</a>
                                </div>
                            </div>
                        </div>
                    <?php else: ?>
                        <form method="POST" action="submit_borrowing.php" class="needs-validation" novalidate>
                            <div class="card-body">
                                <?= csrfField() ?>

                                <div class="row g-3">
                                    <div class="col-12 col-md-8">
                                        <label for="borrowEquipmentSelect" class="form-label required">Equipment</label>
                                        <select class="form-select" id="borrowEquipmentSelect" name="equipment_id" required>
                                            <option value="">-- Select Available Equipment --</option>
                                            <?php foreach ($availableEquipment as $eq): ?>
                                                <?php
                                                $eqOptLabel = (string) $eq['asset_tag'] . ' — ' . (string) $eq['name']
                                                    . ' (' . (int) $eq['available_qty'] . '/' . (int) $eq['total_qty'] . ' avail · ' . (string) $eq['department_code'] . ')';
                                                ?>
                                                <option value="<?= (int) $eq['id'] ?>"
                                                        data-available-qty="<?= (int) $eq['available_qty'] ?>"
                                                    <?= $formData['equipment_id'] === (string) $eq['id'] ? 'selected' : '' ?>>
                                                    <?= e($eqOptLabel) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <small id="borrowAvailableHint" class="form-hint">
                                            Only active, non-maintenance items with available stock are listed.
                                        </small>
                                        <div class="invalid-feedback">Please select an equipment item.</div>
                                    </div>

                                    <div class="col-12 col-md-4">
                                        <label for="requested_qty" class="form-label required">Requested Quantity</label>
                                        <input type="number"
                                               class="form-control"
                                               id="requested_qty"
                                               name="requested_qty"
                                               value="<?= e($formData['requested_qty']) ?>"
                                               min="1"
                                               max="100000"
                                               step="1"
                                               required>
                                        <div id="requestedQtyFeedback" class="invalid-feedback">Enter a valid quantity within available stock.</div>
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="borrow_date" class="form-label required">Borrow Date</label>
                                        <input type="date"
                                               class="form-control"
                                               id="borrow_date"
                                               name="borrow_date"
                                               value="<?= e($formData['borrow_date']) ?>"
                                               min="<?= e($todayDate) ?>"
                                               required>
                                        <div class="invalid-feedback">Borrow Date must be today or later.</div>
                                    </div>

                                    <div class="col-12 col-md-6">
                                        <label for="expected_return_date" class="form-label required">Expected Return Date</label>
                                        <input type="date"
                                               class="form-control"
                                               id="expected_return_date"
                                               name="expected_return_date"
                                               value="<?= e($formData['expected_return_date']) ?>"
                                               min="<?= e($todayDate) ?>"
                                               required>
                                        <div class="invalid-feedback">Expected Return Date must be on or after the Borrow Date.</div>
                                    </div>

                                    <div class="col-12">
                                        <label for="purpose" class="form-label required">Purpose</label>
                                        <input type="text"
                                               class="form-control"
                                               id="purpose"
                                               name="purpose"
                                               value="<?= e($formData['purpose']) ?>"
                                               maxlength="255"
                                               placeholder="e.g., CS 302 Laboratory Activity / Department Seminar"
                                               required>
                                        <div class="invalid-feedback">Please specify the purpose for borrowing.</div>
                                    </div>

                                    <div class="col-12">
                                        <label for="request_remarks" class="form-label">Additional Remarks</label>
                                        <textarea class="form-control"
                                                  id="request_remarks"
                                                  name="request_remarks"
                                                  rows="3"
                                                  placeholder="Optional notes, room where it will be used, or special accessories needed..."><?= e($formData['request_remarks']) ?></textarea>
                                    </div>
                                </div>
                            </div>

                            <div class="card-footer d-flex justify-content-end">
                                <div class="btn-list">
                                    <a href="my_borrowings.php" class="btn">Cancel</a>
                                    <button type="submit"
                                            class="btn btn-primary"
                                            data-loading-text="Submitting...">
                                        <i class="ti ti-send icon me-1" aria-hidden="true"></i>
                                        Submit Request
                                    </button>
                                </div>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
?>
