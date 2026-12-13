<?php

namespace App\Http\Controllers;

use App\Models\Portal;
use App\Services\PortalUserService;
use App\Services\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * User Management: Editor, Desk Reporter, Reporter and Opinion Writer.
 *
 * All four sub-modules use the same page and the same table. Every person is a row in the portal's `users` table
 * (and its copy in the main `users` table); `user_type` (the role) tells the four kinds apart.
 * The sub-module URL only decides which role's list is shown and which role the form starts with.
 */
class UserManagementController extends Controller
{
    public function __construct(private PortalUserService $users)
    {
    }

    private function portal(Request $request): Portal
    {
        return $request->attributes->get('portal');
    }

    private function tenant()
    {
        return DB::connection('tenant');
    }

    /** Staff role (user_type) of the logged-in user; null = portal owner. */
    private function actorType(Request $request): ?int
    {
        $user = $request->attributes->get('portalUser');

        return $user ? (int) $user->user_type : null;
    }

    /** @return string[] role slugs the logged-in user may manage */
    private function allowedSlugs(Request $request): array
    {
        return PortalUserService::assignableRoleSlugs($this->actorType($request));
    }

    /** Is the user row $id of a role the logged-in user may manage? */
    private function mayManage(Request $request, int $id, string $role): bool
    {
        if (!in_array($role, $this->allowedSlugs($request), true)) return false;
        $type = $this->tenant()->table('users')->where('id', $id)->value('user_type');
        if ($type === null) return true; // unknown id: let the service answer 404

        // An edit or toggle URL must refer to the role list currently being managed.
        return PortalUserService::roleSlug((int) $type) === $role;
    }

    /** /user-management opens the first sub-module this user may manage. */
    public function home(Request $request): RedirectResponse
    {
        $slugs = $this->allowedSlugs($request);
        abort_if(!$slugs, 403);

        return redirect()->route('user-management.index', $slugs[0]);
    }

    public function index(Request $request, string $role, SubscriptionService $subs, PortalBillingController $billing)
    {
        $definition = PortalUserService::PROFILE_ROLES[$role] ?? null;
        abort_unless($definition, 404);
        $allowed = $this->allowedSlugs($request);
        abort_unless(in_array($role, $allowed, true), 403);

        [$userType, $label, $plural] = $definition;
        $tenantReady = $this->tenantReady();

        return Inertia::render('Portal/UserManagement', [
            'roleKey' => $role,
            'roleLabel' => $label,
            'rolePlural' => $plural,
            // Only the owner and Editors decide who may publish directly.
            'canGrantPublish' => $this->actorType($request) !== PortalUserService::ROLE_DESK_REPORTER,
            'users' => $tenantReady ? $this->users->profiles($this->tenant(), $userType) : [],
            'setup' => [
                'tenantReady' => $tenantReady,
                'mainReady' => $this->users->mainReady(),
                'mainProfileReady' => $this->users->mainProfileReady(),
            ],
            'limits' => ['emails' => PortalUserService::MAX_EMAILS, 'phones' => PortalUserService::MAX_PHONES],
            'storeUrl' => route('user-management.store', $role),
            'updateUrl' => url('/user-management/' . $role),
        ])->rootView('dashboard')->withViewData([
            ...$billing->dashboardViewData($request, $subs),
            'module' => 'user-management',
            'userRole' => $role,
        ]);
    }

    public function store(Request $request, string $role): RedirectResponse
    {
        $this->ensureReady();

        $portal = $this->portal($request);
        $data = $this->validated($request, $portal, null, $role);

        $this->users->createProfile(
            $portal, $this->tenant(), $data,
            $request->file('image'), $request->file('meta_image')
        );

        return redirect()->route('user-management.index', $data['role'])
            ->with('success', PortalUserService::roleLabel($data['user_type']) . ' added successfully.');
    }

    public function update(Request $request, string $role, int $id): RedirectResponse
    {
        $this->ensureReady();

        $portal = $this->portal($request);
        $data = $this->validated($request, $portal, $id, $role);

        abort_unless($this->mayManage($request, $id, $role), 403);

        $result = $this->users->updateProfile(
            $portal, $this->tenant(), $id, $data,
            $request->file('image'), $request->file('meta_image'),
            $request->boolean('clear_image'), $request->boolean('clear_meta_image')
        );

        abort_if($result === false, 404);
        if ($result === 'owner') {
            throw ValidationException::withMessages(['name' => 'The owner account cannot be changed here.']);
        }

        return redirect()->route('user-management.index', $data['role'])
            ->with('success', PortalUserService::roleLabel($data['user_type']) . ' updated successfully.');
    }

