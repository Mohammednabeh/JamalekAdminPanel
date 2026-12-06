-- Migration 0001_core.sql — REGENERATED 2026-12-06 (N4 fix).
-- DDL taken VERBATIM from SDD §3.5 (the final reference; any draft
-- difference is resolved in favour of §3.5). File split per SDD §3.9.
-- Tables in this file (9): `meta`, `branches`, `app_roles`, `app_users`, `user_groups`, `user_group_members`, `user_branch_permissions`, `staff`, `session_status_defs`.
-- Idempotent by construction: CREATE TABLE IF NOT EXISTS /
-- INSERT IGNORE — a re-run after an interruption resumes safely.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;

CREATE TABLE IF NOT EXISTS `meta` (
  `key` VARCHAR(191) NOT NULL PRIMARY KEY,
  `value` TEXT NOT NULL,
  `uuid` VARCHAR(64) NULL,
  `updated_at` BIGINT NOT NULL DEFAULT 0,
  `sync_state` VARCHAR(16) NOT NULL DEFAULT 'local'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `branches` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `key` VARCHAR(191) NOT NULL UNIQUE,
  `name` VARCHAR(255) NOT NULL,
  `city` VARCHAR(128) NOT NULL DEFAULT '',
  `address` TEXT NOT NULL DEFAULT '',
  `floor` VARCHAR(64) NOT NULL DEFAULT '',
  `maps_url` VARCHAR(512) NULL DEFAULT NULL,
  `phone` VARCHAR(32) NOT NULL DEFAULT '',
  `whatsapp` VARCHAR(32) NOT NULL DEFAULT '',
  `open_time` TIME NOT NULL DEFAULT '09:00:00',
  `close_time` TIME NOT NULL DEFAULT '22:00:00',
  `work_days` JSON NOT NULL,
  `slot_interval_min` INT NOT NULL DEFAULT 30,
  `monthly_goal_egp` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  `soft_avoid_days` JSON NOT NULL COMMENT 'أيام تجنب ناعم: JSON مثل ["tuesday","sunday","friday"] حسب الفرع',
  `active` TINYINT(1) NOT NULL DEFAULT 1,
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

CREATE TABLE IF NOT EXISTS `app_roles` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `key` VARCHAR(191) NOT NULL UNIQUE,
  `name` VARCHAR(255) NOT NULL,
  `permissions` JSON NOT NULL COMMENT 'فئات الصلاحيات القديمة (coarse) — تبقى للتوافق؛ الصلاحيات الدقيقة في user_groups',
  `is_system` TINYINT(1) NOT NULL DEFAULT 0,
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

CREATE TABLE IF NOT EXISTS `app_users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(191) NOT NULL UNIQUE,
  `display_name` VARCHAR(255) NOT NULL,
  `email` VARCHAR(191) NOT NULL DEFAULT '' COMMENT 'بريد أول أدمن (REQ-INST-06) — أُضيف في جولة إصلاحات المراجعة 2026-12-06 (R8)؛ المثبّت كان يضيفه عند غيابه لأن مسودة S0 تسبقه',
  `password_salt` VARCHAR(255) NOT NULL COMMENT 'محفوظ للتوافق مع الترحيل؛ كلمات السر الجديدة تعتمد password_hash وحده',
  `password_hash` VARCHAR(255) NOT NULL,
  `role_id` BIGINT UNSIGNED NULL,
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
  `deleted_seen_marker` TINYINT(1) NOT NULL DEFAULT 0,
  `nav_prefs` TEXT NOT NULL DEFAULT '',
  `theme` VARCHAR(64) NOT NULL DEFAULT '',
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `app_roles` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_groups` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `description` TEXT NOT NULL DEFAULT '',
  `branch_keys` JSON NOT NULL,
  `permissions` JSON NOT NULL COMMENT 'الصلاحيات الدقيقة (41) — مصدرها جدول permissions المرجعي',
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

CREATE TABLE IF NOT EXISTS `user_group_members` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `group_id` BIGINT UNSIGNED NOT NULL,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `created_at` BIGINT NOT NULL,
  UNIQUE KEY `uq_group_user` (`group_id`, `user_id`),
  CONSTRAINT `fk_ugm_group` FOREIGN KEY (`group_id`) REFERENCES `user_groups` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_ugm_user` FOREIGN KEY (`user_id`) REFERENCES `app_users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_branch_permissions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `user_id` BIGINT UNSIGNED NOT NULL,
  `branch_key` VARCHAR(191) NOT NULL,
  `permissions` JSON NOT NULL,
  `created_at` BIGINT NOT NULL,
  INDEX `idx_ubp_user` (`user_id`),
  CONSTRAINT `fk_ubp_user` FOREIGN KEY (`user_id`) REFERENCES `app_users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `staff` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `name` VARCHAR(255) NOT NULL,
  `role` VARCHAR(128) NOT NULL DEFAULT 'أخصائية',
  `branch` VARCHAR(191) NOT NULL,
  `active` TINYINT(1) NOT NULL DEFAULT 1,
  `demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` BIGINT NOT NULL,
  `commission_percent` DECIMAL(8,2) NOT NULL DEFAULT 0.00,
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
  `user_id` BIGINT UNSIGNED NULL,
  CONSTRAINT `fk_staff_user` FOREIGN KEY (`user_id`) REFERENCES `app_users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `session_status_defs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `key` VARCHAR(191) NOT NULL UNIQUE,
  `label` VARCHAR(255) NOT NULL,
  `validity_days` INT NULL,
  `is_terminal` TINYINT(1) NOT NULL DEFAULT 0,
  `is_system` TINYINT(1) NOT NULL DEFAULT 0,
  `sort_order` INT NOT NULL DEFAULT 0,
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
  `deleted_reason` TEXT NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS=1;
