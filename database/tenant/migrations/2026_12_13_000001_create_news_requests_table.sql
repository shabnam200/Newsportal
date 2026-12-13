CREATE TABLE IF NOT EXISTS `news_requests` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `news_id` BIGINT UNSIGNED NOT NULL,
    `submitted_by` BIGINT UNSIGNED NOT NULL,
    `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
    `reviewed_by` BIGINT UNSIGNED DEFAULT NULL,
    `reviewed_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `news_requests_news_id_unique` (`news_id`),
    KEY `news_requests_status_created_at_index` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `news_requests` (`news_id`, `submitted_by`, `status`, `created_at`, `updated_at`)
SELECT `n`.`news_id`, `n`.`news_publisher`, 'pending', NOW(), NOW()
FROM `news_common_info` AS `n`
INNER JOIN `users` AS `u` ON `u`.`id` = `n`.`news_publisher`
WHERE `n`.`news_status` = 7
  AND `u`.`user_type` IN (5, 6)
  AND COALESCE(`u`.`can_auto_publish`, 0) = 0
  AND COALESCE(`n`.`news_approver`, 0) = 0;
