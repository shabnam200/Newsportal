-- Canonicalize reader mobile numbers without discarding accounts.
-- Rows whose numbers are invalid or collide after normalization are kept as-is
-- and recorded in reader_mobile_normalization_conflicts for manual resolution.
CREATE TABLE IF NOT EXISTS `reader_mobile_normalization_conflicts` (
  `reader_id` bigint unsigned NOT NULL,
  `original_mobile` varchar(40) NOT NULL,
  `normalized_mobile` varchar(40) DEFAULT NULL,
  `reason` varchar(32) NOT NULL,
  `detected_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`reader_id`),
  KEY `reader_mobile_conflict_normalized_idx` (`normalized_mobile`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TEMPORARY TABLE IF EXISTS `tmp_reader_mobile_stage`;
CREATE TEMPORARY TABLE `tmp_reader_mobile_stage` AS
SELECT `id` AS `reader_id`, `mobile` AS `original_mobile`,
  REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(TRIM(`mobile`), ' ', ''), '-', ''), '.', ''), '(', ''), ')', ''), CHAR(9), ''), CHAR(10), ''), CHAR(13), '') AS `cleaned_mobile`
FROM `reader`
WHERE `mobile` IS NOT NULL;

DROP TEMPORARY TABLE IF EXISTS `tmp_reader_mobile_normalized`;
CREATE TEMPORARY TABLE `tmp_reader_mobile_normalized` AS
SELECT `reader_id`, `original_mobile`,
  CASE
    WHEN `cleaned_mobile` REGEXP '^01[0-9]{9}$' THEN CONCAT('+88', `cleaned_mobile`)
    WHEN `cleaned_mobile` REGEXP '^8801[0-9]{9}$' THEN CONCAT('+', `cleaned_mobile`)
    WHEN `cleaned_mobile` REGEXP '^[+][0-9]{8,15}$' THEN `cleaned_mobile`
    ELSE NULL
  END AS `normalized_mobile`
FROM `tmp_reader_mobile_stage`;

INSERT INTO `reader_mobile_normalization_conflicts` (`reader_id`, `original_mobile`, `normalized_mobile`, `reason`)
SELECT n.`reader_id`, n.`original_mobile`, n.`normalized_mobile`,
  CASE WHEN n.`normalized_mobile` IS NULL THEN 'invalid_mobile' ELSE 'duplicate_normalized_mobile' END
FROM `tmp_reader_mobile_normalized` n
LEFT JOIN (
  SELECT `normalized_mobile`, COUNT(*) AS `matches`
  FROM `tmp_reader_mobile_normalized`
  WHERE `normalized_mobile` IS NOT NULL
  GROUP BY `normalized_mobile`
) duplicates ON duplicates.`normalized_mobile` = n.`normalized_mobile`
WHERE n.`normalized_mobile` IS NULL OR duplicates.`matches` > 1
ON DUPLICATE KEY UPDATE
  `original_mobile` = VALUES(`original_mobile`),
  `normalized_mobile` = VALUES(`normalized_mobile`),
  `reason` = VALUES(`reason`),
  `detected_at` = CURRENT_TIMESTAMP;

UPDATE `reader` r
JOIN `tmp_reader_mobile_normalized` n ON n.`reader_id` = r.`id`
LEFT JOIN (
  SELECT `normalized_mobile`, COUNT(*) AS `matches`
  FROM `tmp_reader_mobile_normalized`
  WHERE `normalized_mobile` IS NOT NULL
  GROUP BY `normalized_mobile`
) duplicates ON duplicates.`normalized_mobile` = n.`normalized_mobile`
SET r.`mobile` = n.`normalized_mobile`
WHERE n.`normalized_mobile` IS NOT NULL AND duplicates.`matches` = 1;

DROP TEMPORARY TABLE IF EXISTS `tmp_reader_mobile_normalized`;
DROP TEMPORARY TABLE IF EXISTS `tmp_reader_mobile_stage`;
