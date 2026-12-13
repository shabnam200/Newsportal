-- Separate follow-up so tenants that already recorded the profile migration still receive this permission field.
SET @user_can_auto_publish_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'can_auto_publish') > 0,
  'SELECT 1 INTO @user_can_auto_publish_noop',
  'ALTER TABLE `users` ADD `can_auto_publish` tinyint(1) NOT NULL DEFAULT 0'
);
PREPARE user_can_auto_publish_stmt FROM @user_can_auto_publish_sql;
EXECUTE user_can_auto_publish_stmt;
DEALLOCATE PREPARE user_can_auto_publish_stmt;
