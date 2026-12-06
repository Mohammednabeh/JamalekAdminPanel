-- Migration 0003_catalog.sql — REGENERATED 2026-12-06 (N4 fix).
-- DDL taken VERBATIM from SDD §3.5 (the final reference; any draft
-- difference is resolved in favour of §3.5). File split per SDD §3.9.
-- Tables in this file (9): `service_categories`, `services`, `service_detail_lines`, `service_terms`, `devices`, `treatments`, `service_devices`, `service_treatments`, `device_branches`.
-- Idempotent by construction: CREATE TABLE IF NOT EXISTS /
-- INSERT IGNORE — a re-run after an interruption resumes safely.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;

CREATE TABLE IF NOT EXISTS `service_categories` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` BIGINT NOT NULL,
  `uuid` VARCHAR(64) NULL,
  `updated_at` BIGINT NOT NULL DEFAULT 0,
  `sync_state` VARCHAR(16) NOT NULL DEFAULT 'local',
  `deleted_at` BIGINT NULL,
  `deleted_by` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_auth` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_reason` TEXT NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `services` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `category_id` BIGINT UNSIGNED NULL,
  `price_egp` DECIMAL(10,2) NULL COMMENT 'السعر المرجعي؛ NULL عمدًا لخدمات بلا سعر مؤكد',
  `price_kind` VARCHAR(16) NOT NULL DEFAULT 'fixed' COMMENT 'fixed | starting_from | none',
  `price_status` VARCHAR(32) NOT NULL DEFAULT 'confirmed' COMMENT 'confirmed | needs_confirmation',
  `price_source` VARCHAR(64) NULL DEFAULT NULL COMMENT 'جديد v2 — مصدر السعر (مثل kb_live_2026-12-06) — §3.7',
  `price_source_note` VARCHAR(255) NULL DEFAULT NULL COMMENT 'جديد v2 — تفصيل المصدر (مثل current_offer_2026-08-11)',
  `image_path` VARCHAR(255) NULL DEFAULT NULL COMMENT 'جديد v2 — مسار صورة الخدمة النسبي (§6)',
  `duration_min` INT NULL,
  `description` TEXT NOT NULL DEFAULT '',
  `devices` TEXT NOT NULL DEFAULT '' COMMENT 'نص حر قديم؛ الروابط الرسمية في service_devices',
  `treatments` TEXT NOT NULL DEFAULT '',
  `problems` TEXT NOT NULL DEFAULT '' COMMENT 'مصدر اشتقاق concerns في الـ KB (§3.8)',
  `aftercare` TEXT NOT NULL DEFAULT '',
  `recovery_days` INT NULL,
  `gap_days` INT NULL,
  `expected_sessions` INT NULL,
  `sessions_note` VARCHAR(512) NOT NULL DEFAULT '',
  `kb_id` VARCHAR(191) NULL COMMENT 'رابط التتبع مع الـ KB — 101/101 للخدمات الحقيقية',
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` BIGINT NOT NULL,
  `uuid` VARCHAR(64) NULL,
  `updated_at` BIGINT NOT NULL DEFAULT 0,
  `sync_state` VARCHAR(16) NOT NULL DEFAULT 'local',
  `deleted_at` BIGINT NULL,
  `deleted_by` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_auth` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_reason` TEXT NOT NULL DEFAULT '',
  INDEX `idx_services_kb_id` (`kb_id`),
  INDEX `idx_services_uuid` (`uuid`),
  INDEX `idx_services_category` (`category_id`),
  CONSTRAINT `fk_services_category` FOREIGN KEY (`category_id`) REFERENCES `service_categories` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `service_detail_lines` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `service_id` BIGINT UNSIGNED NOT NULL,
  `kind` VARCHAR(64) NOT NULL COMMENT 'devices | treatments | problems | aftercare | pre_care | facts | results | claims | goals | areas ... — جدول التحويل §5.2.3',
  `text` TEXT NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` BIGINT NOT NULL,
  `uuid` VARCHAR(64) NULL,
  `updated_at` BIGINT NOT NULL DEFAULT 0,
  `sync_state` VARCHAR(16) NOT NULL DEFAULT 'local',
  `deleted_at` BIGINT NULL,
  `deleted_by` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_auth` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_reason` TEXT NOT NULL DEFAULT '',
  INDEX `idx_sdl_service` (`service_id`, `sort_order`),
  INDEX `idx_sdl_uuid` (`uuid`),
  CONSTRAINT `fk_sdl_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `service_terms` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `kind` VARCHAR(64) NOT NULL,
  `text` TEXT NOT NULL,
  `demo` TINYINT(1) NOT NULL DEFAULT 0,
  `uuid` VARCHAR(64) NULL,
  `created_at` BIGINT NOT NULL,
  `updated_at` BIGINT NOT NULL DEFAULT 0,
  `sync_state` VARCHAR(16) NOT NULL DEFAULT 'local',
  `deleted_at` BIGINT NULL,
  `deleted_by` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_auth` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_reason` TEXT NOT NULL DEFAULT '',
  INDEX `idx_terms_kind_text` (`kind`, `text`(64)),
  INDEX `idx_terms_uuid` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `devices` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `status` VARCHAR(32) NOT NULL DEFAULT 'active',
  `notes` TEXT NOT NULL DEFAULT '',
  `demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` BIGINT NOT NULL,
  `deleted_at` BIGINT NULL,
  `deleted_by` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_auth` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_reason` TEXT NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `treatments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `notes` TEXT NOT NULL DEFAULT '',
  `demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` BIGINT NOT NULL,
  `deleted_at` BIGINT NULL,
  `deleted_by` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_auth` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_reason` TEXT NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `service_devices` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `service_id` BIGINT UNSIGNED NOT NULL,
  `device_id` BIGINT UNSIGNED NOT NULL,
  `demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` BIGINT NOT NULL,
  `deleted_at` BIGINT NULL,
  `deleted_by` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_auth` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_reason` TEXT NOT NULL DEFAULT '',
  UNIQUE KEY `uq_service_device` (`service_id`, `device_id`),
  CONSTRAINT `fk_sd_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_sd_device` FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `service_treatments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `service_id` BIGINT UNSIGNED NOT NULL,
  `treatment_id` BIGINT UNSIGNED NOT NULL,
  `demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` BIGINT NOT NULL,
  `deleted_at` BIGINT NULL,
  `deleted_by` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_auth` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_reason` TEXT NOT NULL DEFAULT '',
  UNIQUE KEY `uq_service_treatment` (`service_id`, `treatment_id`),
  CONSTRAINT `fk_st_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_st_treatment` FOREIGN KEY (`treatment_id`) REFERENCES `treatments` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `device_branches` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `device_id` BIGINT UNSIGNED NOT NULL,
  `branch_key` VARCHAR(191) NOT NULL,
  `demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` BIGINT NOT NULL,
  `deleted_at` BIGINT NULL,
  `deleted_by` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_by_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_auth` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_username` VARCHAR(128) NOT NULL DEFAULT '',
  `deleted_auth_role` VARCHAR(64) NOT NULL DEFAULT '',
  `deleted_reason` TEXT NOT NULL DEFAULT '',
  UNIQUE KEY `uq_device_branch` (`device_id`, `branch_key`),
  CONSTRAINT `fk_db_device` FOREIGN KEY (`device_id`) REFERENCES `devices` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS=1;
