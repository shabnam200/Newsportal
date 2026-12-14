<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Read-only access to the tenant database that belongs to the token (see AuthenticatePortalApiToken).
 * Table and column names are only ever taken from the live database catalogue, never from raw input,
 * and every value is bound as a parameter.
 */
class TenantDataController extends Controller
{
    /** GET /api/v1 */
    public function index(Request $request): JsonResponse
    {
        $portal = $request->attributes->get('portal');

        return $this->json([
            'portal' => ['id' => $portal->id, 'name' => $portal->portal_name],
            'tables_available' => count($this->tables()),
            'endpoints' => [
                'GET /api/v1/site-settings' => 'public header and footer settings for this portal',
                'GET /api/v1/news' => 'published news; optional status, type, category_id, page, per_page',
                'GET /api/v1/news/status/{status}' => 'published news by status ID or slug (lead, top, breaking, general, selective)',
                'GET /api/v1/news/type/{type}' => 'published news by type ID or slug (normal, photo, video)',
                'GET /api/v1/news/category/{categoryId}' => 'published news in a category and its descendants',
                'GET /api/v1/news/{newsId}' => 'one published news article with body',
                'GET /api/v1/news/{newsId}/media' => 'structured photo/video sections for one article',
                'GET /api/v1/tables' => 'all tables you can read',
                'GET /api/v1/tables/{table}' => 'rows of one table (page, per_page, order_by, direction, fields, filter[column]=value)',
                'GET /api/v1/tables/{table}/{id}' => 'one row by primary key',
            ],
        ]);
    }

    /** GET /api/v1/site-settings */
    public function siteSettings(): JsonResponse
    {
        $settings = DB::connection('tenant')->table('app_config')->where('id', 1)->first([
            'portal_name', 'portal_link', 'news_scroll_mode', 'news_scroll_limit', 'web_title', 'web_keyword', 'web_description',
            'default_meta_image_path',
            'brand_logo_path', 'banner_logo_path', 'favicon_path', 'brand_logo_alt', 'header_tagline_bn', 'header_tagline_en',
            'header_date_bn_enabled', 'header_date_en_enabled',
            'portal_fb_link', 'portal_tw_link', 'portal_yt_link', 'portal_ig_link',
            'portal_linkedin_link', 'portal_tiktok_link', 'footer_logo_path',
            'footer_tagline_bn', 'footer_tagline_en', 'footer_social_heading', 'footer_apps_heading',
            'footer_google_play_url', 'footer_app_store_url', 'footer_sites_json', 'footer_legal_links_json',
            'registration_no', 'editor_info_bn',
            'editor_info_en', 'email', 'contact', 'address', 'address_en', 'footer_family_url',
            'footer_privacy_url', 'footer_partner_name', 'footer_partner_logo_path',
            'footer_partner_url', 'footer_copyright_bn', 'footer_copyright_en',
            'footer_builder_name', 'footer_builder_url',
        ]);

        if (!$settings) return $this->notFound('Portal settings were not found.');

        foreach (['default_meta_image_path', 'brand_logo_path', 'banner_logo_path', 'favicon_path', 'footer_logo_path', 'footer_partner_logo_path'] as $field) {
            $settings->{$field . '_url'} = $settings->{$field}
                ? url('/' . ltrim($settings->{$field}, '/\\'))
                : null;
        }
        foreach ([
            'footer_sites_json' => 'footer_sites',
            'footer_legal_links_json' => 'footer_legal_links',
        ] as $column => $field) {
            $decoded = json_decode((string) ($settings->{$column} ?? '[]'), true, 512, JSON_THROW_ON_ERROR);
            $settings->{$field} = is_array($decoded) ? $decoded : [];
            unset($settings->{$column});
        }
        $settings->banner_logo_url = $settings->banner_logo_path_url;
        $settings->favicon_url = $settings->favicon_path_url;

        return $this->json(['data' => $settings]);
    }

