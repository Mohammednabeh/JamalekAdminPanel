-- Migration 0002_seed_reference.sql — REGENERATED 2026-12-06 (N4 fix).
-- DDL taken VERBATIM from SDD §3.5 (the final reference; any draft
-- difference is resolved in favour of §3.5). File split per SDD §3.9.
-- Tables in this file (3): `currencies`, `permissions`, `payment_methods`.
-- Idempotent by construction: CREATE TABLE IF NOT EXISTS /
-- INSERT IGNORE — a re-run after an interruption resumes safely.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;

CREATE TABLE IF NOT EXISTS `currencies` (
  `code` VARCHAR(8) NOT NULL PRIMARY KEY COMMENT 'مثل EGP — قائمة الـ 25 عملة (REQ-SET-03)',
  `symbol_ar` VARCHAR(16) NOT NULL DEFAULT '',
  `symbol_en` VARCHAR(16) NOT NULL DEFAULT '',
  `name_ar` VARCHAR(128) NOT NULL,
  `name_en` VARCHAR(128) NOT NULL DEFAULT '',
  `sort_order` INT NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `permissions` (
  `key` VARCHAR(191) NOT NULL PRIMARY KEY COMMENT 'مثل services:manage — القائمة المرجعية (REQ-AUTH-05)',
  `module` VARCHAR(64) NOT NULL,
  `label_ar` VARCHAR(255) NOT NULL,
  `label_en` VARCHAR(255) NOT NULL DEFAULT '',
  `level` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = إدارة، 2 = غير إدارة — مستويان فقط (REQ-AUTH-06)',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_methods` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `key` VARCHAR(191) NOT NULL UNIQUE,
  `name` VARCHAR(255) NOT NULL,
  `name_en` VARCHAR(255) NOT NULL DEFAULT '',
  `needs_image` TINYINT(1) NOT NULL DEFAULT 0,
  `image_required` TINYINT(1) NOT NULL DEFAULT 0,
  `needs_ref` TINYINT(1) NOT NULL DEFAULT 0,
  `ref_required` TINYINT(1) NOT NULL DEFAULT 0,
  `ref_label` VARCHAR(128) NOT NULL DEFAULT '',
  `branches` JSON NOT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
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

-- Seed القالب النظيف — بيانات مرجعية فقط، لا بيانات مركز (REQ-PROD-01/02).
-- INSERT IGNORE: آمن على قاعدة مرّحلة تحمل الصفوف أصلًا؛ لا يكتب فوق بيانات حقيقية.

-- دور الأدمن الوحيد (يبحث عنه المثبّت بمفتاح admin — Installer::createAdmin).
INSERT IGNORE INTO `app_roles`
  (`id`, `key`, `name`, `permissions`, `is_system`, `demo`, `created_at`, `uuid`, `updated_at`, `sync_state`)
VALUES
  (1, 'admin', 'System administrator',
   '["bookings","clients","sessions","payments","wallet_admin","membership_admin","tiers","finance","marketing","catalog","inventory","reports","settings","users","activity_log"]',
   1, 0, UNIX_TIMESTAMP(NOW(3)) * 1000, 'seed-admin-role', UNIX_TIMESTAMP(NOW(3)) * 1000, 'local');

-- العملات الـ 25 — منسوخة حرفيًا من Core/Currencies.php (نفس الترتيب).
-- name_en فارغ: قائمة المصدر عربية فقط ولا توجد أسماء إنجليزية موثقة في أي مكان.
INSERT IGNORE INTO `currencies` (`code`, `symbol_ar`, `symbol_en`, `name_ar`, `name_en`, `sort_order`, `is_active`) VALUES
  ('EGP', 'ج.م', 'EGP', 'الجنيه المصري', '', 1, 1),
  ('SAR', 'ر.س', 'SAR', 'الريال السعودي', '', 2, 1),
  ('AED', 'د.إ', 'AED', 'الدرهم الإماراتي', '', 3, 1),
  ('KWD', 'د.ك', 'KWD', 'الدينار الكويتي', '', 4, 1),
  ('QAR', 'ر.ق', 'QAR', 'الريال القطري', '', 5, 1),
  ('BHD', 'د.ب', 'BHD', 'الدينار البحريني', '', 6, 1),
  ('OMR', 'ر.ع', 'OMR', 'الريال العماني', '', 7, 1),
  ('JOD', 'د.أ', 'JOD', 'الدينار الأردني', '', 8, 1),
  ('MAD', 'د.م', 'MAD', 'الدرهم المغربي', '', 9, 1),
  ('TND', 'د.ت', 'TND', 'الدينار التونسي', '', 10, 1),
  ('DZD', 'د.ج', 'DZD', 'الدينار الجزائري', '', 11, 1),
  ('LBP', 'ل.ل', 'LBP', 'الليرة اللبنانية', '', 12, 1),
  ('IQD', 'د.ع', 'IQD', 'الدينار العراقي', '', 13, 1),
  ('SDG', 'ج.س', 'SDG', 'الجنيه السوداني', '', 14, 1),
  ('USD', '$', '$', 'الدولار الأمريكي', '', 15, 1),
  ('EUR', '€', '€', 'اليورو', '', 16, 1),
  ('GBP', '£', '£', 'الجنيه الإسترليني', '', 17, 1),
  ('TRY', '₺', '₺', 'الليرة التركية', '', 18, 1),
  ('CNY', '¥', '¥', 'اليوان الصيني', '', 19, 1),
  ('JPY', '¥', '¥', 'الين الياباني', '', 20, 1),
  ('INR', '₹', '₹', 'الروبية الهندية', '', 21, 1),
  ('PKR', '₨', '₨', 'الروبية الباكستانية', '', 22, 1),
  ('CHF', 'CHF', 'CHF', 'الفرنك السويسري', '', 23, 1),
  ('CAD', '$', '$', 'الدولار الكندي', '', 24, 1),
  ('AUD', '$', '$', 'الدولار الأسترالي', '', 25, 1);

-- الصلاحيات الـ 41 — القائمة المرجعية من SDD §2.2 / actions.ts (finePermissionModules).
-- label_ar من الكتالوج نفسه (بكلمة العميل الافتراضية: عميلة)؛ label_en فارغ (لا تسميات إنجليزية في المصدر).
-- module = المقطع الأول من المفتاح؛ level: 1 = إدارة (الأدوار admin/manager فقط: FINE_AM/FINE_A)،
-- و2 = غير إدارة (الدور يشمل reception أو specialist: FINE_ALL/FINE_AMR/FINE_AMT) — SDD §2.2 / REQ-AUTH-06.
INSERT IGNORE INTO `permissions` (`key`, `module`, `label_ar`, `label_en`, `level`, `is_active`) VALUES
  ('bookings:view', 'bookings', 'عرض الحجوزات', '', 2, 1),
  ('bookings:create', 'bookings', 'إنشاء حجز', '', 2, 1),
  ('bookings:edit', 'bookings', 'تعديل حجز', '', 2, 1),
  ('bookings:cancel', 'bookings', 'إلغاء حجز', '', 2, 1),
  ('clients:view', 'clients', 'عرض ملفات العملاء', '', 2, 1),
  ('clients:create', 'clients', 'تسجيل عميلة جديدة', '', 2, 1),
  ('clients:edit', 'clients', 'تعديل بيانات عميلة ووسومها وملاحظاتها', '', 2, 1),
  ('clients:export', 'clients', 'تصدير بيانات العملاء', '', 1, 1),
  ('payments:view', 'payments', 'عرض المدفوعات', '', 2, 1),
  ('payments:create', 'payments', 'تسجيل دفعة', '', 2, 1),
  ('payments:edit', 'payments', 'تعديل دفعة', '', 1, 1),
  ('payments:void', 'payments', 'إلغاء دفعة (حركة عكسية مرتبطة)', '', 1, 1),
  ('payments:print', 'payments', 'طباعة بيان دفعة / بيان شهر', '', 2, 1),
  ('expenses:view', 'expenses', 'عرض المصروفات', '', 1, 1),
  ('expenses:create', 'expenses', 'تسجيل مصروف', '', 1, 1),
  ('refunds:create', 'refunds', 'إنشاء طلب رد دفعة', '', 2, 1),
  ('approvals:refund', 'approvals', 'اعتماد الردود', '', 1, 1),
  ('discounts:create', 'discounts', 'إنشاء خصم', '', 2, 1),
  ('approvals:discount', 'approvals', 'اعتماد الخصومات', '', 1, 1),
  ('services:price:edit', 'services', 'تعديل أسعار الخدمات', '', 1, 1),
  ('approvals:price', 'approvals', 'اعتماد تعديلات الأسعار', '', 1, 1),
  ('services:view', 'services', 'عرض الخدمة العامة — الاسم والسعر والوصف العام', '', 2, 1),
  ('services:clinical:view', 'services', 'عرض أجهزة وعلاجات وخطوات الخدمة', '', 2, 1),
  ('services:manage', 'services', 'إدارة الخدمات (إضافة / نسخ / حذف ناعم)', '', 1, 1),
  ('inventory:view', 'inventory', 'عرض سجل الأجهزة والعلاجات', '', 2, 1),
  ('devices:manage', 'devices', 'إدارة الأجهزة وفروعها', '', 2, 1),
  ('treatments:manage', 'treatments', 'إدارة العلاجات (إضافة / حذف)', '', 1, 1),
  ('memberships:view', 'memberships', 'عرض العضويات والباقات وأرصدة العميلة', '', 2, 1),
  ('memberships:tiers:manage', 'memberships', 'إدارة فئات العضويات — تعريف الفئات ونسبها وأسعارها', '', 1, 1),
  ('memberships:wallet:adjust', 'memberships', 'تعديل فلوس العميلة يدويًا — الكاش باك ورصيد الهدايا', '', 1, 1),
  ('memberships:client:change', 'memberships', 'تغيير عضوية عميلة يدويًا', '', 1, 1),
  ('staff:view', 'staff', 'عرض الموظفين', '', 1, 1),
  ('staff:manage', 'staff', 'إدارة الموظفين وتعيينات الفروع', '', 1, 1),
  ('settings:manage', 'settings', 'إدارة الإعدادات وطرق الدفع والوسوم', '', 1, 1),
  ('permissions:manage', 'permissions', 'إدارة المستخدمين والمجموعات والصلاحيات', '', 1, 1),
  ('reports:view', 'reports', 'عرض التقارير التشغيلية', '', 1, 1),
  ('reports:financial', 'reports', 'عرض التقارير المالية', '', 1, 1),
  ('audit:view', 'audit', 'عرض سجل النشاط والتدقيق', '', 1, 1),
  ('deleted:view', 'deleted', 'عرض «المحذوف»', '', 1, 1),
  ('deleted:restore', 'deleted', 'استعادة عنصر محذوف', '', 1, 1),
  ('approvals:delete', 'approvals', 'اعتماد طلبات الحذف', '', 1, 1);

-- حالات الجلسة العشر الافتراضية (is_system=1) — من نسخة العمل (قراءة فقط).
INSERT IGNORE INTO `session_status_defs` (`id`, `key`, `label`, `validity_days`, `is_terminal`, `is_system`, `sort_order`, `demo`, `uuid`, `created_at`) VALUES
  (1, 'booked', 'محجوزة', 7, 0, 1, 1, 0, 'a5b00db95a0833b0ee96c2fcfb0eb31c', 1762000000000),
  (2, 'booked_package', 'محجوزة باقة', NULL, 0, 1, 2, 0, 'defbf066d74c1470bdf18f200e1a0478', 1762000000000),
  (3, 'confirmed', 'مؤكدة', NULL, 0, 1, 3, 0, 'b1aead59b23f5a1ebc7a79555442669a', 1762000000000),
  (4, 'paid', 'مدفوعة', NULL, 0, 1, 4, 0, '7b1fd9b32959939c7db9b2f28e0753b8', 1762000000000),
  (5, 'paid_package', 'مدفوعة باقة', NULL, 0, 1, 5, 0, 'caff20c877c1b7615ebbc6256e6de3b8', 1762000000000),
  (6, 'postponed', 'مؤجلة', 14, 0, 1, 6, 0, 'b2deb483c1fb52ae6009314e75f7e16b', 1762000000000),
  (7, 'completed', 'تمت', NULL, 1, 1, 7, 0, '77f090b76f6dea8ae08e3b75db5dfdfa', 1762000000000),
  (8, 'no_show', 'لم تحضر', NULL, 1, 1, 8, 0, 'b3309d5e9d65ad908b26a51a345eceb1', 1762000000000),
  (9, 'cancelled', 'ملغاة', NULL, 1, 1, 9, 0, '60b75ccffe44ec0bbc7c3f202421be7d', 1762000000000),
  (10, 'expired', 'انتهت صلاحيتها', NULL, 1, 1, 10, 0, '81a95fee01ee8501ab91c98fe9b845c5', 1762000000000);

-- طرق الدفع الافتراضية — الخمس الحقيقية فقط (demo=0) من نسخة العمل (قراءة فقط).
-- الصف السادس في النسخة القديمة (pm6 «اختبار QA26») بيانات اختبار demo=1 ولا تُشحَن (C-02)؛
-- ولهذا الـ seed خمس طرق لا ستًا كما عدّت §3.9 صفوف الجدول — يُوثَّق الفرق في ملحق ب.
INSERT IGNORE INTO `payment_methods` (`id`, `key`, `name`, `name_en`, `needs_image`, `image_required`, `needs_ref`, `ref_required`, `ref_label`, `branches`, `sort_order`, `demo`, `created_at`) VALUES
  (1, 'cash', 'نقدي', 'Cash', 0, 0, 0, 0, '', '[]', 1, 0, 1763395200000),
  (2, 'card', 'كارت', 'Card', 0, 0, 1, 0, 'رقم حركة POS', '[]', 2, 0, 1763395200000),
  (3, 'instapay', 'إنستاباي', 'InstaPay', 1, 0, 0, 0, '', '[]', 3, 0, 1763395200000),
  (4, 'wallet', 'محفظة إلكترونية', 'E-wallet', 1, 0, 0, 0, '', '[]', 4, 0, 1763395200000),
  (5, 'bank', 'تحويل بنكي', 'Bank transfer', 1, 0, 0, 0, '', '[]', 5, 0, 1763395200000);

SET FOREIGN_KEY_CHECKS=1;
