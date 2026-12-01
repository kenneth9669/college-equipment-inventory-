-- ============================================================
-- College Equipment Inventory Management System
-- Complete Database Setup Script (MySQL / MariaDB 10.11+)
-- File: sql/database.sql (Includes Milestone 2 Core Inventory Schema)
-- ============================================================

CREATE DATABASE IF NOT EXISTS `college_equipment_inventory`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `college_equipment_inventory`;

-- ============================================================
-- Table 1: admins
-- ============================================================
CREATE TABLE IF NOT EXISTS `admins` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `full_name` VARCHAR(100) DEFAULT NULL,
  `email` VARCHAR(150) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_admins_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Table 2: categories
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
-- Table 3: departments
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
-- Sample Seed Data (Safe to re-run using INSERT IGNORE)
-- ============================================================

-- Sample Administrator (Default login for local dev: admin / Admin@123)
INSERT IGNORE INTO `admins` (`id`, `username`, `full_name`, `email`, `password_hash`) VALUES
(1, 'admin', 'System Administrator', 'admin@college.edu', '$2y$12$7vW/dY7aDHh7HubyY2ZYVe27m18FFWfI5BM/hTaGEPvkrW8bwT29.');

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
