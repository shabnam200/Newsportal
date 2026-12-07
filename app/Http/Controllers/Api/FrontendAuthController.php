<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class FrontendAuthController extends Controller
{
    private const PUBLIC_STATUSES = [1, 2, 3, 5, 6];

    public function register(Request $request): JsonResponse
    {
        if ($limited = $this->throttle($request, 'register')) return $limited;

        $data = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'required_without:mobile', 'email:rfc', 'max:191'],
            'mobile' => ['nullable', 'required_without:email', 'string', 'max:40'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'max:255'],
        ])->validate();

        $db = DB::connection('tenant');
        $email = isset($data['email']) && $data['email'] !== '' ? mb_strtolower(trim($data['email'])) : null;
        $mobile = isset($data['mobile']) && $data['mobile'] !== '' ? trim($data['mobile']) : null;
        $errors = [];
        if ($email && $db->table('reader')->where('email', $email)->exists()) $errors['email'] = ['This email is already registered for this portal.'];
        if ($mobile && $db->table('reader')->where('mobile', $mobile)->exists()) $errors['mobile'] = ['This mobile number is already registered for this portal.'];
        if ($errors) return response()->json(['message' => 'The given data was invalid.', 'errors' => $errors], 422);

        [$user, $plainToken] = $db->transaction(function () use ($db, $data, $email, $mobile) {
            $now = now();
            $userId = $db->table('reader')->insertGetId([
                'name' => trim($data['name']), 'email' => $email, 'mobile' => $mobile,
                'password' => Hash::make($data['password']), 'status' => 1,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $user = $db->table('reader')->where('id', $userId)
                ->first(['id', 'name', 'email', 'mobile', 'email_verified_at', 'mobile_verified_at']);
            $token = $this->issueToken($db, (int) $userId);
            return [$user, $token];
        });

        return response()->json(['data' => ['user' => $user, 'token' => $plainToken, 'token_type' => 'Bearer', 'expires_at' => now()->addDays($this->tokenLifetimeDays())->toIso8601String()]], 201);
    }

    public function login(Request $request): JsonResponse
    {
        if ($limited = $this->throttle($request, 'login')) return $limited;

        $data = Validator::make($request->all(), [
            'identifier' => ['required', 'string', 'max:191'],
            'password' => ['required', 'string', 'max:255'],
        ])->validate();

        $identifier = trim($data['identifier']);
        $db = DB::connection('tenant');
        $query = $db->table('reader');
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $query->where('email', mb_strtolower($identifier));
        } else {
            $query->where('mobile', $identifier);
        }
        $user = $query->first();

        if (!$user || (int) $user->status !== 1 || !Hash::check($data['password'], $user->password)) {
            return response()->json(['error' => 'invalid_credentials', 'message' => 'The provided credentials are incorrect.'], 422);
        }

        $plainToken = $this->issueToken($db, (int) $user->id);
        unset($user->password, $user->status, $user->created_at, $user->updated_at);

        return response()->json(['data' => ['user' => $user, 'token' => $plainToken, 'token_type' => 'Bearer', 'expires_at' => now()->addDays($this->tokenLifetimeDays())->toIso8601String()]]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => ['user' => $request->attributes->get('frontend_user')]]);
    }

    public function logout(Request $request): JsonResponse
    {
        DB::connection('tenant')->table('reader_tokens')
            ->where('token_hash', $request->attributes->get('frontend_user_token_hash'))->delete();
        return response()->json(['message' => 'Logged out.']);
    }

    public function savedNews(Request $request): JsonResponse
    {
        $user = $request->attributes->get('frontend_user');
        $perPage = filter_var($request->query('per_page', 20), FILTER_VALIDATE_INT);
        $page = filter_var($request->query('page', 1), FILTER_VALIDATE_INT);
        if (!$perPage || !$page || $perPage < 1 || $page < 1) {
            return response()->json(['error' => 'invalid_pagination', 'message' => 'page and per_page must be positive integers.'], 422);
        }
        $perPage = min($perPage, 100);
        $db = DB::connection('tenant');
        $base = $db->table('saved_news as saved')->join('view_news_common_info as news', 'news.news_id', '=', 'saved.news_id')
            ->where('saved.user_id', $user->id)->whereIn('news.news_status', self::PUBLIC_STATUSES);
        $total = (clone $base)->count();
        $items = $base->orderByDesc('saved.created_at')->orderByDesc('news.news_id')
            ->offset(($page - 1) * $perPage)->limit($perPage)
            ->get(['news.news_id', 'news.news_headline', 'news.news_details_brief', 'news.news_slug', 'news.reporter_names',
                'news.category_name', 'news.news_pub_date', 'news.news_pub_time', 'news.news_status', 'news.news_type', 'news.cover_img', 'saved.created_at as saved_at'])
            ->map(function ($news) {
                $news->cover_img_url = $this->assetUrl($news->cover_img);
                $news->published_at = trim((string) $news->news_pub_date . ' ' . (string) $news->news_pub_time);
                return $news;
            });

        return response()->json(['data' => $items, 'meta' => [
            'page' => $page, 'per_page' => $perPage, 'total' => $total,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ]]);
    }

    public function saveNews(Request $request, int $newsId): JsonResponse
    {
        $user = $request->attributes->get('frontend_user');
        $db = DB::connection('tenant');
        $exists = $db->table('view_news_common_info')->where('news_id', $newsId)
            ->whereIn('news_status', self::PUBLIC_STATUSES)->exists();
        if (!$exists) return response()->json(['error' => 'not_found', 'message' => 'Published news was not found.'], 404);

        $db->table('saved_news')->insertOrIgnore(['user_id' => $user->id, 'news_id' => $newsId, 'created_at' => now()]);
        return response()->json(['message' => 'News saved.', 'data' => ['news_id' => $newsId, 'saved' => true]]);
    }

    public function savedNewsStatus(Request $request, int $newsId): JsonResponse
    {
        $user = $request->attributes->get('frontend_user');
        $saved = DB::connection('tenant')->table('saved_news')
            ->where('user_id', $user->id)->where('news_id', $newsId)->exists();
        return response()->json(['data' => ['news_id' => $newsId, 'saved' => $saved]]);
    }

    public function unsaveNews(Request $request, int $newsId): JsonResponse
    {
        $user = $request->attributes->get('frontend_user');
        DB::connection('tenant')->table('saved_news')->where('user_id', $user->id)->where('news_id', $newsId)->delete();
        return response()->json(['message' => 'News removed from saved list.', 'data' => ['news_id' => $newsId, 'saved' => false]]);
    }

    private function issueToken($db, int $userId): string
    {
        $plainToken = 'npu_' . Str::random(64);
        $db->table('reader_tokens')->insert([
            'user_id' => $userId,
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => now()->addDays($this->tokenLifetimeDays()),
            'created_at' => now(),
        ]);
        return $plainToken;
    }

    private function tokenLifetimeDays(): int
    {
        return max(1, (int) config('portal_api.frontend_token_lifetime_days', 30));
    }

    private function throttle(Request $request, string $action): ?JsonResponse
    {
        $portal = $request->attributes->get('portal');
        $key = 'frontend-auth:' . $action . ':' . ($portal->id ?? 'unknown') . ':' . $request->ip();
        $maxAttempts = 8;
        if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
            return response()->json(['error' => 'rate_limited', 'message' => 'Too many attempts. Try again later.'], 429,
                ['Retry-After' => (string) RateLimiter::availableIn($key)]);
        }
        RateLimiter::hit($key, 60);
        return null;
    }

    private function assetUrl(?string $path): ?string
    {
        if (!$path) return null;
        return preg_match('~^https?://~i', $path) ? $path : url('/' . ltrim($path, '/\\'));
    }
}
