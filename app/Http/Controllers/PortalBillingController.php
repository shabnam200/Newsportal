<?php

namespace App\Http\Controllers;

use App\Models\Admin;
use App\Models\GraceRequest;
use App\Models\Package;
use App\Models\Portal;
use App\Models\PortalSupportSession;
use App\Models\PurchaseRequest;
use App\Services\SubscriptionService;
use App\Services\TenantManager;
use App\Services\PortalUserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

/**
 * Portal-side subscription screens: the dashboard (with the "expiring soon" banner),
 * the grace-period request and the renew / purchase request. Requests are only
 * *requests*: an admin approves them from the admin panel.
 */
class PortalBillingController extends Controller
{
    public function dashboard(Request $request, SubscriptionService $subs)
    {
        $db = DB::connection('tenant');
        $portalUser = $request->attributes->get('portalUser');
        $role = $portalUser ? (int) $portalUser->user_type : null;
        $canManage = !$portalUser || in_array($role, [
            \App\Services\PortalUserService::ROLE_EDITOR,
        ], true);
        $newsCounts = $db->table('news_common_info')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('SUM(CASE WHEN news_status IN (1, 2, 3, 5, 6) THEN 1 ELSE 0 END) AS published')
            ->selectRaw('SUM(CASE WHEN news_status = 7 THEN 1 ELSE 0 END) AS drafts')
            ->first();
        $pendingRequests = Schema::connection('tenant')->hasTable('news_requests')
            ? (int) $db->table('news_requests')->where('status', 'pending')->count()
            : 0;
        $visitorsToday = Schema::connection('tenant')->hasTable('daily_visitor_info')
            ? (int) $db->table('daily_visitor_info')->where('day_date', now()->toDateString())->sum('day_visitor')
            : 0;
        $readers = Schema::connection('tenant')->hasTable('news_reader_info')
            ? (int) $db->table('news_reader_info')->sum('news_reader')
            : 0;
        $staff = (int) $db->table('users')->whereIn('user_type', [2, 4, 5, 6])->count();
        $categories = Schema::connection('tenant')->hasTable('categories')
            ? (int) $db->table('categories')->where('status', 1)->count()
            : 0;
        $recentNews = $db->table('news_common_info')
            ->leftJoin('categories', 'categories.id', '=', 'news_common_info.cat_id')
            ->orderByDesc('news_pub_date')->orderByDesc('news_pub_time')->orderByDesc('news_id')
            ->limit(6)
            ->get(['news_id', 'news_headline', 'news_status', 'news_pub_date', 'news_pub_time', 'categories.name as category_name'])
            ->map(fn ($item) => [
                'id' => (int) $item->news_id,
                'headline' => $item->news_headline,
                'status' => (int) $item->news_status,
                'statusLabel' => config('news.status')[(int) $item->news_status] ?? 'Unknown',
                'category' => $item->category_name ?: 'Uncategorized',
                'publishedAt' => trim((string) $item->news_pub_date . ' ' . substr((string) $item->news_pub_time, 0, 5)),
            ]);

        $charts = $this->dashboardCharts($db);

        return Inertia::render('Portal/Dashboard', [
            'charts' => $charts,
            'stats' => [
                'totalNews' => (int) ($newsCounts->total ?? 0),
                'publishedNews' => (int) ($newsCounts->published ?? 0),
                'draftNews' => (int) ($newsCounts->drafts ?? 0),
                'pendingRequests' => $pendingRequests,
                'visitorsToday' => $visitorsToday,
                'readers' => $readers,
                'staff' => $staff,
                'categories' => $categories,
            ],
            'recentNews' => $recentNews,
            'links' => [
                'createNews' => route('news.create'),
                'news' => $canManage ? route('news.index') : null,
                'requests' => $role === \App\Services\PortalUserService::ROLE_DESK_REPORTER || $canManage ? route('news-requests.index') : null,
                'categories' => $canManage ? route('categories.index') : null,
                'users' => $canManage ? route('user-management.home') : null,
            ],
        ])
            ->rootView('dashboard')
            ->withViewData([...$this->dashboardViewData($request, $subs), 'module' => 'dashboard']);
    }

