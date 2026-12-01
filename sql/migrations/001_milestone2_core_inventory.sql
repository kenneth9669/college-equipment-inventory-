-- ============================================================
-- Milestone 2 Additive Migration: Core Inventory Enhancements
-- File: sql/migrations/001_milestone2_core_inventory.sql
-- Target: MariaDB 10.11+ / MySQL 8.x (`college_equipment_inventory`)
-- Preserves all existing `admins`, `categories`, and `equipment_records`.
-- ============================================================

USE `college_equipment_inventory`;

-- 1. Create `departments` table
CREATE TABLE IF NOT EXISTS `departments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(20) NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_departments_code` (`code`),
  UNIQUE KEY `uq_departments_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed baseline college departments (idempotent)
INSERT IGNORE INTO `departments` (`id`, `code`, `name`, `description`) VALUES
(1, 'IT', 'Information Technology Department', 'Computer laboratories, software instruction, and faculty computing'),
(2, 'ACAD', 'General Academic Facilities', 'Shared lecture halls, classrooms, and instructional presentation rooms'),
(3, 'NETOPS', 'Network & Infrastructure Office', 'Campus server rooms, switches, and core network infrastructure'),
(4, 'ENGSCI', 'Engineering & Sciences Department', 'Electronics, physics, and engineering instructional laboratories'),
(5, 'AVMEDIA', 'Audio-Visual & Media Services', 'Campus event sound systems, microphones, and media equipment');

-- 2. Create `locations` table (Building -> Room/Laboratory -> Cabinet/Storage)
CREATE TABLE IF NOT EXISTS `locations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `building` VARCHAR(100) NOT NULL,
  `room` VARCHAR(100) NOT NULL,
  `storage_area` VARCHAR(100) NOT NULL DEFAULT '',
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_locations_hierarchy` (`building`, `room`, `storage_area`),
  KEY `idx_locations_building` (`building`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed structured locations matching existing sample equipment records (idempotent)
INSERT IGNORE INTO `locations` (`id`, `building`, `room`, `storage_area`, `notes`) VALUES
(1, 'IT Building', 'Computer Lab 1', 'Instructor Desk', 'Primary IT instructional laboratory'),
(2, 'Main Academic Building', 'Room 204 - Lecture Hall', 'Ceiling Mount', 'Lecture hall ceiling projector mount; remote in faculty office'),
(3, 'IT Building', 'Server Room B', 'Network Rack 2', 'Restricted access network distribution room'),
(4, 'Engineering Building', 'Electronics Lab 2', 'Instrument Cabinet B', 'Benchtop test and measurement storage'),
(5, 'Student Center', 'Audio-Visual Room', 'Equipment Locker 1', 'Event audio and wireless microphone storage');

-- 3. Add Milestone 2 columns to `equipment_records` without losing data
ALTER TABLE `equipment_records`
  ADD COLUMN IF NOT EXISTS `department_id` INT UNSIGNED DEFAULT NULL AFTER `category_id`,
  ADD COLUMN IF NOT EXISTS `location_id` INT UNSIGNED DEFAULT NULL AFTER `serial_number`,
  ADD COLUMN IF NOT EXISTS `total_qty` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `location`,
  ADD COLUMN IF NOT EXISTS `available_qty` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `total_qty`,
  ADD COLUMN IF NOT EXISTS `archived_at` TIMESTAMP NULL DEFAULT NULL AFTER `notes`;

-- 4. Backfill structured `location_id` and `department_id` for existing rows
-- Match known seeded room names first
UPDATE `equipment_records` e
INNER JOIN `locations` l ON e.`location` = l.`room`
SET e.`location_id` = l.`id`
WHERE e.`location_id` IS NULL;

-- Safely create structured location entries for any unmapped custom free-text locations
INSERT IGNORE INTO `locations` (`building`, `room`, `storage_area`, `notes`)
SELECT DISTINCT 'Main Campus', e.`location`, '', 'Migrated from legacy location field'
FROM `equipment_records` e
WHERE e.`location_id` IS NULL AND TRIM(e.`location`) <> '';

UPDATE `equipment_records` e
INNER JOIN `locations` l ON l.`building` = 'Main Campus' AND l.`room` = e.`location` AND l.`storage_area` = ''
SET e.`location_id` = l.`id`
WHERE e.`location_id` IS NULL;

-- Fallback any remaining null location_id to location 1
UPDATE `equipment_records`
SET `location_id` = 1
WHERE `location_id` IS NULL;

-- Backfill `department_id` based on category alignment for existing rows
UPDATE `equipment_records`
SET `department_id` = CASE
    WHEN `category_id` = 1 THEN 1
    WHEN `category_id` = 2 THEN 2
    WHEN `category_id` = 3 THEN 3
    WHEN `category_id` = 4 THEN 4
    WHEN `category_id` = 5 THEN 5
    ELSE 1
END
WHERE `department_id` IS NULL;

-- Synchronize legacy `location` summary column with structured location path
UPDATE `equipment_records` e
INNER JOIN `locations` l ON e.`location_id` = l.`id`
SET e.`location` = LEFT(
    CONCAT(
        l.`building`, ' > ', l.`room`,
        IF(l.`storage_area` <> '', CONCAT(' > ', l.`storage_area`), '')
    ),
    120
);

-- 5. Enforce NOT NULL, indexes, foreign keys, and quantity CHECK constraint
ALTER TABLE `equipment_records`
  MODIFY COLUMN `department_id` INT UNSIGNED NOT NULL,
  MODIFY COLUMN `location_id` INT UNSIGNED NOT NULL;

ALTER TABLE `equipment_records`
  ADD INDEX IF NOT EXISTS `idx_equipment_department_id` (`department_id`),
  ADD INDEX IF NOT EXISTS `idx_equipment_location_id` (`location_id`),
  ADD INDEX IF NOT EXISTS `idx_equipment_archived_at` (`archived_at`);

-- Add foreign keys & quantity check constraint idempotently via metadata check
SET @fk_dept_exists := (
  SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'equipment_records'
    AND CONSTRAINT_NAME = 'fk_equipment_department'
);
SET @sql_fk_dept := IF(
  @fk_dept_exists = 0,
  'ALTER TABLE `equipment_records` ADD CONSTRAINT `fk_equipment_department` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT',
  'SELECT 1'
);
PREPARE stmt_fk_dept FROM @sql_fk_dept;
EXECUTE stmt_fk_dept;
DEALLOCATE PREPARE stmt_fk_dept;

SET @fk_loc_exists := (
  SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'equipment_records'
    AND CONSTRAINT_NAME = 'fk_equipment_location'
);
SET @sql_fk_loc := IF(
  @fk_loc_exists = 0,
  'ALTER TABLE `equipment_records` ADD CONSTRAINT `fk_equipment_location` FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`) ON UPDATE CASCADE ON DELETE RESTRICT',
  'SELECT 1'
);
PREPARE stmt_fk_loc FROM @sql_fk_loc;
EXECUTE stmt_fk_loc;
DEALLOCATE PREPARE stmt_fk_loc;

