# Public read-only API (one token = one tenant database)

## One-time setup
1. Import `database/main/2026_11_23_000001_add_api_token_to_portals.sql` into the MAIN database (phpMyAdmin > Import). Do not run `artisan migrate`.
2. Create a token for a portal, either
   - Admin panel > Portals > (portal) > **Public API token** > *Create API token*, or
   - `php artisan portal:api-token <portal id>` (`--revoke` removes it).
3. Copy the token (`npk_...`). Only its SHA-256 hash is stored, so it is shown once. *Regenerate* replaces it; the old one stops working immediately.

## Categories (token in the URL)
```
GET http://localhost:8000/api/get_categories/{token}
```
Returns the portal's categories as a tree (`children` inside each category). Options: `?flat=1` (plain list), `?status=1` (active only).
Category metadata falls back in this order:
- `meta_title`: category meta title, then "Category name | Portal title".
- `meta_description`: category meta description, then the category description, then the portal description.
- `meta_keywords`: category meta keywords, then the category keywords, then the portal keywords.
- `meta_image_url`: category meta image, then the category image, then the portal default meta image, then the portal logo.
Note: a token in the URL is stored in server/proxy access logs; prefer the header form below for anything public.

`GET /api/v1/news/{newsId}` includes `seo_title`, `seo_keyword`, `seo_description`, and `seo_image_url`.
The article's own SEO value wins; otherwise it describes the article itself before using portal defaults:
- `seo_title`: news SEO title, then the headline, then the portal title.
- `seo_description`: news SEO description, then the news brief (HTML removed, max 200 characters), then the portal description.
- `seo_keyword`: news SEO keywords, then the portal keywords.
- `seo_image_url`: news SEO image, then the cover photo, then the portal default meta image, then the portal logo.

The response's `reporters` array also includes each reporter's resolved `meta_title`, `meta_description`,
`meta_keywords`, and `meta_image_url`. `GET /api/v1/reporters/{reporterId}/news` includes the same resolved
metadata in `meta.reporter`. Reporter-specific values win; a blank title becomes "Reporter name | Portal title",
and blank description, keywords, and image use the portal defaults.
Manage reporter names and profile metadata in the portal's Reporters module. A new name entered in News Entry/Edit
is added to the reporter list when the news is saved, and its profile can then be completed in that module.

`GET /api/v1/site-settings` includes `banner_logo_url` and `favicon_url` along with the portal's other branding.
Use `banner_logo_url` as the background/placeholder for lazy-loaded news images; the Portal News Management
thumbnails use it automatically while their images load.

## Any table / the whole database (token in the URL)
| URL | Returns |
| --- | --- |
| `GET /api/get_tables/{token}` | list of readable tables with their columns |
| `GET /api/get_table/{table}/{token}` | rows of one table, paginated (`page`, `per_page` max 200, `order_by`, `direction`, `fields=a,b`, `filter[col]=value`) |
| `GET /api/get_all_data/{token}` | first rows of EVERY readable table in one JSON (`limit` per table, default 100, max 1000; `tables=a,b` to pick) |

Example: `GET /api/get_table/news_common_info/{token}?per_page=50&page=2`.
Tokens are `npk_` + 20 random characters (`PORTAL_API_TOKEN_LENGTH`, minimum 16). Older, longer tokens keep working until regenerated.

## Calling it
Send the token in a header (never in the URL):

```bash
curl -H "Authorization: Bearer npk_xxxxxxxx" https://YOUR-DOMAIN/api/v1/tables
```
(`X-API-Token: npk_xxxxxxxx` works too.)

| Endpoint | What it returns |
| --- | --- |
| `GET /api/v1` | portal name + endpoint list |
| `GET /api/v1/tables` | every readable table with its columns (`rows_estimate` is approximate) |
| `GET /api/v1/tables/{table}` | rows, paginated |
| `GET /api/v1/tables/{table}/{id}` | one row by primary key |

List options: `page`, `per_page` (default 50, max 200), `order_by`, `direction=asc|desc` (default: primary key, desc),
`fields=a,b,c`, `filter[column]=value` (exact match).