    /** Graph data for the dashboard: last 14 days of news and visitors, news per category and per status. */
    private function dashboardCharts($db): array
    {
        $safe = function (callable $read, mixed $fallback) {
            try {
                return $read();
            } catch (\Throwable $e) {
                report($e);

                return $fallback;
            }
        };

        $end = now()->startOfDay();
        $start = $end->copy()->subDays(13);
        $range = [$start->toDateString(), $end->toDateString()];

        $postsByDay = $safe(fn () => $db->table('news_common_info')
            ->whereBetween('news_pub_date', $range)
            ->selectRaw('news_pub_date as d, COUNT(*) as c')->groupBy('news_pub_date')
            ->pluck('c', 'd')->all(), []);

        $visitorsByDay = $safe(fn () => Schema::connection('tenant')->hasTable('daily_visitor_info')
            ? $db->table('daily_visitor_info')
                ->whereBetween('day_date', $range)
                ->selectRaw('day_date as d, SUM(day_visitor) as c')->groupBy('day_date')
                ->pluck('c', 'd')->all()
            : [], []);

        $posts = [];
        $visitors = [];
        for ($i = 0; $i < 14; $i++) {
            $day = $start->copy()->addDays($i);
            $key = $day->toDateString();
            $posts[] = ['label' => $day->format('d M'), 'count' => (int) ($postsByDay[$key] ?? 0)];
            $visitors[] = ['label' => $day->format('d M'), 'count' => (int) ($visitorsByDay[$key] ?? 0)];
        }

        $categories = $safe(fn () => $db->table('news_common_info as n')
            ->join('categories as c', 'c.id', '=', 'n.cat_id')
            ->selectRaw('c.name, COUNT(*) as total')->groupBy('c.id', 'c.name')
            ->orderByDesc('total')->limit(6)->get()
            ->map(fn ($r) => ['name' => (string) $r->name, 'count' => (int) $r->total])->values()->all(), []);

        $labels = (array) config('news.status', []);
        $statusCounts = $safe(fn () => $db->table('news_common_info')
            ->selectRaw('news_status as s, COUNT(*) as c')->groupBy('news_status')
            ->pluck('c', 's')->all(), []);
        $statuses = [];
        foreach ($labels as $key => $label) {
            $count = (int) ($statusCounts[$key] ?? 0);
            if ($count > 0) {
                $statuses[] = ['label' => $label, 'count' => $count];
            }
        }

        return [
            'posts' => $posts,
            'visitors' => $visitors,
            'categories' => $categories,
            'statuses' => $statuses,
        ];
    }

    /** Data shared by the portal dashboard and the legacy module pages hosted in its shell. */
    public function dashboardViewData(Request $request, SubscriptionService $subs): array
    {
        /** @var Portal $portal */
        $portal = $request->attributes->get('portal');
        $portalUser = $request->attributes->get('portalUser');
        $imagePath = $portalUser->user_image_path ?? null;
        if (!$portalUser && Schema::connection('tenant')->hasColumn('users', 'user_image_path')) {
            $imagePath = DB::connection('tenant')->table('users')
                ->where('user_type', PortalUserService::TYPE_OWNER)->value('user_image_path');
        }

        $activeSupportSession = PortalSupportSession::where('portal_id', $portal->id)
            ->whereNull('ended_at')
            ->where('last_activity_at', '>=', now()->subMinutes(30))
            ->latest('started_at')
            ->first();

        return [
            'billing' => $this->panel($portal, $subs),
            'activeSupportSession' => $activeSupportSession,
            'inertiaPage' => true,
            'portalFaviconUrl' => $this->portalFaviconUrl(),
            'portalProfileImageUrl' => $imagePath ? url('/image/' . ltrim($imagePath, '/\\')) . '?size=200' : null,
        ];
    }

