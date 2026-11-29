<?php

namespace App\Http\Controllers;

use App\Models\Portal;
use App\Services\PortalUserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The portal owner manages the users of his own portal (editors, staff).
 * Everything is written by PortalUserService to the portal's own database AND to the main `users` table
 * (tagged with this portal's id), and only ever reads this portal's own database.
 */
class PortalUserController extends Controller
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

    public function index(): JsonResponse
    {
        return response()->json(['data' => $this->users->all($this->tenant()), 'roles' => PortalUserService::ROLES]);
    }

    private function notReady(): ?JsonResponse
    {
        return $this->users->mainReady() ? null : response()->json([
            'message' => 'The main users table is not ready yet. Import database/main/2026_11_30_000001_link_users_to_portals.sql first.',
        ], 503);
    }

    public function store(Request $request): JsonResponse
    {
        if ($response = $this->notReady()) return $response;

        $portal = $this->portal($request);
        $data = $this->validated($request, $portal, null, true);

        $id = $this->users->create($portal, $this->tenant(), $data);

        return response()->json(['message' => 'User added.', 'id' => $id], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        if ($response = $this->notReady()) return $response;

        $portal = $this->portal($request);
        $data = $this->validated($request, $portal, $id, false);

        $result = $this->users->update($portal, $this->tenant(), $id, $data);

        if ($result === false) {
            return response()->json(['message' => 'User not found.'], 404);
        }
        if ($result === 'owner') {
            return response()->json(['message' => 'The owner account cannot be changed here.'], 403);
        }

        return response()->json(['message' => 'User updated.']);
    }

    public function toggle(Request $request, int $id): JsonResponse
    {
        if ($response = $this->notReady()) return $response;

        $result = $this->users->toggle($this->portal($request), $this->tenant(), $id);

        if ($result === false) {
            return response()->json(['message' => 'User not found.'], 404);
        }
        if ($result === 'owner') {
            return response()->json(['message' => 'The owner account cannot be switched off.'], 403);
        }

        return response()->json(['message' => $result ? 'User is active.' : 'User is switched off.', 'active' => $result]);
    }

    private function validated(Request $request, Portal $portal, ?int $ignoreId, bool $passwordRequired): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'mobile' => ['required', 'regex:' . Portal::mobileRegex()],
            'email' => ['nullable', 'email', 'max:100'],
            'user_type' => ['required', Rule::in(array_keys(PortalUserService::ROLES))],
            'password' => [$passwordRequired ? 'required' : 'nullable', 'string', 'min:6', 'max:100'],
        ], [
            'mobile.regex' => 'Enter a valid Bangladeshi mobile number (e.g. 017XXXXXXXX).',
        ]);

        $data['name'] = trim($data['name']);
        $data['mobile'] = Portal::normalizeMobile($data['mobile']);

        if ($this->users->mobileTaken($data['mobile'], $ignoreId, $portal)) {
            throw ValidationException::withMessages(['mobile' => 'This mobile number is already used by another account.']);
        }

        return $data;
    }
}
