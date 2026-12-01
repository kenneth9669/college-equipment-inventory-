# Database Engineering Assessment — College Equipment Inventory Management System

**Assessment Date:** December 2, 2026  
**Database Engine Target:** MariaDB 10.11.19 (XAMPP) / MySQL 8.x  
**Schema Source:** [sql/database.sql](sql/database.sql) | **Connection Config:** [config/database.php](config/database.php)

---

## 1. Current Schema Overview

Database name: `college_equipment_inventory` (`CHARACTER SET utf8mb4`, `COLLATE utf8mb4_unicode_ci`, `ENGINE=InnoDB`).

### Existing Tables (3)

1. **`admins`**
   - `id` (`INT UNSIGNED AUTO_INCREMENT PK`)
   - `username` (`VARCHAR(50) NOT NULL UNIQUE`)
   - `full_name` (`VARCHAR(100) NULL`)
   - `email` (`VARCHAR(150) NULL`)
   - `password_hash` (`VARCHAR(255) NOT NULL`)
   - `created_at` (`TIMESTAMP DEFAULT CURRENT_TIMESTAMP`)
2. **`categories`**
   - `id` (`INT UNSIGNED AUTO_INCREMENT PK`)
   - `name` (`VARCHAR(80) NOT NULL UNIQUE`)
   - `description` (`VARCHAR(255) NULL`)
   - `created_at` (`TIMESTAMP DEFAULT CURRENT_TIMESTAMP`)
3. **`equipment_records`**
   - `id` (`INT UNSIGNED AUTO_INCREMENT PK`)
   - `asset_tag` (`VARCHAR(50) NOT NULL UNIQUE`)
   - `name` (`VARCHAR(150) NOT NULL`)
   - `category_id` (`INT UNSIGNED NOT NULL`, FK -> `categories.id` `ON UPDATE CASCADE ON DELETE RESTRICT`)
   - `serial_number` (`VARCHAR(100) NULL`)
   - `location` (`VARCHAR(120) NOT NULL`)
   - `condition_status` (`ENUM('Good', 'Fair', 'Needs Repair') NOT NULL DEFAULT 'Good'`)
   - `notes` (`TEXT NULL`)
   - `created_at` (`TIMESTAMP DEFAULT CURRENT_TIMESTAMP`)
   - `updated_at` (`TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`)

### Seed Data
- Idempotent `INSERT IGNORE` seeds 1 admin (`admin` / `Admin@123`), 5 categories, and 5 sample equipment items (`CEI-2026-001` through `CEI-2026-005`).
- **Local MariaDB State:** Database `college_equipment_inventory` is **not yet imported** into `C:\xampp\mysql\data` on this machine.

---

## 2. Technical Evaluation of Current Design

### Strengths
- Proper `InnoDB` engine and full `utf8mb4_unicode_ci` encoding across all tables.
- Clean primary keys (`INT UNSIGNED AUTO_INCREMENT`) and unique constraints (`username`, `categories.name`, `asset_tag`).
- Strong referential integrity: `fk_equipment_category` with `ON UPDATE CASCADE` and `ON DELETE RESTRICT` prevents orphaned equipment records.
- Helpful secondary indexes on `category_id` and `condition_status`.
- PDO configured securely (`ERRMODE_EXCEPTION`, `FETCH_ASSOC`, `EMULATE_PREPARES => false`).

### Deficiencies & Limitations

| Category | Finding | Impact |
|---|---|---|
| **Normalization** | `equipment_records.location` is free-text `VARCHAR(120)` rather than a foreign key to a `locations` table. | Minor spelling differences (`"Computer Lab 1"` vs `"Comp Lab 1"`) fragment location counts in `reports.php`. No `departments` entity exists. |
| **Stock & Availability** | No `quantity`, `available_quantity`, or `availability_status` columns. | Cannot track multi-unit equipment stock, borrowed counts, or prevent double borrowing. |
| **History Preservation** | Hard `DELETE` in `delete_equipment.php`; no `deleted_at` / `is_archived` flag. | Deleting an item permanently erases inventory history and will fail once child history tables (`borrowing_items`, `maintenance_records`) reference `equipment_records.id`. |
| **Auditability** | No `updated_at` on `admins` or `categories`; no `activity_logs` table; no `created_by` / `updated_by` attribution. | Cannot trace who modified or deleted records or when changes occurred. |
| **Constraints** | `admins.email` has no `UNIQUE` index; `equipment_records.serial_number` has no index (optional `UNIQUE` if non-null). | Duplicate emails possible if multi-user accounts are added. |
| **Transactions** | No explicit `beginTransaction()` / `commit()` / `rollBack()` usage anywhere. | Acceptable for current single-statement CRUD, **mandatory** before introducing multi-step borrowing/return workflows. |
| **Query Scalability** | `equipment.php` runs `SELECT ...` without `LIMIT`/`OFFSET` and uses leading-wildcard `LIKE '%...%'` across 4 columns. | Full table scan + unbounded result sets as inventory grows. |
| **Local Credentials** | `config/database.php` hardcodes `root` with an empty password. | Unsuitable outside local XAMPP development. |

