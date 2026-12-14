<?php

namespace App\Http\Controllers;

use App\Services\PortalUserService;
use App\Services\SubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class NewsRequestController extends Controller
{
    public function count(Request $request): JsonResponse
    {
        $this->ensureReviewer($request);

        $count = Schema::connection('tenant')->hasTable('news_requests')
            ? DB::connection('tenant')->table('news_requests')->where('status', 'pending')->count()
            : 0;

        return response()->json(['count' => (int) $count]);
    }

    public function index(Request $request, PortalBillingController $billing, SubscriptionService $subs)
    {
        $this->ensureReviewer($request);
        $db = DB::connection('tenant');
        $cover = $db->table('news_image_info')->select('news_id')->selectRaw('MIN(img_path) AS img_path')
            ->where('is_cover', 1)->groupBy('news_id');

        $newsRequests = $db->table('news_requests as r')
            ->join('news_common_info as n', 'n.news_id', '=', 'r.news_id')
            ->leftJoin('news_info as i', 'i.news_id', '=', 'n.news_id')
            ->leftJoin('categories as c', 'c.id', '=', 'n.cat_id')
            ->leftJoin('news_type_info as t', 't.news_type_id', '=', 'n.news_type')
            ->leftJoin('users as submitter', 'submitter.id', '=', 'r.submitted_by')
            ->leftJoinSub($cover, 'cover', fn ($join) => $join->on('cover.news_id', '=', 'n.news_id'))
            ->where('r.status', 'pending')
            ->select([
                'r.id as request_id', 'r.created_at as requested_at', 'n.news_id', 'n.news_headline',
                'n.news_details_brief', 'n.news_reporter', 'n.news_pub_date', 'n.news_pub_time',
                'c.name as category_name', 't.type_name', 'i.news_sub_headline',
                'submitter.user_full_name as submitter_name', 'submitter.user_type as submitter_type',
                'cover.img_path as cover_path',
            ])
            ->orderBy('r.created_at')->orderBy('r.id')
            ->paginate(20)->withQueryString();

        $newsRequests->through(function ($item) {
            $item->cover_url = $item->cover_path ? $this->thumbnailUrl((string) $item->cover_path) : null;
            $item->approve_url = route('news-requests.approve', $item->request_id);
            $item->reject_url = route('news-requests.reject', $item->request_id);
            $item->submitter_role = PortalUserService::roleLabel((int) $item->submitter_type);
            $item->submitted_at = $item->requested_at;

            return $item;
        });

        return Inertia::render('Portal/NewsRequests', ['requests' => $newsRequests])
            ->rootView('dashboard')->withViewData([
                ...$billing->dashboardViewData($request, $subs),
                'module' => 'news-requests',
            ]);
    }

    public function approve(Request $request, int $id)
    {
        $this->review($request, $id, true);

        return back()->with('success', 'News request approved and published.');
    }

    public function reject(Request $request, int $id)
    {
        $this->review($request, $id, false);

        return back()->with('success', 'News request rejected. The story remains a draft.');
    }

    private function review(Request $request, int $id, bool $approve): void
    {
        $this->ensureReviewer($request);
        $db = DB::connection('tenant');
        $portalUser = $request->attributes->get('portalUser');
        $reviewerId = $portalUser
            ? (int) $portalUser->id
            : (int) ($db->table('users')->where('user_mobile', $request->attributes->get('portal')->editor_mobile)
                ->where('user_type', PortalUserService::TYPE_OWNER)->value('id') ?? 0);

        abort_unless($reviewerId > 0, 503, 'The reviewer account is not ready.');

        $db->transaction(function () use ($db, $id, $reviewerId, $approve) {
            $newsRequest = $db->table('news_requests')->where('id', $id)->lockForUpdate()->first();
            abort_unless($newsRequest && $newsRequest->status === 'pending', 404);

            $now = now($db->table('app_config')->value('time_zone') ?: 'Asia/Dhaka');
            $db->table('news_requests')->where('id', $id)->update([
                'status' => $approve ? 'approved' : 'rejected',
                'reviewed_by' => $reviewerId,
                'reviewed_at' => $now,
                'updated_at' => $now,
            ]);

            if ($approve) {
                $db->table('news_common_info')->where('news_id', $newsRequest->news_id)->update([
                    'news_status' => 5,
                    'news_approver' => $reviewerId,
                    'news_mod_date' => $now->toDateString(),
                    'news_mod_time' => $now->format('H:i:s'),
                ]);
            }
        });
    }

    private function thumbnailUrl(string $path): string
    {
        if (preg_match('~^https?://~i', $path)) return $path;

        return route('media.show', ['path' => ltrim($path, '/\\')]) . '?size=112';
    }

    private function ensureReviewer(Request $request): void
    {
        $portalUser = $request->attributes->get('portalUser');
        abort_unless(!$portalUser || in_array((int) $portalUser->user_type, [
            PortalUserService::ROLE_EDITOR,
            PortalUserService::ROLE_DESK_REPORTER,
        ], true), 403);
    }
}
