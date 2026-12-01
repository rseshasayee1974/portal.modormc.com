-- ==============================================================================
-- Author: ragul-onemodo
-- Created: 2026-11-30 13:19:21 Asia/Calcutta (UTC+05:30)
-- ==============================================================================
-- HARDENED CONCRETE TESTING - DATABASE UPDATES (IDEMPOTENT / SAFE TO RE-RUN)
-- Equivalent of the 2026_11_30_* Laravel migrations. Additive only: creates new
-- tables, adds nullable columns, indexes and foreign keys, and inserts permissions,
-- menus and reference standards. Nothing existing is dropped or modified, apart
-- from filling the new columns (grade fck / SD, test type family) where empty.
-- Temporary-table values are compared with BINARY so the script works whatever the
-- database / table collations are (e.g. utf8mb4_0900_ai_ci vs utf8mb4_unicode_ci).
-- Target: MySQL 5.7+ / 8.x / 9.x (InnoDB). Generated from the schema produced by
-- the migrations; prefer `php artisan migrate` where possible.
-- Not included (run per plant from the app or artisan afterwards):
--   * Add hardened test types (Test Types page) or php artisan qc:install-hardened-tests
--   * php artisan qc:conformity-rebuild
-- ==============================================================================

SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO';
SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0;

-- ------------------------------------------------------------------------------
-- 1. HELPER PROCEDURES (dropped again at the end)
-- ------------------------------------------------------------------------------
DROP PROCEDURE IF EXISTS `sp_hct_add_column`;
DROP PROCEDURE IF EXISTS `sp_hct_add_index`;
DROP PROCEDURE IF EXISTS `sp_hct_add_fk`;
DELIMITER $$
CREATE PROCEDURE `sp_hct_add_column`(IN t VARCHAR(64), IN c VARCHAR(64), IN def TEXT)
BEGIN
    IF EXISTS (SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = t)
       AND NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = t AND COLUMN_NAME = c) THEN
        SET @s = CONCAT('ALTER TABLE `', t, '` ADD COLUMN `', c, '` ', def);
        PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
    END IF;
END$$
CREATE PROCEDURE `sp_hct_add_index`(IN t VARCHAR(64), IN i VARCHAR(64), IN def TEXT)
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = t AND INDEX_NAME = i) THEN
        SET @s = CONCAT('ALTER TABLE `', t, '` ADD ', def);
        PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
    END IF;
END$$
CREATE PROCEDURE `sp_hct_add_fk`(IN t VARCHAR(64), IN f VARCHAR(64), IN def TEXT)
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = t AND CONSTRAINT_NAME = f AND CONSTRAINT_TYPE = 'FOREIGN KEY') THEN
        SET @s = CONCAT('ALTER TABLE `', t, '` ADD CONSTRAINT `', f, '` ', def);
        PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
    END IF;
END$$
DELIMITER ;

-- ------------------------------------------------------------------------------
-- 2. NEW TABLES (skipped when they already exist)
-- ------------------------------------------------------------------------------

