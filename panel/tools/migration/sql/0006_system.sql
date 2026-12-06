-- Migration 0006_system.sql — REGENERATED 2026-12-06 (N4 fix).
-- DDL taken VERBATIM from SDD §3.5 (the final reference; any draft
-- difference is resolved in favour of §3.5). File split per SDD §3.9.
-- Tables in this file (5): `audit_log`, `delegation_requests`, `posts`, `reviews`, `login_attempts`.
-- Idempotent by construction: CREATE TABLE IF NOT EXISTS /
-- INSERT IGNORE — a re-run after an interruption resumes safely.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;

CREATE TABLE IF NOT EXISTS `audit_log` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `actor_user_id` BIGINT UNSIGNED NULL,
  `actor_name` VARCHAR(255) NOT NULL DEFAULT '',
  `action` VARCHAR(128) NOT NULL,
  `detail` TEXT NOT NULL DEFAULT '',
  `demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` BIGINT NOT NULL,
  `uuid` VARCHAR(64) NULL,
  `updated_at` BIGINT NOT NULL DEFAULT 0,
  `sync_state` VARCHAR(16) NOT NULL DEFAULT 'local',
  `actor_role` VARCHAR(64) NOT NULL DEFAULT '',
  `result` VARCHAR(32) NOT NULL DEFAULT 'success',
  `entity_type` VARCHAR(64) NOT NULL DEFAULT '',
  `entity_id` BIGINT UNSIGNED NULL,
  `session_label` VARCHAR(128) NOT NULL DEFAULT '',
  INDEX `idx_audit_entity` (`entity_type`, `entity_id`),
  INDEX `idx_audit_created` (`created_at`),
  INDEX `idx_audit_uuid` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'إضافة فقط (append-only) — بلا UPDATE/DELETE من الواجهة أو الـ API (REQ-AUD-04)';

CREATE TABLE IF NOT EXISTS `delegation_requests` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `requester_user_id` BIGINT UNSIGNED NOT NULL,
  `requester_name` VARCHAR(255) NOT NULL DEFAULT '',
  `requester_username` VARCHAR(191) NOT NULL DEFAULT '',
  `requester_role` VARCHAR(64) NOT NULL DEFAULT '',
  `target_admin_user_id` BIGINT UNSIGNED NOT NULL,
  `target_admin_name` VARCHAR(255) NOT NULL DEFAULT '',
  `target_admin_username` VARCHAR(191) NOT NULL DEFAULT '',
  `target_admin_role` VARCHAR(64) NOT NULL DEFAULT '',
  `kind` VARCHAR(64) NOT NULL,
  `entity_type` VARCHAR(64) NOT NULL DEFAULT '',
  `entity_id` BIGINT UNSIGNED NOT NULL,
  `item_label` VARCHAR(255) NOT NULL DEFAULT '',
  `amount` DECIMAL(10,2) NULL,
  `reason` TEXT NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'pending',
  `decided_by_user_id` BIGINT UNSIGNED NULL,
  `decided_by_name` VARCHAR(255) NOT NULL DEFAULT '',
  `decided_by_username` VARCHAR(191) NOT NULL DEFAULT '',
  `decided_by_role` VARCHAR(64) NOT NULL DEFAULT '',
  `decision_reason` TEXT NOT NULL DEFAULT '',
  `expires_at` BIGINT NOT NULL,
  `decided_at` BIGINT NULL,
  `executed_at` BIGINT NULL,
  `demo` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` BIGINT NOT NULL,
  `refund_session_id` BIGINT UNSIGNED NULL,
  `payload` JSON NOT NULL,
  INDEX `idx_del_status` (`status`),
  INDEX `idx_del_requester` (`requester_user_id`),
  CONSTRAINT `fk_del_refund_session` FOREIGN KEY (`refund_session_id`) REFERENCES `client_sessions` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `posts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `title` VARCHAR(255) NOT NULL,
  `platform` VARCHAR(64) NOT NULL DEFAULT 'فيسبوك',
  `content` TEXT NOT NULL DEFAULT '',
  `status` VARCHAR(32) NOT NULL DEFAULT 'draft',
  `scheduled_for` DATE NULL,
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

CREATE TABLE IF NOT EXISTS `reviews` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `client_id` BIGINT UNSIGNED NULL,
  `booking_id` BIGINT UNSIGNED NULL,
  `rating` INT NOT NULL,
  `comment` TEXT NOT NULL DEFAULT '',
  `source` VARCHAR(64) NOT NULL DEFAULT 'واتساب',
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
  CONSTRAINT `fk_r_client` FOREIGN KEY (`client_id`) REFERENCES `clients` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_r_booking` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(191) NOT NULL,
  `ip_address` VARCHAR(64) NOT NULL DEFAULT '',
  `success` TINYINT(1) NOT NULL DEFAULT 0,
  `attempted_at` BIGINT NOT NULL,
  INDEX `idx_la_user_time` (`username`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
COMMENT 'أساس قفل الدخول: 5 محاولات فاشلة متتالية → قفل 300 ثانية (REQ-AUTH-03)';

SET FOREIGN_KEY_CHECKS=1;
