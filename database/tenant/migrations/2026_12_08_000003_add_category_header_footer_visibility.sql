-- Preserve current public visibility until each category is explicitly changed.
ALTER TABLE `categories`
  ADD COLUMN `header_visibility` tinyint(1) NOT NULL DEFAULT 1 AFTER `sort_order`,
  ADD COLUMN `footer_visibility` tinyint(1) NOT NULL DEFAULT 1 AFTER `header_visibility`;
