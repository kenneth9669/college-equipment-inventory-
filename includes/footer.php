<?php
declare(strict_types=1);

/**
 * Shared Website Footer & JavaScript Loader (Tabler UI 1.0.0-beta20)
 *
 * File: includes/footer.php
 * Renders the Tabler transparent footer inside `.page-wrapper`, closes `<main>`
 * and `<div class="page">`, and loads local Tabler Core JS + custom app.js.
 */

require_once __DIR__ . '/helpers.php';

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

$currentYear = date('Y');
$hasSidebarShell = !empty($layoutHasSidebar);
?>
    <?php if ($hasSidebarShell): ?>
        <footer class="footer footer-transparent d-print-none">
            <div class="container-xl">
                <div class="row text-center align-items-center flex-row-reverse">
                    <div class="col-lg-auto ms-lg-auto">
                        <ul class="list-inline list-inline-dots mb-0">
                            <li class="list-inline-item text-secondary">
                                Institutional Asset &amp; QR Tracking System
                            </li>
                        </ul>
                    </div>
                    <div class="col-12 col-lg-auto mt-3 mt-lg-0">
                        <ul class="list-inline list-inline-dots mb-0">
                            <li class="list-inline-item">
                                &copy; <?= e($currentYear) ?>
                                <a href="dashboard.php" class="link-secondary">College Equipment Inventory Management System</a>.
                                All rights reserved.
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
        </footer>
    <?php else: ?>
        <div class="text-center text-secondary small mt-3 d-print-none">
            &copy; <?= e($currentYear) ?> College Equipment Inventory Management System
        </div>
    <?php endif; ?>
</main>
</div><!-- End .page (opened in includes/header.php) -->

<!-- Local Tabler Core 1.0.0-beta20 JS (bundles Bootstrap 5 + Popper) -->
<script src="assets/vendor/tabler/core/tabler.min.js"></script>

<!-- Custom Project JavaScript -->
<script src="assets/js/app.js"></script>
</body>
</html>
