-- Add the permission to the central copy of users; safe to import more than once.
SET @main_can_auto_publish_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'can_auto_publish') > 0,
  'SELECT 1 INTO @main_can_auto_publish_noop',
  'ALTER TABLE `users` ADD `can_auto_publish` tinyint(1) NOT NULL DEFAULT 0'
);
PREPARE main_can_auto_publish_stmt FROM @main_can_auto_publish_sql;
EXECUTE main_can_auto_publish_stmt;
DEALLOCATE PREPARE main_can_auto_publish_stmt;
