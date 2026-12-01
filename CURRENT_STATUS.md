# Current Project Status — College Equipment Inventory Management System

**Last Updated:** December 2, 2026  
**Single Source of Truth**

---

## 1. Current Milestone

- **Active Milestone:** **MILESTONE 3 — Borrowing & Returns Management: COMPLETED**
- **Completed Milestones:**
  - **Milestone 0:** Stabilization, Security Hardening & Live Runtime Verification (`128ab47`)
  - **Milestone 1:** Tabler UI (`1.0.0-beta20` + Tabler Icons Webfont) Frontend Refactoring (`0e7a19c`)
  - **Milestone 2:** Core Inventory Enhancements (`a4bbd90`)
  - **Milestone 3:** Borrowing & Returns Management (Multi-role RBAC, Requests, Approval/Rejection, Transactional Releases & Returns, Overdue Tracking)
- **Next Recommended Milestone:** **Administration, Maintenance & Activity Logging** *(or Quality Assurance & Final Hardening / Presentation Completion if keeping the current feature set)*.

---

## 2. Environment & Database Status

- **Web Server:** XAMPP Apache 2.4.71 running on port `80` (`http://localhost/equipment_inventory/` via NTFS junction `C:\xampp\htdocs\equipment_inventory`).
- **Database Server:** XAMPP MariaDB 10.11.19 running on port `3306` (`college_equipment_inventory`).
- **Database Backup & Migration:**
  - Pre-Milestone 3 backup saved at `sql/backups/pre_milestone3_backup.sql` (gitignored).
  - Idempotent additive migration `sql/migrations/002_milestone3_borrowing_returns.sql` executed and re-run verified (also synchronized in `sql/database.sql`).
  - Baseline records intact: `3` accounts (`admin` / `Administrator`, `staff` / `Staff`, `student` / `Student`), `5` categories, `5` departments, `5` structured locations, `5` active equipment records, `0` borrowing records.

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

### In Progress
- None.

### Pending (Future Milestones)
- Interactive Chrome DevTools visual walkthrough & physical webcam QR scan test (see Blockers)
- Full User Administration CRUD, Maintenance Management, and Activity Audit Logging
- Login rate-limiting & remaining external script (`Chart.js`, `html5-qrcode`) SRI/local hosting
- Presentation placeholder completion (`Create-Presentation.ps1`, `PRESENTATION_AND_DEMONSTRATION_GUIDE.md`)

---

## 4. Latest Verified Test Results (2026-12-02)

| Test Category | Tool / Suite | Status | Result |
|---|---|---|---|
| PHP syntax check (all 35 `.php` files) | `C:\xampp\php\php.exe -l` | **PASSED** | `35/35` passed (`0` errors) |
| JavaScript syntax check | `node --check assets/js/app.js` | **PASSED** | Exit code `0` |
| Milestone 3 Borrowing & Returns Suite | `tests/verify_milestone3.php` | **PASSED** | **`37/37` passed, `0` failed** (multi-role logins, 12 Student HTTP 403 RBAC blocks, ownership 403 block, archived/maintenance/date/qty rejections, approve without stock reduction, transactional release & over-borrowing block, partial Good/Damaged/Incomplete returns, dynamic Overdue detection & dashboard counters, cancellation & cleanup) |
| Milestone 2 Core Inventory Suite | `tests/verify_milestone2.php` | **PASSED** | **`25/25` passed, `0` failed** |
| Milestone 1 Tabler UI Suite | `tests/verify_milestone1.php` | **PASSED** | **`38/38` passed, `0` failed** (all 19 routes & discovered links/forms verified) |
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
| SEC-01 | Medium | **Deferred** | Login rate-limiting (`login.php`) and SRI/local copies for `Chart.js` & `html5-qrcode` CDNs scheduled for QA Hardening milestone. |
| DOC-01 | Low | **Deferred** | Presenter/course/date placeholders in `Create-Presentation.ps1` and `PRESENTATION_AND_DEMONSTRATION_GUIDE.md`. |