```bash
curl -H "Authorization: Bearer $TOKEN" \
  "https://YOUR-DOMAIN/api/v1/tables/news_common_info?per_page=20&filter[cat_id]=3&fields=news_id,news_headline"
```

Response: `{ "data": [...], "meta": { "table", "page", "per_page", "total", "last_page" } }`.
Errors are JSON: `{ "error": "<code>", "message": "..." }` (401 bad/missing token, 403 portal suspended or subscription expired,
404 unknown or hidden table, 422 bad parameter, 429 rate limit).

## What is NOT exposed
Configured in `config/portal_api.php`:
- tables `users, user_profiles, user_autologin, login_attempts, ci_sessions, app_setting_info, app_user_info, email_subscriber_info, subscription_tbl, saved_news, reader_mobile_normalization_conflicts` (they answer 404), plus every table whose name starts with `reader` or `frontend_` (`hidden_table_prefixes`, e.g. `reader`, `reader_tokens`);
- columns such as `password`, `*_key`, `app_token`, `gcmID`, `last_ip`, `member_email`, `member_phone` in every table.

Remove an entry from those lists only if you really want it public.

## Reader login and registration

The tenant-scoped reader routes are `POST /api/v1/auth/register` and `POST /api/v1/auth/login`.
Both need the portal API token so the backend can select the tenant database. Keep that token on the
server-side frontend proxy and pass it in `X-API-Token`; the reader bearer token is separate.

- Login counts failed password checks only, per portal, per 15 minutes: 5 per normalized identifier + client IP, 20 per normalized identifier from any IP, and 30 per client IP.
- A successful login clears that identifier's counters. IP failures remain until their window expires.
- Registration allows 10 attempts per client IP, per portal, per hour; invalid submissions count too.
- Throttled requests return HTTP 429 with `Retry-After` in seconds.
- Reader API tokens are capped at 10 per user per tenant by default (`FRONTEND_AUTH_TOKEN_MAX_PER_USER`); issuing a token removes that user's oldest excess tokens.
- `php artisan frontend:prune-tokens` removes expired reader tokens from every tenant. It is scheduled daily; the Laravel scheduler must be running (`php artisan schedule:run` from the host scheduler).
- Invalid credentials return HTTP 401 with the same message for unknown, disabled, and password-mismatch accounts. Validation errors remain HTTP 422.
- Reader mobile numbers are stored in normalized form. Bangladesh `01XXXXXXXXX`,
  `8801XXXXXXXXX`, and `+8801XXXXXXXXX` inputs become `+8801XXXXXXXXX`; separators
  (spaces, dashes, dots, and parentheses) are removed. Other `+` numbers must contain
  8–15 digits. Login applies the same normalization as registration.
- Tenant migration `2026_12_08_000001_normalize_reader_mobile_numbers.sql` converts
  unambiguous existing numbers. Invalid numbers and numbers that collide after
  normalization remain unchanged and are recorded, with their reader IDs and original
  values, in `reader_mobile_normalization_conflicts`. Login and registration block a
  canonical number listed there until the portal administrator resolves the accounts;
  the migration does not delete or merge readers.
- Defaults can be changed with `FRONTEND_AUTH_LOGIN_IDENTIFIER_MAX_ATTEMPTS`,
  `FRONTEND_AUTH_LOGIN_IDENTIFIER_DECAY_SECONDS`, `FRONTEND_AUTH_LOGIN_IDENTIFIER_IP_MAX_ATTEMPTS`,
  `FRONTEND_AUTH_LOGIN_IDENTIFIER_IP_DECAY_SECONDS`, `FRONTEND_AUTH_LOGIN_IP_MAX_ATTEMPTS`,
  `FRONTEND_AUTH_LOGIN_IP_DECAY_SECONDS`, `FRONTEND_AUTH_REGISTER_IP_MAX_ATTEMPTS`, and
  `FRONTEND_AUTH_REGISTER_IP_DECAY_SECONDS`.

### Reader session and saved news

