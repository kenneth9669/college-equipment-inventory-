-- ============================================================
-- Milestone 4 Additive Migration:
-- Administration, Maintenance Records & Activity Logging
-- File: sql/migrations/003_milestone4_admin_maintenance_audit.sql
-- Target: MariaDB 10.11+ / MySQL 8.x (`college_equipment_inventory`)
-- ============================================================

USE `college_equipment_inventory`;

-- 1. Extend `admins` with first-login password change flag & updated_at
ALTER TABLE `admins`
  ADD COLUMN IF NOT EXISTS `must_change_password` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_active`,
  ADD COLUMN IF NOT EXISTS `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`;

-- 2. Create `maintenance_records` table
CREATE TABLE IF NOT EXISTS `maintenance_records` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `equipment_id` INT UNSIGNED NOT NULL,
  `borrowing_return_id` INT UNSIGNED DEFAULT NULL,
  `reported_by` INT UNSIGNED DEFAULT NULL,
  `assigned_to` INT UNSIGNED DEFAULT NULL,
  `source` ENUM('Manual Inspection', 'Damaged Return', 'Incomplete Return') NOT NULL DEFAULT 'Manual Inspection',
  `affected_qty` INT UNSIGNED NOT NULL DEFAULT 1,
  `issue_description` TEXT NOT NULL,
  `status` ENUM('Open', 'In Progress', 'Resolved') NOT NULL DEFAULT 'Open',
  `resolution_notes` TEXT DEFAULT NULL,
  `resolved_by` INT UNSIGNED DEFAULT NULL,
  `resolved_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mr_equipment_id` (`equipment_id`),
  KEY `idx_mr_return_id` (`borrowing_return_id`),
  KEY `idx_mr_status` (`status`),
  KEY `idx_mr_assigned_to` (`assigned_to`),
  KEY `idx_mr_created_at` (`created_at`),
  CONSTRAINT `fk_mr_equipment`
    FOREIGN KEY (`equipment_id`) REFERENCES `equipment_records` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_mr_return`
    FOREIGN KEY (`borrowing_return_id`) REFERENCES `borrowing_returns` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_mr_reported_by`
    FOREIGN KEY (`reported_by`) REFERENCES `admins` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_mr_assigned_to`
    FOREIGN KEY (`assigned_to`) REFERENCES `admins` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `fk_mr_resolved_by`
    FOREIGN KEY (`resolved_by`) REFERENCES `admins` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT `chk_mr_qty` CHECK (`affected_qty` >= 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Create `activity_logs` table
CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `actor_id` INT UNSIGNED DEFAULT NULL,
  `actor_username` VARCHAR(50) NOT NULL,
  `actor_role` VARCHAR(30) NOT NULL DEFAULT '',
  `action` VARCHAR(80) NOT NULL,
  `entity_type` VARCHAR(50) NOT NULL,
  `entity_id` INT UNSIGNED DEFAULT NULL,
  `details` VARCHAR(500) NOT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_al_actor_id` (`actor_id`),
  KEY `idx_al_action` (`action`),
  KEY `idx_al_entity` (`entity_type`, `entity_id`),
  KEY `idx_al_created_at` (`created_at`),
  CONSTRAINT `fk_al_actor`
    FOREIGN KEY (`actor_id`) REFERENCES `admins` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- REVERSIBLE ROLLBACK REFERENCE (Manual execution only if needed):
-- DROP TABLE IF EXISTS `activity_logs`;
-- DROP TABLE IF EXISTS `maintenance_records`;
-- ALTER TABLE `admins`
--   DROP COLUMN `must_change_password`,
--   DROP COLUMN `updated_at`;
-- ============================================================
