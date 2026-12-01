<?php
declare(strict_types=1);

/**
 * Shared Website Footer & JavaScript Loader
 *
 * File: includes/footer.php
 * Closes the <main> and Bootstrap grid tags opened in sidebar.php and header.php,
 * displays the copyright footer, and loads Bootstrap 5.3.3 JS Bundle and app.js.
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

$currentYear = date('Y');
?>
    </main><!-- End Main Page Content Area (opened in includes/sidebar.php) -->
  </div><!-- End .row (opened in includes/header.php) -->
</div><!-- End .container-fluid (opened in includes/header.php) -->

<footer class="bg-white border-top py-3 mt-auto">
    <div class="container-fluid px-3 px-lg-4">
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2 small text-muted">
            <div>
                <i class="bi bi-pc-display-horizontal text-primary me-1" aria-hidden="true"></i>
                <strong class="text-dark">College Equipment Inventory Management System</strong>
            </div>
            <div>
                &copy; <?= htmlspecialchars($currentYear, ENT_QUOTES, 'UTF-8') ?>
                College Equipment Inventory Management System. All rights reserved.
            </div>
        </div>
    </div>
</footer>

<!-- Bootstrap 5.3.3 JavaScript Bundle (includes Popper for dropdowns, alerts, and mobile menu) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz"
        crossorigin="anonymous"></script>

<!-- Custom Project JavaScript -->
<script src="assets/js/app.js"></script>
</body>
</html>