-- Table: mm_qc_lab_equipments
CREATE TABLE IF NOT EXISTS `mm_qc_lab_equipments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `plant_id` bigint unsigned NOT NULL,
  `code` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `equipment_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `make_model` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `serial_no` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `capacity` decimal(12,2) DEFAULT NULL,
  `capacity_unit` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `target_temp_min_c` decimal(5,2) DEFAULT NULL COMMENT 'Curing tank lower limit',
  `target_temp_max_c` decimal(5,2) DEFAULT NULL COMMENT 'Curing tank upper limit',
  `location` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `mm_qc_lab_equipments_created_by_foreign` (`created_by`),
  KEY `mm_qc_lab_equipments_updated_by_foreign` (`updated_by`),
  KEY `mm_qc_lab_equipments_deleted_by_foreign` (`deleted_by`),
  KEY `qc_lab_eq_plant_type_idx` (`plant_id`,`equipment_type`,`is_active`),
  KEY `qc_lab_eq_plant_code_idx` (`plant_id`,`code`),
  CONSTRAINT `mm_qc_lab_equipments_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_lab_equipments_deleted_by_foreign` FOREIGN KEY (`deleted_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_lab_equipments_plant_id_foreign` FOREIGN KEY (`plant_id`) REFERENCES `mm_plants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `mm_qc_lab_equipments_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: mm_qc_equipment_calibrations
CREATE TABLE IF NOT EXISTS `mm_qc_equipment_calibrations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `equipment_id` bigint unsigned NOT NULL,
  `calibrated_on` date NOT NULL,
  `valid_until` date NOT NULL,
  `agency` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `certificate_no` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `certificate_path` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `result` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'pass',
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `mm_qc_equipment_calibrations_created_by_foreign` (`created_by`),
  KEY `mm_qc_equipment_calibrations_updated_by_foreign` (`updated_by`),
  KEY `mm_qc_equipment_calibrations_deleted_by_foreign` (`deleted_by`),
  KEY `qc_eq_cal_equipment_valid_idx` (`equipment_id`,`valid_until`),
  CONSTRAINT `mm_qc_equipment_calibrations_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_equipment_calibrations_deleted_by_foreign` FOREIGN KEY (`deleted_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_equipment_calibrations_equipment_id_foreign` FOREIGN KEY (`equipment_id`) REFERENCES `mm_qc_lab_equipments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `mm_qc_equipment_calibrations_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: mm_qc_curing_logs
CREATE TABLE IF NOT EXISTS `mm_qc_curing_logs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `plant_id` bigint unsigned NOT NULL,
  `equipment_id` bigint unsigned NOT NULL,
  `logged_at` datetime NOT NULL,
  `water_temp_c` decimal(5,2) NOT NULL,
  `within_range` tinyint(1) NOT NULL DEFAULT '1',
  `logged_by` bigint unsigned DEFAULT NULL,
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `mm_qc_curing_logs_logged_by_foreign` (`logged_by`),
  KEY `mm_qc_curing_logs_created_by_foreign` (`created_by`),
  KEY `mm_qc_curing_logs_updated_by_foreign` (`updated_by`),
  KEY `mm_qc_curing_logs_deleted_by_foreign` (`deleted_by`),
  KEY `qc_curing_log_tank_time_idx` (`equipment_id`,`logged_at`),
  KEY `qc_curing_log_plant_time_idx` (`plant_id`,`logged_at`),
  CONSTRAINT `mm_qc_curing_logs_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_curing_logs_deleted_by_foreign` FOREIGN KEY (`deleted_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_curing_logs_equipment_id_foreign` FOREIGN KEY (`equipment_id`) REFERENCES `mm_qc_lab_equipments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `mm_qc_curing_logs_logged_by_foreign` FOREIGN KEY (`logged_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_curing_logs_plant_id_foreign` FOREIGN KEY (`plant_id`) REFERENCES `mm_plants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `mm_qc_curing_logs_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: mm_qc_specimen_events
CREATE TABLE IF NOT EXISTS `mm_qc_specimen_events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `specimen_id` bigint unsigned NOT NULL,
  `event` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `event_at` datetime NOT NULL,
  `location` varchar(150) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `condition` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `performed_by` bigint unsigned DEFAULT NULL,
  `remarks` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `mm_qc_specimen_events_performed_by_foreign` (`performed_by`),
  KEY `qc_spec_event_specimen_time_idx` (`specimen_id`,`event_at`),
  CONSTRAINT `mm_qc_specimen_events_performed_by_foreign` FOREIGN KEY (`performed_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_specimen_events_specimen_id_foreign` FOREIGN KEY (`specimen_id`) REFERENCES `mm_qc_test_specimens` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: mm_qc_grade_statistics
CREATE TABLE IF NOT EXISTS `mm_qc_grade_statistics` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `plant_id` bigint unsigned NOT NULL,
  `concrete_grade_id` bigint unsigned NOT NULL,
  `age_days` smallint unsigned NOT NULL DEFAULT '28',
  `result_count` int unsigned NOT NULL,
  `mean_mpa` decimal(8,2) DEFAULT NULL,
  `sd_mpa` decimal(8,3) DEFAULT NULL,
  `sd_source` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'assumed',
  `period_from` date DEFAULT NULL,
  `period_to` date DEFAULT NULL,
  `computed_at` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `mm_qc_grade_statistics_concrete_grade_id_foreign` (`concrete_grade_id`),
  KEY `qc_grade_stat_lookup_idx` (`plant_id`,`concrete_grade_id`,`age_days`,`computed_at`),
  CONSTRAINT `mm_qc_grade_statistics_concrete_grade_id_foreign` FOREIGN KEY (`concrete_grade_id`) REFERENCES `mm_concrete_grades` (`id`) ON DELETE CASCADE,
  CONSTRAINT `mm_qc_grade_statistics_plant_id_foreign` FOREIGN KEY (`plant_id`) REFERENCES `mm_plants` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: mm_qc_conformity_groups
CREATE TABLE IF NOT EXISTS `mm_qc_conformity_groups` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `plant_id` bigint unsigned NOT NULL,
  `concrete_grade_id` bigint unsigned NOT NULL,
  `age_days` smallint unsigned NOT NULL DEFAULT '28',
  `group_no` int unsigned NOT NULL,
  `fck_mpa` decimal(6,2) NOT NULL,
  `sd_used_mpa` decimal(8,3) DEFAULT NULL,
  `sd_source` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `required_mean_mpa` decimal(8,2) DEFAULT NULL,
  `required_min_individual_mpa` decimal(8,2) DEFAULT NULL,
  `actual_mean_mpa` decimal(8,2) DEFAULT NULL,
  `actual_min_individual_mpa` decimal(8,2) DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `criteria_snapshot` json DEFAULT NULL,
  `evaluated_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `qc_conf_group_unique` (`plant_id`,`concrete_grade_id`,`age_days`,`group_no`),
  KEY `mm_qc_conformity_groups_concrete_grade_id_foreign` (`concrete_grade_id`),
  KEY `mm_qc_conformity_groups_created_by_foreign` (`created_by`),
  KEY `mm_qc_conformity_groups_updated_by_foreign` (`updated_by`),
  KEY `mm_qc_conformity_groups_deleted_by_foreign` (`deleted_by`),
  KEY `qc_conf_group_plant_status_idx` (`plant_id`,`status`),
  CONSTRAINT `mm_qc_conformity_groups_concrete_grade_id_foreign` FOREIGN KEY (`concrete_grade_id`) REFERENCES `mm_concrete_grades` (`id`) ON DELETE CASCADE,
  CONSTRAINT `mm_qc_conformity_groups_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_conformity_groups_deleted_by_foreign` FOREIGN KEY (`deleted_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_conformity_groups_plant_id_foreign` FOREIGN KEY (`plant_id`) REFERENCES `mm_plants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `mm_qc_conformity_groups_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: mm_qc_conformity_group_items
CREATE TABLE IF NOT EXISTS `mm_qc_conformity_group_items` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `conformity_group_id` bigint unsigned NOT NULL,
  `qc_test_set_id` bigint unsigned NOT NULL,
  `sequence_no` tinyint unsigned NOT NULL,
  `sample_strength_mpa` decimal(8,2) NOT NULL,
  `individual_ok` tinyint(1) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `qc_conf_item_set_unique` (`qc_test_set_id`),
  UNIQUE KEY `qc_conf_item_group_seq_unique` (`conformity_group_id`,`sequence_no`),
  CONSTRAINT `mm_qc_conformity_group_items_conformity_group_id_foreign` FOREIGN KEY (`conformity_group_id`) REFERENCES `mm_qc_conformity_groups` (`id`) ON DELETE CASCADE,
  CONSTRAINT `mm_qc_conformity_group_items_qc_test_set_id_foreign` FOREIGN KEY (`qc_test_set_id`) REFERENCES `mm_qc_test_sets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: mm_qc_non_conformances
CREATE TABLE IF NOT EXISTS `mm_qc_non_conformances` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `plant_id` bigint unsigned NOT NULL,
  `ncr_no` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `source_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `qc_test_id` bigint unsigned DEFAULT NULL,
  `qc_test_set_id` bigint unsigned DEFAULT NULL,
  `conformity_group_id` bigint unsigned DEFAULT NULL,
  `customer_id` bigint unsigned DEFAULT NULL,
  `dispatch_id` bigint unsigned DEFAULT NULL,
  `concrete_grade_id` bigint unsigned DEFAULT NULL,
  `severity` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'major',
  `description` text COLLATE utf8mb4_unicode_ci,
  `root_cause` text COLLATE utf8mb4_unicode_ci,
  `corrective_action` text COLLATE utf8mb4_unicode_ci,
  `preventive_action` text COLLATE utf8mb4_unicode_ci,
  `investigation_method` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `decision` varchar(30) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'open',
  `raised_by` bigint unsigned DEFAULT NULL,
  `closed_by` bigint unsigned DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `closure_remarks` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `updated_by` bigint unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `deleted_by` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `qc_ncr_plant_no_unique` (`plant_id`,`ncr_no`),
  KEY `mm_qc_non_conformances_qc_test_id_foreign` (`qc_test_id`),
  KEY `mm_qc_non_conformances_qc_test_set_id_foreign` (`qc_test_set_id`),
  KEY `mm_qc_non_conformances_conformity_group_id_foreign` (`conformity_group_id`),
  KEY `mm_qc_non_conformances_customer_id_foreign` (`customer_id`),
  KEY `mm_qc_non_conformances_dispatch_id_foreign` (`dispatch_id`),
  KEY `mm_qc_non_conformances_concrete_grade_id_foreign` (`concrete_grade_id`),
  KEY `mm_qc_non_conformances_raised_by_foreign` (`raised_by`),
  KEY `mm_qc_non_conformances_closed_by_foreign` (`closed_by`),
  KEY `mm_qc_non_conformances_created_by_foreign` (`created_by`),
  KEY `mm_qc_non_conformances_updated_by_foreign` (`updated_by`),
  KEY `mm_qc_non_conformances_deleted_by_foreign` (`deleted_by`),
  KEY `qc_ncr_plant_status_idx` (`plant_id`,`status`),
  KEY `qc_ncr_source_set_idx` (`source_type`,`qc_test_set_id`),
  CONSTRAINT `mm_qc_non_conformances_closed_by_foreign` FOREIGN KEY (`closed_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_non_conformances_concrete_grade_id_foreign` FOREIGN KEY (`concrete_grade_id`) REFERENCES `mm_concrete_grades` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_non_conformances_conformity_group_id_foreign` FOREIGN KEY (`conformity_group_id`) REFERENCES `mm_qc_conformity_groups` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_non_conformances_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_non_conformances_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `mm_patrons` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_non_conformances_deleted_by_foreign` FOREIGN KEY (`deleted_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_non_conformances_dispatch_id_foreign` FOREIGN KEY (`dispatch_id`) REFERENCES `mm_dispatches` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_non_conformances_plant_id_foreign` FOREIGN KEY (`plant_id`) REFERENCES `mm_plants` (`id`) ON DELETE CASCADE,
  CONSTRAINT `mm_qc_non_conformances_qc_test_id_foreign` FOREIGN KEY (`qc_test_id`) REFERENCES `mm_qc_tests` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_non_conformances_qc_test_set_id_foreign` FOREIGN KEY (`qc_test_set_id`) REFERENCES `mm_qc_test_sets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_non_conformances_raised_by_foreign` FOREIGN KEY (`raised_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `mm_qc_non_conformances_updated_by_foreign` FOREIGN KEY (`updated_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------
-- 3. NEW COLUMNS, INDEXES AND FOREIGN KEYS ON EXISTING TABLES
-- ------------------------------------------------------------------------------

-- mm_concrete_grades
CALL `sp_hct_add_column`('mm_concrete_grades', 'characteristic_strength_mpa', 'decimal(6,2) NULL DEFAULT NULL COMMENT \'fck - 28 day characteristic compressive strength\' AFTER `aggregate_ratio`');
CALL `sp_hct_add_column`('mm_concrete_grades', 'assumed_sd_mpa', 'decimal(5,2) NULL DEFAULT NULL COMMENT \'Assumed standard deviation used until enough results establish one\' AFTER `characteristic_strength_mpa`');

-- mm_qc_samples
CALL `sp_hct_add_column`('mm_qc_samples', 'mix_design_id', 'bigint unsigned NULL DEFAULT NULL AFTER `concrete_grade_id`');
CALL `sp_hct_add_column`('mm_qc_samples', 'non_conformance_id', 'bigint unsigned NULL DEFAULT NULL AFTER `dispatch_id`');
CALL `sp_hct_add_column`('mm_qc_samples', 'sample_origin', 'varchar(20) NULL DEFAULT NULL AFTER `source_location`');
CALL `sp_hct_add_column`('mm_qc_samples', 'pour_quantity_m3', 'decimal(10,2) NULL DEFAULT NULL AFTER `sample_origin`');
CALL `sp_hct_add_column`('mm_qc_samples', 'structure_element', 'varchar(150) NULL DEFAULT NULL AFTER `pour_quantity_m3`');
CALL `sp_hct_add_column`('mm_qc_samples', 'specified_slump_mm', 'decimal(6,2) NULL DEFAULT NULL AFTER `slump_mm`');
CALL `sp_hct_add_column`('mm_qc_samples', 'fresh_density_kg_m3', 'decimal(8,2) NULL DEFAULT NULL AFTER `ambient_temp_c`');
CALL `sp_hct_add_column`('mm_qc_samples', 'air_content_pct', 'decimal(5,2) NULL DEFAULT NULL AFTER `fresh_density_kg_m3`');
CALL `sp_hct_add_column`('mm_qc_samples', 'air_entrained', 'tinyint(1) NOT NULL DEFAULT 0 AFTER `air_content_pct`');
CALL `sp_hct_add_column`('mm_qc_samples', 'criteria_snapshot', 'json NULL');
CALL `sp_hct_add_column`('mm_qc_test_sets', 'criteria_snapshot', 'json NULL');
CALL `sp_hct_add_column`('mm_qc_samples', 'cast_by_personnel_id', 'bigint unsigned NULL DEFAULT NULL AFTER `sampled_by`');
CALL `sp_hct_add_fk`('mm_qc_samples', 'mm_qc_samples_cast_by_personnel_id_foreign', 'FOREIGN KEY (`cast_by_personnel_id`) REFERENCES `mm_personnels` (`id`) ON DELETE SET NULL');
CALL `sp_hct_add_fk`('mm_qc_samples', 'mm_qc_samples_mix_design_id_foreign', 'FOREIGN KEY (`mix_design_id`) REFERENCES `mm_mix_designs` (`id`) ON DELETE SET NULL');
CALL `sp_hct_add_fk`('mm_qc_samples', 'mm_qc_samples_non_conformance_id_foreign', 'FOREIGN KEY (`non_conformance_id`) REFERENCES `mm_qc_non_conformances` (`id`) ON DELETE SET NULL');

-- mm_qc_test_types
CALL `sp_hct_add_column`('mm_qc_test_types', 'test_family', 'varchar(40) NULL DEFAULT NULL AFTER `layout_type`');
CALL `sp_hct_add_index`('mm_qc_test_types', 'mm_qc_test_types_test_family_index', 'INDEX `mm_qc_test_types_test_family_index` (`test_family`)');

-- mm_qc_test_sets
CALL `sp_hct_add_column`('mm_qc_test_sets', 'ctm_equipment_id', 'bigint unsigned NULL DEFAULT NULL AFTER `testing_date`');
CALL `sp_hct_add_column`('mm_qc_test_sets', 'ctm_calibration_ref', 'varchar(150) NULL DEFAULT NULL AFTER `ctm_equipment_id`');
CALL `sp_hct_add_column`('mm_qc_test_sets', 'conformity_status', 'varchar(20) NULL DEFAULT NULL AFTER `status`');
CALL `sp_hct_add_fk`('mm_qc_test_sets', 'mm_qc_test_sets_ctm_equipment_id_foreign', 'FOREIGN KEY (`ctm_equipment_id`) REFERENCES `mm_qc_lab_equipments` (`id`) ON DELETE SET NULL');

-- mm_qc_test_specimens
CALL `sp_hct_add_column`('mm_qc_test_specimens', 'specimen_code', 'varchar(80) NULL DEFAULT NULL AFTER `identification_mark`');
CALL `sp_hct_add_column`('mm_qc_test_specimens', 'measured_height_mm', 'decimal(8,2) NULL DEFAULT NULL AFTER `cross_sectional_area`');
CALL `sp_hct_add_column`('mm_qc_test_specimens', 'measured_width_mm', 'decimal(8,2) NULL DEFAULT NULL AFTER `measured_height_mm`');
CALL `sp_hct_add_column`('mm_qc_test_specimens', 'measured_length_mm', 'decimal(8,2) NULL DEFAULT NULL AFTER `measured_width_mm`');
CALL `sp_hct_add_column`('mm_qc_test_specimens', 'failure_pattern', 'varchar(50) NULL DEFAULT NULL AFTER `failure_type`');
CALL `sp_hct_add_column`('mm_qc_test_specimens', 'photo_path', 'varchar(191) NULL DEFAULT NULL AFTER `failure_pattern`');
CALL `sp_hct_add_column`('mm_qc_test_specimens', 'tested_by', 'bigint unsigned NULL DEFAULT NULL AFTER `photo_path`');
CALL `sp_hct_add_column`('mm_qc_test_specimens', 'tested_at', 'datetime NULL DEFAULT NULL AFTER `tested_by`');
CALL `sp_hct_add_column`('mm_qc_test_specimens', 'excluded_from_result', 'tinyint(1) NOT NULL DEFAULT 0 AFTER `tested_at`');
CALL `sp_hct_add_column`('mm_qc_test_specimens', 'exclusion_reason', 'varchar(255) NULL DEFAULT NULL AFTER `excluded_from_result`');
CALL `sp_hct_add_column`('mm_qc_test_specimens', 'lifecycle_status', 'varchar(20) NULL DEFAULT NULL AFTER `status`');
CALL `sp_hct_add_column`('mm_qc_test_specimens', 'demoulded_at', 'datetime NULL DEFAULT NULL AFTER `lifecycle_status`');
CALL `sp_hct_add_column`('mm_qc_test_specimens', 'curing_tank_id', 'bigint unsigned NULL DEFAULT NULL AFTER `demoulded_at`');
CALL `sp_hct_add_column`('mm_qc_test_specimens', 'received_at', 'datetime NULL DEFAULT NULL AFTER `curing_tank_id`');
CALL `sp_hct_add_column`('mm_qc_test_specimens', 'received_condition', 'varchar(50) NULL DEFAULT NULL AFTER `received_at`');
CALL `sp_hct_add_index`('mm_qc_test_specimens', 'mm_qc_test_specimens_lifecycle_status_index', 'INDEX `mm_qc_test_specimens_lifecycle_status_index` (`lifecycle_status`)');
CALL `sp_hct_add_index`('mm_qc_test_specimens', 'mm_qc_test_specimens_specimen_code_unique', 'UNIQUE INDEX `mm_qc_test_specimens_specimen_code_unique` (`specimen_code`)');
CALL `sp_hct_add_fk`('mm_qc_test_specimens', 'mm_qc_test_specimens_curing_tank_id_foreign', 'FOREIGN KEY (`curing_tank_id`) REFERENCES `mm_qc_lab_equipments` (`id`) ON DELETE SET NULL');
CALL `sp_hct_add_fk`('mm_qc_test_specimens', 'mm_qc_test_specimens_tested_by_foreign', 'FOREIGN KEY (`tested_by`) REFERENCES `mm_users` (`id`) ON DELETE SET NULL');

-- ------------------------------------------------------------------------------
-- 4. FILL NEW COLUMNS (only where still empty)
-- ------------------------------------------------------------------------------

-- Grade fck from names such as "M25" or codes such as "STD-M25"; assumed SD per IS 456 Table 8 / IS 10262.
UPDATE `mm_concrete_grades`
SET `characteristic_strength_mpa` = CAST(SUBSTRING(TRIM(`name`), 2) AS DECIMAL(6,2))
WHERE `characteristic_strength_mpa` IS NULL AND UPPER(TRIM(`name`)) REGEXP '^M[0-9]{2,3}$';

UPDATE `mm_concrete_grades`
SET `characteristic_strength_mpa` = CAST(SUBSTRING_INDEX(UPPER(TRIM(`concrete_code`)), 'M', -1) AS DECIMAL(6,2))
WHERE `characteristic_strength_mpa` IS NULL AND UPPER(TRIM(`concrete_code`)) REGEXP '(^|-)M[0-9]{2,3}$';

UPDATE `mm_concrete_grades`
SET `assumed_sd_mpa` = CASE WHEN `characteristic_strength_mpa` <= 15 THEN 3.5 WHEN `characteristic_strength_mpa` <= 25 THEN 4.0 ELSE 5.0 END
WHERE `assumed_sd_mpa` IS NULL AND `characteristic_strength_mpa` BETWEEN 5 AND 150;

-- Hardened test types created from the presets keep their own family (by preset code).
UPDATE `mm_qc_test_types`
SET `test_family` = CASE `code`
    WHEN 'FLEXURAL_IS516' THEN 'flexural'
    WHEN 'SPLIT_TENSILE_IS5816' THEN 'split_tensile'
    WHEN 'CORE_IS516_P4' THEN 'core'
    WHEN 'REBOUND_IS516_P5' THEN 'rebound'
    WHEN 'UPV_IS516_P5' THEN 'upv'
    WHEN 'WATER_PERM_EN12390_8' THEN 'water_permeability'
    WHEN 'RCPT_ASTM_C1202' THEN 'rcpt'
END
WHERE `test_family` IS NULL
  AND `code` IN ('FLEXURAL_IS516', 'SPLIT_TENSILE_IS5816', 'CORE_IS516_P4', 'REBOUND_IS516_P5', 'UPV_IS516_P5', 'WATER_PERM_EN12390_8', 'RCPT_ASTM_C1202');

-- Existing cube / compressive test types (same rule as ConcreteCubeCalculator::supports()).
UPDATE `mm_qc_test_types`
SET `test_family` = 'cube_compressive'
WHERE `test_family` IS NULL
  AND LOWER(CONCAT(COALESCE(`name`, ''), ' ', COALESCE(`code`, ''))) NOT REGEXP 'flexur|slump|tensile|beam|cement|aggregate'
  AND (`category` = 'Concrete'
       OR LOWER(CONCAT(COALESCE(`name`, ''), ' ', COALESCE(`code`, ''))) LIKE '%cube%'
       OR LOWER(CONCAT(COALESCE(`name`, ''), ' ', COALESCE(`code`, ''))) LIKE '%compressive%');

-- ------------------------------------------------------------------------------
-- 5. PERMISSIONS
--    A new permission is granted to every role / user that holds its source
--    permission (only while the new permission has no grants yet) and to the
--    SAAS_OWNER, PLATFORM_ADMIN and SUPER_ADMIN roles.
-- ------------------------------------------------------------------------------

DROP TEMPORARY TABLE IF EXISTS `tmp_hct_permissions`;
CREATE TEMPORARY TABLE `tmp_hct_permissions` (
    `name` VARCHAR(191) NOT NULL PRIMARY KEY,
    `module` VARCHAR(100) NOT NULL,
    `description` VARCHAR(255) NOT NULL,
    `source` VARCHAR(191) NOT NULL
);
INSERT INTO `tmp_hct_permissions` (`name`, `module`, `description`, `source`) VALUES
('QC_EQUIPMENT.VIEW',   'QC_EQUIPMENT',  'View Lab Equipment',                'QC_CONFIG.VIEW'),
('QC_EQUIPMENT.CREATE', 'QC_EQUIPMENT',  'Create Lab Equipment',              'QC_CONFIG.CREATE'),
('QC_EQUIPMENT.UPDATE', 'QC_EQUIPMENT',  'Update Lab Equipment',              'QC_CONFIG.UPDATE'),
('QC_EQUIPMENT.DELETE', 'QC_EQUIPMENT',  'Delete Lab Equipment',              'QC_CONFIG.DELETE'),
('QC_CURING.VIEW',      'QC_CURING',     'View Curing & Custody',             'QC_SAMPLE.VIEW'),
('QC_CURING.CREATE',    'QC_CURING',     'Create Curing & Custody',           'QC_SAMPLE.CREATE'),
('QC_CURING.UPDATE',    'QC_CURING',     'Update Curing & Custody',           'QC_SAMPLE.UPDATE'),
('QC_CONFORMITY.VIEW',  'QC_CONFORMITY', 'View IS 456 Conformity',            'QC_TEST.VIEW'),
('QC_NCR.VIEW',         'QC_NCR',        'View Non-conformance Reports',      'QC_TEST.VIEW'),
('QC_NCR.CREATE',       'QC_NCR',        'Create Non-conformance Reports',    'QC_TEST.CREATE'),
('QC_NCR.UPDATE',       'QC_NCR',        'Update Non-conformance Reports',    'QC_TEST.UPDATE'),
('QC_NCR.CLOSE',        'QC_NCR',        'Close Non-conformance Reports',     'QC_TEST.APPROVE');

INSERT INTO `mm_permissions` (`name`, `guard_name`, `module`, `description`, `is_system`, `created_at`, `updated_at`)
SELECT t.`name`, 'web', t.`module`, t.`description`, 1, NOW(), NOW()
FROM `tmp_hct_permissions` t
WHERE NOT EXISTS (SELECT 1 FROM `mm_permissions` p WHERE p.`name` = BINARY t.`name` AND p.`guard_name` = 'web');

-- Copy role grants from the source permission (first install only).
INSERT IGNORE INTO `mm_role_has_permissions` (`permission_id`, `role_id`)
SELECT np.`id`, rhp.`role_id`
FROM `tmp_hct_permissions` t
JOIN `mm_permissions` np ON np.`name` = BINARY t.`name` AND np.`guard_name` = 'web'
JOIN `mm_permissions` sp ON UPPER(sp.`name`) = BINARY t.`source` AND sp.`guard_name` = 'web'
JOIN `mm_role_has_permissions` rhp ON rhp.`permission_id` = sp.`id`
WHERE NOT EXISTS (SELECT 1 FROM `mm_role_has_permissions` x WHERE x.`permission_id` = np.`id`);

-- Copy direct user grants from the source permission (first install only).
INSERT IGNORE INTO `mm_model_has_permissions` (`permission_id`, `model_type`, `model_id`)
SELECT np.`id`, mhp.`model_type`, mhp.`model_id`
FROM `tmp_hct_permissions` t
JOIN `mm_permissions` np ON np.`name` = BINARY t.`name` AND np.`guard_name` = 'web'
JOIN `mm_permissions` sp ON UPPER(sp.`name`) = BINARY t.`source` AND sp.`guard_name` = 'web'
JOIN `mm_model_has_permissions` mhp ON mhp.`permission_id` = sp.`id`
WHERE NOT EXISTS (SELECT 1 FROM `mm_model_has_permissions` x WHERE x.`permission_id` = np.`id`);

-- System roles always receive every new permission.
INSERT IGNORE INTO `mm_role_has_permissions` (`permission_id`, `role_id`)
SELECT np.`id`, r.`id`
FROM `tmp_hct_permissions` t
JOIN `mm_permissions` np ON np.`name` = BINARY t.`name` AND np.`guard_name` = 'web'
JOIN `mm_roles` r ON r.`code` IN ('SAAS_OWNER', 'PLATFORM_ADMIN', 'SUPER_ADMIN') AND r.`deleted_at` IS NULL;

DROP TEMPORARY TABLE IF EXISTS `tmp_hct_permissions`;

-- ------------------------------------------------------------------------------
-- 6. QUALITY CONTROL SIDEBAR MENUS (under the Quality menu)
-- ------------------------------------------------------------------------------

-- Existing rows (same alias or link, including soft-deleted ones) are refreshed and restored.
UPDATE `mm_menus` x
JOIN (
    SELECT 'quality-testing-due' AS `alias`, 'Testing Due Board' AS `title`, 'quality/hardened/due' AS `link`, 'QC_TEST.VIEW' AS `permission_name`, 'CalendarIcon' AS `icon`, 3 AS `ordering`
    UNION ALL SELECT 'quality-lab-equipment', 'Lab Equipment', 'quality/configuration/lab-equipment', 'QC_EQUIPMENT.VIEW', 'WrenchScrewdriverIcon', 6
    UNION ALL SELECT 'quality-curing-board', 'Curing Board', 'quality/hardened/curing', 'QC_CURING.VIEW', 'CubeTransparentIcon', 7
    UNION ALL SELECT 'quality-curing-logs', 'Curing Logs', 'quality/hardened/curing-logs', 'QC_CURING.VIEW', 'PresentationChartLineIcon', 8
    UNION ALL SELECT 'quality-conformity', 'IS 456 Conformity', 'quality/hardened/conformity', 'QC_CONFORMITY.VIEW', 'ShieldCheckIcon', 9
    UNION ALL SELECT 'quality-ncr', 'Non-conformance (NCR)', 'quality/hardened/ncr', 'QC_NCR.VIEW', 'DocumentTextIcon', 10
    UNION ALL SELECT 'quality-hardened-reports', 'Hardened Concrete Reports', 'quality/reports/hardened', 'QC_REPORT.VIEW', 'DocumentChartBarIcon', 11
) AS m ON x.`alias` = BINARY m.`alias` OR x.`link` = BINARY m.`link`
CROSS JOIN (
    SELECT id FROM mm_menus
    WHERE menutype = 1 AND deleted_at IS NULL
      AND (LOWER(TRIM(alias)) IN ('quality', 'quality-control')
           OR TRIM(BOTH '/' FROM link) = 'quality/dashboard'
           OR LOWER(TRIM(title)) IN ('quality control', 'quality testing & report'))
    ORDER BY (LOWER(TRIM(alias)) = 'quality') DESC, id
    LIMIT 1
) AS qc_parent
SET x.`menutype` = 2, x.`title` = m.`title`, x.`alias` = m.`alias`, x.`link` = m.`link`, x.`icon` = m.`icon`,
    x.`published` = 1, x.`parent_id` = qc_parent.id, x.`level` = 1, x.`ordering` = m.`ordering`,
    x.`permission_name` = m.`permission_name`, x.`deleted_at` = NULL, x.`updated_at` = NOW();

INSERT INTO `mm_menus` (`menutype`, `title`, `alias`, `link`, `icon`, `published`, `parent_id`, `level`, `ordering`, `permission_name`, `created_at`, `updated_at`)
SELECT 2, m.`title`, m.`alias`, m.`link`, m.`icon`, 1, qc_parent.id, 1, m.`ordering`, m.`permission_name`, NOW(), NOW()
FROM (
    SELECT 'quality-testing-due' AS `alias`, 'Testing Due Board' AS `title`, 'quality/hardened/due' AS `link`, 'QC_TEST.VIEW' AS `permission_name`, 'CalendarIcon' AS `icon`, 3 AS `ordering`
    UNION ALL SELECT 'quality-lab-equipment', 'Lab Equipment', 'quality/configuration/lab-equipment', 'QC_EQUIPMENT.VIEW', 'WrenchScrewdriverIcon', 6
    UNION ALL SELECT 'quality-curing-board', 'Curing Board', 'quality/hardened/curing', 'QC_CURING.VIEW', 'CubeTransparentIcon', 7
    UNION ALL SELECT 'quality-curing-logs', 'Curing Logs', 'quality/hardened/curing-logs', 'QC_CURING.VIEW', 'PresentationChartLineIcon', 8
    UNION ALL SELECT 'quality-conformity', 'IS 456 Conformity', 'quality/hardened/conformity', 'QC_CONFORMITY.VIEW', 'ShieldCheckIcon', 9
    UNION ALL SELECT 'quality-ncr', 'Non-conformance (NCR)', 'quality/hardened/ncr', 'QC_NCR.VIEW', 'DocumentTextIcon', 10
    UNION ALL SELECT 'quality-hardened-reports', 'Hardened Concrete Reports', 'quality/reports/hardened', 'QC_REPORT.VIEW', 'DocumentChartBarIcon', 11
) AS m
CROSS JOIN (
    SELECT id FROM mm_menus
    WHERE menutype = 1 AND deleted_at IS NULL
      AND (LOWER(TRIM(alias)) IN ('quality', 'quality-control')
           OR TRIM(BOTH '/' FROM link) = 'quality/dashboard'
           OR LOWER(TRIM(title)) IN ('quality control', 'quality testing & report'))
    ORDER BY (LOWER(TRIM(alias)) = 'quality') DESC, id
    LIMIT 1
) AS qc_parent
WHERE NOT EXISTS (SELECT 1 FROM `mm_menus` x WHERE x.`alias` = BINARY m.`alias` OR x.`link` = BINARY m.`link`);

-- ------------------------------------------------------------------------------
-- 7. QC REFERENCE STANDARDS (shared, plant_id NULL; existing codes are skipped)
-- ------------------------------------------------------------------------------

INSERT INTO `mm_qc_standards` (`plant_id`, `code`, `name`, `organization`, `edition_year`, `description`, `is_active`, `created_at`, `updated_at`)
SELECT NULL, s.`code`, s.`name`, s.`organization`, s.`edition_year`, s.`description`, 1, NOW(), NOW()
FROM (
    SELECT 'IS 4926' AS `code`, 'Ready-Mixed Concrete - Code of Practice' AS `name`, 'BIS' AS `organization`, '2003' AS `edition_year`, 'Specification for production, delivery and quality control of ready-mixed concrete.' AS `description`
    UNION ALL SELECT 'IS 383', 'Coarse and Fine Aggregate for Concrete - Specification', 'BIS', '2016', 'Requirements for natural and manufactured coarse and fine aggregates.'
    UNION ALL SELECT 'IS 9103', 'Concrete Admixtures - Specification', 'BIS', '1999', 'Requirements for chemical admixtures for concrete.'
    UNION ALL SELECT 'IS 10262', 'Concrete Mix Proportioning - Guidelines', 'BIS', '2019', 'Method for proportioning concrete mixes, including target mean strength.'
    UNION ALL SELECT 'IS 12269', 'Ordinary Portland Cement, 53 Grade - Specification', 'BIS', '2013', 'Requirements for 53-grade ordinary Portland cement.'
    UNION ALL SELECT 'IS 5816', 'Splitting Tensile Strength of Concrete - Method of Test', 'BIS', '1999', 'Splitting tensile strength of cylindrical concrete specimens.'
    UNION ALL SELECT 'IS 13311 (Part 1)', 'Non-Destructive Testing of Concrete - Ultrasonic Pulse Velocity', 'BIS', '1992', 'Ultrasonic pulse velocity method for in-situ concrete quality.'
    UNION ALL SELECT 'IS 13311 (Part 2)', 'Non-Destructive Testing of Concrete - Rebound Hammer', 'BIS', '1992', 'Rebound hammer method for in-situ concrete surface hardness.'
    UNION ALL SELECT 'EN 12390-8', 'Testing Hardened Concrete - Depth of Penetration of Water under Pressure', 'CEN', '2019', 'Water permeability by depth of penetration under pressure.'
    UNION ALL SELECT 'ASTM C1202', 'Electrical Indication of Concrete Ability to Resist Chloride Ion Penetration', 'ASTM', NULL, 'Rapid chloride penetration test (charge passed).'
) s
WHERE NOT EXISTS (SELECT 1 FROM `mm_qc_standards` x WHERE x.`plant_id` IS NULL AND x.`code` = BINARY s.`code`);

-- ------------------------------------------------------------------------------
-- 8. MARK THE EQUIVALENT LARAVEL MIGRATIONS AS RUN
--    So a later `php artisan migrate` does not try to apply them again.
-- ------------------------------------------------------------------------------

SET @hct_batch = (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);
INSERT INTO `migrations` (`migration`, `batch`)
SELECT m.`migration`, @hct_batch
FROM (
    SELECT '2026_11_30_074500_add_strength_fields_to_concrete_grades_table' AS `migration`
    UNION ALL SELECT '2026_11_30_074510_create_qc_lab_equipments_tables'
    UNION ALL SELECT '2026_11_30_074520_create_qc_curing_logs_table'
    UNION ALL SELECT '2026_11_30_074530_add_hardened_testing_fields_to_qc_tables'
    UNION ALL SELECT '2026_11_30_074540_create_qc_specimen_events_table'
    UNION ALL SELECT '2026_11_30_074550_create_qc_grade_statistics_table'
    UNION ALL SELECT '2026_11_30_074600_create_qc_conformity_groups_tables'
    UNION ALL SELECT '2026_11_30_074610_create_qc_non_conformances_table'
    UNION ALL SELECT '2026_11_30_074620_backfill_qc_test_type_families'
    UNION ALL SELECT '2026_11_30_075624_install_qc_lab_equipment_access'
    UNION ALL SELECT '2026_11_30_082656_install_qc_curing_access'
    UNION ALL SELECT '2026_11_30_084423_install_qc_testing_due_menu'
    UNION ALL SELECT '2026_11_30_085543_install_qc_conformity_access'
    UNION ALL SELECT '2026_11_30_090251_install_qc_ncr_access'
    UNION ALL SELECT '2026_11_30_112924_install_qc_hardened_reports_menu'
    UNION ALL SELECT '2026_11_30_121018_add_rmc_reference_standards'
    UNION ALL SELECT '2026_11_30_124332_add_fresh_concrete_fields_to_qc_samples'
    UNION ALL SELECT '2026_12_01_125336_add_criteria_snapshot_to_qc_samples'
) m
WHERE NOT EXISTS (SELECT 1 FROM `migrations` x WHERE x.`migration` = BINARY m.`migration`);

-- ------------------------------------------------------------------------------
-- 9. CLEAN UP
-- ------------------------------------------------------------------------------

DROP PROCEDURE IF EXISTS `sp_hct_add_column`;
DROP PROCEDURE IF EXISTS `sp_hct_add_index`;
DROP PROCEDURE IF EXISTS `sp_hct_add_fk`;

SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS;
SET SQL_MODE=@OLD_SQL_MODE;

-- After running: clear the permission cache (php artisan permission:cache-reset, or
-- php artisan cache:clear) so the new permissions and menus take effect.
