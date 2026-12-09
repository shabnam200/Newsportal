SET @banner_logo_path_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'app_config' AND column_name = 'banner_logo_path') > 0,
  'SELECT 1 INTO @banner_logo_path_noop',
  'ALTER TABLE `app_config` ADD `banner_logo_path` varchar(255) DEFAULT NULL'
);
PREPARE banner_logo_path_stmt FROM @banner_logo_path_sql;
EXECUTE banner_logo_path_stmt;
DEALLOCATE PREPARE banner_logo_path_stmt;

SET @favicon_path_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'app_config' AND column_name = 'favicon_path') > 0,
  'SELECT 1 INTO @favicon_path_noop',
  'ALTER TABLE `app_config` ADD `favicon_path` varchar(255) DEFAULT NULL'
);
PREPARE favicon_path_stmt FROM @favicon_path_sql;
EXECUTE favicon_path_stmt;
DEALLOCATE PREPARE favicon_path_stmt;
