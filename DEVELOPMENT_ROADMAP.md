# Development Roadmap — College Equipment Inventory Management System

**Created:** December 2, 2026  
**Stack Constraints:** Native PHP 8.x, MySQL/MariaDB (PDO), HTML5, CSS3, Bootstrap 5, Vanilla JS, Apache (XAMPP).

> **Execution Rule:** Execute one milestone at a time in sequence. Do not begin Milestone 1+ until Milestone 0 is verified on a live local XAMPP runtime and the user confirms whether to stop at the original single-admin scope or proceed with full institutional expansion (Milestones 1–6).

---

## MILESTONE 0 — Stabilization & Live Runtime Verification *(COMPLETED — 2026-12-02)*

### Completion Summary
- **Status:** Completed and verified via live Apache 2.4.71 + MariaDB 10.11.19 HTTP/PDO test suite (`64/64` assertions passed; `22/22` PHP files linted; `httpd -t` `Syntax OK`; QRServer API `HTTP 200`).
- **Workspace Link:** Served directly from `http://localhost/equipment_inventory/` via NTFS junction `C:\xampp\htdocs\equipment_inventory` -> workspace.
- **Note on Interactive Browser Automation:** Automated Chrome DevTools attachment was `BLOCKED` (`DevToolsActivePort` not active in local Chrome); physical webcam QR scanning remains `NOT TESTED` until Milestone 6 / live hardware check.

### Objectives
Establish a verified, running local XAMPP runtime, fix confirmed static/UI/security defects without breaking existing features, and execute real end-to-end verification of every implemented page.

### Required Features & Fixes
1. **Local Runtime & Database Setup:** Start Apache & MariaDB in XAMPP, configure Apache VirtualHost or deploy to `C:\xampp\htdocs\equipment_inventory`, import `sql/database.sql`, verify `pdo_mysql` under Apache/CLI, and confirm MariaDB connection.
2. **Confirmed Bug Fixes:**
   - Fix duplicate `</main>` tag on `login.php` / `includes/footer.php`.
   - Fix stale live-filter behavior in `assets/js/app.js` when `data-server-search` is active on `equipment.php`.
