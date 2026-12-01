# Changelog — College Equipment Inventory Management System

All notable project milestones, assessments, and implementation changes are recorded in this file.

---

## [1.0.0] — 2026-12-02 — Milestone 5: Final QA, Security & Deployment Preparation

### Security & Integrity Hardening
- Added `syncSessionWithDatabase()` in `includes/auth.php` (executed inside `requireAdminLogin()`) to immediately log out deactivated users on their next request and synchronize role / `must_change_password` changes live from MariaDB, plus reverse-proxy-aware HTTPS cookie flags (`X-Forwarded-Proto` / port `443`).
- Added sliding 5-minute login brute-force throttling (`HTTP 429` after 5 username failures or 15 IP failures + `auth.login_throttled` audit log) in `login.php`.
- Enforced production-safe error suppression (`display_errors = 0`, `display_startup_errors = 0`, `log_errors = 1`) in `config/database.php`.
- Blocked direct HTTP access to `/docs/` in `.htaccess`, standardized the direct-access guard in `includes/audit.php`, and hid the Staff/Admin `Edit` button from Students on `scan_qr.php`.

### Documentation & Verification
- Added `README.md`, `docs/USER_MANUAL.md`, `docs/DEPLOYMENT_GUIDE.md`, and `docs/TESTING_REPORT.md`, and updated `CURRENT_STATUS.md`, `CHANGELOG.md`, and `DEVELOPMENT_ROADMAP.md`.
- Added `tests/verify_milestone5.php` (`17/17` passed), updated cleanup in `tests/verify_milestone3.php` for `maintenance_records` foreign keys, and re-verified all six suites sequentially (`220/220` assertions passed), `41/41` PHP lint checks, and `node --check assets/js/app.js`.

---

## [0.6.0] — 2026-12-02 — Milestone 4: Administration, Maintenance & Activity Logging

### Database Migration & Schema
- Saved pre-migration backup (`sql/backups/pre_milestone4_backup.sql`, gitignored) and applied idempotent migration `sql/migrations/003_milestone4_admin_maintenance_audit.sql` (synchronized in `sql/database.sql`).
- Extended `admins` with `must_change_password` and `updated_at`.
- Added `maintenance_records` (`equipment_id`, `borrowing_return_id`, `reported_by`, `assigned_to`, `source`, `affected_qty`, `issue_description`, `status`, `resolution_notes`, `resolved_by`, `resolved_at`) and `activity_logs` (`actor_id`, `actor_username`, `actor_role`, `action`, `entity_type`, `entity_id`, `details`, `ip_address`, `created_at`).

### Administration, Maintenance & Audit Modules
- Created `users.php` (`Administrator`-only): search/role/status/department filters, pagination, account creation/editing, activation/deactivation, CSPRNG temporary password generation/resets shown once (`must_change_password = 1`), and server-side guards against self-deactivation, self-demotion, or removing the last active `Administrator`.
- Updated `includes/auth.php`, `login.php`, and `profile.php` to enforce first-login / reset temporary password changes before accessing application pages.
- Created `maintenance.php` (`Administrator` & `Staff`): manual issue logging, filtering, assignment, and `Open` -> `In Progress` -> `Resolved` lifecycle tracking while preserving `available_qty`.
- Updated `returns.php` to transactionally auto-create `Open` `maintenance_records` rows linked to `Damaged` or `Incomplete` returns without restoring damaged/incomplete units to available stock.
- Created `includes/audit.php` (`logActivity()`, HTTP 403 direct-access protected) and `activity_logs.php` (`Administrator`-only audit log viewer with filters and pagination), wiring audit events across auth, user administration, inventory, categories, departments, locations, borrowing, returns, and maintenance without logging secrets.
- Updated `includes/sidebar.php` and `includes/helpers.php` (`getMaintenanceStatusBadgeClass()`, `getMaintenanceSourceBadgeClass()`).

### Verification
- Added `tests/verify_milestone4.php` (`36/36` passed) and re-verified `tests/verify_milestone3.php` (`37/37` passed), `tests/verify_milestone2.php` (`25/25` passed), `tests/verify_milestone1.php` (`41/41` passed), `tests/verify_milestone0.php` (`64/64` passed), `php -l` (`40/40` PHP files passed), and `node --check assets/js/app.js`.

---

## [0.5.0] — 2026-12-02 — Milestone 3: Borrowing & Returns Management