    public function renderAdminSupportDashboard(
        Portal $portal,
        Admin $admin,
        PortalSupportSession $supportSession,
        SubscriptionService $subs
    ) {
        TenantManager::connect($portal);
        $billing = $this->panel($portal, $subs);

        $viewData = [
            'billing' => $billing,
            'currentPortal' => $portal,
            'subscriptionInfo' => $billing['info'],
            'adminSupport' => true,
            'supportAdmin' => $admin,
            'adminSupportSession' => $supportSession,
            'activeSupportSession' => null,
            'inertiaPage' => true,
            'portalFaviconUrl' => $this->portalFaviconUrl(),
        ];

        return Inertia::render('Portal/DashboardHost', ['mode' => 'admin-support'])
            ->rootView('dashboard')
            ->withViewData($viewData);
    }

    public function requestGrace(Request $request, SubscriptionService $subs)
    {
        $portal = $request->attributes->get('portal');
        $info = $subs->info($portal);

        if (!$info['subscription'] || !in_array($info['state'], ['active', 'grace'], true)) {
            return $this->fail('until_date', 'No running subscription found.');
        }

        // The grace period can only be asked for in the last N days of the paid period (or once it is overdue).
        if ($info['state'] === 'active' && $info['days_left'] > $info['window_days']) {
            return $this->fail('until_date', "You can request a grace period only during the last {$info['window_days']} day(s) of your subscription.");
        }

        if ($portal->graceRequests()->where('status', 'pending')->exists()) {
            return $this->fail('until_date', 'You already have a grace period request waiting for approval.');
        }

        $min = $info['grace_ends_at']->copy()->addDay();
        $max = $info['subscription']->ends_at->copy()->addDays((int) config('billing.max_grace_days'));

        if ($min->gt($max)) {
            return $this->fail('until_date', 'The maximum grace period is already in place for this subscription.');
        }

        $data = $request->validate([
            'until_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:' . $min->toDateString(), 'before_or_equal:' . $max->toDateString()],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'until_date.after_or_equal' => 'Choose a date after ' . $min->format('d M Y') . ' (your current grace ends ' . $info['grace_ends_at']->format('d M Y') . ').',
            'until_date.before_or_equal' => 'The latest date you can request is ' . $max->format('d M Y') . '.',
        ]);

        GraceRequest::create([
            'portal_id' => $portal->id,
            'until_date' => $data['until_date'],
            'reason' => $data['reason'] ?? null,
            'status' => 'pending',
        ]);

