-- ============================================================
-- College Equipment Inventory Management System
-- Complete Database Setup Script (MySQL / MariaDB 10.11+)
-- File: sql/database.sql (Includes Milestone 2 & Milestone 3 Schema)
-- ============================================================

CREATE DATABASE IF NOT EXISTS `college_equipment_inventory`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `college_equipment_inventory`;

-- ============================================================
-- Table 1: categories
-- ============================================================
CREATE TABLE IF NOT EXISTS `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(80) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Table 2: departments
-- ============================================================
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

-- ============================================================
-- Table 3: admins (Multi-role accounts: Administrator, Staff, Student)
-- ============================================================
CREATE TABLE IF NOT EXISTS `admins` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `full_name` VARCHAR(100) DEFAULT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `role` ENUM('Administrator', 'Staff', 'Student') NOT NULL DEFAULT 'Administrator',
  `department_id` INT UNSIGNED DEFAULT NULL,
  `id_number` VARCHAR(50) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
  `password_hash` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admins_username` (`username`),
  UNIQUE KEY `uq_admins_email` (`email`),
  UNIQUE KEY `uq_admins_id_number` (`id_number`),
  KEY `idx_admins_role` (`role`),
  KEY `idx_admins_department_id` (`department_id`),
  CONSTRAINT `fk_admins_department`
    FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Table 4: locations (Building -> Room/Laboratory -> Cabinet/Storage)
-- ============================================================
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

