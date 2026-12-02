-- ============================================================
-- Additive Migration 004:
-- User Registration Unique Constraints (`email`, `id_number`)
-- File: sql/migrations/004_user_registration_unique_constraints.sql
-- Target: MariaDB 10.11+ / MySQL 8.x (`college_equipment_inventory`)
-- ============================================================

USE `college_equipment_inventory`;

-- 1. Normalize any blank strings to NULL before adding unique indexes
UPDATE `admins` SET `email` = NULL WHERE `email` = '';
UPDATE `admins` SET `id_number` = NULL WHERE `id_number` = '';

-- 2. Enforce uniqueness on `email` and `id_number` (NULL values remain permitted)
ALTER TABLE `admins`
  ADD UNIQUE INDEX IF NOT EXISTS `uq_admins_email` (`email`),
  ADD UNIQUE INDEX IF NOT EXISTS `uq_admins_id_number` (`id_number`);

-- ============================================================
-- REVERSIBLE ROLLBACK REFERENCE (Manual execution only if needed):
-- ALTER TABLE `admins`
--   DROP INDEX IF EXISTS `uq_admins_email`,
--   DROP INDEX IF EXISTS `uq_admins_id_number`;
-- ============================================================
