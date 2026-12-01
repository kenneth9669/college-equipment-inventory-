# Current Project Status — College Equipment Inventory Management System

**Last Updated:** December 2, 2026  
**Single Source of Truth**

---

## 1. Current Milestone

- **Active Milestone:** **MILESTONE 5 — Final QA, Security, Documentation & Deployment Preparation: COMPLETED**
- **Completed Milestones:**
  - **Milestone 0:** Stabilization, Security Hardening & Live Runtime Verification (`128ab47`)
  - **Milestone 1:** Tabler UI (`1.0.0-beta20` + Tabler Icons Webfont) Frontend Refactoring (`0e7a19c`)
  - **Milestone 2:** Core Inventory Enhancements (`a4bbd90`)
  - **Milestone 3:** Borrowing & Returns Management (`7bcfb88`)
  - **Milestone 4:** Administration, Maintenance & Activity Logging (`058c5df`)
  - **Milestone 5:** Final QA, Security Hardening, Documentation (`README.md`, `docs/`) & Deployment Preparation
- **Project State:** Code-complete, verified across all automated functional, security, and transactional integrity suites (`220/220` assertions passing), and prepared for Apache + PHP 8 + MySQL/MariaDB deployment.

---

## 2. Environment & Database Status

- **Web Server:** XAMPP Apache 2.4.71 running on port `80` (`http://localhost/equipment_inventory/` via NTFS junction `C:\xampp\htdocs\equipment_inventory`).
- **Database Server:** XAMPP MariaDB 10.11.19 running on port `3306` (`college_equipment_inventory`).
- **Database Backup & Migration:**
  - Pre-Milestone 4 backup saved at `sql/backups/pre_milestone4_backup.sql` (gitignored).
  - Idempotent additive migration `sql/migrations/003_milestone4_admin_maintenance_audit.sql` executed and re-run verified (also synchronized in `sql/database.sql`).
  - Baseline records intact: `3` accounts (`Administrator`, `Staff`, `Student`), `5` categories, `5` departments, `5` structured locations, `5` active equipment records, `0` borrowing records, `0` maintenance records.

---

## 3. Completed Features (`IMPLEMENTED AND VERIFIED` via Live HTTP + PDO Suites)

- **Multi-Role Accounts & Server-Side RBAC (`includes/auth.php`, `login.php`, `profile.php`, `includes/sidebar.php`):**
  - Supports `Administrator`, `Staff`, and `Student` roles with active-account checks on login and `requireRole()` HTTP 403 enforcement on every restricted route/POST action.
  - Role-aware sidebar navigation and top-bar role badges (`bg-blue-lt`, `bg-purple-lt`, `bg-green-lt`).
- **Borrowing Requests & Ownership Tracking (`submit_borrowing.php`, `my_borrowings.php`, `view_borrowing.php`, `borrowing_history.php`):**
  - Students, Staff, and Administrators can submit requests with unique `BRW-YYYYMMDD-XXXXXX` references, date validation, quantity bounds, and strict blocks against archived or `Needs Repair` equipment.
  - Ownership checks restrict Students to viewing/cancelling only their own requests and history (HTTP 403 otherwise).
- **Review & Approval Workflow (`manage_borrowings.php`, `view_borrowing.php`):**
  - Staff & Administrators can review pending requests, approve (`Pending` -> `Approved`) without prematurely reducing `available_qty`, or reject with required remarks.
- **Transactional Equipment Release (`release_equipment.php`):**
  - Uses `beginTransaction()` + `SELECT ... FOR UPDATE` row-level locking on `borrowing_requests` and `equipment_records` to prevent concurrent over-borrowing, decrements `available_qty`, and records an audit row in `borrowing_releases`.
- **Returns Management & Condition Rules (`returns.php`):**
  - Supports full and partial returns (`Partially Returned` -> `Returned`) with `Good`, `Damaged`, and `Incomplete` conditions logged in `borrowing_returns`.
  - `Good` returns restore `available_qty` (capped at `total_qty`); `Damaged` and `Incomplete` returns do **not** automatically become available; over-returning beyond outstanding quantity is blocked.
- **Automatic Overdue Detection (`includes/helpers.php`, `dashboard.php`, `manage_borrowings.php`, `returns.php`):**
  - Dynamically derives `Overdue` status in SQL and PHP when `status IN ('Released', 'Partially Returned')`, `outstanding_qty > 0`, and `expected_return_date < CURDATE()`—displaying live overdue counters and overdue tables on the dashboard without manual status updates.
- **Administrator User Management (`users.php`, `includes/auth.php`, `login.php`, `profile.php`):**
  - Admin-only user listing (with search, role, status, and department filters plus pagination), creation, editing, activation/deactivation, and password resets.
  - Enforces server-side protections against self-deactivation, self-demotion, and modifying/deactivating the last active `Administrator`.
  - Uses CSPRNG temporary initial/reset passwords hashed with `password_hash()` (shown once upon creation/reset, never logged or displayed again) and sets `must_change_password = 1`, redirecting users on login to `profile.php` until they set a new password.
