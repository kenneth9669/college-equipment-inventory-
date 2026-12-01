-- ============================================================
-- Milestone 3 Additive Migration: Borrowing & Returns Management
-- File: sql/migrations/002_milestone3_borrowing_returns.sql
-- Target: MariaDB 10.11+ / MySQL 8.x (`college_equipment_inventory`)
-- Preserves all existing admins, categories, departments, locations,
-- and equipment_records.
-- ============================================================

USE `college_equipment_inventory`;

-- 1. Extend `admins` with minimum required role/account metadata
ALTER TABLE `admins`
  ADD COLUMN IF NOT EXISTS `role` ENUM('Administrator', 'Staff', 'Student') NOT NULL DEFAULT 'Administrator' AFTER `email`,
  ADD COLUMN IF NOT EXISTS `department_id` INT UNSIGNED DEFAULT NULL AFTER `role`,
  ADD COLUMN IF NOT EXISTS `id_number` VARCHAR(50) DEFAULT NULL AFTER `department_id`,
  ADD COLUMN IF NOT EXISTS `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `id_number`;

ALTER TABLE `admins`
  ADD INDEX IF NOT EXISTS `idx_admins_role` (`role`),
  ADD INDEX IF NOT EXISTS `idx_admins_department_id` (`department_id`);

SET @fk_admin_dept_exists := (
  SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'admins'
    AND CONSTRAINT_NAME = 'fk_admins_department'
);
SET @sql_fk_admin_dept := IF(
  @fk_admin_dept_exists = 0,
  'ALTER TABLE `admins` ADD CONSTRAINT `fk_admins_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON UPDATE CASCADE ON DELETE SET NULL',
  'SELECT 1'
);
PREPARE stmt_fk_admin_dept FROM @sql_fk_admin_dept;
EXECUTE stmt_fk_admin_dept;
DEALLOCATE PREPARE stmt_fk_admin_dept;

-- Ensure existing primary admin row has Administrator role & identifier
UPDATE `admins`
SET `role` = 'Administrator',
    `id_number` = COALESCE(`id_number`, 'ADM-2026-001'),
    `department_id` = COALESCE(`department_id`, 1)
WHERE `id` = 1;

-- Seed sample Staff & Student accounts for role-based borrowing workflows (idempotent)
-- Default test credentials:
--   Staff:   staff / Staff@123
--   Student: student / Student@123
INSERT IGNORE INTO `admins` (`id`, `username`, `full_name`, `email`, `role`, `department_id`, `id_number`, `is_active`, `password_hash`) VALUES
(2, 'staff', 'Laboratory Staff Member', 'staff@college.edu', 'Staff', 1, 'EMP-2026-001', 1, '$2y$12$8eWkqwdubPzVnpSpxkq6tOnj3tAMHO4AXzO.SZnz1yVSpMa/./m9e'),
(3, 'student', 'Sample College Student', 'student@college.edu', 'Student', 1, 'STU-2026-001', 1, '$2y$12$Bp/NzC/F42ICgK6D6XM1GO5Z/l9fa.e7vO7jL2gYyCcAqNo/fJDH.');

