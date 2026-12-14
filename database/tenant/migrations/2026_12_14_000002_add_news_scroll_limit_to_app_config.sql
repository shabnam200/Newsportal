SET @news_scroll_limit_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'app_config' AND column_name = 'news_scroll_limit') > 0,
  'SELECT 1 INTO @news_scroll_limit_noop',
  'ALTER TABLE `app_config` ADD `news_scroll_limit` smallint unsigned NOT NULL DEFAULT 6 AFTER `news_scroll_mode`'
);
PREPARE news_scroll_limit_stmt FROM @news_scroll_limit_sql;
EXECUTE news_scroll_limit_stmt;
DEALLOCATE PREPARE news_scroll_limit_stmt;
