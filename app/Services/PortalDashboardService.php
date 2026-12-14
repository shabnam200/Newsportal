<?php

namespace App\Services;

use App\Models\Portal;
use Carbon\Carbon;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Numbers and lists for the portal dashboard, taken from the portal's own (tenant) database.
 *
 * The dashboard follows the portal modules: News (entry, management, requests), Basic Setup (categories,
 * site settings), Reporters, User Management and Ad Management.
 *
 *  - Owner and Editor see the whole portal.
 *  - Desk Reporter / Reporter / Opinion Writer see only the stories they published themselves,
 *    plus the modules their role may open (same rules as the sidebar).
 *
 * Every block is read on its own and falls back to zero / empty, so a table that has not been migrated yet
 * (for example `news_requests`) can never break the dashboard page.
 */
class PortalDashboardService
{
    /** news_status values that mean "live on the site" (see config/news.php). */
    private const PUBLISHED = [1, 2, 3, 5, 6];
    private const STATUS_INACTIVE = 0;
    private const STATUS_DRAFT = 7;

    private const TREND_DAYS = 14;

    public function build(Portal $portal, ?object $portalUser = null, ?ConnectionInterface $db = null): array
    {
        $db ??= DB::connection('tenant');

        $type = $portalUser ? (int) $portalUser->user_type : null;
        $limited = $portalUser !== null && $type !== PortalUserService::ROLE_EDITOR;
        $canReview = $portalUser === null
            || in_array($type, [PortalUserService::ROLE_EDITOR, PortalUserService::ROLE_DESK_REPORTER], true);
        $ownId = $limited ? (int) $portalUser->id : null;

        $news = $this->newsNumbers($db, $ownId);

        return [
            'portalName' => (string) $portal->portal_name,
            'userName' => (string) ($portalUser->user_full_name ?? $portal->editor_name ?? $portal->portal_name),
            'roleLabel' => $portalUser ? PortalUserService::roleLabel($type) : 'Owner',
            'today' => Carbon::now()->format('l, d F Y'),
            'scope' => $limited ? 'own' : 'all',
            'limited' => $limited,
            'canReview' => $canReview,
            'news' => $news,
            'trend' => $this->trend($db, $ownId),
            'requests' => $this->requests($db, $canReview, $limited ? $ownId : null),
            'categories' => $limited ? null : $this->categories($db),
            'reporters' => $limited ? null : $this->reporters($db),
            'users' => $limited ? null : $this->users($db),
            'ads' => $limited ? null : $this->ads($db),
            'recent' => $this->recent($db, $ownId, $limited),
            'modules' => $this->modules($portalUser, $limited, $canReview),
        ];
    }

    // ------------------------------------------------------------------ News

    private function newsNumbers(ConnectionInterface $db, ?int $ownId): array
    {
        $labels = (array) config('news.status', []);
        $counts = $this->safe(fn () => $this->newsQuery($db, $ownId)
            ->selectRaw('n.news_status as status, COUNT(*) as c')->groupBy('n.news_status')
            ->pluck('c', 'status')->map(fn ($v) => (int) $v)->all(), []);

        $statuses = [];
        foreach ($labels as $key => $label) {
            $statuses[] = ['key' => (int) $key, 'label' => $label, 'count' => (int) ($counts[$key] ?? 0)];
        }

        $published = 0;
        foreach (self::PUBLISHED as $s) {
            $published += (int) ($counts[$s] ?? 0);
        }

        $today = Carbon::today();
        $todayCount = $this->safe(fn () => (int) $this->newsQuery($db, $ownId)
            ->where('n.news_pub_date', $today->toDateString())->count(), 0);
        $monthCount = $this->safe(fn () => (int) $this->newsQuery($db, $ownId)
            ->whereBetween('n.news_pub_date', [$today->copy()->startOfMonth()->toDateString(), $today->copy()->endOfMonth()->toDateString()])
            ->count(), 0);

        return [
            'total' => (int) array_sum($counts),
            'published' => $published,
            'draft' => (int) ($counts[self::STATUS_DRAFT] ?? 0),
            'inactive' => (int) ($counts[self::STATUS_INACTIVE] ?? 0),
            'today' => $todayCount,
            'month' => $monthCount,
            'statuses' => $statuses,
        ];
    }

