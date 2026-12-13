-- User Management module: profile fields for Editor / Desk Reporter / Reporter / Opinion Writer users.
-- user_emails / user_phones hold ALL addresses as a JSON array; the first one is also kept in the
-- existing `email` / `user_mobile` columns (those stay the primary email and the login mobile number).
-- The role is the existing `user_type` column (1 owner, 2 editor, 4 desk reporter, 5 reporter, 6 opinion writer).
SET @user_user_emails_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'user_emails') > 0,
  'SELECT 1 INTO @user_user_emails_noop',
  'ALTER TABLE `users` ADD `user_emails` text DEFAULT NULL'
);
PREPARE user_user_emails_stmt FROM @user_user_emails_sql;
EXECUTE user_user_emails_stmt;
DEALLOCATE PREPARE user_user_emails_stmt;

SET @user_user_phones_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'user_phones') > 0,
  'SELECT 1 INTO @user_user_phones_noop',
  'ALTER TABLE `users` ADD `user_phones` text DEFAULT NULL'
);
PREPARE user_user_phones_stmt FROM @user_user_phones_sql;
EXECUTE user_user_phones_stmt;
DEALLOCATE PREPARE user_user_phones_stmt;

SET @user_user_description_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'user_description') > 0,
  'SELECT 1 INTO @user_user_description_noop',
  'ALTER TABLE `users` ADD `user_description` text DEFAULT NULL'
);
PREPARE user_user_description_stmt FROM @user_user_description_sql;
EXECUTE user_user_description_stmt;
DEALLOCATE PREPARE user_user_description_stmt;

SET @user_user_image_path_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'user_image_path') > 0,
  'SELECT 1 INTO @user_user_image_path_noop',
  'ALTER TABLE `users` ADD `user_image_path` varchar(255) DEFAULT NULL'
);
PREPARE user_user_image_path_stmt FROM @user_user_image_path_sql;
EXECUTE user_user_image_path_stmt;
DEALLOCATE PREPARE user_user_image_path_stmt;

SET @user_meta_title_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'meta_title') > 0,
  'SELECT 1 INTO @user_meta_title_noop',
  'ALTER TABLE `users` ADD `meta_title` varchar(255) DEFAULT NULL'
);
PREPARE user_meta_title_stmt FROM @user_meta_title_sql;
EXECUTE user_meta_title_stmt;
DEALLOCATE PREPARE user_meta_title_stmt;

SET @user_meta_description_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'meta_description') > 0,
  'SELECT 1 INTO @user_meta_description_noop',
  'ALTER TABLE `users` ADD `meta_description` varchar(500) DEFAULT NULL'
);
PREPARE user_meta_description_stmt FROM @user_meta_description_sql;
EXECUTE user_meta_description_stmt;
DEALLOCATE PREPARE user_meta_description_stmt;

SET @user_meta_keywords_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'meta_keywords') > 0,
  'SELECT 1 INTO @user_meta_keywords_noop',
  'ALTER TABLE `users` ADD `meta_keywords` varchar(500) DEFAULT NULL'
);
PREPARE user_meta_keywords_stmt FROM @user_meta_keywords_sql;
EXECUTE user_meta_keywords_stmt;
DEALLOCATE PREPARE user_meta_keywords_stmt;

SET @user_meta_image_path_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'meta_image_path') > 0,
  'SELECT 1 INTO @user_meta_image_path_noop',
  'ALTER TABLE `users` ADD `meta_image_path` varchar(255) DEFAULT NULL'
);
PREPARE user_meta_image_path_stmt FROM @user_meta_image_path_sql;
EXECUTE user_meta_image_path_stmt;
DEALLOCATE PREPARE user_meta_image_path_stmt;
