# Deployment Guide — College Equipment Inventory Management System

This document describes how to prepare, configure, migrate, secure, and back up the application for Apache + PHP + MySQL/MariaDB hosting environments.

---

## 1. Hosting Requirements

- **Web Server:** Apache HTTP Server 2.4+ with `mod_rewrite`, `mod_headers`, and `AllowOverride All` (or equivalent `.htaccess` support).
- **PHP:** PHP 8.1+ (verified on PHP 8.5.13) with `pdo_mysql`, `mbstring`, and `json` extensions enabled.
- **Database:** MariaDB 10.11+ or MySQL 8.0+ with InnoDB storage engine (`utf8mb4_unicode_ci`).
- **HTTPS:** TLS certificate recommended for production so session cookies automatically receive the `Secure` flag (`HTTPS` or `X-Forwarded-Proto: https`).

---

## 2. Clean Database Setup & Migration Order

### Option A: Fresh Installation
1. Create a dedicated database (`utf8mb4_unicode_ci`) and a dedicated least-privilege MySQL user (`SELECT, INSERT, UPDATE, DELETE` on application tables; avoid `root` in production).
2. Import the consolidated schema and baseline seed script:
   ```sql
   CREATE DATABASE college_equipment_inventory CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
   ```bash
   mysql -u <admin_user> -p college_equipment_inventory < sql/database.sql
   ```

### Option B: Upgrading an Existing Schema
Apply additive migrations strictly in numeric order:
1. `sql/migrations/001_milestone2_core_inventory.sql` (Departments, Locations, `total_qty`/`available_qty`, `archived_at`)
2. `sql/migrations/002_milestone3_borrowing_returns.sql` (Multi-role `admins`, `borrowing_requests`, `borrowing_releases`, `borrowing_returns`)
3. `sql/migrations/003_milestone4_admin_maintenance_audit.sql` (`must_change_password`, `maintenance_records`, `activity_logs`)

---

## 3. Application Configuration

1. **Database Override (`config/database.local.php`):**
   - Copy `config/database.local.example.php` to `config/database.local.php` (this file is excluded from Git via `.gitignore` and blocked over HTTP by `.htaccess`).
   - Populate production `host`, `port`, `dbname`, `user`, `pass`, and `charset = 'utf8mb4'`.
   - Alternatively, supply environment variables `CEI_DB_HOST`, `CEI_DB_PORT`, `CEI_DB_NAME`, `CEI_DB_USER`, and `CEI_DB_PASS`.
2. **Error Disclosure:**
   - `config/database.php` defaults `CEI_APP_ENV` to `production`, setting `display_errors = 0`, `display_startup_errors = 0`, and `log_errors = 1` automatically. Do not set `CEI_APP_ENV=development` on a public host.
3. **Path Portability:**
   - All internal navigation, forms, redirects, and asset includes use relative paths (`assets/...`, `login.php`, `dashboard.php`), so the app works whether deployed at the domain root (`/`) or a subdirectory (`/equipment_inventory/`).
4. **File & Directory Permissions:**
   - The application does **not** require writable upload folders inside the web root (`0755` for directories, `0644` for files, stricter `0640`/`0600` for `config/database.local.php` if supported by the host).
   - Ensure Apache `.htaccess` rules remain active to deny direct HTTP access to `.git`, `config/`, `docs/`, `includes/`, `sql/`, `tests/`, `.md`, `.sql`, `.log`, and `*.local.php`.

---

## 4. Post-Deployment Security Checklist

- [ ] Verify HTTPS is active and redirecting HTTP -> HTTPS on the host.
- [ ] Log in as every seeded account (`Administrator`, `Staff`, `Student`) and immediately replace initial passwords via **My Profile** or remove unused test accounts in **User Management**.
- [ ] Confirm `http://<host>/config/database.php`, `/sql/database.sql`, `/docs/DEPLOYMENT_GUIDE.md`, and `/includes/auth.php` all return **HTTP 403 Forbidden**.
- [ ] Confirm `http://<host>/tests/` is inaccessible (HTTP 403) or exclude `tests/` from the production upload package.
- [ ] Confirm PHP errors are written to server logs and never displayed in HTTP responses.
- [ ] Verify automated database backups are scheduled before going live.

---

## 5. Backup & Restoration Procedures

### Manual / Scheduled Backup
```bash
mysqldump -u <user> -p --single-transaction --routines --triggers college_equipment_inventory > pre_change_backup_$(date +%F).sql
```
*(Store backups outside the public web root or in `sql/backups/`, which is gitignored.)*

### Restoration
```bash
mysql -u <user> -p college_equipment_inventory < pre_change_backup_YYYY-MM-DD.sql
```
