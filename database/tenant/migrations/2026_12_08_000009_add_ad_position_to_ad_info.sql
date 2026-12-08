SET @ad_position_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'ad_info' AND column_name = 'ad_position') > 0,
  'SELECT 1 INTO @ad_position_noop',
  'ALTER TABLE `ad_info` ADD `ad_position` varchar(50) DEFAULT NULL AFTER `ad_page`'
);
PREPARE ad_position_stmt FROM @ad_position_sql;
EXECUTE ad_position_stmt;
DEALLOCATE PREPARE ad_position_stmt;