    /** News published per day for the last TREND_DAYS days (days without news are 0). */
    private function trend(ConnectionInterface $db, ?int $ownId): array
    {
        $end = Carbon::today();
        $start = $end->copy()->subDays(self::TREND_DAYS - 1);

        $rows = $this->safe(fn () => $this->newsQuery($db, $ownId)
            ->whereBetween('n.news_pub_date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw('n.news_pub_date as d, COUNT(*) as c')->groupBy('n.news_pub_date')
            ->pluck('c', 'd')->all(), []);

        $days = [];
        for ($i = 0; $i < self::TREND_DAYS; $i++) {
            $day = $start->copy()->addDays($i);
            $key = $day->toDateString();
            $days[] = [
                'date' => $key,
                'label' => $day->format('d M'),
                'short' => $day->format('j'),
                'count' => (int) ($rows[$key] ?? 0),
            ];
        }

        return $days;
    }

    private function recent(ConnectionInterface $db, ?int $ownId, bool $limited): array
    {
        $labels = (array) config('news.status', []);
        $frontend = rtrim((string) config('news.frontend_url'), '/');

        return $this->safe(fn () => $this->newsQuery($db, $ownId)
            ->leftJoin('categories as c', 'c.id', '=', 'n.cat_id')
            ->orderByDesc('n.news_pub_date')->orderByDesc('n.news_pub_time')->orderByDesc('n.news_id')
            ->limit(8)
            ->get(['n.news_id', 'n.news_headline', 'n.news_reporter', 'n.news_status', 'n.news_pub_date', 'n.news_pub_time', 'c.name as category_name'])
            ->map(fn ($row) => [
                'id' => (int) $row->news_id,
                'headline' => (string) $row->news_headline,
                'reporter' => (string) $row->news_reporter,
                'category' => $row->category_name,
                'status' => (int) $row->news_status,
                'statusLabel' => $labels[(int) $row->news_status] ?? 'Unknown',
                'published' => trim($row->news_pub_date . ' ' . substr((string) $row->news_pub_time, 0, 5)),
                'editUrl' => $limited ? null : route('news.edit', $row->news_id),
                'viewUrl' => $frontend . '/news?' . http_build_query(['id' => $row->news_id]),
            ])->values()->all(), []);
    }

    // -------------------------------------------------------------- Requests

    /**
     * Approval queue. Editors / Desk Reporters see how many stories wait for review;
     * a Reporter / Opinion Writer sees how their own submissions are doing.
     */
    private function requests(ConnectionInterface $db, bool $canReview, ?int $ownId): array
    {
        $pending = $canReview
            ? $this->safe(fn () => (int) $db->table('news_requests')->where('status', 'pending')->count(), 0)
            : null;

        $mine = null;
        if ($ownId !== null) {
            $rows = $this->safe(fn () => $db->table('news_requests')->where('submitted_by', $ownId)
                ->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status')->all(), []);
            $mine = [
                'pending' => (int) ($rows['pending'] ?? 0),
                'approved' => (int) ($rows['approved'] ?? 0),
                'rejected' => (int) ($rows['rejected'] ?? 0),
            ];
        }

        return ['pending' => $pending, 'mine' => $mine];
    }

    // ------------------------------------------------- Basic setup / Reporters

    private function categories(ConnectionInterface $db): array
    {
        $total = $this->safe(fn () => (int) $db->table('categories')->count(), 0);
        $active = $this->safe(fn () => (int) $db->table('categories')->where('status', 1)->count(), 0);

        $top = $this->safe(fn () => $db->table('news_common_info as n')
            ->join('categories as c', 'c.id', '=', 'n.cat_id')
            ->selectRaw('c.id, c.name, COUNT(*) as total')->groupBy('c.id', 'c.name')
            ->orderByDesc('total')->limit(6)->get()
            ->map(fn ($r) => ['name' => (string) $r->name, 'count' => (int) $r->total])->values()->all(), []);

        return ['total' => $total, 'active' => $active, 'top' => $top];
    }

    private function reporters(ConnectionInterface $db): array
    {
        $total = $this->safe(fn () => (int) $db->table('reporters')->count(), 0);

        $top = $this->safe(fn () => $db->table('news_common_info as n')
            ->join('reporters as r', 'r.id', '=', 'n.author_id')
            ->selectRaw('r.id, r.name, COUNT(*) as total')->groupBy('r.id', 'r.name')
            ->orderByDesc('total')->limit(5)->get()
            ->map(fn ($r) => ['name' => (string) $r->name, 'count' => (int) $r->total])->values()->all(), []);

        return ['total' => $total, 'top' => $top];
    }

    // ------------------------------------------------------- User management

    /** Active users per editorial role (Editor, Desk Reporter, Reporter, Opinion Writer). */
    private function users(ConnectionInterface $db): array
    {
        $counts = $this->safe(fn () => $db->table('users')
            ->whereIn('user_type', PortalUserService::profileRoleIds())
            ->where('activated', 1)->where('banned', 0)
            ->selectRaw('user_type, COUNT(*) as c')->groupBy('user_type')
            ->pluck('c', 'user_type')->all(), []);

        $roles = [];
        foreach (PortalUserService::PROFILE_ROLES as $slug => [$id, , $plural]) {
            $roles[] = [
                'label' => $plural,
                'count' => (int) ($counts[$id] ?? 0),
                'url' => route('user-management.index', $slug),
            ];
        }

        return $roles;
    }

    // ----------------------------------------------------------------- Ads

    private function ads(ConnectionInterface $db): array
    {
        $today = Carbon::today()->toDateString();
        $soon = Carbon::today()->addDays(7)->toDateString();

        $count = fn (callable $filter) => $this->safe(function () use ($db, $filter) {
            $query = $db->table('ad_info');
            $filter($query);

            return (int) $query->count();
        }, 0);

        return [
            'total' => $count(fn ($q) => $q),
            'active' => $count(fn ($q) => $q->where('ad_status', 1)->where('ad_start_date', '<=', $today)->where('ad_end_date', '>=', $today)),
            'expiring' => $count(fn ($q) => $q->where('ad_status', 1)->whereBetween('ad_end_date', [$today, $soon])),
            'expired' => $count(fn ($q) => $q->where('ad_end_date', '<', $today)),
        ];
    }

    // ------------------------------------------------------- Module shortcuts

    /**
     * One card per portal module, limited to what this user may open (same rules as the sidebar).
     */
    private function modules(?object $portalUser, bool $limited, bool $canReview): array
    {
        $modules = [];

        $newsLinks = [['label' => 'Add news', 'url' => route('news.create'), 'primary' => true]];
        if (!$limited) {
            $newsLinks[] = ['label' => 'Manage news', 'url' => route('news.index')];
        }
        if ($canReview) {
            $newsLinks[] = ['label' => 'News requests', 'url' => route('news-requests.index')];
        }
        $modules[] = [
            'key' => 'news',
            'title' => 'News',
            'icon' => 'file-text',
            'text' => $limited ? 'Write your stories and follow what you have published.' : 'Write, publish and review every story of the portal.',
            'links' => $newsLinks,
        ];

        if (!$limited) {
            $modules[] = [
                'key' => 'setup',
                'title' => 'Basic Setup',
                'icon' => 'settings',
                'text' => 'Category tree, logo, banner and the look of the public site.',
                'links' => [
                    ['label' => 'Categories', 'url' => route('categories.index'), 'primary' => true],
                    ['label' => 'Site settings', 'url' => route('site-settings.edit')],
                ],
            ];
            $modules[] = [
                'key' => 'reporters',
                'title' => 'Reporters',
                'icon' => 'users',
                'text' => 'The names that appear as the author of a story.',
                'links' => [['label' => 'Open reporters', 'url' => route('reporters.index'), 'primary' => true]],
            ];
        }

        $slugs = $portalUser
            ? PortalUserService::assignableRoleSlugs((int) $portalUser->user_type)
            : array_keys(PortalUserService::PROFILE_ROLES);
        if ($slugs !== []) {
            $links = [];
            foreach ($slugs as $i => $slug) {
                $links[] = [
                    'label' => PortalUserService::PROFILE_ROLES[$slug][2],
                    'url' => route('user-management.index', $slug),
                    'primary' => $i === 0,
                ];
            }
            $modules[] = [
                'key' => 'users',
                'title' => 'User Management',
                'icon' => 'user-check',
                'text' => 'Editors, desk reporters, reporters and opinion writers.',
                'links' => $links,
            ];
        }

        if (!$limited) {
            $modules[] = [
                'key' => 'ads',
                'title' => 'Ad Management',
                'icon' => 'dollar-sign',
                'text' => 'Banner ads, their pages, positions and running dates.',
                'links' => [['label' => 'Open ads', 'url' => route('ads.index'), 'primary' => true]],
            ];
        }

        return $modules;
    }

    // --------------------------------------------------------------- helpers

    /** news_common_info as `n`, narrowed to one publisher's stories when $ownId is given. */
    private function newsQuery(ConnectionInterface $db, ?int $ownId)
    {
        return $db->table('news_common_info as n')
            ->when($ownId !== null, fn ($q) => $q->where('n.news_publisher', $ownId));
    }

    private function safe(callable $read, mixed $fallback): mixed
    {
        try {
            return $read();
        } catch (Throwable $e) {
            report($e);

            return $fallback;
        }
    }
}
