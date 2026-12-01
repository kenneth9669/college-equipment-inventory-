-- ============================================================
-- College Equipment Inventory Management System
-- Database Setup Script (MySQL / MariaDB 10.11+)
-- File: sql/database.sql
-- ============================================================

-- 1. Create the database if it does not exist yet
CREATE DATABASE IF NOT EXISTS `college_equipment_inventory`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

-- 2. Select the database so all tables are created inside it
USE `college_equipment_inventory`;

-- ============================================================
-- Table 1: admins
-- Stores authorized administrator login credentials.
-- Passwords are stored as secure hashes, never plain text.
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
-- Stores equipment categories (e.g., Laptops, Projectors).
-- One category can belong to many equipment records (1-to-Many).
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
-- Table 3: equipment_records
-- Stores every college equipment item and links to categories.
-- Note: `condition_status` is used instead of `condition`
-- because CONDITION is a reserved SQL keyword in MySQL/MariaDB.
-- ============================================================
CREATE TABLE IF NOT EXISTS `equipment_records` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `asset_tag` VARCHAR(50) NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `category_id` INT UNSIGNED NOT NULL,
  `serial_number` VARCHAR(100) DEFAULT NULL,
  `location` VARCHAR(120) NOT NULL,
  `condition_status` ENUM('Good', 'Fair', 'Needs Repair') NOT NULL DEFAULT 'Good',
  `notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_equipment_asset_tag` (`asset_tag`),
  KEY `idx_equipment_category_id` (`category_id`),
  KEY `idx_equipment_condition` (`condition_status`),
  CONSTRAINT `fk_equipment_category`
    FOREIGN KEY (`category_id`)
    REFERENCES `categories` (`id`)
    ON UPDATE CASCADE
    ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- Sample Data (Safe to re-run using INSERT IGNORE)
-- ============================================================

-- Sample Administrator
-- Default login for testing:
--   Username: admin
--   Password: Admin@123 (hashed below using PHP password_hash)
INSERT IGNORE INTO `admins` (`id`, `username`, `full_name`, `email`, `password_hash`) VALUES
(1, 'admin', 'System Administrator', 'admin@college.edu', '$2y$12$7vW/dY7aDHh7HubyY2ZYVe27m18FFWfI5BM/hTaGEPvkrW8bwT29.');

-- Sample Categories
INSERT IGNORE INTO `categories` (`id`, `name`, `description`) VALUES
(1, 'Computers & Laptops', 'Desktop PCs, laptops, and workstations used by faculty and labs'),
(2, 'Projectors & Displays', 'Classroom projectors, smart TVs, and monitors'),
(3, 'Networking Equipment', 'Routers, switches, and wireless access points'),
(4, 'Laboratory Instruments', 'Science and engineering measurement tools'),
(5, 'Audio & Video Gear', 'Microphones, speakers, and cameras for college events');

-- Sample Equipment Records
INSERT IGNORE INTO `equipment_records`
(`id`, `asset_tag`, `name`, `category_id`, `serial_number`, `location`, `condition_status`, `notes`) VALUES
(1, 'CEI-2026-001', 'Dell Latitude 5440 Laptop', 1, 'DL5440-98214A', 'Computer Lab 1', 'Good', 'Assigned to IT Department instructor desk.'),
(2, 'CEI-2026-002', 'Epson EB-X51 Projector', 2, 'EPX51-44109B', 'Room 204 - Lecture Hall', 'Good', 'Ceiling-mounted; remote stored in faculty office.'),
(3, 'CEI-2026-003', 'Cisco Catalyst 2960 Switch', 3, 'CSC2960-77310C', 'Server Room B', 'Fair', 'Minor fan noise noted during last check.'),
(4, 'CEI-2026-004', 'Digital Oscilloscope DS1054Z', 4, 'RIGOL-11820D', 'Electronics Lab 2', 'Needs Repair', 'Channel 2 probe connector is loose; needs calibration.'),
(5, 'CEI-2026-005', 'Shure SM58 Wireless Mic Kit', 5, 'SH58-55021E', 'Audio-Visual Room', 'Good', 'Includes receiver and two rechargeable batteries.');