---

## 3. Proposed Additive Schema Evolution (Only If Expanding Beyond Single-Admin CRUD)

To preserve 100% of existing data and keep current pages working without destructive rewrites, any institutional expansion should use **versioned, additive SQL migrations** (e.g., `sql/migrations/001_*.sql`) after taking a `mysqldump` backup.

### Phase A — Core Inventory Enhancements (Milestone 1)
- Add `departments` (`id`, `code UNIQUE`, `name UNIQUE`, `created_at`).
- Add `locations` (`id`, `department_id FK NULL`, `building`, `room_name`, `created_at`).
- Alter `equipment_records` (non-destructive):
  - Add `location_id INT UNSIGNED NULL` (FK -> `locations.id` `ON DELETE SET NULL`), backfill from existing `location` text while preserving legacy column during transition.
  - Add `department_id INT UNSIGNED NULL` (FK -> `departments.id` `ON DELETE SET NULL`).
  - Add `quantity INT UNSIGNED NOT NULL DEFAULT 1`, `available_quantity INT UNSIGNED NOT NULL DEFAULT 1` with `CHECK (available_quantity <= quantity)`.
  - Add `availability_status ENUM('Available', 'Borrowed', 'Under Maintenance', 'Retired') NOT NULL DEFAULT 'Available'`.
  - Add `archived_at TIMESTAMP NULL DEFAULT NULL` for soft-archiving.
- Add indexes on `equipment_records(location)`, `equipment_records(availability_status)`, and `equipment_records(archived_at)`.

### Phase B — Multi-Role Users & Audit Trail (Milestone 3 / Pre-Milestone 2)
- Evolve `admins` or introduce a unified `users` table (`id`, `username UNIQUE`, `full_name`, `email UNIQUE`, `password_hash`, `role ENUM('admin', 'staff', 'student')`, `department_id NULL`, `student_or_employee_id NULL`, `is_active TINYINT(1) DEFAULT 1`, `created_at`, `updated_at`) — migrating the existing `admins` row with `role = 'admin'` and preserving IDs.
- Add `activity_logs` (`id BIGINT UNSIGNED PK`, `user_id INT UNSIGNED NULL`, `action VARCHAR(60)`, `entity_type VARCHAR(50)`, `entity_id INT UNSIGNED NULL`, `details TEXT`, `ip_address VARCHAR(45)`, `created_at`).

### Phase C — Borrowing, Returns & Maintenance (Milestones 2 & 3)
- `borrowing_requests` (`id`, `borrower_id FK`, `approved_by FK NULL`, `status ENUM('Pending', 'Approved', 'Rejected', 'Released', 'Partially Returned', 'Returned', 'Cancelled')`, `purpose`, `borrow_date`, `due_date`, `released_at NULL`, `returned_at NULL`, `remarks`, `created_at`, `updated_at`).
- `borrowing_items` (`id`, `borrowing_request_id FK ON DELETE CASCADE`, `equipment_id FK ON DELETE RESTRICT`, `quantity_requested`, `quantity_released`, `quantity_returned`, `condition_on_release`, `condition_on_return NULL`, `damage_notes NULL`).
- `maintenance_records` (`id`, `equipment_id FK ON DELETE RESTRICT`, `reported_by FK NULL`, `assigned_to VARCHAR(120) NULL`, `issue_description`, `status ENUM('Open', 'In Progress', 'Completed', 'Unrepairable')`, `reported_at`, `completed_at NULL`, `resolution_notes NULL`).

### Concurrency & Stock Integrity Strategy
- Every **Release** and **Return** operation MUST execute inside a single InnoDB transaction (`$pdo->beginTransaction()`):
  1. Lock target `equipment_records` rows in consistent `ORDER BY id ASC` using `SELECT id, quantity, available_quantity, availability_status FROM equipment_records WHERE id IN (...) FOR UPDATE` (prevents race conditions, double borrowing, and deadlocks).
  2. Validate `available_quantity >= quantity_to_release` (or `quantity_returned <= quantity_released - already_returned`).
  3. Update `available_quantity` and `availability_status` atomically alongside `borrowing_requests` and `borrowing_items`.
  4. Insert an `activity_logs` entry and `$pdo->commit()` (or `$pdo->rollBack()` on any error).

---

## 4. Migration & Backup Policy

1. **Before any schema change:** Run `C:\xampp\mysql\bin\mysqldump.exe -u root college_equipment_inventory > sql\backups\backup_YYYYMMDD_HHMMSS.sql`.
2. **Never edit `sql/database.sql` destructively** without maintaining incremental `sql/migrations/` scripts for existing databases.
3. **Verify foreign keys and row counts** before and after every migration.
