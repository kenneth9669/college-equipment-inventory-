# Testing & Quality Assurance Report — College Equipment Inventory Management System

**Report Date:** December 2, 2026  
**Verified Commit Baseline:** Milestone 5 (final QA, security hardening & deployment preparation on `main`)  
**Runtime Environment:** XAMPP Apache 2.4.71 + MariaDB 10.11.19 + PHP 8.5.13 (`http://localhost/equipment_inventory/`)

---

## 1. Automated Tests Executed

| Suite / Check | Scope Covered | Result |
|---|---|---|
| `C:\xampp\php\php.exe -l` across all 41 `.php` files | PHP 8.5 syntax validation across root, `config/`, `includes/`, `tests/` | **41 / 41 passed (`0` failures)** |
| `node --check assets/js/app.js` | Frontend Vanilla JS syntax verification | **Passed (exit `0`)** |
| `tests/verify_milestone0.php` | DB connectivity, `.htaccess` HTTP 403 guards, security headers, SQLi login rejection, CSRF rejection, GET/POST logout, equipment/category CRUD, QR lookup, profile/password rotation | **64 / 64 passed, `0` failed** |
| `tests/verify_milestone1.php` | Local Tabler Core `1.0.0-beta20` & Icons assets, `.navbar-vertical` sibling layout, active nav state across 22 authenticated routes, 75 unique internal GET URLs (`0` broken), 14 POST form targets, pagination bounds | **41 / 41 passed, `0` failed** |
| `tests/verify_milestone2.php` | Departments & structured locations CRUD + in-use deletion blocks, location sync, DB `CHECK` constraint on `available_qty <= total_qty`, derived availability states, soft archiving/restoration, server pagination & filter preservation | **25 / 25 passed, `0` failed** |
| `tests/verify_milestone3.php` | Multi-role login (`Administrator`, `Staff`, `Student`), 12 Student HTTP 403 RBAC blocks, ownership 403 check, archived/maintenance/date/qty validation, approval without stock deduction, transactional `SELECT ... FOR UPDATE` release, over-release protection, partial `Good`/`Damaged`/`Incomplete` return rules, dynamic `Overdue` detection, cancellation | **37 / 37 passed, `0` failed** |
| `tests/verify_milestone4.php` | Admin-only 403 enforcement (`users.php`, `activity_logs.php`, `includes/audit.php`), Staff access to `maintenance.php`, temporary password creation & one-time display, zero leaked `$2y$` hashes, self-deactivation/demotion blocks, forced first-login password change redirect, password reset lifecycle, `Damaged` return auto-creating linked `Open` `maintenance_records` without restoring `available_qty`, maintenance resolution, 14 audit actions verified | **36 / 36 passed, `0` failed** |
| `tests/verify_milestone5.php` | `.htaccess` HTTP 403 on `/docs/` and markdown guides, session cookie `HttpOnly` & `SameSite=Lax` flags, security headers, live-session DB sync on role demotion (immediate HTTP 403) and account deactivation (immediate forced logout -> `login.php`), `scan_qr.php` Edit-button RBAC hiding for Students, 5-attempt login brute-force throttling (`HTTP 429` + audit log), DB `CHECK` constraint & PDO transaction rollback integrity | **17 / 17 passed, `0` failed** |

**Combined Automated Pass Count:** **220 passed, 0 failed** across all 6 PHP suites (`verify_milestone0.php`–`verify_milestone5.php`), `41/41` PHP lint checks, and JS syntax check.

---

## 2. Defects & Security Gaps Discovered and Fixed in Milestone 5