-- 2. Create `borrowing_requests` table
CREATE TABLE IF NOT EXISTS `borrowing_requests` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference_no` VARCHAR(40) NOT NULL,
  `borrower_id` INT UNSIGNED NOT NULL,
  `equipment_id` INT UNSIGNED NOT NULL,
  `requested_qty` INT UNSIGNED NOT NULL,
  `released_qty` INT UNSIGNED NOT NULL DEFAULT 0,
  `returned_good_qty` INT UNSIGNED NOT NULL DEFAULT 0,
  `returned_damaged_qty` INT UNSIGNED NOT NULL DEFAULT 0,
  `returned_incomplete_qty` INT UNSIGNED NOT NULL DEFAULT 0,
  `purpose` VARCHAR(255) NOT NULL,
  `borrow_date` DATE NOT NULL,
  `expected_return_date` DATE NOT NULL,
  `request_remarks` TEXT DEFAULT NULL,
  `status` ENUM('Pending', 'Approved', 'Rejected', 'Released', 'Partially Returned', 'Returned', 'Cancelled') NOT NULL DEFAULT 'Pending',
  `reviewed_by` INT UNSIGNED DEFAULT NULL,
  `reviewed_at` TIMESTAMP NULL DEFAULT NULL,
  `review_remarks` TEXT DEFAULT NULL,
  `released_by` INT UNSIGNED DEFAULT NULL,
  `released_at` TIMESTAMP NULL DEFAULT NULL,
  `release_remarks` TEXT DEFAULT NULL,
  `cancelled_at` TIMESTAMP NULL DEFAULT NULL,
  `completed_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_borrowing_reference_no` (`reference_no`),
  KEY `idx_br_borrower_id` (`borrower_id`),
  KEY `idx_br_equipment_id` (`equipment_id`),
  KEY `idx_br_status` (`status`),
  KEY `idx_br_expected_return` (`expected_return_date`),
  KEY `idx_br_created_at` (`created_at`),
  CONSTRAINT `fk_br_borrower`
    FOREIGN KEY (`borrower_id`) REFERENCES `admins` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_br_equipment`
    FOREIGN KEY (`equipment_id`) REFERENCES `equipment_records` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_br_reviewed_by`
    FOREIGN KEY (`reviewed_by`) REFERENCES `admins` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_br_released_by`
    FOREIGN KEY (`released_by`) REFERENCES `admins` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `chk_br_quantities`
    CHECK (
      `requested_qty` >= 1
      AND `released_qty` <= `requested_qty`
      AND (`returned_good_qty` + `returned_damaged_qty` + `returned_incomplete_qty`) <= `released_qty`
    ),
  CONSTRAINT `chk_br_dates`
    CHECK (`expected_return_date` >= `borrow_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Create `borrowing_releases` audit table
CREATE TABLE IF NOT EXISTS `borrowing_releases` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `borrowing_request_id` INT UNSIGNED NOT NULL,
  `equipment_id` INT UNSIGNED NOT NULL,
  `released_by` INT UNSIGNED NOT NULL,
  `qty_released` INT UNSIGNED NOT NULL,
  `remarks` TEXT DEFAULT NULL,
  `released_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_brel_request_id` (`borrowing_request_id`),
  KEY `idx_brel_equipment_id` (`equipment_id`),
  KEY `idx_brel_released_by` (`released_by`),
  CONSTRAINT `fk_brel_request`
    FOREIGN KEY (`borrowing_request_id`) REFERENCES `borrowing_requests` (`id`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_brel_equipment`
    FOREIGN KEY (`equipment_id`) REFERENCES `equipment_records` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_brel_user`
    FOREIGN KEY (`released_by`) REFERENCES `admins` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `chk_brel_qty` CHECK (`qty_released` >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Create `borrowing_returns` audit table
CREATE TABLE IF NOT EXISTS `borrowing_returns` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `borrowing_request_id` INT UNSIGNED NOT NULL,
  `equipment_id` INT UNSIGNED NOT NULL,
  `received_by` INT UNSIGNED NOT NULL,
  `qty_returned` INT UNSIGNED NOT NULL,
  `return_condition` ENUM('Good', 'Damaged', 'Incomplete') NOT NULL,
  `remarks` TEXT DEFAULT NULL,
  `returned_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bret_request_id` (`borrowing_request_id`),
  KEY `idx_bret_equipment_id` (`equipment_id`),
  KEY `idx_bret_received_by` (`received_by`),
  KEY `idx_bret_condition` (`return_condition`),
  CONSTRAINT `fk_bret_request`
    FOREIGN KEY (`borrowing_request_id`) REFERENCES `borrowing_requests` (`id`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_bret_equipment`
    FOREIGN KEY (`equipment_id`) REFERENCES `equipment_records` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_bret_user`
    FOREIGN KEY (`received_by`) REFERENCES `admins` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `chk_bret_qty` CHECK (`qty_returned` >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- REVERSIBLE ROLLBACK REFERENCE (Manual execution only if needed):
-- DROP TABLE IF EXISTS `borrowing_returns`;
-- DROP TABLE IF EXISTS `borrowing_releases`;
-- DROP TABLE IF EXISTS `borrowing_requests`;
-- DELETE FROM `admins` WHERE `id` IN (2, 3) AND `username` IN ('staff', 'student');
-- ALTER TABLE `admins`
--   DROP FOREIGN KEY `fk_admins_department`,
--   DROP INDEX `idx_admins_role`,
--   DROP INDEX `idx_admins_department_id`,
--   DROP COLUMN `role`,
--   DROP COLUMN `department_id`,
--   DROP COLUMN `id_number`,
--   DROP COLUMN `is_active`;
-- ============================================================
