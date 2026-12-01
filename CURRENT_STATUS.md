# Current Project Status — College Equipment Inventory Management System

**Last Updated:** December 2, 2026  
**Single Source of Truth**

---

## 1. Current Milestone

- **Active Milestone:** **MILESTONE 0 — Stabilization & Live Runtime Verification: COMPLETED** *(with two non-code environment/hardware items noted under Remaining Blockers)*.
- **Next Recommended Milestone:** **MILESTONE 1 — Core Inventory Enhancements** *(if expanding to the institutional platform)* **OR** **MILESTONE 5 — Quality Assurance & Security Hardening** *(if preserving the original single-administrator project scope)*.

---

## 2. Environment & Database Status

- **Web Server:** XAMPP Apache 2.4.71 running on port `80` (`httpd.exe -t` -> `Syntax OK`).
- **Workspace Mapping:** NTFS directory junction `C:\xampp\htdocs\equipment_inventory` -> `C:\Users\DAVE\Desktop\college-equipment-inventory-` (zero duplicate copies; live at `http://localhost/equipment_inventory/`).
- **Database Server:** XAMPP MariaDB 10.11.19 running on port `3306`.
- **Database State:** `college_equipment_inventory` imported and verified via PDO (`admins = 1`, `categories = 5`, `equipment_records = 5`).
- **PHP Runtime:** PHP 8.5.13 (`pdo_mysql`, `mbstring`, `session`, `curl`, `random`, `hash` active). Unsigned `php_openssl.dll` and `php_pdo_sqlite.dll` are blocked by Windows 11 Application Control policy; this does **not** impact MySQL PDO connectivity, `random_bytes()`, or browser-loaded HTTPS CDNs/QRServer images.

---

## 3. Feature Status Summary

### Verified Live via Apache + MariaDB HTTP Suite (`IMPLEMENTED AND VERIFIED`)
- PDO database connection + optional `CEI_DB_*` env vars & gitignored `config/database.local.php` (`config/database.php`, `config/database.local.example.php`)
- Apache `.htaccess` protection (root + `config/`, `includes/`, `sql/`, `tests/`) blocking `.git/`, `*.sql`, `*.md`, `*.ps1`, `*.pptx`, internal PHP includes, and directory browsing (`HTTP 403`)
- Baseline HTTP security headers (`X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`)
- Session authentication with login session ID regeneration, CSRF token rotation on login, password-change session ID regeneration + CSRF rotation, and CSRF-protected POST `logout.php` (`HTTP 405` on GET, `HTTP 403` without CSRF)
- Balanced `<main>...</main>` HTML structure across `login.php` and all 10 protected pages
- Responsive header/sidebar layout without desktop duplicate navigation links (`d-md-none` on mobile collapse links) and restored `--cei-bg` theme color (`.bg-light` override removed)
- Shared helper extraction (`includes/helpers.php`: `e()`, `getConditionBadgeClass()`, `escapeLikePattern()`)
- Synchronized server + client equipment search/filtering (`equipment.php` + `assets/js/app.js`, including category-name matching and automatic reload when clearing/widening `data-server-search`)
- Client-side `pattern="[A-Za-z0-9\-_]+"` validation on `asset_tag` inputs and password-confirmation match + 72-byte max validation on `profile.php`
- Consolidated print stylesheet in `assets/css/style.css` (removed duplicate inline `<style media="print">` from `reports.php`)
- Reversible Equipment CRUD, Category CRUD + `ON DELETE RESTRICT` check, Reports, Profile/Password updates, QRServer PNG generation (`HTTP 200 image/png`), and manual QR tag lookup

### In Progress
- None (Milestone 0 stabilization complete).

### Pending (Future Milestones)
- Interactive Chrome DevTools visual walkthrough & physical webcam QR scan test (see Remaining Blockers)
- Login rate-limiting & CDN SRI hashes (Milestone 5)
- Presentation placeholder completion (Milestone 6)
- Optional institutional modules: Departments/Locations/Quantities/Archiving (Milestone 1), Borrowing & Returns (Milestone 2), Multi-role RBAC/Maintenance/Audit Logs (Milestone 3), Filtered/CSV Reports (Milestone 4)

---

## 4. Latest Verified Test Results (2026-12-02)

| Test Category | Method / Tool | Status | Details |
|---|---|---|---|
| PHP syntax lint (all 22 `.php` files) | `C:\xampp\php\php.exe -l` | **PASSED** | 22/22 files, 0 syntax errors |
| JavaScript syntax check | `node --check assets/js/app.js` | **PASSED** | Exit code 0 |
| Apache config validation | `C:\xampp\apache\bin\httpd.exe -t` | **PASSED** | `Syntax OK` |
| Automated Live HTTP/DB/Security/CRUD Suite | `tests/verify_milestone0.php` against `http://localhost/equipment_inventory` | **PASSED** | **64/64 assertions passed, 0 failed** (DB counts, 14 `.htaccess` 403 blocks, 10 auth redirects, balanced `<main>` on 11 pages, security headers, SQLi rejection, session & CSRF rotation, POST logout, Equipment CRUD, Category FK block, QR lookup, Reports, Profile & Password change) |
| QRServer API reachability | `curl.exe -I` (`api.qrserver.com`) | **PASSED** | `HTTP/1.1 200 OK`, `Content-Type: image/png` |
| Automated Chrome DevTools UI walkthrough | `browser` subagent (`chrome_devtools` MCP) | **BLOCKED** | Chrome remote debugging not active (`DevToolsActivePort` missing in default Chrome profile). Application is live at `http://localhost/equipment_inventory/` for manual browser inspection or once remote debugging is enabled in `chrome://inspect/#remote-debugging`. |
| Physical webcam QR decoding | Browser camera + `html5-qrcode` | **NOT TESTED** | Pending active browser session, user camera permission, and physical webcam hardware. |

---

## 5. Known Remaining Issues & Blockers

| ID | Severity | Status | Description |
|---|---|---|---|
| BLK-01 | Environment | **Blocked** | Automated Chrome DevTools attachment requires enabling remote debugging (`chrome://inspect/#remote-debugging`) in Google Chrome. |
| BLK-02 | Hardware | **Not Tested** | Physical webcam QR code scanning remains to be confirmed on the final presentation device. |
| ENV-01 | Low | **Documented** | Windows 11 Application Control blocks unsigned `C:\xampp\php\ext\php_openssl.dll` and `php_pdo_sqlite.dll` (no OS policy was modified). Does not block any current PHP/MySQL/browser feature; would only affect future server-side PHP HTTPS cURL calls. |
| SEC-01 | Medium | **Deferred (M5)** | Login brute-force throttling on `login.php` and SRI `integrity` hashes on Bootstrap Icons / Chart.js / `html5-qrcode` CDNs scheduled for Milestone 5. |
| DOC-01 | Low | **Deferred (M6)** | Presenter name, college, course, and date placeholders remain in `Create-Presentation.ps1` and `PRESENTATION_AND_DEMONSTRATION_GUIDE.md`. |
