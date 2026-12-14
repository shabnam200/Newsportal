SET @news_scroll_mode_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'app_config' AND column_name = 'news_scroll_mode') > 0,
  'SELECT 1 INTO @news_scroll_mode_noop',
  'ALTER TABLE `app_config` ADD `news_scroll_mode` varchar(20) NOT NULL DEFAULT ''latest'' AFTER `portal_link`'
);
PREPARE news_scroll_mode_stmt FROM @news_scroll_mode_sql;
EXECUTE news_scroll_mode_stmt;
DEALLOCATE PREPARE news_scroll_mode_stmt;
