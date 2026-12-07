<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\PhoneNormalizer;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use InvalidArgumentException;

class FrontendAuthController extends Controller
{
    private const PUBLIC_STATUSES = [1, 2, 3, 5, 6];

    public function register(Request $request): JsonResponse
    {
        $registerMaxAttempts = max(1, (int) config('portal_api.frontend_auth.register.ip_max_attempts', 10));
        $registerDecaySeconds = max(1, (int) config('portal_api.frontend_auth.register.ip_decay_seconds', 3600));
        $registerKey = $this->ipRateLimitKey($request, 'register');
        if (RateLimiter::tooManyAttempts($registerKey, $registerMaxAttempts)) {
            return $this->rateLimitedResponse([$registerKey]);
        }
        // Registration attempts count whether validation, duplicate checks, or account creation succeeds.
        RateLimiter::hit($registerKey, $registerDecaySeconds);

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'required_without:mobile', 'email:rfc', 'max:191'],
            'mobile' => ['nullable', 'required_without:email', 'string', 'max:40'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'max:255'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => 'The given data was invalid.', 'errors' => $validator->errors()], 422);
        }
        $data = $validator->validated();

        $db = DB::connection('tenant');
        $email = isset($data['email']) && $data['email'] !== '' ? mb_strtolower(trim($data['email'])) : null;
        $mobile = null;
        if (isset($data['mobile']) && $data['mobile'] !== '') {
            try {
                $mobile = PhoneNormalizer::normalize($data['mobile']);
            } catch (InvalidArgumentException $exception) {
                $validator->errors()->add('mobile', $exception->getMessage());
                return response()->json(['message' => 'The given data was invalid.', 'errors' => $validator->errors()], 422);
            }
        }
        $errors = [];
        if ($email && $db->table('reader')->where('email', $email)->exists()) $errors['email'] = ['This email is already registered for this portal.'];
        if ($mobile && $db->table('reader')->where('mobile', $mobile)->exists()) $errors['mobile'] = ['This mobile number is already registered for this portal.'];
        if ($mobile && $this->hasMobileNormalizationConflict($mobile)) {
            $errors['mobile'] = ['This mobile number matches multiple existing accounts. Contact the portal administrator to resolve the accounts before registering.'];
        }
        if ($errors) return response()->json(['message' => 'The given data was invalid.', 'errors' => $errors], 422);

        try {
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
        } catch (QueryException $exception) {
            if (!$this->isDuplicateKeyException($exception)) {
                throw $exception;
            }

            $errors = $this->duplicateRegistrationErrors($exception, $db, $email, $mobile);
            if (!$errors) {
                throw $exception;
            }

            return response()->json(['message' => 'The given data was invalid.', 'errors' => $errors], 422);
        }

        return response()->json(['data' => ['user' => $user, 'token' => $plainToken, 'token_type' => 'Bearer', 'expires_at' => now()->addDays($this->tokenLifetimeDays())->toIso8601String()]], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = Validator::make($request->all(), [
            'identifier' => ['required', 'string', 'max:191'],
            'password' => ['required', 'string', 'max:255'],
        ])->validate();

        $identifier = trim($data['identifier']);
        $normalizedIdentifier = $this->normalizeIdentifier($identifier);
        $portalId = $request->attributes->get('portal')?->id ?? 'unknown';
        $identifierKey = 'frontend-auth:login:identifier:' . $portalId . ':' . sha1($normalizedIdentifier);
        // Same account from the same client IP: a stranger hammering one account cannot lock the
        // real owner out from the owner's own IP, because this bucket is checked first and is per IP.
        $identifierIpKey = 'frontend-auth:login:identifier-ip:' . $portalId . ':' . sha1($normalizedIdentifier . '|' . (string) $request->ip());
        $ipKey = $this->ipRateLimitKey($request, 'login');
        $identifierMaxAttempts = max(1, (int) config('portal_api.frontend_auth.login.identifier_max_attempts', 20));
        $identifierDecaySeconds = max(1, (int) config('portal_api.frontend_auth.login.identifier_decay_seconds', 900));
        $identifierIpMaxAttempts = max(1, (int) config('portal_api.frontend_auth.login.identifier_ip_max_attempts', 5));
        $identifierIpDecaySeconds = max(1, (int) config('portal_api.frontend_auth.login.identifier_ip_decay_seconds', 900));
        $ipMaxAttempts = max(1, (int) config('portal_api.frontend_auth.login.ip_max_attempts', 30));
        $ipDecaySeconds = max(1, (int) config('portal_api.frontend_auth.login.ip_decay_seconds', 900));
        $windows = [
            ['key' => $identifierKey, 'max' => $identifierMaxAttempts],
            ['key' => $identifierIpKey, 'max' => $identifierIpMaxAttempts],
            ['key' => $ipKey, 'max' => $ipMaxAttempts],
        ];
        if ($limited = $this->tooManyAttemptsResponse($windows)) {
            return $limited;
        }

        $db = DB::connection('tenant');
        $query = $db->table('reader');
        $ambiguousMobile = false;
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $query->where('email', mb_strtolower($identifier));
        } else {
            try {
                $mobile = PhoneNormalizer::normalize($identifier);
                $ambiguousMobile = $this->hasMobileNormalizationConflict($mobile);
                $query->where('mobile', $mobile);
            } catch (InvalidArgumentException $exception) {
                $query->whereRaw('1 = 0');
            }
        }
        $user = $ambiguousMobile ? null : $query->first();

        if (!$user || (int) $user->status !== 1 || !Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($identifierKey, $identifierDecaySeconds);
            RateLimiter::hit($identifierIpKey, $identifierIpDecaySeconds);
            RateLimiter::hit($ipKey, $ipDecaySeconds);
            return response()->json(['error' => 'invalid_credentials', 'message' => 'The provided credentials are incorrect.'], 401);
        }

        $plainToken = $this->issueToken($db, (int) $user->id);
        RateLimiter::clear($identifierKey);
        RateLimiter::clear($identifierIpKey);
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

        $tokenCap = max(1, (int) config('portal_api.frontend_auth.tokens.max_per_user', 10));
        $keptTokenIds = $db->table('reader_tokens')->where('user_id', $userId)
            ->orderByDesc('created_at')->orderByDesc('id')->limit($tokenCap)->pluck('id');
        $db->table('reader_tokens')->where('user_id', $userId)->whereNotIn('id', $keptTokenIds)->delete();

        return $plainToken;
    }

    private function tokenLifetimeDays(): int
    {
        return max(1, (int) config('portal_api.frontend_token_lifetime_days', 30));
    }

    private function normalizeIdentifier(string $identifier): string
    {
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            return mb_strtolower(trim($identifier));
        }

        try {
            return PhoneNormalizer::normalize($identifier);
        } catch (InvalidArgumentException $exception) {
            return preg_replace('/[\s().-]+/u', '', mb_strtolower(trim($identifier))) ?? mb_strtolower(trim($identifier));
        }
    }

    private function hasMobileNormalizationConflict(string $mobile): bool
    {
        $schema = Schema::connection('tenant');
        if (!$schema->hasTable('reader_mobile_normalization_conflicts')) {
            return false;
        }

        return DB::connection('tenant')->table('reader_mobile_normalization_conflicts')
            ->where('normalized_mobile', $mobile)->exists();
    }

    private function isDuplicateKeyException(QueryException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23000'
            && (int) ($exception->errorInfo[1] ?? 0) === 1062;
    }

    /** @return array<string, array<int, string>> */
    private function duplicateRegistrationErrors(QueryException $exception, $db, ?string $email, ?string $mobile): array
    {
        $message = $exception->getMessage();
        $errors = [];

        if (preg_match('/(?:^|_)email_unique(?:\\W|$)/i', $message)) {
            $errors['email'] = ['This email is already registered for this portal.'];
        } elseif (preg_match('/(?:^|_)mobile_unique(?:\\W|$)/i', $message)) {
            $errors['mobile'] = ['This mobile number is already registered for this portal.'];
        }

        // Some drivers omit the index name. Resolve the committed competing row.
        if (!$errors && $email && $db->table('reader')->where('email', $email)->exists()) {
            $errors['email'] = ['This email is already registered for this portal.'];
        }
        if (!$errors && $mobile && $db->table('reader')->where('mobile', $mobile)->exists()) {
            $errors['mobile'] = ['This mobile number is already registered for this portal.'];
        }

        return $errors;
    }

    private function ipRateLimitKey(Request $request, string $action): string
    {
        $portalId = $request->attributes->get('portal')?->id ?? 'unknown';
        return 'frontend-auth:' . $action . ':ip:' . $portalId . ':' . sha1((string) $request->ip());
    }

    /** @param array<int, array{key:string,max:int}> $windows */
    private function tooManyAttemptsResponse(array $windows): ?JsonResponse
    {
        $blocked = array_values(array_filter(
            $windows,
            fn (array $window): bool => RateLimiter::tooManyAttempts($window['key'], $window['max'])
        ));

        return $blocked ? $this->rateLimitedResponse(array_column($blocked, 'key')) : null;
    }

    /** @param array<int, string> $keys */
    private function rateLimitedResponse(array $keys): JsonResponse
    {
        $retryAfter = max(array_map(fn (string $key): int => RateLimiter::availableIn($key), $keys));

        return response()->json(['error' => 'rate_limited', 'message' => 'Too many attempts. Try again later.'], 429,
            ['Retry-After' => (string) $retryAfter]);
    }

    private function assetUrl(?string $path): ?string
    {
        if (!$path) return null;
        return preg_match('~^https?://~i', $path) ? $path : url('/' . ltrim($path, '/\\'));
    }
}
