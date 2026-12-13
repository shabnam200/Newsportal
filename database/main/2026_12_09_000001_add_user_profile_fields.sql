-- =====================================================================
-- MAIN DATABASE: profile fields for the User Management module (Editor / Desk Reporter / Reporter / Opinion Writer).
-- The main `users` table keeps a copy of every portal user, so it gets the same extra columns as each
-- tenant `users` table (see database/tenant/migrations/2026_12_09_000001_add_user_profile_fields.sql).
-- Import ONCE into the main database (safe to repeat). It only ADDS columns; nothing existing is changed.
-- Until it is imported the module still works: the tenant row is saved, and the main copy gets the core columns only.
-- =====================================================================
SET NAMES utf8mb4;

SET @main_user_emails_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'user_emails') > 0,
  'SELECT 1 INTO @main_user_emails_noop',
  'ALTER TABLE `users` ADD `user_emails` text DEFAULT NULL'
);
PREPARE main_user_emails_stmt FROM @main_user_emails_sql;
EXECUTE main_user_emails_stmt;
DEALLOCATE PREPARE main_user_emails_stmt;

SET @main_user_phones_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'user_phones') > 0,
  'SELECT 1 INTO @main_user_phones_noop',
  'ALTER TABLE `users` ADD `user_phones` text DEFAULT NULL'
);
PREPARE main_user_phones_stmt FROM @main_user_phones_sql;
EXECUTE main_user_phones_stmt;
DEALLOCATE PREPARE main_user_phones_stmt;

SET @main_user_description_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'user_description') > 0,
  'SELECT 1 INTO @main_user_description_noop',
  'ALTER TABLE `users` ADD `user_description` text DEFAULT NULL'
);
PREPARE main_user_description_stmt FROM @main_user_description_sql;
EXECUTE main_user_description_stmt;
DEALLOCATE PREPARE main_user_description_stmt;

SET @main_user_image_path_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'user_image_path') > 0,
  'SELECT 1 INTO @main_user_image_path_noop',
  'ALTER TABLE `users` ADD `user_image_path` varchar(255) DEFAULT NULL'
);
PREPARE main_user_image_path_stmt FROM @main_user_image_path_sql;
EXECUTE main_user_image_path_stmt;
DEALLOCATE PREPARE main_user_image_path_stmt;

SET @main_meta_title_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'meta_title') > 0,
  'SELECT 1 INTO @main_meta_title_noop',
  'ALTER TABLE `users` ADD `meta_title` varchar(255) DEFAULT NULL'
);
PREPARE main_meta_title_stmt FROM @main_meta_title_sql;
EXECUTE main_meta_title_stmt;
DEALLOCATE PREPARE main_meta_title_stmt;

SET @main_meta_description_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'meta_description') > 0,
  'SELECT 1 INTO @main_meta_description_noop',
  'ALTER TABLE `users` ADD `meta_description` varchar(500) DEFAULT NULL'
);
PREPARE main_meta_description_stmt FROM @main_meta_description_sql;
EXECUTE main_meta_description_stmt;
DEALLOCATE PREPARE main_meta_description_stmt;

SET @main_meta_keywords_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'meta_keywords') > 0,
  'SELECT 1 INTO @main_meta_keywords_noop',
  'ALTER TABLE `users` ADD `meta_keywords` varchar(500) DEFAULT NULL'
);
PREPARE main_meta_keywords_stmt FROM @main_meta_keywords_sql;
EXECUTE main_meta_keywords_stmt;
DEALLOCATE PREPARE main_meta_keywords_stmt;

SET @main_meta_image_path_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'meta_image_path') > 0,
  'SELECT 1 INTO @main_meta_image_path_noop',
  'ALTER TABLE `users` ADD `meta_image_path` varchar(255) DEFAULT NULL'
);
PREPARE main_meta_image_path_stmt FROM @main_meta_image_path_sql;
EXECUTE main_meta_image_path_stmt;
DEALLOCATE PREPARE main_meta_image_path_stmt;
