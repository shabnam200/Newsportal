<?php

namespace App\Http\Middleware;

use App\Models\Portal;
use App\Services\SubscriptionService;
use App\Services\TenantManager;
use Closure;
use Illuminate\Http\Request;

class EnsurePortalAuthenticated
{
    public function handle(Request $request, Closure $next)
    {
        $id = $request->session()->get('portal_id');

        // A visitor who has not logged in yet is not an expired session.
        if (!$id) {
            return redirect()->route('portal.login');
        }

        $portal = $id ? Portal::find($id) : null;

        if (!$portal || !$portal->isActive() || !$portal->isProvisioned()) {
            $request->session()->forget('portal_id');
            return redirect()->route('portal.login')
                ->withErrors(['editor_mobile' => 'Session expired or portal is not active.']);
        }

        $info = app(SubscriptionService::class)->info($portal);

        if (!in_array($info['state'], ['active', 'grace'], true)) {
            $request->session()->forget('portal_id');
            return redirect()->route('portal.login')
                ->withErrors(['editor_mobile' => 'Your subscription has expired. Please contact the administrator to renew.']);
        }

        view()->share('subscriptionInfo', $info);

        // From here on, DB::connection('tenant') is this portal's own database.
        TenantManager::connect($portal);

        $userId = $request->session()->get('portal_user_id');
        if ($userId) {
            $user = \Illuminate\Support\Facades\DB::connection('tenant')->table('users')->where('id', $userId)->first();
            if (!$user || (int) $user->activated !== 1 || (bool) $user->banned
                || !in_array((int) $user->user_type, \App\Services\PortalUserService::profileRoleIds(), true)) {
                $request->session()->forget(['portal_id', 'portal_user_id', 'portal_user_type', 'portal_login_key']);
                return redirect()->route('portal.login')->withErrors([
                    'editor_mobile' => 'Your staff account is no longer active. Please contact the portal owner.',
                ]);
            }
            $request->attributes->set('portalUser', $user);
            view()->share('portalUser', $user);
        } else {
            $request->attributes->set('portalUser', null);
            view()->share('portalUser', null);
        }

        // Non-editorial managers can use the full panel. Desk Reporters can create news and review requests;
        // Reporters and Opinion Writers can create news and load the reporter choices for that form.
        $portalUser = $request->attributes->get('portalUser');
        // Owner and Editor have the same full panel (Dashboard, billing and every module).
        if ($portalUser && (int) $portalUser->user_type !== \App\Services\PortalUserService::ROLE_EDITOR) {
            // Limited roles keep the Dashboard, but only these few pages.
            $newsEntryAllowed = (in_array($request->path(), ['/', 'dashboard/project-management'], true) && $request->isMethod('GET'))
                || ($request->path() === 'profile' && in_array($request->method(), ['GET', 'PUT'], true))
                || ($request->path() === 'news/create' && $request->isMethod('GET'))
                || ($request->path() === 'news' && $request->isMethod('POST'))
                || ($request->path() === 'news/reporters' && $request->isMethod('GET'))
                || ($request->path() === 'categories/data' && $request->isMethod('GET'));

            // Editorial staff may manage only the role(s) assigned by UserManagementController.
            if (!$newsEntryAllowed && in_array((int) $portalUser->user_type, [
                \App\Services\PortalUserService::ROLE_DESK_REPORTER,
                \App\Services\PortalUserService::ROLE_REPORTER,
                \App\Services\PortalUserService::ROLE_OPINION_WRITER,
            ], true)) {
                $path = $request->path();
                $newsEntryAllowed = $path === 'user-management'
                    || str_starts_with($path, 'user-management/');
            }
            if (!$newsEntryAllowed && (int) $portalUser->user_type === \App\Services\PortalUserService::ROLE_DESK_REPORTER) {
                $path = $request->path();
                $newsEntryAllowed = ($path === 'news-requests' && $request->isMethod('GET'))
                    || (preg_match('~^news-requests/\d+/(?:approve|reject)$~', $path) && $request->isMethod('POST'));
            }
            abort_unless($newsEntryAllowed, 403);
        }

        $request->attributes->set('portal', $portal);
        view()->share('currentPortal', $portal);

        $response = $next($request);

        // Never let the browser cache portal pages: after logout the Back button must not show the old dashboard.
        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');

        return $response;
    }
}
