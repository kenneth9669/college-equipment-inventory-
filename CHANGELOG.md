# Changelog — College Equipment Inventory Management System

All notable project milestones, assessments, and implementation changes are recorded in this file.

---

## [0.2.0] — 2026-12-02 — Milestone 0: Stabilization & Live Runtime Verification

### Environment & Database
- Verified Apache 2.4.71 (`httpd.exe -t` -> `Syntax OK`) and started XAMPP Apache (port 80) and MariaDB 10.11.19 (port 3306).
- Linked workspace to `C:\xampp\htdocs\equipment_inventory` via NTFS directory junction (zero duplicate project copies).
- Imported `sql/database.sql` into MariaDB (`college_equipment_inventory`) and verified baseline records (`1` admin, `5` categories, `5` equipment items).
- Documented Windows 11 Application Control policy blocking unsigned `php_openssl.dll` and `php_pdo_sqlite.dll` while confirming `pdo_mysql` operates normally.

### Bug Fixes & UI Corrections
- Fixed malformed HTML on `login.php` by removing the duplicate closing `</main>` tag (`login.php`, `includes/footer.php`).
- Synchronized server-side and client-side equipment filtering (`equipment.php`, `assets/js/app.js`): added category-name matching to SQL search and automatic debounced server reload when clearing or widening `data-server-search`, `data-server-category`, or `data-server-condition`.
- Eliminated duplicate desktop navigation links (`includes/header.php`) by hiding mobile collapse nav items at `>= md` where `includes/sidebar.php` is visible.
- Removed `.bg-light` override on `<body>` (`includes/header.php`) so custom `--cei-bg` applies consistently.
- Consolidated duplicate `<style media="print">` from `reports.php` into `assets/css/style.css`.
- Added client-side `pattern="[A-Za-z0-9\-_]+"` validation on `asset_tag` inputs (`add_equipment.php`, `edit_equipment.php`, `scan_qr.php`) and client-side password-confirmation match + 72-character max validation (`profile.php`, `assets/js/app.js`).
- Extracted duplicated helpers (`e()`, `getConditionBadgeClass()`, `escapeLikePattern()`) into `includes/helpers.php`.

### Security Hardening
- Added root `.htaccess` and directory `.htaccess` guards (`config/`, `includes/`, `sql/`, `tests/`) plus PHP direct-execution guards, returning HTTP 403 for sensitive files/directories and disabling directory listing (`Options -Indexes`).
- Added HTTP security headers (`X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`) in `.htaccess` and `includes/auth.php`.
- Converted `logout.php` to CSRF-protected POST (`HTTP 405` on GET; updated navbar and sidebar logout controls to POST forms).
- Added CSRF token rotation on login and session ID regeneration + CSRF rotation on password change (`includes/auth.php`, `profile.php`).
- Added `CEI_DB_*` environment variable and gitignored `config/database.local.php` override support (`config/database.php`, `config/database.local.example.php`, `.gitignore`).

### Verification & Documentation
- Added CLI verification suite `tests/verify_milestone0.php`: **64/64** live HTTP/PDO/Auth/CSRF/CRUD/`.htaccess` checks passed; **22/22** PHP syntax checks passed; JS syntax check passed; QRServer API verified (`HTTP 200 image/png`).
- Updated `CURRENT_STATUS.md`, `DEVELOPMENT_ROADMAP.md`, `SECURITY_ASSESSMENT.md`, and `CHANGELOG.md` (completed initial Phase 1–9 assessment baseline earlier on 2026-12-02).

---

## [0.1.0] — 2026-12-01 (`d5617dc` — `initial`)

### Initial Application Baseline
- Initial single-administrator PHP 8 + MySQL/PDO + Bootstrap 5 CRUD inventory system, SQL schema/seed data, QRServer & `html5-qrcode` integration, Chart.js reports, documentation, and PowerPoint presentation deck.
