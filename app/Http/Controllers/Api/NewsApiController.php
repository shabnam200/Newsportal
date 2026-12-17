<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Read-only news API. Every query runs against the token-selected tenant database. */
class NewsApiController extends Controller
{
    private const PUBLIC_STATUSES = [1, 2, 3, 5, 6];

    private const LIST_FIELDS = [
        'news_id', 'news_headline', 'headline_tag', 'news_details_brief', 'news_slug',
        'news_reporter', 'reporter_names', 'img_ext', 'cat_id', 'cat_child_1', 'cat_child_2',
        'category_name', 'category_en_name', 'sub_category_name', 'sub_category_en_name',
        'sub_sub_category_name', 'sub_sub_category_en_name', 'news_status', 'news_type', 'type_name',
        'news_pub_date', 'news_pub_time', 'publisher_name', 'approver_name',
        'cover_img', 'cover_caption', 'img_caption', 'photo_paths', 'video_links', 'video_link',
        'news_source', 'news_source_link',
    ];

    /** GET /api/v1/news */
    public function index(Request $request): JsonResponse
    {
        return $this->listing($request);
    }

    /** GET /api/v1/news/search */
    public function search(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('q', ''));
        $date = trim((string) $request->query('date', ''));
        $sort = (string) $request->query('sort', 'newest');
        $page = $request->query('page', 1);
        $perPage = $request->query('per_page', 12);

