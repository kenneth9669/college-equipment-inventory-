# Current Project Status — College Equipment Inventory Management System

**Last Updated:** December 2, 2026  
**Single Source of Truth**

---

## 1. Current Milestone

- **Active Milestone:** **MILESTONE 2 — Core Inventory Enhancements: COMPLETED**
- **Completed Milestones:**
  - **Milestone 0:** Stabilization, Security Hardening & Live Runtime Verification (`128ab47`)
  - **Milestone 1:** Tabler UI (`1.0.0-beta20` + Tabler Icons Webfont) Frontend Refactoring (`0e7a19c`)
  - **Milestone 2:** Core Inventory Enhancements (Departments, Structured Locations, Quantities, Derived Availability, Soft Archiving, Multi-Filter Pagination)
- **Next Recommended Milestone:** **Borrowing & Returns Workflow** *(or Multi-Role RBAC & Activity Logging if borrowing requires staff/student accounts first)*.

---

## 2. Environment & Database Status

- **Web Server:** XAMPP Apache 2.4.71 running on port `80` (`http://localhost/equipment_inventory/` via NTFS junction `C:\xampp\htdocs\equipment_inventory`).
- **Database Server:** XAMPP MariaDB 10.11.19 running on port `3306` (`college_equipment_inventory`).
- **Database Backup & Migration:**
  - Pre-migration backup saved at `sql/backups/pre_milestone2_backup.sql` (gitignored).
  - Idempotent additive migration `sql/migrations/001_milestone2_core_inventory.sql` executed and re-run verified.
  - Current baseline records intact: `1` admin, `5` categories, `5` departments, `5` structured locations, `5` active equipment records (`0` archived).
  - DB constraints active: `fk_equipment_category`, `fk_equipment_department`, `fk_equipment_location` (`ON UPDATE CASCADE ON DELETE RESTRICT`), and `chk_equipment_quantities` (`total_qty >= 1 AND available_qty <= total_qty`).

---

## 3. Completed Features (`IMPLEMENTED AND VERIFIED` via Live HTTP + PDO Suites)

- **Departments Management (`departments.php`):**
  - Full CRUD (create, search, view active/archived counts, edit, delete) with Tabler modal confirmation and FK/app protection preventing deletion of departments referenced by active or archived equipment.
- **Structured Locations (`locations.php`):**
  - Hierarchical `Building` -> `Room / Laboratory` -> `Cabinet / Storage Location` management, building filtering, search, transactional `equipment_records.location` label synchronization on edit, and safe delete protection.
- **Quantity Management (`add_equipment.php`, `edit_equipment.php`, `view_equipment.php`):**
  - `total_qty` (>= 1) and `available_qty` (`0 <= available_qty <= total_qty`) enforced client-side, server-side in PHP, and at database level via `CHECK` constraint.
- **Derived Availability Statuses (`includes/helpers.php`, `equipment.php`, `dashboard.php`):**
  - Deterministically computed from real data (`Needs Repair` -> `Maintenance`; `available_qty == 0` -> `All Borrowed`; `available_qty < total_qty` and `<= 1/3` or `== 1` -> `Low Stock`; otherwise `Available`).
- **Soft Archiving & Restoration (`delete_equipment.php`, `archived_equipment.php`, `view_equipment.php`):**
  - Replaced permanent deletion with `archived_at` soft archiving; archived records are excluded from active inventory lists, dashboard KPIs, and active reports while remaining viewable, searchable, and restorable under `archived_equipment.php`.
- **Enhanced Multi-Filter Search & Server Pagination (`equipment.php`, `assets/js/app.js`):**
  - Search across asset tag, name, serial number, category, department, and structured location; filter by department, location, category, derived availability, and condition; server-side pagination (`15` per page) preserving all active filters across page links.
- **Synchronized Dashboard, Reports, QR & Categories (`dashboard.php`, `reports.php`, `scan_qr.php`, `categories.php`):**
  - Live active-inventory KPIs and unit totals (`available_units / total_units`), department/category/location groupings, archive-aware counts, and QR lookup showing department, structured location, quantity, and archive status.

### In Progress
- None.

### Pending (Future Milestones)
- Interactive Chrome DevTools visual walkthrough & physical webcam QR scan test (see Blockers)
- Borrowing & Returns workflow (`borrowing_requests`, `borrowing_items`, transactional stock release/return)
- Multi-role RBAC (`admin`, `staff`, `student`), Maintenance tracking, Activity Logging
- Login rate-limiting & remaining external script (`Chart.js`, `html5-qrcode`) SRI/local hosting
- Presentation placeholder completion (`Create-Presentation.ps1`, `PRESENTATION_AND_DEMONSTRATION_GUIDE.md`)

---

## 4. Latest Verified Test Results (2026-12-02)

| Test Category | Tool / Suite | Status | Result |
|---|---|---|---|
| PHP syntax check (all 27 `.php` files) | `C:\xampp\php\php.exe -l` | **PASSED** | `27/27` passed (`0` errors) |
| JavaScript syntax check | `node --check assets/js/app.js` | **PASSED** | Exit code `0` |
| Milestone 2 Core Inventory Suite | `tests/verify_milestone2.php` | **PASSED** | **`25/25` passed, `0` failed** (migration integrity, `CHECK` constraint, auth/CSRF on new routes, Departments CRUD & historical delete block, Structured Locations CRUD & label sync, negative/overflow qty rejection, all 4 derived availability statuses, soft archive & restore, multi-filter server pagination) |
| Milestone 1 Tabler UI Suite | `tests/verify_milestone1.php` | **PASSED** | **`32/32` passed, `0` failed** (Tabler assets HTTP 200, sibling order, active nav on all 13 routes, modals, pagination clamping, all discovered internal GET links & POST actions valid) |
| Milestone 0 Security & Regression Suite | `tests/verify_milestone0.php` | **PASSED** | **`64/64` passed, `0` failed** (`.htaccess` 403 blocks, security headers, auth redirects, SQLi block, CSRF 403, POST logout, reversible Equipment & Category CRUD, QR lookup, Reports, Profile/Password rotation) |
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