- **Maintenance Records & Damaged/Incomplete Return Linkage (`maintenance.php`, `returns.php`):**
  - Staff and Administrators can create manual maintenance records (`Manual Inspection`) and track lifecycle (`Open` -> `In Progress` -> `Resolved`) with assignee and required resolution notes on resolve.
  - Recording a `Damaged` or `Incomplete` return in `returns.php` transactionally auto-creates an `Open` `maintenance_records` entry linked to `equipment_id` and `borrowing_return_id` without automatically restoring damaged/incomplete units to `available_qty`.
- **Activity Audit Logging (`includes/audit.php`, `activity_logs.php`):**
  - Logs authentication events, user/account administration, inventory/category/department/location mutations, borrowing approvals/releases/returns/cancellations, and maintenance lifecycle events without storing passwords, hashes, session IDs, or CSRF tokens.
  - Admin-only `activity_logs.php` viewer with search, entity, action, date range filters, and server pagination.

- **Final QA, Security & Deployment Preparation (`includes/auth.php`, `login.php`, `config/database.php`, `scan_qr.php`, `.htaccess`, `README.md`, `docs/`):**
  - Added live database session synchronization (`syncSessionWithDatabase()`) forcing immediate logout on account deactivation and immediate permission updates on role change, plus proxy-aware HTTPS session cookie handling.
  - Added IP/username login brute-force cooldown (`HTTP 429` after 5 username or 15 IP failures in 5 minutes + `auth.login_throttled` audit log).
  - Configured production-safe error suppression (`display_errors = 0`, `log_errors = 1`) in `config/database.php`, blocked `/docs/` via `.htaccess`, and hid the `Edit` action from Students on `scan_qr.php`.
  - Delivered `README.md`, `docs/USER_MANUAL.md`, `docs/DEPLOYMENT_GUIDE.md`, and `docs/TESTING_REPORT.md`.

### In Progress
- None.

### Pending (Manual Hardware / Presentation Only)
- Interactive desktop/tablet/mobile browser walkthrough and physical webcam QR scan test (see `docs/TESTING_REPORT.md`)
- Presentation placeholder customization (`Create-Presentation.ps1`, `PRESENTATION_AND_DEMONSTRATION_GUIDE.md`) and initial password rotation prior to live demo/hosting

---

## 4. Latest Verified Test Results (2026-12-02)

| Test Category | Tool / Suite | Status | Result |
|---|---|---|---|
| PHP syntax check (all 41 `.php` files) | `C:\xampp\php\php.exe -l` | **PASSED** | `41/41` passed (`0` errors) |
| JavaScript syntax check | `node --check assets/js/app.js` | **PASSED** | Exit code `0` |
| Milestone 5 Final QA & Security Suite | `tests/verify_milestone5.php` | **PASSED** | **`17/17` passed, `0` failed** |
| Milestone 4 Admin, Maintenance & Audit Suite | `tests/verify_milestone4.php` | **PASSED** | **`36/36` passed, `0` failed** |
| Milestone 3 Borrowing & Returns Suite | `tests/verify_milestone3.php` | **PASSED** | **`37/37` passed, `0` failed** |
| Milestone 2 Core Inventory Suite | `tests/verify_milestone2.php` | **PASSED** | **`25/25` passed, `0` failed** |
| Milestone 1 Tabler UI Suite | `tests/verify_milestone1.php` | **PASSED** | **`41/41` passed, `0` failed** (all 22 routes & discovered links/forms verified) |
| Milestone 0 Security & Regression Suite | `tests/verify_milestone0.php` | **PASSED** | **`64/64` passed, `0` failed** |
| Automated Chrome DevTools UI inspection | `browser` subagent (`chrome_devtools` MCP) | **BLOCKED** | Chrome remote debugging (`DevToolsActivePort`) not enabled locally. App is live at `http://localhost/equipment_inventory/`. |
| Physical webcam QR scanning | Browser camera + `html5-qrcode` | **NOT TESTED** | Pending active browser window, user camera permission, and webcam hardware. |

---

## 5. Known Remaining Issues & Blockers

| ID | Severity | Status | Description |
|---|---|---|---|
| BLK-01 | Environment | **Blocked** | Chrome remote debugging (`DevToolsActivePort`) is disabled locally, blocking automated Chrome DevTools screenshots/viewport driving. |
| BLK-02 | Hardware | **Not Tested** | Physical webcam QR code decoding remains pending test on final presentation hardware. |
| ENV-01 | Low | **Documented** | Windows 11 Application Control blocks unsigned `php_openssl.dll` and `php_pdo_sqlite.dll` in XAMPP PHP CLI (`pdo_mysql` unaffected). |
| SEC-01 | Low | **Mitigated / Documented** | Login brute-force throttling implemented in `login.php` (`HTTP 429`). External `Chart.js` / `html5-qrcode` CDNs remain optional with graceful offline fallback documented in `docs/DEPLOYMENT_GUIDE.md`. |
| DOC-01 | Low | **Deferred** | Presenter/course/date placeholders in `Create-Presentation.ps1` and `PRESENTATION_AND_DEMONSTRATION_GUIDE.md`. |