SET @chk_qty_exists := (
  SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'equipment_records'
    AND CONSTRAINT_NAME = 'chk_equipment_quantities'
);
SET @sql_chk_qty := IF(
  @chk_qty_exists = 0,
  'ALTER TABLE `equipment_records` ADD CONSTRAINT `chk_equipment_quantities` CHECK (`total_qty` >= 1 AND `available_qty` <= `total_qty`)',
  'SELECT 1'
);
PREPARE stmt_chk_qty FROM @sql_chk_qty;
EXECUTE stmt_chk_qty;
DEALLOCATE PREPARE stmt_chk_qty;

-- ============================================================
-- REVERSIBLE ROLLBACK REFERENCE (Manual execution only if needed):
-- ALTER TABLE `equipment_records`
--   DROP FOREIGN KEY `fk_equipment_department`,
--   DROP FOREIGN KEY `fk_equipment_location`,
--   DROP CONSTRAINT `chk_equipment_quantities`,
--   DROP INDEX `idx_equipment_department_id`,
--   DROP INDEX `idx_equipment_location_id`,
--   DROP INDEX `idx_equipment_archived_at`,
--   DROP COLUMN `department_id`,
--   DROP COLUMN `location_id`,
--   DROP COLUMN `total_qty`,
--   DROP COLUMN `available_qty`,
--   DROP COLUMN `archived_at`;
-- DROP TABLE IF EXISTS `locations`;
-- DROP TABLE IF EXISTS `departments`;
-- ============================================================