-- ============================================================
-- Table 5: equipment_records
-- ============================================================
CREATE TABLE IF NOT EXISTS `equipment_records` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `asset_tag` VARCHAR(50) NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `department_id` INT UNSIGNED NOT NULL,
  `serial_number` VARCHAR(100) DEFAULT NULL,
  `location_id` INT UNSIGNED NOT NULL,
  `location` VARCHAR(120) NOT NULL,
  `total_qty` INT UNSIGNED NOT NULL DEFAULT 1,
  `available_qty` INT UNSIGNED NOT NULL DEFAULT 1,
  `condition_status` ENUM('Good', 'Fair', 'Needs Repair') NOT NULL DEFAULT 'Good',
  `notes` TEXT DEFAULT NULL,
  `archived_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_equipment_asset_tag` (`asset_tag`),
  KEY `idx_equipment_category_id` (`category_id`),
  KEY `idx_equipment_department_id` (`department_id`),
  KEY `idx_equipment_location_id` (`location_id`),
  KEY `idx_equipment_condition` (`condition_status`),
  KEY `idx_equipment_archived_at` (`archived_at`),
  CONSTRAINT `fk_equipment_category`
    FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_equipment_department`
    FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `fk_equipment_location`
    FOREIGN KEY (`location_id`) REFERENCES `locations` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT `chk_equipment_quantities`
    CHECK (`total_qty` >= 1 AND `available_qty` <= `total_qty`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Table 6: borrowing_requests
-- ============================================================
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

-- ============================================================
-- Table 7: borrowing_releases
-- ============================================================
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

-- ============================================================
-- Table 8: borrowing_returns
-- ============================================================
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
-- Table 9: maintenance_records
-- ============================================================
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

-- ============================================================
-- Table 10: activity_logs
-- ============================================================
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
-- Sample Seed Data (Safe to re-run using INSERT IGNORE)
-- ============================================================

-- Sample Categories
INSERT IGNORE INTO `categories` (`id`, `name`, `description`) VALUES
(1, 'Computers & Laptops', 'Desktop PCs, laptops, and workstations used by faculty and labs'),
(2, 'Projectors & Displays', 'Classroom projectors, smart TVs, and monitors'),
(3, 'Networking Equipment', 'Routers, switches, and wireless access points'),
(4, 'Laboratory Instruments', 'Science and engineering measurement tools'),
(5, 'Audio & Video Gear', 'Microphones, speakers, and cameras for college events');

-- Sample Departments
INSERT IGNORE INTO `departments` (`id`, `code`, `name`, `description`) VALUES
(1, 'IT', 'Information Technology Department', 'Computer laboratories, software instruction, and faculty computing'),
(2, 'ACAD', 'General Academic Facilities', 'Shared lecture halls, classrooms, and instructional presentation rooms'),
(3, 'NETOPS', 'Network & Infrastructure Office', 'Campus server rooms, switches, and core network infrastructure'),
(4, 'ENGSCI', 'Engineering & Sciences Department', 'Electronics, physics, and engineering instructional laboratories'),
(5, 'AVMEDIA', 'Audio-Visual & Media Services', 'Campus event sound systems, microphones, and media equipment');

-- Sample Accounts (Local dev defaults: admin/Admin@123, staff/Staff@123, student/Student@123)
INSERT IGNORE INTO `admins` (`id`, `username`, `full_name`, `email`, `role`, `department_id`, `id_number`, `is_active`, `password_hash`) VALUES
(1, 'admin', 'System Administrator', 'admin@college.edu', 'Administrator', 1, 'ADM-2026-001', 1, '$2y$12$7vW/dY7aDHh7HubyY2ZYVe27m18FFWfI5BM/hTaGEPvkrW8bwT29.'),
(2, 'staff', 'Laboratory Staff Member', 'staff@college.edu', 'Staff', 1, 'EMP-2026-001', 1, '$2y$12$8eWkqwdubPzVnpSpxkq6tOnj3tAMHO4AXzO.SZnz1yVSpMa/./m9e'),
(3, 'student', 'Sample College Student', 'student@college.edu', 'Student', 1, 'STU-2026-001', 1, '$2y$12$Bp/NzC/F42ICgK6D6XM1GO5Z/l9fa.e7vO7jL2gYyCcAqNo/fJDH.');

-- Sample Structured Locations
INSERT IGNORE INTO `locations` (`id`, `building`, `room`, `storage_area`, `notes`) VALUES
(1, 'IT Building', 'Computer Lab 1', 'Instructor Desk', 'Primary IT instructional laboratory'),
(2, 'Main Academic Building', 'Room 204 - Lecture Hall', 'Ceiling Mount', 'Lecture hall ceiling projector mount; remote in faculty office'),
(3, 'IT Building', 'Server Room B', 'Network Rack 2', 'Restricted access network distribution room'),
(4, 'Engineering Building', 'Electronics Lab 2', 'Instrument Cabinet B', 'Benchtop test and measurement storage'),
(5, 'Student Center', 'Audio-Visual Room', 'Equipment Locker 1', 'Event audio and wireless microphone storage');

-- Sample Equipment Records
INSERT IGNORE INTO `equipment_records`
(`id`, `asset_tag`, `name`, `category_id`, `department_id`, `serial_number`, `location_id`, `location`, `total_qty`, `available_qty`, `condition_status`, `notes`, `archived_at`) VALUES
(1, 'CEI-2026-001', 'Dell Latitude 5440 Laptop', 1, 1, 'DL5440-98214A', 1, 'IT Building > Computer Lab 1 > Instructor Desk', 1, 1, 'Good', 'Assigned to IT Department instructor desk.', NULL),
(2, 'CEI-2026-002', 'Epson EB-X51 Projector', 2, 2, 'EPX51-44109B', 2, 'Main Academic Building > Room 204 - Lecture Hall > Ceiling Mount', 1, 1, 'Good', 'Ceiling-mounted; remote stored in faculty office.', NULL),
(3, 'CEI-2026-003', 'Cisco Catalyst 2960 Switch', 3, 3, 'CSC2960-77310C', 3, 'IT Building > Server Room B > Network Rack 2', 1, 1, 'Fair', 'Minor fan noise noted during last check.', NULL),
(4, 'CEI-2026-004', 'Digital Oscilloscope DS1054Z', 4, 4, 'RIGOL-11820D', 4, 'Engineering Building > Electronics Lab 2 > Instrument Cabinet B', 1, 1, 'Needs Repair', 'Channel 2 probe connector is loose; needs calibration.', NULL),
(5, 'CEI-2026-005', 'Shure SM58 Wireless Mic Kit', 5, 5, 'SH58-55021E', 5, 'Student Center > Audio-Visual Room > Equipment Locker 1', 1, 1, 'Good', 'Includes receiver and two rechargeable batteries.', NULL);
