-- Configurable footer site/legal links and app-store destinations.
SET @footer_layout_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'app_config' AND column_name = 'footer_sites_json') > 0,
  'SELECT 1 INTO @footer_layout_noop',
  'ALTER TABLE `app_config` ADD `footer_sites_json` longtext DEFAULT NULL, ADD `footer_legal_links_json` longtext DEFAULT NULL, ADD `footer_social_heading` varchar(100) DEFAULT NULL, ADD `footer_apps_heading` varchar(100) DEFAULT NULL, ADD `footer_google_play_url` varchar(500) DEFAULT NULL, ADD `footer_app_store_url` varchar(500) DEFAULT NULL'
);
PREPARE footer_layout_stmt FROM @footer_layout_sql;
EXECUTE footer_layout_stmt;
DEALLOCATE PREPARE footer_layout_stmt;
