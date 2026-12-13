# Main database (MySQL)

The main database is the one imported from `sample.sql`. sqlite is no longer used.

## Set up (once)
1. Import `sample.sql` into the main database (for example `sample`).
2. Import `main_db_additions.sql` into the same database. It only creates 11 new tables
   (portals, admins, packages, subscriptions, payments, portal_charges, portal_activity_logs,
   grace_requests, purchase_requests, portal_support_sessions, portal_support_events).
   No table from `sample.sql` is changed.
3. Optional: import `central_data_from_sqlite.sql` to copy the old sqlite data (portals, admin, packages, subscriptions, ...).
4. In `.env` set `DB_CONNECTION=mysql` and `DB_DATABASE` to that database. Keep the `TENANT_DB_*` settings.

## Rules
- Do NOT run `php artisan migrate`. It would create Laravel's extra `migrations` table in the main database.
  The old PHP migrations are kept in `legacy_sqlite_migrations_do_not_run/` for reference only.
- Tenant databases are still created and changed by `database/tenant/schema.sql` and `database/tenant/migrations/`
  (`php artisan tenants:migrate`).
- A change to a main-database table = a new `.sql` file in this folder.

## Public API token (added later)
Import `2026_11_23_000001_add_api_token_to_portals.sql` into the main database once (safe to repeat).
It adds the token columns to `portals`. Then create a token in the admin panel (portal page > "Public API token")
or with `php artisan portal:api-token <portal id>`. See `docs/PORTAL_API.md`.

## Users of every portal (added later)
Import `2026_11_30_000001_link_users_to_portals.sql` into the main database once (safe to repeat), then run
`php artisan tenants:migrate`. The main `users` table now lists the users of ALL portals; `portal_id` says which
portal a row belongs to and `tenant_user_id` is its id in that portal's own database. Each portal's database
`users` table only ever holds that portal's users (its owner, plus editors/staff the owner adds), so one portal's
users never appear in another portal. Users are created through `App\Services\PortalUserService`, which writes
the tenant row and the main row together.

## User Management profile fields (added later)
Import `2026_12_09_000001_add_user_profile_fields.sql` into the main database once (safe to repeat). It adds the same
profile columns as the tenant `users` table (emails, phones, description, image, meta fields) so the main copy of every
Editor / Desk Reporter / Reporter / Opinion Writer is complete. Until it is imported the module still works; the main copy
just gets the core columns only. Requires `2026_11_30_000001_link_users_to_portals.sql` to be imported first.
