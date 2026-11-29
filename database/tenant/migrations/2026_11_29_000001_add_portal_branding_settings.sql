-- Extend tenant app_config for editable portal header and footer content.
-- Keep schema.sql frozen; this migration is safe to apply more than once.
SET @site_settings_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'app_config' AND column_name = 'brand_logo_path') > 0,
  'SELECT 1 INTO @site_settings_noop',
  'ALTER TABLE `app_config` ADD `brand_logo_path` varchar(255) DEFAULT NULL, ADD `brand_logo_alt` varchar(150) DEFAULT NULL, ADD `header_tagline_bn` varchar(255) DEFAULT NULL, ADD `header_tagline_en` varchar(255) DEFAULT NULL, ADD `header_date_bn_enabled` tinyint(1) NOT NULL DEFAULT 1, ADD `header_date_en_enabled` tinyint(1) NOT NULL DEFAULT 1, ADD `portal_linkedin_link` varchar(250) DEFAULT NULL, ADD `portal_tiktok_link` varchar(250) DEFAULT NULL, ADD `footer_logo_path` varchar(255) DEFAULT NULL, ADD `footer_tagline_bn` text DEFAULT NULL, ADD `footer_tagline_en` text DEFAULT NULL, ADD `registration_no` varchar(100) DEFAULT NULL, ADD `editor_info_bn` text DEFAULT NULL, ADD `editor_info_en` text DEFAULT NULL, ADD `footer_family_url` varchar(500) DEFAULT NULL, ADD `footer_privacy_url` varchar(500) DEFAULT NULL, ADD `footer_partner_name` varchar(150) DEFAULT NULL, ADD `footer_partner_logo_path` varchar(255) DEFAULT NULL, ADD `footer_partner_url` varchar(500) DEFAULT NULL, ADD `footer_copyright_bn` varchar(255) DEFAULT NULL, ADD `footer_copyright_en` varchar(255) DEFAULT NULL, ADD `footer_builder_name` varchar(150) DEFAULT NULL, ADD `footer_builder_url` varchar(500) DEFAULT NULL'
);
PREPARE site_settings_stmt FROM @site_settings_sql;
EXECUTE site_settings_stmt;
DEALLOCATE PREPARE site_settings_stmt;
