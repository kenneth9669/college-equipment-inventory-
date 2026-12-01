# College Equipment Inventory Management System

A native PHP 8, PDO, MySQL/MariaDB, and Tabler Core web application for tracking institutional college equipment across departments and structured storage locations, managing multi-role borrowing and returns workflows, tracking equipment maintenance, and maintaining an audit trail of operational actions.

---

## Key Features

- **Role-Based Access Control (`Administrator`, `Staff`, `Student`):** Server-side authorization (`requireRole()`), active-session synchronization with the database, CSRF token protection, session regeneration on login and password change, brute-force login cooldown, and mandatory password change on first login or password reset.
- **Core Inventory & Metadata Management:** Multi-quantity equipment records (`total_qty`, `available_qty`) with derived availability statuses (`Available`, `Low Stock`, `All Borrowed`, `Maintenance`), soft archiving/restoration, categories, departments, and structured locations (`Building -> Room -> Storage Area`), plus server-side multi-filter search and pagination.
- **Borrowing & Returns Management:** Request submission (`BRW-YYYYMMDD-XXXXXX`), Staff/Admin approval/rejection, transactional equipment release (`SELECT ... FOR UPDATE`), full/partial returns (`Good`, `Damaged`, `Incomplete`), dynamic overdue detection, and personal borrowing history.
- **Maintenance & Audit Logging:** Staff/Admin maintenance lifecycle (`Open`, `In Progress`, `Resolved`) automatically linked to `Damaged` or `Incomplete` returns without restoring damaged units to available stock, plus an Administrator-only filterable activity log (`activity_logs`).
- **QR Tagging & Reporting:** Printable QR asset tag cards and client-side camera QR scanner (`scan_qr.php` with manual tag lookup fallback) plus inventory summary charts and tables (`reports.php`).

---

## Technology Stack

- **Backend:** Native PHP 8.x (`PDO` with `pdo_mysql`, prepared statements, `ATTR_EMULATE_PREPARES => false`)
- **Database:** MariaDB 10.11+ / MySQL 8.x (`InnoDB`, `utf8mb4`)
- **Frontend:** HTML5, CSS3 (`assets/css/style.css`), Vanilla JavaScript (`assets/js/app.js`)
- **UI Framework:** Local **Tabler Core `1.0.0-beta20`** and **Tabler Icons Webfont** (`assets/vendor/tabler/`)
- **Optional External Browser Libraries:** `Chart.js` (`reports.php`), `html5-qrcode` (`scan_qr.php`), and `api.qrserver.com` (`view_equipment.php`), each with graceful UI fallback when offline.

---

## Local XAMPP Setup

1. **Prerequisites:** Install XAMPP (Apache 2.4+ and MariaDB 10.11+ / PHP 8.x).
2. **Place Project in Apache DocumentRoot:**
   - Either place the repository inside `C:\xampp\htdocs\equipment_inventory\` or create an NTFS directory junction pointing `C:\xampp\htdocs\equipment_inventory` to this workspace:
     ```powershell
     New-Item -ItemType Junction -Path "C:\xampp\htdocs\equipment_inventory" -Target "C:\Users\DAVE\Desktop\college-equipment-inventory-"
     ```
3. **Verify PHP Extensions:** Ensure `pdo_mysql` and `mbstring` are enabled in `C:\xampp\php\php.ini`.
4. **Create and Import Database:**
   - Start **Apache** and **MySQL/MariaDB** in XAMPP.
   - Import `sql/database.sql` (which includes the full consolidated schema and baseline seed data):
     ```powershell
     & "C:\xampp\mysql\bin\mysql.exe" -u root -e "CREATE DATABASE IF NOT EXISTS college_equipment_inventory CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
     Get-Content sql\database.sql -Raw | & "C:\xampp\mysql\bin\mysql.exe" -u root college_equipment_inventory
     ```
   - *(If upgrading an older baseline database from before Milestone 2/3/4, apply migrations sequentially: `sql/migrations/001_milestone2_core_inventory.sql`, `002_milestone3_borrowing_returns.sql`, `003_milestone4_admin_maintenance_audit.sql`.)*
5. **Configure Local Database Credentials (Optional):**
   - Copy `config/database.local.example.php` to `config/database.local.php` (gitignored) or set environment variables `CEI_DB_HOST`, `CEI_DB_PORT`, `CEI_DB_NAME`, `CEI_DB_USER`, `CEI_DB_PASS`.
6. **Access the Application:**
   - Open `http://localhost/equipment_inventory/` in your browser.
   - Immediately rotate the initial seeded account passwords via **My Profile** (or **User Management**) before deploying beyond localhost.

---

## Verification & Test Execution

Ensure Apache and MariaDB are running, then execute PHP syntax checks, JavaScript syntax checks, and the verification suites from the project root:

```powershell
# 1. PHP syntax checks
Get-ChildItem -Recurse -Filter *.php -File | ForEach-Object { & "C:\xampp\php\php.exe" -l $_.FullName }

# 2. JavaScript syntax check
node --check assets/js/app.js

# 3. Run automated verification suites sequentially
& "C:\xampp\php\php.exe" tests\verify_milestone0.php
& "C:\xampp\php\php.exe" tests\verify_milestone1.php
& "C:\xampp\php\php.exe" tests\verify_milestone2.php
& "C:\xampp\php\php.exe" tests\verify_milestone3.php
& "C:\xampp\php\php.exe" tests\verify_milestone4.php
& "C:\xampp\php\php.exe" tests\verify_milestone5.php
```

> Note: Automated verification suites create temporary test data with non-destructive cleanup blocks to leave existing records intact; do not run automated test suites directly against a live production database without backing it up or targeting a dedicated test database (`CEI_DB_NAME`).

---

## Project Documentation

- [User Manual](docs/USER_MANUAL.md)
- [Deployment Guide](docs/DEPLOYMENT_GUIDE.md)
- [Testing Report](docs/TESTING_REPORT.md)
- [Current Status](CURRENT_STATUS.md)
- [Changelog](CHANGELOG.md)
- [Development Roadmap](DEVELOPMENT_ROADMAP.md)
