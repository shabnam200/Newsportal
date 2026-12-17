-- Consolidate reporter identities into users (user_type=5), keeping old news links intact.
CREATE TEMPORARY TABLE `reporter_user_map` (
  `reporter_id` int NOT NULL PRIMARY KEY,
  `user_id` int NOT NULL
) ENGINE=Memory;

-- Reuse an existing Reporter user with the same name when available.
INSERT INTO `reporter_user_map` (`reporter_id`, `user_id`)
SELECT r.`id`, MIN(u.`id`)
FROM `reporters` r
JOIN `users` u ON u.`user_type` = 5 AND LOWER(u.`user_full_name`) = LOWER(r.`name`)
GROUP BY r.`id`;

-- Preserve standalone legacy reporters as disabled type=5 user accounts.
INSERT INTO `users` (
  `username`, `user_full_name`, `user_address`, `user_type`, `email`, `user_mobile`, `password`,
  `activated`, `banned`, `last_ip`, `created`, `meta_title`, `meta_description`, `meta_keywords`, `meta_image_path`
)
SELECT CONCAT('legacy-reporter-', r.`id`), r.`name`, '', 5, '', CONCAT('legacy-reporter-', r.`id`),
  '!disabled-legacy-reporter!', 0, 1, '', NOW(), r.`meta_title`, r.`meta_description`, r.`meta_keywords`, r.`meta_image_path`
FROM `reporters` r
LEFT JOIN `reporter_user_map` m ON m.`reporter_id` = r.`id`
WHERE m.`reporter_id` IS NULL;

INSERT INTO `reporter_user_map` (`reporter_id`, `user_id`)
SELECT r.`id`, u.`id`
FROM `reporters` r
JOIN `users` u ON u.`username` = CONCAT('legacy-reporter-', r.`id`)
LEFT JOIN `reporter_user_map` m ON m.`reporter_id` = r.`id`
WHERE m.`reporter_id` IS NULL;

-- Carry profile metadata onto existing Reporter users where those fields were not filled yet.
UPDATE `users` u
JOIN `reporter_user_map` m ON m.`user_id` = u.`id`
JOIN `reporters` r ON r.`id` = m.`reporter_id`
SET u.`meta_title` = COALESCE(NULLIF(u.`meta_title`, ''), r.`meta_title`),
    u.`meta_description` = COALESCE(NULLIF(u.`meta_description`, ''), r.`meta_description`),
    u.`meta_keywords` = COALESCE(NULLIF(u.`meta_keywords`, ''), r.`meta_keywords`),
    u.`meta_image_path` = COALESCE(NULLIF(u.`meta_image_path`, ''), r.`meta_image_path`);

UPDATE `news_writer_info` w
JOIN `reporter_user_map` m ON m.`reporter_id` = CAST(w.`author_ids` AS UNSIGNED)
SET w.`author_ids` = CAST(m.`user_id` AS CHAR)
WHERE w.`writer_type` = 1 AND w.`author_ids` REGEXP '^[0-9]+$';

UPDATE `news_common_info` n
JOIN `reporter_user_map` m ON m.`reporter_id` = n.`author_id`
SET n.`author_id` = m.`user_id`;

DROP TEMPORARY TABLE `reporter_user_map`;
DROP TABLE `reporters`;