### Database Migration & Multi-Role Accounts
- Saved pre-migration backup (`sql/backups/pre_milestone3_backup.sql`, gitignored) and applied idempotent migration `sql/migrations/002_milestone3_borrowing_returns.sql` (also synchronized in `sql/database.sql`).
- Extended `admins` with `role` (`Administrator`, `Staff`, `Student`), `department_id`, `id_number`, and `is_active`, preserving the primary `admin` account and seeding `staff` and `student` test accounts (rotate initial passwords via `profile.php` before non-local deployment).
- Added `borrowing_requests`, `borrowing_releases`, and `borrowing_returns` tables with foreign keys, indexes, quantity/date `CHECK` constraints, and audit timestamps.

### Authentication, RBAC & Helpers
- Upgraded `includes/auth.php` with `loginUser()`, `getCurrentUserId()`, `getCurrentUserRole()`, `hasRole()`, `isStaffOrAdmin()`, and server-side `requireRole()` returning HTTP 403 Forbidden for unauthorized roles.
- Enforced `requireRole(['Administrator', 'Staff'])` on `add_equipment.php`, `edit_equipment.php`, `delete_equipment.php`, `archived_equipment.php`, `categories.php`, `departments.php`, `locations.php`, and `reports.php`, and updated `includes/sidebar.php`, `includes/header.php`, `login.php`, `profile.php`, `equipment.php`, and `view_equipment.php` for multi-role support.
- Added `deriveBorrowingDisplayStatus()`, `getBorrowingStatusSqlCase()`, `getBorrowingStatusBadgeClass()`, `getReturnConditionBadgeClass()`, `getRoleBadgeClass()`, and `generateBorrowingReference()` to `includes/helpers.php`.

### Borrowing, Release, Returns & Overdue Modules
- Created `submit_borrowing.php`, `my_borrowings.php`, `view_borrowing.php`, and `borrowing_history.php` with date/quantity/archived/maintenance validation, unique `BRW-YYYYMMDD-XXXXXX` references, strict Student ownership checks, and unreleased request cancellation.
- Created `manage_borrowings.php`, `release_equipment.php`, and `returns.php` for Staff/Administrator review (approval without premature stock reduction, rejection with required remarks), transactional physical release (`SELECT ... FOR UPDATE`), and partial/full returns (`Good` restoring `available_qty`; `Damaged`/`Incomplete` excluded from available stock).
- Updated `dashboard.php` and `assets/js/app.js` with role-tailored views, live borrowing/overdue KPI counters, automatic `Overdue` detection (`expected_return_date < CURDATE()` with outstanding units > 0), reject modal, and client-side borrowing validation.

### Verification
- Added `tests/verify_milestone3.php` (`37/37` passed) and re-verified `tests/verify_milestone2.php` (`25/25` passed), `tests/verify_milestone1.php` (`38/38` passed), `tests/verify_milestone0.php` (`64/64` passed), `php -l` (`35/35` PHP files passed), and `node --check assets/js/app.js`.

---

## [0.4.0] — 2026-12-02 — Milestone 2: Core Inventory Enhancements

### Database Migration & Features
- Applied `sql/migrations/001_milestone2_core_inventory.sql` adding `departments`, `locations`, `total_qty`, `available_qty`, and `archived_at` (`a4bbd90`).
- Implemented `departments.php`, `locations.php`, `archived_equipment.php`, derived availability statuses, soft archiving, and multi-filter server pagination (`25/25` checks passed).

---

## [0.3.0] — 2026-12-02 — Milestone 1: Tabler UI Frontend Refactoring

### Design System & Shared Layout
- Integrated local **Tabler Core `1.0.0-beta20`** and **Tabler Icons Webfont** (`0e7a19c`), refactoring all pages and shared layout components.

---

## [0.2.0] — 2026-12-02 — Milestone 0: Stabilization & Live Runtime Verification

### Environment, Bug Fixes & Security Hardening
- Configured XAMPP Apache 2.4.71 & MariaDB 10.11.19 (`C:\xampp\htdocs\equipment_inventory` junction), fixed confirmed defects, and added `.htaccess` HTTP 403 protections, security headers, POST+CSRF logout, and session/CSRF rotation (`128ab47`).

---

## [0.1.0] — 2026-12-01 (`d5617dc` — `initial`)

### Initial Application Baseline
- Initial single-administrator PHP 8 + MySQL/PDO + Bootstrap 5 CRUD inventory system, SQL schema/seed data, QRServer & `html5-qrcode` integration, Chart.js reports, documentation, and PowerPoint presentation deck.
