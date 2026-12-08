SET @news_seo_image_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'news_seo_info' AND column_name = 'seo_image_path') > 0,
  'SELECT 1 INTO @news_seo_image_noop',
  'ALTER TABLE `news_seo_info` ADD `seo_image_path` varchar(255) DEFAULT NULL AFTER `seo_description`'
);
PREPARE news_seo_image_stmt FROM @news_seo_image_sql;
EXECUTE news_seo_image_stmt;
DEALLOCATE PREPARE news_seo_image_stmt;
