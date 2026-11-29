-- Reporters get a real identity (an id), so two reporters with the same name can be told apart.
-- news_writer_info.author_ids  = reporters.id (one row per reporter per news)
-- news_common_info.author_id   = reporters.id of the first reporter of that news
-- (author_name may be an old utf8 column, so it is CONVERTed to utf8mb4 before it is compared with reporters.name.)
CREATE TABLE IF NOT EXISTS `reporters` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `reporters_name_index` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backfill: one reporter per distinct name already stored on existing news.
INSERT INTO `reporters` (`name`)
SELECT DISTINCT CONVERT(w.`author_name` USING utf8mb4) FROM `news_writer_info` w
WHERE w.`author_name` IS NOT NULL AND w.`author_name` <> ''
  AND NOT EXISTS (SELECT 1 FROM `reporters` r
                  WHERE r.`name` = CONVERT(w.`author_name` USING utf8mb4) COLLATE utf8mb4_unicode_ci);

-- Backfill: link the existing writer rows to those reporters.
UPDATE `news_writer_info` w
JOIN (SELECT MIN(`id`) AS `id`, `name` FROM `reporters` GROUP BY `name`) r
  ON r.`name` = CONVERT(w.`author_name` USING utf8mb4) COLLATE utf8mb4_unicode_ci
SET w.`author_ids` = r.`id`
WHERE (w.`author_ids` IS NULL OR w.`author_ids` = '')
  AND w.`author_name` IS NOT NULL AND w.`author_name` <> '';

-- Backfill: news_common_info.author_id = first reporter of each news.
UPDATE `news_common_info` n
JOIN (SELECT `news_id`, MIN(`news_writer_id`) AS `first_writer` FROM `news_writer_info`
      WHERE `writer_type` = 1 AND `author_ids` REGEXP '^[0-9]+$' GROUP BY `news_id`) f ON f.`news_id` = n.`news_id`
JOIN `news_writer_info` w ON w.`news_writer_id` = f.`first_writer`
SET n.`author_id` = CAST(w.`author_ids` AS UNSIGNED)
WHERE n.`author_id` IS NULL;