3. **High/Medium Security Stabilization:**
   - Add `.htaccess` rules blocking direct HTTP access to `config/`, `includes/`, `sql/`, `.git/`, `*.sql`, `*.md`, `*.ps1`, `*.pptx`, and disabling directory listing (`Options -Indexes`).
   - Add HTTP security headers (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`).
   - Convert `logout.php` to CSRF-protected POST.
   - Regenerate session ID on password change (`profile.php`) and rotate CSRF token on login (`includes/auth.php`).
   - Support optional untracked local DB config override (`config/database.local.php`) + `.gitignore`.
4. **UI/Code Hygiene Fixes:**
   - Remove duplicated desktop navigation links between `includes/header.php` and `includes/sidebar.php`.
   - Remove `.bg-light` override on `<body>` so `--cei-bg` applies consistently; move `reports.php` print CSS into `assets/css/style.css`.
   - Extract duplicated `getConditionBadgeClass()` and `escapeLikePattern()` into `includes/helpers.php`.
5. **Test Baseline:** Add a lightweight native PHP verification script under `tests/` for syntax linting, DB connectivity, and automated HTTP smoke checks.

### Dependencies
- Local XAMPP Apache + MariaDB services started (`C:\xampp`).
- Confirmed working `pdo_mysql` extension in XAMPP PHP.

### Files Affected
- New: `.htaccess`, `.gitignore`, `includes/helpers.php`, `tests/smoke_test.php`
- Modified: `login.php`, `logout.php`, `profile.php`, `equipment.php`, `dashboard.php`, `view_equipment.php`, `scan_qr.php`, `categories.php`, `reports.php`, `config/database.php`, `includes/auth.php`, `includes/header.php`, `includes/sidebar.php`, `includes/footer.php`, `assets/css/style.css`, `assets/js/app.js`

### Acceptance Criteria
- All 19+ PHP files pass `php -l` with zero errors.
- `http://localhost/equipment_inventory/` loads cleanly, redirects unauthenticated traffic to `login.php`, and authenticates against live MariaDB.
- Direct HTTP requests to `/sql/database.sql` and `/config/database.php` return HTTP 403.
- `login.php` produces valid HTML with a single `<main>...</main>`.
- Clearing a server-filtered search in `equipment.php` restores accurate records and counts.
- Logout rejects GET/invalid-CSRF requests and succeeds via POST with valid CSRF token.

### Test Cases
- TC-0.1: Unauthenticated GET to `dashboard.php`, `equipment.php`, `reports.php`, `profile.php` -> HTTP 302 to `login.php`.
- TC-0.2: Valid login -> dashboard loads 5 records, 5 categories; invalid login -> error message, no session created.
- TC-0.3: POST without CSRF token to `add_equipment.php`, `categories.php`, `profile.php`, `logout.php` -> HTTP 403.
- TC-0.4: Full reversible Equipment CRUD (add -> view + QR -> edit -> filter/search -> delete).
- TC-0.5: Category CRUD + blocked deletion of in-use category.
- TC-0.6: Direct HTTP request to `/sql/database.sql` -> HTTP 403.

### Completion Requirements
All TC-0.1 through TC-0.6 executed live with documented pass results, clean Git commit, and updated `CURRENT_STATUS.md` and `CHANGELOG.md`.

---

## MILESTONE 1 — Tabler UI Frontend Refactoring *(COMPLETED — 2026-12-02)*

### Objectives
Refactor the entire frontend using **Tabler Core `1.0.0-beta20`** and **Tabler Icons Webfont** with a dark grouped vertical sidebar, institutional top navigation bar, standardized cards/tables/badges/forms/modals/pagination, and zero business-logic regressions.

### Delivered Features
- Self-hosted local Tabler Core `1.0.0-beta20` CSS/JS and Tabler Icons Webfont under `assets/vendor/tabler/` (no Node/npm build step).
- Refactored `includes/header.php`, `includes/sidebar.php`, `includes/footer.php`, and `includes/helpers.php` using `layout-fluid`, `.page`, dark `.navbar-vertical`, top `.navbar` (avatar initials, full name, `Administrator` badge, profile link, CSRF POST logout), `.page-wrapper`, `.page-header`, `.page-pretitle`, `.page-title`, and `.btn-list`.
- Refactored all 11 user-facing pages (`login.php`, `dashboard.php`, `equipment.php`, `add_equipment.php`, `view_equipment.php`, `edit_equipment.php`, `delete_equipment.php`, `categories.php`, `reports.php`, `scan_qr.php`, `profile.php`), adding server-side pagination + Tabler danger confirmation modals (`#deleteEquipmentModal`, `#deleteCategoryModal`).
- Verified via `tests/verify_milestone1.php` (`29/29` passed) and `tests/verify_milestone0.php` (`64/64` passed).

---

## MILESTONE 1B — Core Inventory Enhancements *(Institutional Expansion — Optional Phase)*

### Objectives
Upgrade the equipment inventory model to support structured locations, departments, equipment quantities, availability status, soft-archiving, and pagination while preserving all existing records.

### Required Features
- `departments` and `locations` management CRUD (`departments.php`, `locations.php`).
- Additive SQL migration adding `department_id`, `location_id`, `quantity`, `available_quantity`, `availability_status`, and `archived_at` to `equipment_records` (backfilling existing rows cleanly).
- Soft-archive/restore workflow replacing destructive hard deletes for records with history.
- Server-side pagination (`LIMIT`/`OFFSET`) on `equipment.php`.
- Client-side `pattern` validation on `asset_tag` inputs and password-confirmation validation on `profile.php`.

### Dependencies
- Milestone 0 complete + `mysqldump` backup created before migration.

### Files Affected
- New: `sql/migrations/001_core_inventory_expansion.sql`, `departments.php`, `locations.php`
- Modified: `equipment.php`, `add_equipment.php`, `edit_equipment.php`, `view_equipment.php`, `delete_equipment.php`, `dashboard.php`, `reports.php`, `includes/sidebar.php`, `includes/header.php`

### Acceptance Criteria
- Existing 5 equipment items migrate with zero data loss (`quantity = 1`, `available_quantity = 1`, `availability_status = 'Available'`).
- `CHECK (available_quantity <= quantity)` enforced at DB and PHP levels.
- Pagination works cleanly alongside search, category, location, and condition filters.

### Test Cases
- TC-1.1: Run migration on backup copy and verify row counts and FK integrity.
- TC-1.2: Attempt to set `available_quantity > quantity` -> rejected by PHP and MariaDB.
- TC-1.3: Archive an equipment item -> hidden from active inventory, preserved in database.
- TC-1.4: Paginate across >20 items with active category + condition filters.

### Completion Requirements
Migration tested on clean and existing DBs, all TC-1.1–1.4 pass, documentation updated.

---

## MILESTONE 2 — Borrowing and Returns Workflow *(Institutional Expansion — Phase 2)*

### Objectives
Implement end-to-end borrowing requests, staff/admin approval/rejection, transactional equipment release, return processing (including partial and damaged returns), overdue tracking, and borrowing history.

### Required Features
- Additive migration creating `borrowing_requests` and `borrowing_items` tables (plus `users` role support prerequisite from Milestone 3 if student/staff logins are needed immediately).
- Student/borrower request submission with schedule (`borrow_date`, `due_date`) and real-time availability checks.
- Staff/admin approval, rejection, and physical release with InnoDB row-level locking (`SELECT ... FOR UPDATE`) to prevent double borrowing.
- Return processing workflow: full/partial returns, return condition capture, automatic damaged-item flagging, and atomic restoration of `available_quantity`.
- Overdue indicator and borrowing/return history views.

### Dependencies
- Milestone 1 complete (`quantity` & `available_quantity` present) and user roles available.

### Files Affected
- New: `sql/migrations/002_borrowing_and_returns.sql`, `borrowings.php`, `request_borrow.php`, `view_borrowing.php`, `process_return.php`
- Modified: `dashboard.php`, `view_equipment.php`, `includes/sidebar.php`, `includes/header.php`

### Acceptance Criteria
- Concurrent release requests for the last available unit cannot over-allocate (`available_quantity` never drops below 0).
- Returning equipment updates `available_quantity`, `availability_status`, and `condition_status` atomically inside a transaction.
- Overdue unreturned loans are clearly surfaced on dashboard and borrowings list.

### Test Cases
- TC-2.1: Submit request exceeding `available_quantity` -> rejected.
- TC-2.2: Approve -> release -> verify `available_quantity` decrements; return -> verify `available_quantity` increments.
- TC-2.3: Partial return + damaged return -> remaining balance stays borrowed; damaged condition updates equipment record.
- TC-2.4: Simulated rollback on DB error leaves stock unchanged.

### Completion Requirements
Transactional integrity verified, all TC-2.1–2.4 pass, docs updated.

---

## MILESTONE 3 — Administration, RBAC, Maintenance & Activity Logging

### Objectives
Introduce multi-role user management (Admin, Lab Staff, Student), server-side role-based access control, structured maintenance/repair tracking, and an immutable activity audit log.

### Required Features
- Unified `users` migration (`admin`, `staff`, `student` roles + `is_active` flag) preserving existing admin account.
- Central authorization helper (`requireRole([...])`) enforced on every route and POST action.
- User management page (`users.php` — Admin only: create, edit role, activate/deactivate, reset password).
- Maintenance workflow (`maintenance.php`, `maintenance_records` table) linked to equipment items and damaged returns.
- `activity_logs` table + viewer (`activity_logs.php` — Admin only) recording logins, CRUD, borrowing, return, and maintenance events.

### Dependencies
- Milestone 0 (and coordinated with Milestone 2 if borrower accounts are needed earlier).

### Files Affected
- New: `sql/migrations/003_users_maintenance_audit.sql`, `includes/authorize.php`, `users.php`, `maintenance.php`, `activity_logs.php`
- Modified: `includes/auth.php`, `login.php`, `profile.php`, `includes/sidebar.php`, `includes/header.php`, all protected pages (role checks + log calls)

### Acceptance Criteria
- Students cannot access admin/staff endpoints (HTTP 403 enforced server-side, not just hidden in UI).
- Deactivated users cannot log in or continue using existing sessions.
- Every create/update/delete/borrow/return/maintenance action records an audit row.

### Test Cases
- TC-3.1: Access `users.php`, `categories.php`, `delete_equipment.php` as `student` -> HTTP 403.
- TC-3.2: Deactivate user while logged in -> next request forces logout.
- TC-3.3: Create maintenance ticket -> set In Progress -> Completed -> equipment condition updates cleanly and audit log records each step.

### Completion Requirements
RBAC matrix verified across all 3 roles, audit logging verified, docs updated.

---

## MILESTONE 4 — Dashboard & Reporting Enhancements

### Objectives
Expand `dashboard.php` and `reports.php` with interactive filters, borrowing/overdue/maintenance analytics, and safe CSV export.

### Required Features
- Date range, category, location, and condition filters on `reports.php`.
- Borrowing, return, overdue, and maintenance summary sections (when Milestones 2–3 are enabled).
- Safe native PHP CSV export (`export_report.php`, neutralizing spreadsheet formula prefixes `=`, `+`, `-`, `@`).
- Refined responsive dashboard KPI cards reflecting availability and overdue alerts.

### Dependencies
- Milestone 0 (for inventory filters/CSV); Milestones 2–3 (for borrowing/overdue/maintenance reports).

### Files Affected
- New: `export_report.php`
- Modified: `dashboard.php`, `reports.php`

### Acceptance Criteria
- Report totals match direct SQL verification queries across all filter combinations.
- Exported CSV opens cleanly without formula-injection payloads.

### Test Cases
- TC-4.1: Filter report by date range + category -> verify counts against SQL.
- TC-4.2: Export CSV containing a test item named `=SUM(1,1)` -> safely escaped.

### Completion Requirements
Report reconciliation verified against live MariaDB queries; docs updated.

---

## MILESTONE 5 — Quality Assurance, Security Hardening & Performance

### Objectives
Complete full regression, security, responsive UI, and performance verification across the entire application.

### Required Features
- Login brute-force throttling / cooldown (`login.php`).
- SRI `integrity` attributes on all external CDN scripts/CSS (or local vetted vendor copies).
- Safe DOM rendering in `scan_qr.php` (replace `innerHTML` error interpolation with `textContent`).
- Full security regression checklist (SQLi, XSS, CSRF, IDOR, broken access control, session security).
- Desktop, tablet, and mobile responsive verification via Chrome DevTools.

### Dependencies
- All preceding in-scope milestones complete.

### Files Affected
- Modified: `login.php`, `scan_qr.php`, `includes/header.php`, `reports.php`, `assets/css/style.css`, `tests/`

### Acceptance Criteria
- Zero high/medium open security defects in `SECURITY_ASSESSMENT.md`.
- Zero console errors, PHP warnings/notices, or broken layouts at 375px, 768px, and 1440px viewports.

### Test Cases
- TC-5.1: 5 consecutive failed logins trigger rate-limit cooldown.
- TC-5.2: Stored/reflected XSS payloads (`<script>`, `" onload=`) in equipment name, category, notes, and search parameters render escaped.
- TC-5.3: Responsive UI inspection across all pages.

### Completion Requirements
Signed-off QA checklist recorded in `CURRENT_STATUS.md`.

---

## MILESTONE 6 — Assignment Completion, API Verification & Deployment Readiness

### Objectives
Finalize QR API resilience, complete real-webcam testing, fill presentation details, prepare deployment config, and verify live demonstration script end-to-end.

### Required Features
- Verify QRServer API generation and optional local cache/fallback handling.
- Execute real webcam QR decoding test on presentation hardware (`http://localhost` or HTTPS).
- Replace placeholders in `Create-Presentation.ps1` and `PRESENTATION_AND_DEMONSTRATION_GUIDE.md` and regenerate `College_Equipment_Inventory_Presentation.pptx`.
- Finalize deployment guide (non-root DB credentials, HTTPS, backup schedule) and clean sample password rotation before demo.

### Dependencies
- Milestone 5 complete; webcam-equipped computer available for physical QR verification.

### Files Affected
- Modified: `Create-Presentation.ps1`, `College_Equipment_Inventory_Presentation.pptx`, `PRESENTATION_AND_DEMONSTRATION_GUIDE.md`, `PROJECT_DOCUMENTATION.md`, `CURRENT_STATUS.md`, `CHANGELOG.md`

### Acceptance Criteria
- Full 12-step live demonstration script runs end-to-end with zero errors.
- No unfilled placeholder text remains in presentation slides or guide.

### Test Cases
- TC-6.1: Full dry-run of Steps 1–12 in `PRESENTATION_AND_DEMONSTRATION_GUIDE.md`.
- TC-6.2: Physical QR label print + webcam scan resolves exact equipment record.

### Completion Requirements
All documentation synchronized, clean git history, demo-ready deployment verified.
