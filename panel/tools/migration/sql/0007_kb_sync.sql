-- Migration 0007_kb_sync.sql — REGENERATED 2026-12-06 (N4 fix).
-- DDL taken VERBATIM from SDD §3.5 (the final reference; any draft
-- difference is resolved in favour of §3.5). File split per SDD §3.9.
-- Tables in this file (1): `kb_sync_log`.
-- Idempotent by construction: CREATE TABLE IF NOT EXISTS /
-- INSERT IGNORE — a re-run after an interruption resumes safely.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;

CREATE TABLE IF NOT EXISTS `kb_sync_log` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `direction` VARCHAR(16) NOT NULL COMMENT 'in (استيعاب) | out (نشر) | verify (تحقق)',
  `entity` VARCHAR(64) NOT NULL COMMENT 'service | category | device | treatment | organization | image | full',
  `entity_id` VARCHAR(191) NOT NULL DEFAULT '',
  `action` VARCHAR(32) NOT NULL COMMENT 'upsert | delete | publish | ingest | verify | image_upload',
  `status` VARCHAR(16) NOT NULL DEFAULT 'ok' COMMENT 'ok | failed | skipped',
  `idempotency_key` VARCHAR(64) NULL DEFAULT NULL,
  `detail` JSON NULL COMMENT 'تفاصيل: diff، رسالة الخطأ، اسم ملف النسخة الاحتياطية…',
  `created_at` BIGINT NOT NULL,
  `created_by` VARCHAR(191) NOT NULL DEFAULT '',
  UNIQUE KEY `uq_sync_idem` (`idempotency_key`),
  INDEX `idx_sync_entity` (`entity`, `entity_id`),
  INDEX `idx_sync_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- مفاتيح meta الجديدة في v2 (SDD §3.6) — تُزرع هنا لا في المثبّت.
-- (مفاتيح org_* يكتبها المثبّت من مدخلات خطوة 5 — saveOrganization — لا تُزرع هنا.)
-- ملاحظة: أعمدة branches الجديدة كلها في 0001 (§3.5 حرفيًا) فلا ALTER هنا (§3.9: «إن لم تكن في 0001»).
INSERT IGNORE INTO `meta` (`key`, `value`) VALUES
  ('producer_name', 'ComInt Solutions'),
  ('producer_email', 'Comintsolutions@gmail.com'),
  ('producer_credit_text', 'Powered by ComInt Solutions'),
  ('footer_show_producer', '1'),
  ('kb_default_view', 'services'),
  ('sync_verify_enabled', '1');

SET FOREIGN_KEY_CHECKS=1;