        return $this->requestSuccess(
            $request,
            'Grace period request sent. You will be able to keep using the portal once the administrator approves it.'
        );
    }

    public function requestPurchase(Request $request, SubscriptionService $subs)
    {
        $portal = $request->attributes->get('portal');

        $data = $request->validate([
            'package_id' => ['required', 'integer'],
            'months' => ['required', 'integer', 'min:1', 'max:60'],
            'method' => ['required', 'in:' . implode(',', array_keys(config('billing.methods')))],
            'trx_id' => ['nullable', 'string', 'max:100', 'required_unless:method,cash'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'package_id.required' => 'Please choose a plan.',
            'trx_id.required_unless' => 'Enter the transaction ID of your payment.',
        ]);

        if ($portal->purchaseRequests()->where('status', 'pending')->exists()) {
            return $this->fail('package_id', 'You already have a renewal request waiting for approval.');
        }

        $package = Package::where('active', true)->where('is_trial', false)->find($data['package_id']);

        if (!$package) {
            return $this->fail('package_id', 'This plan is not available.');
        }

        $quote = $subs->quote($portal, $package);
        $min = max(1, $quote['due']);
        $max = $quote['remaining'];
        $months = (int) $data['months'];

        if ($months < $min || $months > $max) {
            return $this->fail('months', "For this plan you can pay between {$min} and {$max} month(s).");
        }

        $extras = $subs->extrasBreakdown($portal);
        $amount = round($quote['price'] * $months + $extras['one_time'] + $extras['cycle'] * $months, 2);

        PurchaseRequest::create([
            'portal_id' => $portal->id,
            'package_id' => $package->id,
            'months' => $months,
            'amount' => $amount,
            'method' => $data['method'],
            'trx_id' => $data['trx_id'] ?? null,
            'note' => $data['note'] ?? null,
            'status' => 'pending',
        ]);

        return $this->requestSuccess(
            $request,
            'Renewal request sent. Your plan is extended as soon as the administrator confirms your payment.'
        );
    }

    private function requestSuccess(Request $request, string $message)
    {
        $supportSession = $request->attributes->get('admin_support_session');
        if ($supportSession instanceof PortalSupportSession) {
            return redirect()->route('admin.support.show', $supportSession)->with('billing_success', $message);
        }

        return redirect()->route('dashboard')->with('billing_success', $message);
    }

    private function fail(string $field, string $message)
    {
        return back()->withInput()->withErrors([$field => $message]);
    }

    /** Everything the dashboard banner + the two popups need. */
    private function panel(Portal $portal, SubscriptionService $subs): array
    {
        $info = $subs->info($portal);
        $sub = $info['subscription'];

        $showBanner = false;
        $message = null;
        if ($sub) {
            if ($info['state'] === 'grace') {
                $showBanner = true;
                $message = "Your grace period ends in {$info['grace_days_left']} day(s). After that, access stops.";
            } elseif ($info['state'] === 'active' && $info['days_left'] <= $info['window_days']) {
                $showBanner = true;
                $message = $info['days_left'] <= 1
                    ? 'Your subscription will expire today.'
                    : "Your subscription will expire in {$info['days_left']} day(s).";
            }
        }

        // Grace option: only inside the package's window (last N days, or already overdue).
        $grace = ['can_request' => false, 'min' => null, 'max' => null];
        if ($sub && in_array($info['state'], ['active', 'grace'], true)) {
            $min = $info['grace_ends_at']->copy()->addDay();
            $max = $sub->ends_at->copy()->addDays((int) config('billing.max_grace_days'));
            $inWindow = $info['state'] === 'grace' || $info['days_left'] <= $info['window_days'];
            $grace = ['can_request' => $inWindow && $min->lte($max), 'min' => $min, 'max' => $max];
        }

        $extras = $subs->extrasBreakdown($portal);

        $packages = Package::where('active', true)->where('is_trial', false)->orderBy('price')->get()
            ->map(function (Package $p) use ($portal, $subs) {
                $q = $subs->quote($portal, $p);

                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'term_months' => $p->term_months,
                    'price' => $q['price'],
                    'min_months' => max(1, $q['due']),
                    'max_months' => $q['remaining'],
                    'due' => $q['due'],
                ];
            });

        return [
            'info' => $info,
            'banner' => ['show' => $showBanner, 'message' => $message, 'is_grace' => $info['state'] === 'grace'],
            'grace' => $grace,
            'packages' => $packages,
            'extras' => $extras,
            'pendingGrace' => $portal->graceRequests()->where('status', 'pending')->latest()->first(),
            'lastGrace' => $portal->graceRequests()->where('status', '!=', 'pending')->latest('decided_at')->first(),
            'pendingPurchase' => $portal->purchaseRequests()->with('package')->where('status', 'pending')->latest()->first(),
            'lastPurchase' => $portal->purchaseRequests()->with('package')->where('status', '!=', 'pending')->latest('decided_at')->first(),
        ];
    }

    private function portalFaviconUrl(): ?string
    {
        $path = DB::connection('tenant')->table('app_config')->where('id', 1)->value('favicon_path');

        return $path ? url('/' . ltrim($path, '/\\')) : null;
    }
}
