ALTER TABLE `categories`
  ADD COLUMN `meta_title` varchar(255) DEFAULT NULL AFTER `description`,
  ADD COLUMN `meta_description` varchar(500) DEFAULT NULL AFTER `meta_title`,
  ADD COLUMN `meta_keywords` varchar(500) DEFAULT NULL AFTER `meta_description`,
  ADD COLUMN `meta_image_path` varchar(255) DEFAULT NULL AFTER `meta_keywords`;
