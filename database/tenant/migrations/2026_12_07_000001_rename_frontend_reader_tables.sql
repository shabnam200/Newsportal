-- Rename the existing tenant reader account and token tables without moving or dropping rows.
-- If the destination already exists, leave both tables untouched for manual reconciliation.
SET @reader_rename_sql := IF(
  (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'frontend_users') = 1
  AND (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'reader') = 0,
  'RENAME TABLE `frontend_users` TO `reader`',
  'SET @reader_rename_noop = 1'
);
PREPARE reader_rename_stmt FROM @reader_rename_sql;
EXECUTE reader_rename_stmt;
DEALLOCATE PREPARE reader_rename_stmt;

SET @token_rename_sql := IF(
  (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'frontend_user_tokens') = 1
  AND (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'reader_tokens') = 0,
  'RENAME TABLE `frontend_user_tokens` TO `reader_tokens`',
  'SET @reader_token_rename_noop = 1'
);
PREPARE reader_token_rename_stmt FROM @token_rename_sql;
EXECUTE reader_token_rename_stmt;
DEALLOCATE PREPARE reader_token_rename_stmt;