    /**
     * GET /api/get_categories/{token}
     * The portal's categories as a tree (level 1 > children > children). Options:
     *   ?flat=1    plain list instead of a tree
     *   ?status=1  only active categories (0 = only inactive)
     */
    public function categories(Request $request): JsonResponse
    {
        $query = DB::connection('tenant')->table('categories')->orderBy('level')->orderBy('parent_id')->orderBy('sort_order')->orderBy('id');
        $portalSettings = DB::connection('tenant')->table('app_config')->where('id', 1)
            ->first([
                'default_meta_image_path',
                'web_title', 'web_description', 'web_keyword', 'brand_logo_path',
            ]);

        if (in_array($request->query('status'), ['0', '1', 0, 1], true)) {
            $query->where('status', (int) $request->query('status'));
        }

        $rows = $query->get(['id', 'parent_id', 'level', 'sort_order', 'title', 'name', 'en_name', 'key_name', 'keywords', 'description', 'image_path', 'meta_title', 'meta_description', 'meta_keywords', 'meta_image_path', 'status', 'header_visibility', 'footer_visibility'])
            ->map(function ($row) use ($portalSettings) {
                $row->image_url = $row->image_path
                    ? url('/image/' . ltrim($row->image_path, '/\\')) . '?size=500'
                    : null;
                // Own meta first, then what describes this category, then the portal defaults.
                //   title       : meta title -> "Category name | Portal title"
                //   description : meta desc  -> category description -> portal description
                //   keywords    : meta kw    -> category keywords    -> portal keywords
                //   image       : meta image -> category image       -> portal default image -> portal logo
                $portalTitle = trim((string) ($portalSettings->web_title ?? ''));
                $name = trim((string) $row->name);
                $row->meta_title = trim((string) $row->meta_title) !== ''
                    ? $row->meta_title
                    : ($name !== '' ? ($portalTitle !== '' ? $name . ' | ' . $portalTitle : $name) : $portalTitle);
                $row->meta_description = trim((string) $row->meta_description) !== ''
                    ? $row->meta_description
                    : (trim((string) $row->description) !== '' ? $row->description : trim((string) ($portalSettings->web_description ?? '')));
                $row->meta_keywords = trim((string) $row->meta_keywords) !== ''
                    ? $row->meta_keywords
                    : (trim((string) $row->keywords) !== '' ? $row->keywords : trim((string) ($portalSettings->web_keyword ?? '')));
                $portalMetaImage = trim((string) ($portalSettings->default_meta_image_path ?? ''));
                $row->meta_image_url = $row->meta_image_path
                    ? url('/image/' . ltrim($row->meta_image_path, '/\\')) . '?size=1200'
                    : ($row->image_url
                        ?: ($portalMetaImage !== ''
                            ? url('/image/' . ltrim($portalMetaImage, '/\\')) . '?size=1200'
                            : (!empty($portalSettings->brand_logo_path)
                                ? url('/' . ltrim($portalSettings->brand_logo_path, '/\\'))
                                : null)));
                unset($row->meta_image_path);

                return $row;
            })->all();

        $total = count($rows);

        if (!$request->boolean('flat')) {
            $byParent = [];
            foreach ($rows as $row) {
                $byParent[$row->parent_id ?? 0][] = $row;
            }
            $attach = function (array $nodes) use (&$attach, &$byParent): array {
                foreach ($nodes as $node) {
                    $node->children = $attach($byParent[$node->id] ?? []);
                }

                return $nodes;
            };
            // With ?status filter a child can survive while its parent is filtered out: show it at the top.
            $ids = array_flip(array_map(fn ($r) => $r->id, $rows));
            $roots = array_values(array_filter($rows, fn ($r) => $r->parent_id === null || !isset($ids[$r->parent_id])));
            $rows = $attach($roots);
        }

        return $this->json(['data' => $rows, 'meta' => ['total' => $total, 'format' => $request->boolean('flat') ? 'flat' : 'tree']]);
    }

    /**
     * GET /api/get_all_data/{token}
     * The first rows of EVERY readable table in one response (newest first).
     *   ?limit=100          rows per table (1-1000, default 100)
     *   ?tables=a,b,c       only these tables
     * For the complete data of one big table, page through get_table/{table}/{token}.
     */
    public function everything(Request $request): JsonResponse
    {
        $allowed = $this->tables();
        $only = $allowed;

        if (is_string($list = $request->query('tables')) && $list !== '') {
            $only = array_values(array_unique(array_filter(array_map('trim', explode(',', $list)))));
            $unknown = array_diff($only, $allowed);
            if ($unknown) {
                return $this->error('invalid_tables', 'Unknown table(s): ' . implode(', ', $unknown), 422);
            }
        }

        $limit = max(1, min((int) $request->query('limit', 100), 1000));
        $db = DB::connection('tenant');
        $data = [];

        foreach ($only as $table) {
            $columns = $this->columns($table);
            $primary = null;
            foreach ($columns as $c) {
                if ($c->col_key === 'PRI') {
                    $primary = $c->name;
                    break;
                }
            }

            $query = $db->table($table)->select(array_map(fn ($c) => $c->name, $columns));
            if ($primary !== null) {
                $query->orderBy($primary, 'desc');
            }
            $rows = $query->limit($limit)->get();

            $data[$table] = ['total' => $db->table($table)->count(), 'returned' => $rows->count(), 'rows' => $rows];
        }

        return $this->json(['data' => $data, 'meta' => ['tables' => count($data), 'limit_per_table' => $limit]]);
    }

    /** GET /api/v1/tables */
    public function tableList(): JsonResponse
    {
        $rows = DB::connection('tenant')->select(
            "SELECT TABLE_NAME AS name, TABLE_ROWS AS rows_estimate FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME"
        );

        $estimates = [];
        foreach ($rows as $r) {
            $estimates[$r->name] = (int) $r->rows_estimate;
        }

        $data = [];
        foreach ($this->tables() as $name) {
            $data[] = [
                'table' => $name,
                'rows_estimate' => $estimates[$name] ?? null,
                'columns' => array_map(fn ($c) => ['name' => $c->name, 'type' => $c->type, 'primary' => $c->col_key === 'PRI'],
                    $this->columns($name)),
            ];
        }

        return $this->json(['data' => $data]);
    }

