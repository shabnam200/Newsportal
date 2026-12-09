SET @default_category_meta_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'app_config' AND column_name = 'default_meta_image_path') > 0,
  'SELECT 1 INTO @default_category_meta_noop',
  'ALTER TABLE `app_config` ADD `default_meta_image_path` varchar(255) DEFAULT NULL'
);
PREPARE default_category_meta_stmt FROM @default_category_meta_sql;
EXECUTE default_category_meta_stmt;
DEALLOCATE PREPARE default_category_meta_stmt;
