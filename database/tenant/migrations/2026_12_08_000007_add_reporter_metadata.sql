SET @reporter_meta_title_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'reporters' AND column_name = 'meta_title') > 0,
  'SELECT 1 INTO @reporter_meta_title_noop',
  'ALTER TABLE `reporters` ADD `meta_title` varchar(255) DEFAULT NULL'
);
PREPARE reporter_meta_title_stmt FROM @reporter_meta_title_sql;
EXECUTE reporter_meta_title_stmt;
DEALLOCATE PREPARE reporter_meta_title_stmt;

SET @reporter_meta_description_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'reporters' AND column_name = 'meta_description') > 0,
  'SELECT 1 INTO @reporter_meta_description_noop',
  'ALTER TABLE `reporters` ADD `meta_description` varchar(500) DEFAULT NULL'
);
PREPARE reporter_meta_description_stmt FROM @reporter_meta_description_sql;
EXECUTE reporter_meta_description_stmt;
DEALLOCATE PREPARE reporter_meta_description_stmt;

SET @reporter_meta_keywords_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'reporters' AND column_name = 'meta_keywords') > 0,
  'SELECT 1 INTO @reporter_meta_keywords_noop',
  'ALTER TABLE `reporters` ADD `meta_keywords` varchar(500) DEFAULT NULL'
);
PREPARE reporter_meta_keywords_stmt FROM @reporter_meta_keywords_sql;
EXECUTE reporter_meta_keywords_stmt;
DEALLOCATE PREPARE reporter_meta_keywords_stmt;

SET @reporter_meta_image_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'reporters' AND column_name = 'meta_image_path') > 0,
  'SELECT 1 INTO @reporter_meta_image_noop',
  'ALTER TABLE `reporters` ADD `meta_image_path` varchar(255) DEFAULT NULL'
);
PREPARE reporter_meta_image_stmt FROM @reporter_meta_image_sql;
EXECUTE reporter_meta_image_stmt;
DEALLOCATE PREPARE reporter_meta_image_stmt;