Every request below needs **both** headers: `X-API-Token: <portal-token>` (selects the portal; keep it on the
server-side proxy) and, for the authenticated routes, `Authorization: Bearer <reader-token>` (from register/login).
Reader tokens are stored hashed, expire after 30 days by default (`FRONTEND_API_TOKEN_LIFETIME_DAYS`) and are
revoked on logout.

```bash
# register (email or mobile, at least one)
curl -X POST "$API/api/v1/auth/register" -H "X-API-Token: $PORTAL" -H "Content-Type: application/json" \
  -d '{"name":"Rahim","email":"rahim@example.com","password":"Passw0rd!","password_confirmation":"Passw0rd!"}'
# -> 201 {"data":{"user":{"id":1,"name":"Rahim","email":"rahim@example.com","mobile":null,...},
#                 "token":"npu_...","token_type":"Bearer","expires_at":"2027-01-06T10:00:00+06:00"}}

# login (identifier = email or mobile)
curl -X POST "$API/api/v1/auth/login" -H "X-API-Token: $PORTAL" -H "Content-Type: application/json" \
  -d '{"identifier":"rahim@example.com","password":"Passw0rd!"}'
# -> 200 same shape as register
```

| Method & path | Purpose | Success |
|---|---|---|
| `GET /api/v1/me` | Logged-in reader | `200 {"data":{"user":{...}}}` |
| `POST /api/v1/auth/logout` | Revoke the current reader token | `200 {"message":"Logged out."}` |
| `GET /api/v1/me/saved-news?page=1&per_page=20` | Saved, still-published news, newest saved first (`per_page` max 100) | `200 {"data":[{news_id, news_headline, news_details_brief, news_slug, reporter_names, category_name, published_at, news_status, news_type, cover_img_url, saved_at}],"meta":{page, per_page, total, last_page}}` |
| `GET /api/v1/me/saved-news/{newsId}` | Is this news saved? | `200 {"data":{"news_id":5,"saved":true}}` |
| `PUT /api/v1/me/saved-news/{newsId}` | Save a published news (idempotent) | `200 {"message":"News saved.","data":{"news_id":5,"saved":true}}` |
| `DELETE /api/v1/me/saved-news/{newsId}` | Remove from saved list (idempotent) | `200 {"data":{"news_id":5,"saved":false}}` |

```bash
curl -X PUT "$API/api/v1/me/saved-news/5" -H "X-API-Token: $PORTAL" -H "Authorization: Bearer $READER"
curl "$API/api/v1/me/saved-news?page=1&per_page=20" -H "X-API-Token: $PORTAL" -H "Authorization: Bearer $READER"
```

Errors (JSON): `401 unauthenticated` (missing/expired/revoked reader token) or `401 invalid_credentials` (login),
`404 not_found` (saving news that is missing or not published), `422` (validation, invalid pagination),
`429 rate_limited` (with `Retry-After`). News that is later unpublished is hidden from the saved list but its
saved row is kept, so it reappears if the news is published again.

### Reverse proxy client IP

Set `TRUSTED_PROXIES` to the IP addresses or CIDRs of the reverse proxies in front of Laravel,
comma-separated (for example `127.0.0.1,10.0.0.10`). `*` is also accepted only when Laravel is reachable
exclusively through a trusted proxy. Do not trust arbitrary forwarded headers from direct public clients.

The frontend server-side proxy must forward the visitor's original IP in `X-Forwarded-For`. The trusted
edge proxy should overwrite or safely append that header, and Laravel must only trust the proxy hops you
control; otherwise callers could spoof their IP and evade per-IP limits. The application uses Laravel's
trusted-proxy middleware to resolve `Request::ip()` from that header.

## Limits and safety
- Read-only (GET only). Only the database of the token's portal is reachable.
- 120 requests/minute per token (`PORTAL_API_RATE_LIMIT`); 20 wrong tokens/minute per IP (`PORTAL_API_FAILED_PER_MINUTE`).
- Suspended portals and expired subscriptions (grace period still allowed) are refused, same as the dashboard.
- Every call is logged in the portal's activity log (path, status, IP, duration).
- Keep the token on a server. A token placed in browser JavaScript can be read by every visitor.
- Production: `APP_DEBUG=false`, HTTPS only.
