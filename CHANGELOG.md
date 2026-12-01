# Changelog — College Equipment Inventory Management System

All notable project milestones, assessments, and implementation changes are recorded in this file.

---

## [0.4.0] — 2026-12-02 — Milestone 2: Core Inventory Enhancements

### Database Migration & Integrity
- Created pre-migration backup (`sql/backups/pre_milestone2_backup.sql`, gitignored) and applied idempotent additive migration `sql/migrations/001_milestone2_core_inventory.sql` (also reflected in `sql/database.sql`).
- Added `departments` (`code`, `name`, `description`) and `locations` (`building`, `room`, `storage_area`, `notes`, composite unique tuple) tables with baseline seed entries preserving all existing equipment records.
- Added `department_id`, `location_id`, `total_qty`, `available_qty`, and `archived_at` to `equipment_records` with indexes, `ON UPDATE CASCADE ON DELETE RESTRICT` foreign keys, and `chk_equipment_quantities` (`total_qty >= 1 AND available_qty <= total_qty`).

### Features & Modules
- Added `departments.php` (Department CRUD, search, active/archived counts, and safe delete protection).
- Added `locations.php` (Building -> Room/Laboratory -> Cabinet/Storage CRUD, building filter, search, transactional `equipment_records.location` label synchronization, and safe delete protection).
- Upgraded `includes/helpers.php` (`deriveAvailabilityStatus()`, `getAvailabilitySqlCase()`, `getAvailabilityBadgeClass()`, `formatStructuredLocation()`) and `includes/sidebar.php`.
- Upgraded `add_equipment.php`, `edit_equipment.php`, and `view_equipment.php` with department/location selectors, `total_qty` / `available_qty` validation, live derived availability preview, and archive/restore controls.
- Converted `delete_equipment.php` to non-destructive soft archiving (`archived_at = CURRENT_TIMESTAMP`) and added `archived_equipment.php` for viewing, filtering, and restoring archived items.
- Upgraded `equipment.php` and `assets/js/app.js` with multi-criteria search/filtering (department, structured location, category, derived availability, condition) and server-side pagination preserving filters across pages.
- Updated `dashboard.php`, `reports.php`, `scan_qr.php`, and `categories.php` to calculate live active-only (`archived_at IS NULL`) KPIs, unit totals, and department/location breakdowns.

### Verification
- Added `tests/verify_milestone2.php` (`25/25` passed) and updated `tests/verify_milestone0.php` (`64/64` passed) & `tests/verify_milestone1.php` (`32/32` passed); all `27` PHP files passed `php -l` and `assets/js/app.js` passed `node --check`.

---

## [0.3.0] — 2026-12-02 — Milestone 1: Tabler UI Frontend Refactoring

### Design System & Shared Layout
- Integrated local **Tabler Core `1.0.0-beta20`** and **Tabler Icons Webfont** under `assets/vendor/tabler/`.
- Refactored `includes/header.php`, `includes/sidebar.php`, `includes/footer.php`, `includes/auth.php`, and all application pages to Tabler UI (`layout-fluid`, dark grouped `.navbar-vertical`, top navbar with avatar/full name/role badge/POST logout, `.table-vcenter`, `.datagrid`, modals, and pagination).

---

## [0.2.0] — 2026-12-02 — Milestone 0: Stabilization & Live Runtime Verification

### Environment, Bug Fixes & Security Hardening
- Configured XAMPP Apache 2.4.71 & MariaDB 10.11.19 (`C:\xampp\htdocs\equipment_inventory` junction), fixed `login.php` markup and `app.js` search sync, added `.htaccess` HTTP 403 protections, security headers, POST+CSRF logout, session/CSRF rotation, and `CEI_DB_*` / `config/database.local.php` override support.

---

## [0.1.0] — 2026-12-01 (`d5617dc` — `initial`)

### Initial Application Baseline
- Initial single-administrator PHP 8 + MySQL/PDO + Bootstrap 5 CRUD inventory system, SQL schema/seed data, QRServer & `html5-qrcode` integration, Chart.js reports, documentation, and PowerPoint presentation deck.