    /** GET /api/v1/tables/{table} */
    public function rows(Request $request, string $table): JsonResponse
    {
        if (!in_array($table, $this->tables(), true)) {
            return $this->notFound("Table \"{$table}\" was not found.");
        }

        $columns = $this->columns($table);
        $names = array_map(fn ($c) => $c->name, $columns);

        $query = DB::connection('tenant')->table($table);

        $filters = $request->query('filter', []);
        if (is_array($filters)) {
            foreach ($filters as $column => $value) {
                if (!in_array($column, $names, true) || !is_scalar($value)) {
                    return $this->error('invalid_filter', "Cannot filter by \"{$column}\".", 422);
                }
                $query->where($column, '=', (string) $value);
            }
        }

        $select = $names;
        if (is_string($fields = $request->query('fields')) && $fields !== '') {
            $wanted = array_values(array_unique(array_filter(array_map('trim', explode(',', $fields)))));
            $unknown = array_diff($wanted, $names);
            if ($unknown) {
                return $this->error('invalid_fields', 'Unknown field(s): ' . implode(', ', $unknown), 422);
            }
            $select = $wanted;
        }

        $primary = null;
        foreach ($columns as $c) {
            if ($c->col_key === 'PRI') {
                $primary = $c->name;
                break;
            }
        }
        $orderBy = $request->query('order_by', $primary);
        if ($orderBy !== null && !in_array($orderBy, $names, true)) {
            return $this->error('invalid_order_by', "Cannot sort by \"{$orderBy}\".", 422);
        }
        $direction = strtolower((string) $request->query('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        $perPage = (int) $request->query('per_page', config('portal_api.default_per_page', 50));
        $perPage = max(1, min($perPage, (int) config('portal_api.max_per_page', 200)));
        $page = max(1, (int) $request->query('page', 1));

        $total = (clone $query)->count();

        if ($orderBy !== null) {
            $query->orderBy($orderBy, $direction);
        }

        $data = $query->select($select)->offset(($page - 1) * $perPage)->limit($perPage)->get();

        return $this->json([
            'data' => $data,
            'meta' => [
                'table' => $table,
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
            ],
        ]);
    }

    /** GET /api/v1/tables/{table}/{id} */
    public function find(string $table, string $id): JsonResponse
    {
        if (!in_array($table, $this->tables(), true)) {
            return $this->notFound("Table \"{$table}\" was not found.");
        }

        $columns = $this->columns($table);
        $primary = array_values(array_filter($columns, fn ($c) => $c->col_key === 'PRI'));

        if (count($primary) !== 1) {
            return $this->error('no_single_primary_key', 'This table has no single-column primary key; use the list endpoint with filter[column]=value.', 422);
        }

        $row = DB::connection('tenant')->table($table)
            ->select(array_map(fn ($c) => $c->name, $columns))
            ->where($primary[0]->name, '=', $id)
            ->first();

        return $row ? $this->json(['data' => $row]) : $this->notFound('Row not found.');
    }

    /** Names of the tables this token may read (real tables of the tenant DB minus the hidden ones). */
    private function tables(): array
    {
        $hidden = array_map('strtolower', config('portal_api.hidden_tables', []));
        $prefixes = array_map('strtolower', config('portal_api.hidden_table_prefixes', []));

        $rows = DB::connection('tenant')->select(
            "SELECT TABLE_NAME AS name FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME"
        );

        return array_values(array_filter(
            array_map(fn ($r) => $r->name, $rows),
            function ($name) use ($hidden, $prefixes) {
                $lower = strtolower($name);
                if (in_array($lower, $hidden, true)) return false;
                foreach ($prefixes as $prefix) {
                    if ($prefix !== '' && str_starts_with($lower, $prefix)) return false;
                }
                return true;
            }
        ));
    }

    /** Readable columns of one (already validated) table, hidden columns removed. */
    private function columns(string $table): array
    {
        $hidden = array_map('strtolower', config('portal_api.hidden_columns', []));

        $rows = DB::connection('tenant')->select(
            "SELECT COLUMN_NAME AS name, DATA_TYPE AS type, COLUMN_KEY AS col_key FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION",
            [$table]
        );

        return array_values(array_filter($rows, fn ($c) => !in_array(strtolower($c->name), $hidden, true)));
    }

    private function json(array $payload, int $status = 200): JsonResponse
    {
        // Bangla text stays readable; any stray invalid UTF-8 (old latin1 tables) cannot break the response.
        return response()->json($payload, $status, [], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function error(string $code, string $message, int $status): JsonResponse
    {
        return $this->json(['error' => $code, 'message' => $message], $status);
    }

    private function notFound(string $message): JsonResponse
    {
        return $this->error('not_found', $message, 404);
    }
}
