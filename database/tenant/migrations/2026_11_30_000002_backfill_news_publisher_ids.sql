-- Existing news rows created by the portal editor have publisher=0 because the
-- old News Entry flow did not record the tenant user. Link those rows to the
-- owner account in THIS tenant database. Approver stays 0 until an approval flow
-- records the user who actually approved the story.
UPDATE `news_common_info` n
JOIN `users` u ON u.`user_type` = 1
SET n.`news_publisher` = u.`id`
WHERE n.`news_publisher` = 0
  AND u.`user_mobile` <> ''
  AND u.`id` = (SELECT MIN(owner.`id`) FROM `users` owner WHERE owner.`user_type` = 1);