        if (mb_strlen($search) > 150) return $this->error('invalid_search', 'Search text must be 150 characters or fewer.', 422);
        if ($date !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)))) {
            return $this->error('invalid_date', 'date must use YYYY-MM-DD format.', 422);
        }
        if (!is_numeric($page) || (int) $page < 1 || !is_numeric($perPage) || (int) $perPage < 1) {
            return $this->error('invalid_pagination', 'per_page and page must be positive integers.', 422);
        }
        $page = (int) $page;
        $perPage = min((int) $perPage, (int) config('portal_api.max_per_page', 200));
        if (!in_array($sort, ['relevance', 'newest', 'oldest'], true)) $sort = 'newest';

        $categoryId = $request->query('category_id');
        if ($categoryId !== null && (!is_numeric($categoryId) || (int) $categoryId < 1)) {
            return $this->error('invalid_category', 'category_id must be a positive integer.', 422);
        }
        $reporterId = $request->query('reporter_id');
        if ($reporterId !== null && $reporterId !== '' && (!is_numeric($reporterId) || (int) $reporterId < 1)) {
            return $this->error('invalid_reporter', 'reporter_id must be a positive integer.', 422);
        }
        $typeId = null;
        if ($request->query('type') !== null && $request->query('type') !== '') {
            $typeId = $this->typeId((string) $request->query('type'));
            if ($typeId === null) return $this->error('invalid_type', 'Choose a valid news type.', 422);
        }

        $db = DB::connection('tenant');
        $query = $db->table('news_common_info as n')->whereIn('n.news_status', self::PUBLIC_STATUSES);
        if ($date !== '') $query->where('n.news_pub_date', $date);
        $searchTerms = [$search];
        $fuelAliases = ['fuel' => ['জ্বালানি', 'জ্বালানির', 'পেট্রোল', 'পেট্রল', 'ডিজেল']];
        $normalizedSearch = mb_strtolower($search);
        if (isset($fuelAliases[$normalizedSearch])) {
            $searchTerms = array_merge($searchTerms, $fuelAliases[$normalizedSearch]);
        } elseif (in_array($normalizedSearch, ['জ্বালানি', 'জ্বালানির'], true)) {
            $searchTerms = array_merge($searchTerms, ['fuel', 'petrol', 'diesel']);
        }
        $searchTerms = array_values(array_unique(array_filter($searchTerms)));
        $likes = array_map(fn ($term) => '%' . addcslashes($term, '%_\\') . '%', $searchTerms);
        if ($search !== '') {
            $query->where(function ($where) use ($likes) {
                foreach ($likes as $like) {
                    $where->orWhere('n.news_headline', 'like', $like)
                        ->orWhere('n.news_details_brief', 'like', $like)
                        ->orWhereExists(function ($subquery) use ($like) {
                            $subquery->selectRaw('1')->from('news_info as search_info')
                                ->whereColumn('search_info.news_id', 'n.news_id')
                                ->where(function ($details) use ($like) {
                                    $details->where('search_info.news_sub_headline', 'like', $like)
                                        ->orWhere('search_info.news_details', 'like', $like);
                                });
                        })
                        ->orWhereExists(function ($subquery) use ($like) {
                            $subquery->selectRaw('1')->from('news_seo_info as search_seo')
                                ->whereColumn('search_seo.news_id', 'n.news_id')
                                ->where(function ($seo) use ($like) {
                                    $seo->where('search_seo.seo_title', 'like', $like)
                                        ->orWhere('search_seo.seo_keyword', 'like', $like);
                                });
                        })
                        ->orWhereExists(function ($subquery) use ($like) {
                            $subquery->selectRaw('1')->from('news_tag_info as search_tag')
                                ->whereColumn('search_tag.news_id', 'n.news_id')
                                ->where('search_tag.news_tag', 'like', $like);
                        });
                }
            });
        }
        if ($typeId !== null) $query->where('n.news_type', $typeId);
        if ($reporterId !== null && $reporterId !== '') {
            $query->whereExists(function ($subquery) use ($reporterId) {
                $subquery->selectRaw('1')->from('news_writer_info as writer')
                    ->whereColumn('writer.news_id', 'n.news_id')->where('writer.writer_type', 1)
                    ->where('writer.author_ids', (string) $reporterId);
            });
        }
        if ($categoryId !== null) {
            $categoryIds = [(int) $categoryId];
            $frontier = $categoryIds;
            for ($depth = 0; $depth < 3 && $frontier; $depth++) {
                $children = $db->table('categories')->whereIn('parent_id', $frontier)->pluck('id')->map(fn ($id) => (int) $id)->all();
                $categoryIds = array_values(array_unique(array_merge($categoryIds, $children)));
                $frontier = $children;
            }
            $query->where(function ($where) use ($categoryIds) {
                $where->whereIn('n.cat_id', $categoryIds)->orWhereIn('n.cat_child_1', $categoryIds)->orWhereIn('n.cat_child_2', $categoryIds);
            });
        }

        $total = (clone $query)->count();
        if ($sort === 'relevance' && $search !== '') {
            $query->orderByRaw('CASE WHEN n.news_headline = ? THEN 0 WHEN n.news_headline LIKE ? THEN 1 ELSE 2 END', [$search, $likes[0]]);
        }
        $direction = $sort === 'oldest' ? 'asc' : 'desc';
        $rows = $query->select([
                'n.news_id', 'n.news_headline', 'n.news_details_brief', 'n.news_reporter', 'n.cat_id',
                'n.cat_child_1', 'n.cat_child_2', 'n.news_status', 'n.news_type', 'n.news_pub_date', 'n.news_pub_time',
            ])
            ->orderBy('n.news_pub_date', $direction)->orderBy('n.news_pub_time', $direction)->orderBy('n.news_id', $direction)
            ->offset(($page - 1) * $perPage)->limit($perPage)->get();

        $ids = $rows->pluck('news_id')->map(fn ($id) => (int) $id)->all();
        $infoById = $db->table('news_info')->whereIn('news_id', $ids)->get(['news_id', 'news_slug', 'news_sub_headline', 'img_caption'])->keyBy('news_id');
        $imagesById = [];
        foreach ($db->table('news_image_info')->whereIn('news_id', $ids)->orderByDesc('is_cover')->orderBy('section_no')->get(['news_id', 'img_path', 'caption', 'is_cover']) as $image) {
            $key = (string) $image->news_id;
            if (!isset($imagesById[$key])) $imagesById[$key] = $image;
        }

        $categoryIds = $rows->flatMap(fn ($news) => [$news->cat_child_2, $news->cat_child_1, $news->cat_id])->filter(fn ($id) => (int) $id > 0)->unique()->values()->all();
        $categoryNames = $db->table('categories')->whereIn('id', $categoryIds)->get(['id', 'name', 'title', 'en_name'])->keyBy('id');
        $writerRows = $db->table('news_writer_info')->whereIn('news_id', $ids)->where('writer_type', 1)->get(['news_id', 'author_ids']);
        $writerIds = $writerRows->pluck('author_ids')->filter(fn ($id) => ctype_digit((string) $id))->map(fn ($id) => (int) $id)->unique()->values()->all();
        $writerNames = $db->table('users')->where('user_type', \App\Services\PortalUserService::ROLE_REPORTER)
            ->whereIn('id', $writerIds)->pluck('user_full_name', 'id');
        $reporterNamesByNews = [];
        foreach ($writerRows as $writer) {
            $name = $writerNames[(int) $writer->author_ids] ?? null;
            if ($name) $reporterNamesByNews[(string) $writer->news_id][] = $name;
        }

        $data = $rows->map(function ($news) use ($infoById, $imagesById, $categoryNames, $reporterNamesByNews) {
            $id = (string) $news->news_id;
            $info = $infoById->get($id);
            $cover = $imagesById[$id] ?? null;
            $categoryId = $news->cat_child_2 ?: ($news->cat_child_1 ?: $news->cat_id);
            $category = $categoryNames->get($categoryId);
            $reporters = array_values(array_unique($reporterNamesByNews[$id] ?? []));
            return [
                'news_id' => $id,
                'news_headline' => $news->news_headline,
                'news_details_brief' => $news->news_details_brief ?: ($info->news_sub_headline ?? ''),
                'news_slug' => $info->news_slug ?? $id,
                'news_status' => (int) $news->news_status,
                'news_type' => (int) $news->news_type,
                'cat_id' => $news->cat_id,
                'cat_child_1' => $news->cat_child_1,
                'cat_child_2' => $news->cat_child_2,
                'news_reporter' => $news->news_reporter,
                'reporter_names' => $reporters ? implode(', ', $reporters) : $news->news_reporter,
                'reporters' => array_map(fn ($name) => ['id' => null, 'name' => $name], $reporters),
                'category_name' => $category->name ?? $category->title ?? $category->en_name ?? 'News',
                'news_pub_date' => $news->news_pub_date,
                'news_pub_time' => $news->news_pub_time,
                'published_at' => trim((string) $news->news_pub_date . ' ' . (string) $news->news_pub_time),
                'cover_img' => $cover->img_path ?? null,
                'cover_caption' => $cover->caption ?? $info->img_caption ?? '',
                'img_caption' => $info->img_caption ?? '',
            ];
        })->values();

        return $this->json(['data' => $data, 'meta' => [
            'page' => $page, 'per_page' => $perPage, 'total' => $total,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ]]);
    }

    /** GET /api/v1/news/status/{status} and legacy get-news-by-status */
    public function byStatus(Request $request, string $status, ?string $limit = null): JsonResponse
    {
        $id = $this->statusId($status);
        if ($id === null) return $this->error('invalid_status', 'Use a configured public status ID or name.', 422);
        if (!in_array($id, self::PUBLIC_STATUSES, true)) {
            return $this->error('status_not_public', 'Inactive and draft news are not available through the public API.', 422);
        }

        if ($limit !== null) $request->query->set('per_page', $limit);

        return $this->listing($request, $id);
    }

    /** GET /api/v1/news/type/{type} and legacy get-news-by-type */
    public function byType(Request $request, string $type, ?string $limit = null): JsonResponse
    {
        $typeId = $this->typeId($type);
        if ($typeId === null) return $this->error('invalid_type', 'Use a news type ID or slug such as normal, photo, or video.', 422);
        if ($limit !== null) $request->query->set('per_page', $limit);

        return $this->listing($request, null, $typeId);
    }

    /** GET /api/v1/news/category/{categoryId} and legacy get-news-by-category */
    public function byCategory(Request $request, int $categoryId, ?string $limit = null): JsonResponse
    {
        if ($limit !== null) $request->query->set('per_page', $limit);
        return $this->listing($request, null, null, $categoryId);
    }

    /** GET /api/v1/reporters/{reporterId}/news */
    public function byReporter(Request $request, int $reporterId): JsonResponse
    {
        $db = DB::connection('tenant');
        $reporter = $db->table('users')->where('id', $reporterId)
            ->where('user_type', \App\Services\PortalUserService::ROLE_REPORTER)
            ->select(['id', 'user_full_name as name', 'meta_title', 'meta_description', 'meta_keywords', 'meta_image_path'])->first();
        if (!$reporter) return $this->notFound('Reporter was not found.');

        return $this->listing($request, reporterId: $reporterId, reporter: $reporter);
    }

    /** GET /api/v1/news/{newsId} */
    public function show(int $newsId): JsonResponse
    {
        $db = DB::connection('tenant');
        $news = $db->table('view_news_common_info')
            ->where('news_id', $newsId)
            ->whereIn('news_status', self::PUBLIC_STATUSES)
            ->first([
                'news_id', 'news_headline', 'news_details_brief', 'news_reporter', 'news_status',
                'cat_id', 'cat_child_1', 'cat_child_2', 'news_pub_date', 'news_pub_time', 'news_type',
            ]);

        if (!$news) return $this->notFound('Published news was not found.');

        $reporters = $db->table('news_writer_info as w')
            ->join('users as r', DB::raw('r.id'), '=', DB::raw('CAST(w.author_ids AS UNSIGNED)'))
            ->where('r.user_type', \App\Services\PortalUserService::ROLE_REPORTER)
            ->where('w.news_id', $newsId)->where('w.writer_type', 1)
            ->whereRaw("w.author_ids REGEXP '^[0-9]+$'")
            ->orderBy('w.news_writer_id')
            ->get(['r.id', 'r.user_full_name as name', 'r.meta_title', 'r.meta_description', 'r.meta_keywords', 'r.meta_image_path'])
            ->unique('id')->values();

        $info = $db->table('news_info')->where('news_id', $newsId)
            ->first(['news_slug', 'news_sub_headline', 'news_details', 'img_caption']);
        $cover = $db->table('news_image_info')->where('news_id', $newsId)->orderByDesc('is_cover')->orderBy('section_no')
            ->first(['img_path', 'caption']);
        $seo = $db->table('news_seo_info')->where('news_id', $newsId)
            ->first(['seo_title', 'seo_keyword', 'seo_description', 'seo_image_path']);
        $portalMeta = $db->table('app_config')->where('id', 1)
            ->first(['web_title', 'web_keyword', 'web_description', 'default_meta_image_path', 'brand_logo_path']);
        $reporters = $reporters->map(fn ($reporter) => [
            ...$this->reporterMetadata($reporter, $portalMeta),
            'news_url' => url('/api/v1/reporters/' . $reporter->id . '/news'),
        ]);
        $categoryId = $news->cat_child_2 ?: ($news->cat_child_1 ?: $news->cat_id);
        $category = $categoryId
            ? $db->table('categories')->where('id', $categoryId)->first(['name', 'en_name', 'title'])
            : null;
        // Share/SEO metadata for ONE article: the article's own values win, then what describes THIS article
        // (its headline, brief and cover photo), and only then the portal-wide defaults.
        //   title       : news SEO title -> headline            -> portal title
        //   description : news SEO desc  -> news brief (clean)  -> portal description
        //   keywords    : news SEO keywords                     -> portal keywords
        //   image       : news SEO image -> cover photo         -> portal default image -> portal logo
        $seoTitle = trim((string) ($seo->seo_title ?? ''));
        $seoKeywords = trim((string) ($seo->seo_keyword ?? ''));
        $seoDescription = trim((string) ($seo->seo_description ?? ''));
        $seoImagePath = trim((string) ($seo->seo_image_path ?? ''));
        if ($seoTitle === '') $seoTitle = trim((string) $news->news_headline);
        if ($seoTitle === '') $seoTitle = trim((string) ($portalMeta->web_title ?? ''));
        if ($seoDescription === '') $seoDescription = $this->plainText($news->news_details_brief, 200);
        if ($seoDescription === '') $seoDescription = trim((string) ($portalMeta->web_description ?? ''));
        if ($seoKeywords === '') $seoKeywords = trim((string) ($portalMeta->web_keyword ?? ''));
        if ($seoImagePath === '') $seoImagePath = trim((string) ($cover->img_path ?? ''));
        if ($seoImagePath === '') $seoImagePath = trim((string) ($portalMeta->default_meta_image_path ?? ''));
        if ($seoImagePath === '') $seoImagePath = trim((string) ($portalMeta->brand_logo_path ?? ''));
        if ($seoImagePath === '') $seoImagePath = null;

        return $this->json(['data' => [
            'news_id' => $news->news_id,
            'news_headline' => $news->news_headline,
            'news_details_brief' => $news->news_details_brief,
            'news_sub_headline' => $info->news_sub_headline ?? null,
            'news_details' => $info->news_details ?? '',
            'news_slug' => $info->news_slug ?? null,
            'news_reporter' => $news->news_reporter,
            'reporters' => $reporters,
            'cat_id' => $news->cat_id,
            'cat_child_1' => $news->cat_child_1,
            'cat_child_2' => $news->cat_child_2,
            'category_name' => $category->name ?? $category->title ?? $category->en_name ?? null,
            'category_en_name' => $category->en_name ?? null,
            'news_status' => $news->news_status,
            'news_type' => $news->news_type,
            'news_pub_date' => $news->news_pub_date,
            'news_pub_time' => $news->news_pub_time,
            'published_at' => trim((string) $news->news_pub_date . ' ' . (string) $news->news_pub_time),
            'cover_img' => $cover->img_path ?? null,
            'cover_img_url' => $this->assetUrl($cover->img_path ?? null),
            'cover_caption' => $cover->caption ?? null,
            'img_caption' => $info->img_caption ?? null,
            'seo_title' => $seoTitle,
            'seo_keyword' => $seoKeywords,
            'seo_description' => $seoDescription,
            'seo_image_url' => $this->assetUrl($seoImagePath),
        ]]);
    }

    /** GET /api/v1/news/{newsId}/media and legacy get-news-photos-info */
    public function media(int $newsId): JsonResponse
    {
        $db = DB::connection('tenant');
        $isPublic = $db->table('view_news_common_info')->where('news_id', $newsId)
            ->whereIn('news_status', self::PUBLIC_STATUSES)->exists();
        if (!$isPublic) return $this->notFound('Published news was not found.');

        $media = $db->table('news_image_info')->where('news_id', $newsId)->orderBy('section_no')
            ->get(['section_no', 'media_type', 'img_path', 'video_link', 'caption', 'is_cover'])
            ->map(fn ($item) => [
                'section_no' => (int) $item->section_no,
                'media_type' => (int) $item->media_type,
                'media_type_label' => (int) $item->media_type === 1 ? 'image' : 'video',
                'image_url' => $this->assetUrl($item->img_path),
                'video_link' => $item->video_link !== '' ? $item->video_link : null,
                'caption' => $item->caption,
                'is_cover' => (bool) $item->is_cover,
            ])->values();

        return $this->json(['data' => $media, 'meta' => ['news_id' => $newsId, 'total' => $media->count()]]);
    }

    private function listing(Request $request, ?int $status = null, ?int $typeId = null, ?int $categoryId = null, ?int $reporterId = null, ?object $reporter = null): JsonResponse
    {
        $perPage = $request->query('per_page', $request->query('limit', config('portal_api.default_per_page', 50)));
        $page = $request->query('page', 1);
        if (!is_numeric($perPage) || (int) $perPage < 1 || !is_numeric($page) || (int) $page < 1) {
            return $this->error('invalid_pagination', 'per_page/limit and page must be positive integers.', 422);
        }
        $perPage = min((int) $perPage, (int) config('portal_api.max_per_page', 200));
        $page = (int) $page;

        if ($status === null && $request->query('status') !== null) {
            $status = $this->statusId((string) $request->query('status'));
            if ($status === null) return $this->error('invalid_status', 'Use a configured public status ID or name.', 422);
            if (!in_array($status, self::PUBLIC_STATUSES, true)) {
                return $this->error('status_not_public', 'Inactive and draft news are not available through the public API.', 422);
            }
        }
        if ($typeId === null && $request->query('type') !== null) {
            $typeId = $this->typeId((string) $request->query('type'));
            if ($typeId === null) return $this->error('invalid_type', 'Use a news type ID or slug such as normal, photo, or video.', 422);
        }
        if ($categoryId === null && $request->query('category_id') !== null) {
            $rawCategory = $request->query('category_id');
            if (!is_numeric($rawCategory) || (int) $rawCategory < 1) return $this->error('invalid_category', 'category_id must be a positive integer.', 422);
            $categoryId = (int) $rawCategory;
        }
        $afterId = $request->query('after_id');
        if ($afterId !== null && (!ctype_digit((string) $afterId) || (int) $afterId < 1)) {
            return $this->error('invalid_cursor', 'after_id must be a positive news ID.', 422);
        }

        $query = DB::connection('tenant')->table('view_news_common_info')
            ->whereIn('news_status', self::PUBLIC_STATUSES);
        if ($status !== null) $query->where('news_status', $status);
        if ($typeId !== null) $query->where('news_type', $typeId);
        if ($categoryId !== null) {
            $category = DB::connection('tenant')->table('categories')->where('id', $categoryId)->first(['id', 'level']);
            if (!$category) return $this->notFound('Category was not found.');
            $categoryIds = [$categoryId];
            $children = DB::connection('tenant')->table('categories')->where('parent_id', $categoryId)->pluck('id')->all();
            $categoryIds = array_merge($categoryIds, $children);
            if ($children) $categoryIds = array_merge($categoryIds, DB::connection('tenant')->table('categories')->whereIn('parent_id', $children)->pluck('id')->all());
            $query->where(function ($where) use ($categoryIds) {
                $where->whereIn('cat_id', $categoryIds)->orWhereIn('cat_child_1', $categoryIds)->orWhereIn('cat_child_2', $categoryIds);
            });
        }
        if ($reporterId !== null) {
            $query->whereExists(function ($subquery) use ($reporterId) {
                $subquery->selectRaw('1')->from('news_writer_info as reporter_news')
                    ->whereColumn('reporter_news.news_id', 'view_news_common_info.news_id')
                    ->where('reporter_news.writer_type', 1)
                    ->where('reporter_news.author_ids', (string) $reporterId);
            });
        }
        if ($afterId !== null) {
            $cursor = DB::connection('tenant')->table('view_news_common_info')
                ->where('news_id', (int) $afterId)
                ->whereIn('news_status', self::PUBLIC_STATUSES)
                ->first(['news_id', 'news_pub_date', 'news_pub_time']);
            if (!$cursor) return $this->notFound('The scroll cursor news was not found.');

            $cursorTime = (string) ($cursor->news_pub_time ?? '');
            $query->where(function ($older) use ($cursor, $cursorTime) {
                $older->where('news_pub_date', '<', $cursor->news_pub_date)
                    ->orWhere(function ($sameDate) use ($cursor, $cursorTime) {
                        $sameDate->where('news_pub_date', '=', $cursor->news_pub_date)
                            ->where(function ($sameDay) use ($cursor, $cursorTime) {
                                if ($cursorTime !== '') {
                                    $sameDay->where('news_pub_time', '<', $cursorTime)
                                        ->orWhere(function ($sameTime) use ($cursor, $cursorTime) {
                                            $sameTime->where('news_pub_time', '=', $cursorTime)
                                                ->where('news_id', '<', $cursor->news_id);
                                        });
                                } else {
                                    $sameDay->where(function ($nullTime) use ($cursor) {
                                        $nullTime->whereNull('news_pub_time')->where('news_id', '<', $cursor->news_id);
                                    });
                                }
                            });
                    });
            });
        }

        $total = (clone $query)->count();
        $rows = $query->select(self::LIST_FIELDS)
            ->orderByDesc('news_pub_date')->orderByDesc('news_pub_time')->orderByDesc('news_id')
            ->offset(($page - 1) * $perPage)->limit($perPage)->get()
            ->map(function ($news) {
                $news->published_at = trim((string) $news->news_pub_date . ' ' . (string) $news->news_pub_time);
                $news->news_status_label = config('news.status')[(int) $news->news_status] ?? 'Unknown';
                $news->cover_img_url = $this->assetUrl($news->cover_img);
                return $news;
            });

        return $this->json([
            'data' => $rows,
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => max(1, (int) ceil($total / $perPage)),
                ...($reporter ? ['reporter' => $this->reporterMetadata(
                    $reporter,
                    DB::connection('tenant')->table('app_config')->where('id', 1)
                        ->first(['web_title', 'web_keyword', 'web_description', 'default_meta_image_path', 'brand_logo_path'])
                )] : []),
            ],
        ]);
    }

    private function reporterMetadata(object $reporter, ?object $portalMeta): array
    {
        $title = trim((string) ($reporter->meta_title ?? ''));
        $description = trim((string) ($reporter->meta_description ?? ''));
        $keywords = trim((string) ($reporter->meta_keywords ?? ''));
        $imagePath = trim((string) ($reporter->meta_image_path ?? ''));

        if ($title === '') {
            // Own title -> "Reporter name | Portal title" so every reporter page gets a different title.
            $name = trim((string) $reporter->name);
            $portalTitle = trim((string) ($portalMeta->web_title ?? ''));
            $title = $name !== '' ? ($portalTitle !== '' ? $name . ' | ' . $portalTitle : $name) : $portalTitle;
        }
        if ($description === '') $description = trim((string) ($portalMeta->web_description ?? ''));
        if ($keywords === '') $keywords = trim((string) ($portalMeta->web_keyword ?? ''));
        if ($imagePath === '') $imagePath = trim((string) ($portalMeta->default_meta_image_path ?? ''));
        if ($imagePath === '') $imagePath = trim((string) ($portalMeta->brand_logo_path ?? ''));

        return [
            'id' => (int) $reporter->id,
            'name' => $reporter->name,
            'meta_title' => $title,
            'meta_description' => $description,
            'meta_keywords' => $keywords,
            'meta_image_url' => $this->assetUrl($imagePath),
        ];
    }

    private function statusId(string $status): ?int
    {
        if (ctype_digit($status)) {
            $id = (int) $status;
            return array_key_exists($id, config('news.status')) ? $id : null;
        }

        $slug = strtolower(trim(str_replace('_', '-', $status)));
        foreach (config('news.status') as $id => $label) {
            $labelSlug = strtolower(str_replace(' ', '-', $label));
            if ($slug === $labelSlug || $slug === preg_replace('/-news$/', '', $labelSlug)) return (int) $id;
        }
        return null;
    }

    private function typeId(string $type): ?int
    {
        $query = DB::connection('tenant')->table('news_type_info')->where('type_status', 1);
        if (ctype_digit($type)) return $query->where('news_type_id', (int) $type)->value('news_type_id') !== null ? (int) $type : null;
        $row = $query->where(function ($where) use ($type) {
            $where->whereRaw('LOWER(slug_name) = ?', [strtolower($type)])
                ->orWhereRaw('LOWER(type_name) = ?', [strtolower($type)]);
        })->first(['news_type_id']);
        return $row ? (int) $row->news_type_id : null;
    }

    /** HTML-free, single-spaced, length-limited text for meta descriptions. */
    private function plainText(?string $html, int $limit): string
    {
        $text = html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        return mb_strlen($text) > $limit ? rtrim(mb_substr($text, 0, $limit - 1)) . '…' : $text;
    }

    private function assetUrl(?string $path): ?string
    {
        if (!$path) return null;
        return preg_match('~^https?://~i', $path) ? $path : url('/' . ltrim($path, '/\\'));
    }

    private function json(array $payload, int $status = 200): JsonResponse
    {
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
