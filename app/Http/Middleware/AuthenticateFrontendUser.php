<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuthenticateFrontendUser
{
    public function handle(Request $request, Closure $next)
    {
        $plainToken = $request->bearerToken();
        if (!is_string($plainToken) || $plainToken === '' || strlen($plainToken) > 200) {
            return $this->unauthorized();
        }

        $hash = hash('sha256', $plainToken);
        $db = DB::connection('tenant');
        $token = $db->table('reader_tokens')->where('token_hash', $hash)
            ->where('expires_at', '>', now())->first(['id', 'user_id', 'last_used_at']);
        if (!$token) return $this->unauthorized();

        $user = $db->table('reader')->where('id', $token->user_id)->where('status', 1)
            ->first(['id', 'name', 'email', 'mobile', 'email_verified_at', 'mobile_verified_at']);
        if (!$user) return $this->unauthorized();

        if (!$token->last_used_at || Carbon::parse($token->last_used_at)->lt(now()->subMinutes(5))) {
            $db->table('reader_tokens')->where('id', $token->id)->update(['last_used_at' => now()]);
        }

        $request->attributes->set('frontend_user', $user);
        $request->attributes->set('frontend_user_token_hash', $hash);

        return $next($request);
    }

    private function unauthorized(): JsonResponse
    {
        return response()->json(['error' => 'unauthenticated', 'message' => 'A valid reader login token is required.'], 401);
    }
}
