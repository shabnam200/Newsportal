# Tenant migrations

Plain `.sql` files, applied to **every** tenant database exactly once, in file-name order.

- `database/tenant/schema.sql` is the frozen baseline. Do not edit it for new changes.
- A schema change = a new file here, e.g. `2026_11_20_000001_add_slug_to_news_common_info.sql`.
- New tenants get the baseline and then all files here (during provisioning).
- Existing tenants get them with `php artisan tenants:migrate` (this also refreshes the views).
- Each file may hold several statements separated by `;`.
- `SELECT *` views are frozen at creation time, so after adding a column to a table the view must
  be recreated: `tenants:migrate` does that, because it re-runs `database/tenant/views.sql`.

## Category module

`2026_11_18_000001_create_categories_table.sql` replaces `category_info` + `sub_category_info` with one
`categories` table (`parent_id` + `level`, 3 levels max). It copies the old rows (top-level categories keep
their ids, sub-categories get new ids and `news_common_info.sub_cat_id` / `temp_news_info.sub_category` are
updated to match) and then drops the two old tables. Run `php artisan tenants:migrate` once after deploying.

`2026_11_18_000002_add_image_path_to_categories.sql` adds the optional category image path. Run
`php artisan tenants:migrate` after deploying so existing tenant databases can accept category images.

`2026_12_08_000002_add_category_sort_order.sql` adds persisted sibling ordering for drag-and-drop in the
category manager. Run `php artisan tenants:migrate` after deploying.

`2026_12_08_000003_add_category_header_footer_visibility.sql` adds per-category header and footer visibility
flags, defaulting to visible to preserve existing behavior. Run `php artisan tenants:migrate` after deploying.

`2026_12_08_000004_add_category_meta_fields.sql` adds optional category SEO title, description, keywords, and
image fields. The category API uses portal SEO defaults when these fields are empty, then falls back to
category content. Run `php artisan tenants:migrate` after deploying.

`2026_12_08_000005_add_default_category_meta_to_app_config.sql` adds an optional portal-wide default category
meta image. The existing portal SEO title, description, and keywords are also used as category defaults.
Run `php artisan tenants:migrate` after deploying.

`2026_12_08_000006_add_news_seo_image_path.sql` adds an optional SEO image path to each news story. News API
responses use the story's SEO values first, then portal metadata defaults. Run `php artisan tenants:migrate`
after deploying.

`2026_12_08_000007_add_reporter_metadata.sql` adds optional profile metadata to each reporter. Reporter API
responses use these values first and fall back to the portal defaults. Run `php artisan tenants:migrate`.

`2026_12_08_000008_add_banner_logo_and_favicon_to_app_config.sql` adds portal-specific banner-logo and favicon
paths. The banner logo is available as a placeholder for lazy-loaded news images. Run `php artisan tenants:migrate`.

`2026_12_08_000009_add_ad_position_to_ad_info.sql` stores the selected ad placement separately from the legacy
`ad_size` field. Existing ads keep a null position until edited. Run `php artisan tenants:migrate`.
The Portal Ad Management module stores new creatives under a portal-specific path in `public/images/ads/`.

`2026_12_08_000010_add_footer_layout_settings.sql` adds configurable related-site links, legal links, footer
section headings, and Google Play / App Store destinations. Run `php artisan tenants:migrate` after deploying.

## Reporters

`2026_11_30_000001_create_reporters_table_and_link_author_ids.sql` was the interim reporter identity migration.
`2026_12_17_000001_move_reporters_to_users.sql` moves reporter identities and profile metadata into `users`
(`user_type = 5`), remaps existing `news_writer_info.author_ids` and `news_common_info.author_id` to user IDs,
then drops the tenant `reporters` table. Legacy reporter-only records are preserved as disabled Reporter users.
Run `php artisan tenants:migrate`.

`2026_11_30_000002_backfill_news_publisher_ids.sql` assigns legacy rows with `news_publisher = 0` to the owner
user in that same tenant database. The tenant seeder also performs this backfill after ensuring the owner exists,
so it covers databases where the owner row was created during the same migration run. `news_approver` remains `0` until a real approval action records an approver.
The refreshed `view_news_common_info` keeps one row per news item and adds article detail, cover/media paths,
type/category labels, reporter names, and publisher/approver names. Run `php artisan tenants:migrate` to apply
the backfill and recreate the view in every existing tenant; new tenant provisioning uses the same view definition.

## User Management (Editor / Desk Reporter / Reporter / Opinion Writer)

`2026_12_09_000001_add_user_profile_fields.sql` adds the profile fields of the User Management module to the tenant
`users` table: `user_emails` and `user_phones` (JSON arrays; the first entry is also kept in `email` / `user_mobile`),
`user_description`, `user_image_path` and the meta fields (`meta_title`, `meta_description`, `meta_keywords`,
`meta_image_path`). The role is the existing `user_type` column: 1 owner, 2 editor, 4 desk reporter, 5 reporter,
6 opinion writer (3 = older "Staff" role). Run `php artisan tenants:migrate`.


## News Requests

`2026_12_13_000001_create_news_requests_table.sql` adds the tenant-local review queue for stories submitted by
Reporters and Opinion Writers who do not have auto-publish permission. Run `php artisan tenants:migrate` so existing
tenant databases get the queue table; newly provisioned tenants apply it automatically.
