-- =====================================================================
-- MAIN DATABASE: the existing `users` table becomes the central list of EVERY portal's users.
-- Each portal's tenant database `users` table holds only that portal's own users (its owner, and
-- the editors/staff the owner adds later). The main table keeps a copy of every one of them and
-- says which portal (portal_id) and which tenant row (tenant_user_id) each one belongs to.
-- Import ONCE into the main database (safe to repeat). It only ADDS two columns and one index
-- to `users`; no existing column or row is changed. Needs the ALTER privilege on `users`.
-- After importing run:  php artisan tenants:migrate   (copies each portal's owner into this table)
-- =====================================================================
SET NAMES utf8mb4;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'portal_id');
SET @sql := IF(@has = 0, 'ALTER TABLE `users` ADD COLUMN `portal_id` bigint(20) UNSIGNED NULL DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'tenant_user_id');
SET @sql := IF(@has = 0, 'ALTER TABLE `users` ADD COLUMN `tenant_user_id` int(11) NULL DEFAULT NULL', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- One main row per (portal, tenant row). Old rows keep NULL/NULL and are not affected.
SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'users_portal_tenant_user_unique');
SET @sql := IF(@has = 0, 'ALTER TABLE `users` ADD UNIQUE INDEX `users_portal_tenant_user_unique` (`portal_id`, `tenant_user_id`)', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