| ID | Area | Finding | Resolution Applied |
|---|---|---|---|
| **QA-M5-01** | Active Session Enforcement (`includes/auth.php`) | Authenticated sessions previously relied only on cached `$_SESSION` values, allowing a deactivated or demoted user with an existing cookie to retain access until logout. | Added `syncSessionWithDatabase()` inside `requireAdminLogin()` to re-verify `is_active`, `role`, `full_name`, and `must_change_password` against MariaDB before authorization checks run; deactivated sessions are immediately destroyed and redirected to `login.php`. |
| **QA-M5-02** | Brute-Force Login Protection (`login.php`) | Failed login attempts had no rate limit or cooldown window. | Added IP/username failure tracking against `activity_logs` (5-minute sliding window): 5 username failures or 15 IP failures trigger `HTTP 429 Too Many Requests`, a cooldown notice, and an `auth.login_throttled` audit entry. |
| **QA-M5-03** | Production Error Suppression (`config/database.php`) | XAMPP defaults can display PHP notices/warnings in HTTP responses if deployed without host `php.ini` tuning. | Added `CEI_APP_ENV`-aware initialization forcing `display_errors = 0`, `display_startup_errors = 0`, and `log_errors = 1` outside local development mode, plus `global $pdo;` safety for nested includes. |
| **QA-M5-04** | Cookie Security Behind TLS Proxies (`includes/auth.php`) | Cookie `Secure` detection checked only `$_SERVER['HTTPS']`. | Extended check to inspect `SERVER_PORT === 443` and `HTTP_X_FORWARDED_PROTO === 'https'`. |
| **QA-M5-05** | Documentation Directory Exposure (`.htaccess`) | Newly introduced `docs/` directory was not listed in the `mod_rewrite` directory block rule. | Added `docs` to the `RewriteRule` (`^(?:\.git|config|docs|includes|sql|tests)(?:/|$) - [F,L,NC]`). |
| **QA-M5-06** | UI RBAC Consistency (`scan_qr.php`) | Student QR lookup results rendered an **Edit** link pointing to a Staff/Admin route that returns HTTP 403. | Wrapped the **Edit** button in `isStaffOrAdmin()` check. |
| **QA-M5-07** | Regression Cleanup Foreign Key (`tests/verify_milestone3.php`) | After Milestone 4 linked `Damaged`/`Incomplete` returns to `maintenance_records` (`fk_mr_equipment` `ON DELETE RESTRICT`), `verify_milestone3.php` cleanup hit FK constraint when deleting its temporary test equipment. | Updated cleanup in `tests/verify_milestone3.php` to remove temporary `maintenance_records` rows created for its test items prior to removing those temporary equipment records. |

---

## 3. Remaining Limitations & Manual Tests Still Required

1. **Automated Browser Inspection (`BLOCKED`):**
   - **Limitation:** Headless/automated Chrome DevTools MCP (`DevToolsActivePort`) was not enabled in this local Windows environment, so rendered visual layout across viewports could not be driven automatically.
   - **Code-Level Responsive Verification Performed:** Verified via source audit that all 16 tabular pages use `.table-responsive`, shared layout uses Tabler `.layout-fluid` + collapsible `.navbar-vertical`, `.navbar-collapse:not(.show)` hides collapsed mobile menus under `991.98px`, and `tests/verify_milestone1.php` verified balanced DOM/active states across 22 routes.
   - **Manual Browser Verification Checklist (Desktop `1440px`, Tablet `768px`, Mobile `375px`):**
     - Log in as `Administrator`, `Staff`, and `Student` in Chrome/Edge; confirm no horizontal page overflow outside `.table-responsive`.
     - Toggle mobile sidebar menu (`< lg`) across `dashboard.php`, `equipment.php`, `users.php`, `maintenance.php`, and `activity_logs.php`.
     - Open Bootstrap/Tabler modals (`New User`, `Edit User`, `Log Maintenance Issue`, `Update Maintenance Record`, `Reject Borrowing`, `Archive Equipment`) at mobile & desktop widths.
2. **Physical Webcam QR Scanning (`NOT TESTED`):**
   - Requires a physical webcam and user camera permission prompt on `http://localhost/equipment_inventory/scan_qr.php` or HTTPS.
3. **External Optional CDN Assets (`Chart.js`, `html5-qrcode`, `api.qrserver.com`):**
   - Core pages, forms, tables, and Tabler UI work 100% locally offline; chart rendering (`reports.php`), QR code PNG generation (`view_equipment.php`), and live camera decoding (`scan_qr.php`) degrade gracefully offline and require internet connectivity when enabled.
4. **Presentation Placeholders (`Create-Presentation.ps1`, `PRESENTATION_AND_DEMONSTRATION_GUIDE.md`):**
   - Presenter/institution/date fields remain customizable by the final presenter prior to academic delivery.
