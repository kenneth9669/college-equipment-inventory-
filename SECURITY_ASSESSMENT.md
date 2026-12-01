# Security Assessment — College Equipment Inventory Management System

**Last Updated:** December 2, 2026 (Post-Milestone 0 Hardening)  
**Methodology:** Static source review + live HTTP security verification (`tests/verify_milestone0.php` against Apache 2.4.71 & MariaDB 10.11.19).

---

## 1. Verified Active Security Controls

| Control | Status | Verification Evidence |
|---|---|---|
| SQL Injection Prevention | **Verified** | Real PDO prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`), `escapeLikePattern()` in `includes/helpers.php`, SQLi login test rejected (`[PASS]`). |
| Sensitive File & Directory Protection | **Verified** | Root + subdirectory `.htaccess` (`Options -Indexes`, `RewriteRule`, `FilesMatch`) plus PHP direct-execution guards; 14 sensitive paths (`/sql/database.sql`, `/config/database.php`, `/.git/HEAD`, `/includes/*`, `/tests/*`, `*.md`, `*.ps1`, `*.pptx`, `/assets/`) verified returning **HTTP 403**. |
| HTTP Security Headers | **Verified** | `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, and `Referrer-Policy: strict-origin-when-cross-origin` emitted via both `.htaccess` (`mod_headers`) and `includes/auth.php` (`[PASS]`). |
| Session & Cookie Hardening | **Verified** | `session.use_strict_mode = 1`, `HttpOnly`, `SameSite=Lax`, auto `Secure` on HTTPS, `session_regenerate_id(true)` + CSRF rotation on **both** login and password change (`[PASS]`). |
| CSRF Enforcement (Including Logout) | **Verified** | 32-byte `random_bytes()` + `hash_equals()`; missing CSRF returns **HTTP 403** across `add_equipment.php`, `categories.php`, `profile.php`, and `logout.php`; GET `logout.php` rejected with **HTTP 405** (`[PASS]`). |
| Password Storage & Bounds | **Verified** | `password_hash(..., PASSWORD_DEFAULT)`, `password_verify()`, 8–72 character server & client bounds (prevents bcrypt 72-byte truncation). |
| XSS & DOM Safety | **Verified** | Centralized `e()` (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`), `JSON_HEX_*` flags in `reports.php`, and `textContent` DOM error rendering in `scan_qr.php`. |
| Local Credential Separation | **Verified** | `config/database.php` supports `CEI_DB_*` environment variables and gitignored `config/database.local.php` (template in `config/database.local.example.php`). |

---

## 2. Resolved Milestone 0 Findings

- **[RESOLVED — High]** Direct web exposure of `sql/database.sql`, `config/`, `includes/`, `.git/`, docs, and directory indexes -> Fixed via `.htaccess` rules + PHP direct-script guards (verified HTTP 403).
- **[RESOLVED — High]** Hardcoded-only DB config with no gitignored local override -> Fixed via `CEI_DB_*` env support + `config/database.local.php` + `.gitignore`. *(Note: default seeded `admin` / `Admin@123` remains in `sql/database.sql` for local development convenience and must still be rotated before public/demo use.)*
- **[RESOLVED — Medium]** Missing HTTP security headers -> Fixed in `.htaccess` and `includes/auth.php`.
- **[RESOLVED — Medium]** GET-based logout CSRF -> Fixed; `logout.php` requires POST + valid CSRF token; navbar and sidebar updated to POST forms.
- **[RESOLVED — Medium]** Session ID not regenerated on password change & CSRF token not rotated on login -> Fixed via `regenerateAdminSession()` in `includes/auth.php` and `profile.php`.
- **[RESOLVED — Low]** `innerHTML` error interpolation in `scan_qr.php` & missing 72-byte password cap in `profile.php` -> Fixed.

---

## 3. Remaining Open Findings (Scheduled for Future Milestones)

### MEDIUM
1. **No Login Brute-Force / Rate-Limiting Protection (`login.php`)** — *Scheduled for Milestone 5.* Add failed-attempt throttling/cooldown.
2. **Missing Subresource Integrity (SRI) on 3 CDN Tags (`includes/header.php`, `reports.php`, `scan_qr.php`)** — *Scheduled for Milestone 5.* Add `integrity` hashes (or host vetted vendor copies locally) for Bootstrap Icons, Chart.js, and `html5-qrcode`.
3. **Default Seed Password Rotation Before Public/Demo Deployment (`sql/database.sql`)** — *Scheduled for Milestone 6 / Pre-Deployment.* Change `Admin@123` immediately on any non-test deployment and configure a non-`root` MySQL account via `config/database.local.php`.

### LOW / ENVIRONMENT
4. **Windows Application Control Blocking Unsigned `php_openssl.dll` & `php_pdo_sqlite.dll`** — OS policy blocks unsigned XAMPP PHP OpenSSL/SQLite DLLs on this Windows 11 host. Does not affect current PDO MySQL or browser HTTPS resources; document if server-side PHP HTTPS requests are ever needed.
5. **Active-Account Re-Verification in `isAdminLoggedIn()`** — *Scheduled for Milestone 3 (RBAC).* Once multi-user accounts and `is_active` flags are added, verify active account state per request.
