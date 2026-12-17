-- Views created in EVERY tenant database.
-- Keep one row per news item. Every lookup below is scoped by news_id and reads only
-- the current tenant database, so the same definition is safe for all portals.

CREATE OR REPLACE VIEW `view_news_common_info` AS
SELECT
  n.*,
  ni.`news_slug`,
  ni.`news_sub_headline`,
  ni.`news_details`,
  ni.`img_caption`,
  ni.`video_link`,
  ni.`video_caption`,
  ni.`audio_link`,
  ni.`audio_caption`,
  ni.`news_source`,
  ni.`news_source_link`,
  ni.`news_area`,
  ni.`news_zone`,
  (SELECT im.`img_path` FROM `news_image_info` im WHERE im.`news_id` = n.`news_id` AND im.`is_cover` = 1 ORDER BY im.`section_no` LIMIT 1) AS `cover_img`,
  (SELECT im.`caption` FROM `news_image_info` im WHERE im.`news_id` = n.`news_id` AND im.`is_cover` = 1 ORDER BY im.`section_no` LIMIT 1) AS `cover_caption`,
  (SELECT GROUP_CONCAT(im.`img_path` ORDER BY im.`section_no` SEPARATOR ',') FROM `news_image_info` im WHERE im.`news_id` = n.`news_id` AND im.`media_type` = 1) AS `photo_paths`,
  (SELECT GROUP_CONCAT(im.`video_link` ORDER BY im.`section_no` SEPARATOR ',') FROM `news_image_info` im WHERE im.`news_id` = n.`news_id` AND im.`media_type` = 2) AS `video_links`,
  t.`type_name`,
  t.`slug_name` AS `news_type_slug`,
  c1.`name` AS `category_name`,
  c1.`en_name` AS `category_en_name`,
  c2.`name` AS `sub_category_name`,
  c2.`en_name` AS `sub_category_en_name`,
  c3.`name` AS `sub_sub_category_name`,
  c3.`en_name` AS `sub_sub_category_en_name`,
  publisher.`user_full_name` AS `publisher_name`,
  approver.`user_full_name` AS `approver_name`,
  (SELECT GROUP_CONCAT(DISTINCT r.`user_full_name` ORDER BY r.`user_full_name` SEPARATOR ', ')
   FROM `news_writer_info` w
   JOIN `users` r ON r.`id` = CAST(w.`author_ids` AS UNSIGNED) AND r.`user_type` = 5
   WHERE w.`news_id` = n.`news_id` AND w.`writer_type` = 1 AND w.`author_ids` REGEXP '^[0-9]+$') AS `reporter_names`
FROM `news_common_info` n
LEFT JOIN `news_info` ni ON ni.`news_id` = n.`news_id`
LEFT JOIN `news_type_info` t ON t.`news_type_id` = n.`news_type`
LEFT JOIN `categories` c1 ON c1.`id` = n.`cat_id`
LEFT JOIN `categories` c2 ON c2.`id` = n.`cat_child_1`
LEFT JOIN `categories` c3 ON c3.`id` = n.`cat_child_2`
LEFT JOIN `users` publisher ON publisher.`id` = n.`news_publisher`
LEFT JOIN `users` approver ON approver.`id` = n.`news_approver`;
