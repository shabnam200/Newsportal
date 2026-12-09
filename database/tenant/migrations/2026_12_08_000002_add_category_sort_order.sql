-- Store the display position within each parent category.
ALTER TABLE `categories`
  ADD COLUMN `sort_order` int unsigned NOT NULL DEFAULT 0 AFTER `level`;

-- Preserve a stable legacy order before the first manual drag operation.
UPDATE `categories` SET `sort_order` = `id` WHERE `sort_order` = 0;

CREATE INDEX `categories_parent_sort_order_index` ON `categories` (`parent_id`, `sort_order`);