    public function toggle(Request $request, string $role, int $id): RedirectResponse
    {
        $this->ensureReady();

        abort_unless($this->mayManage($request, $id, $role), 403);
        $actor = $request->attributes->get('portalUser');
        if ($actor && (int) $actor->id === $id) {
            return back()->with('error', 'You cannot switch off your own account.');
        }

        $result = $this->users->toggle($this->portal($request), $this->tenant(), $id);

        abort_if($result === false, 404);
        if ($result === 'owner') {
            return back()->with('error', 'The owner account cannot be switched off.');
        }

        return back()->with('success', $result ? 'User is active.' : 'User is switched off.');
    }

    /** Has the tenant `users` table got the profile columns (database/tenant/migrations/2026_12_09_000001_*.sql)? */
    private function tenantReady(): bool
    {
        $schema = $this->tenant()->getSchemaBuilder();

        return $schema->hasColumns('users', PortalUserService::PROFILE_COLUMNS);
    }

    /** Writes need the tenant profile columns and the main users table link columns. */
    private function ensureReady(): void
    {
        if (!$this->tenantReady()) {
            throw ValidationException::withMessages([
                'name' => 'The portal database has not been updated yet. Run "php artisan tenants:migrate" and try again.',
            ]);
        }

        if (!$this->users->mainReady()) {
            throw ValidationException::withMessages([
                'name' => 'The main users table is not ready yet. Import database/main/2026_11_30_000001_link_users_to_portals.sql first.',
            ]);
        }
    }

    /** Blank rows ("add another email" left empty) are dropped before validation. */
    private function cleanList(mixed $value): array
    {
        if (!is_array($value)) return [];

        return array_values(array_filter(
            array_map(fn ($item) => is_scalar($item) ? trim((string) $item) : '', $value),
            fn ($item) => $item !== ''
        ));
    }

    private function validated(Request $request, Portal $portal, ?int $ignoreId, string $role): array
    {
        $request->merge([
            'emails' => $this->cleanList($request->input('emails')),
            'phones' => $this->cleanList($request->input('phones')),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'can_auto_publish' => ['nullable', 'boolean'],
            'emails' => ['array', 'max:' . PortalUserService::MAX_EMAILS],
            'emails.*' => ['email', 'max:100'],
            'phones' => ['required', 'array', 'min:1', 'max:' . PortalUserService::MAX_PHONES],
            'phones.*' => ['regex:' . Portal::mobileRegex()],
            'password' => [$ignoreId === null ? 'required' : 'nullable', 'string', 'min:6', 'max:100', 'confirmed'],
            'description' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif,bmp', 'max:5120'],
            'clear_image' => ['nullable', 'boolean'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'meta_keywords' => ['nullable', 'string', 'max:500'],
            'meta_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif,bmp', 'max:5120'],
            'clear_meta_image' => ['nullable', 'boolean'],
        ], [
            'phones.required' => 'Add at least one phone number.',
            'phones.min' => 'Add at least one phone number.',
            'phones.*.regex' => 'Enter a valid Bangladeshi mobile number (e.g. 017XXXXXXXX).',
            'emails.*.email' => 'Enter a valid email address.',
            'password.required' => 'Set a password for this account.',
            'password.confirmed' => 'Password and confirmation do not match.',
        ]);

        // The role comes from the role-specific route; it is not a user-editable form field.
        if (!isset(PortalUserService::PROFILE_ROLES[$role]) || !in_array($role, $this->allowedSlugs($request), true)) {
            throw ValidationException::withMessages(['role' => 'You are not allowed to add or assign this role.']);
        }
        $data['role'] = $role;

        // Desk Reporters cannot grant (or take away) the direct-publish permission.
        if ($this->actorType($request) === PortalUserService::ROLE_DESK_REPORTER) {
            $data['can_auto_publish'] = $ignoreId !== null
                && (bool) $this->tenant()->table('users')->where('id', $ignoreId)->value('can_auto_publish');
        }

        $data['name'] = trim($data['name']);
        $data['user_type'] = PortalUserService::PROFILE_ROLES[$data['role']][0];
        $data['emails'] = array_values(array_unique(array_map('mb_strtolower', $data['emails'] ?? [])));
        $data['phones'] = array_map(fn ($phone) => Portal::normalizeMobile($phone), $data['phones']);

        if (count(array_unique($data['phones'])) !== count($data['phones'])) {
            throw ValidationException::withMessages(['phones' => 'The same phone number is entered twice.']);
        }

        // The first phone is the login mobile number: no other account of any portal may use it.
        if ($this->users->mobileTaken($data['phones'][0], $ignoreId, $portal)) {
            throw ValidationException::withMessages(['phones.0' => 'This mobile number is already used by another account.']);
        }

        return $data;
    }

}
