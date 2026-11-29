-- Add the English portal address for bilingual footer content.
SET @address_en_sql = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'app_config' AND column_name = 'address_en') > 0,
  'SELECT 1 INTO @address_en_noop',
  'ALTER TABLE `app_config` ADD `address_en` varchar(255) DEFAULT NULL'
);
PREPARE address_en_stmt FROM @address_en_sql;
EXECUTE address_en_stmt;
DEALLOCATE PREPARE address_en_stmt;
