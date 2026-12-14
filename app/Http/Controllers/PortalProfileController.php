<?php

namespace App\Http\Controllers;

use App\Models\Portal;
use App\Services\PortalUserService;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class PortalProfileController extends Controller
{
    public function edit(Request $request, SubscriptionService $subs, PortalBillingController $billing)
    {
        $portal = $request->attributes->get('portal');
        $user = $request->attributes->get('portalUser');
        $imagePath = $user->user_image_path ?? null;
        $imageAvailable = Schema::connection('tenant')->hasColumn('users', 'user_image_path');
        if (!$user && $imageAvailable) {
            $imagePath = DB::connection('tenant')->table('users')
                ->where('user_type', PortalUserService::TYPE_OWNER)->value('user_image_path');
        }

        $profile = $user ? [
            'name' => (string) $user->user_full_name,
            'email' => (string) $user->email,
            'mobile' => (string) $user->user_mobile,
        ] : [
            'portal_name' => (string) $portal->portal_name,
            'portal_reg_no' => (string) ($portal->portal_reg_no ?? ''),
            'editor_name' => (string) ($portal->editor_name ?? ''),
            'editor_email' => (string) ($portal->editor_email ?? ''),
            'editor_mobile' => (string) $portal->editor_mobile,
        ];

        return Inertia::render('Portal/Profile', [
            'profile' => $profile,
            'imageUrl' => $imagePath ? url('/image/' . ltrim($imagePath, '/\\')) . '?size=200' : null,
            'imageAvailable' => $imageAvailable,
            'isStaff' => (bool) $user,
            'saveUrl' => route('profile.update'),
        ])->rootView('dashboard')->withViewData([
            ...$billing->dashboardViewData($request, $subs),
            'module' => 'profile',
        ]);
    }

    public function update(Request $request, PortalUserService $users)
    {
        /** @var Portal $portal */
        $portal = $request->attributes->get('portal');
        $user = $request->attributes->get('portalUser');

        $rules = $user ? [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:100'],
            'mobile' => ['required', 'regex:' . Portal::mobileRegex()],
        ] : [
            'portal_name' => ['required', 'string', 'max:100'],
            'portal_reg_no' => ['nullable', 'string', 'max:100'],
            'editor_name' => ['nullable', 'string', 'max:100'],
            'editor_email' => ['nullable', 'email', 'max:150'],
            'editor_mobile' => ['required', 'regex:' . Portal::mobileRegex()],
        ];
        $rules += [
            'current_password' => ['nullable', 'required_with:new_password', 'string', 'max:100'],
            'new_password' => ['nullable', 'string', 'min:6', 'max:100', 'confirmed'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
            'clear_image' => ['nullable', 'boolean'],
        ];

        $data = $request->validate($rules);

        $mobile = Portal::normalizeMobile((string) ($user ? $data['mobile'] : $data['editor_mobile']));
        if ($user) {
            if ($users->mobileTaken($mobile, (int) $user->id, $portal)) {
                throw ValidationException::withMessages(['mobile' => 'This mobile number is already in use.']);
            }
        } elseif (Portal::where('editor_mobile', $mobile)->where('id', '!=', $portal->id)->exists()) {
            throw ValidationException::withMessages(['editor_mobile' => 'This mobile number is already registered.']);
        }

        if (!empty($data['new_password'])) {
            $currentHash = $user ? (string) $user->password : (string) $portal->password;
            if (!Hash::check((string) $data['current_password'], $currentHash)) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }
        }

        if (($request->file('image') || $request->boolean('clear_image'))
            && !Schema::connection('tenant')->hasColumn('users', 'user_image_path')) {
            throw ValidationException::withMessages(['image' => 'Profile image storage is not available yet. Run the tenant user profile update first.']);
        }

        if ($user) {
            $phones = json_decode((string) ($user->user_phones ?? ''), true);
            $emails = json_decode((string) ($user->user_emails ?? ''), true);
            $phones = is_array($phones) ? array_values($phones) : [];
            $emails = is_array($emails) ? array_values($emails) : [];
            array_unshift($phones, $mobile);
            $phones = array_values(array_unique(array_filter($phones)));
            if (!empty($data['email'])) {
                array_unshift($emails, $data['email']);
            }
            $emails = array_values(array_unique(array_filter($emails)));

            $result = $users->updateProfile($portal, DB::connection('tenant'), (int) $user->id, [
                'name' => $data['name'],
                'emails' => $emails,
                'phones' => $phones,
                'user_type' => (int) $user->user_type,
                'can_auto_publish' => (bool) ($user->can_auto_publish ?? false),
                'description' => (string) ($user->user_description ?? ''),
                'meta_title' => (string) ($user->meta_title ?? ''),
                'meta_description' => (string) ($user->meta_description ?? ''),
                'meta_keywords' => (string) ($user->meta_keywords ?? ''),
                'password' => $data['new_password'] ?? null,
            ], $request->file('image'), null, $request->boolean('clear_image'), false);
            abort_if($result !== true, 404);
        } else {
            $portal->portal_name = $data['portal_name'];
            $portal->portal_reg_no = $data['portal_reg_no'] ?? null;
            $portal->editor_name = $data['editor_name'] ?? null;
            $portal->editor_email = $data['editor_email'] ?? null;
            $portal->editor_mobile = $mobile;
            if (!empty($data['new_password'])) {
                $portal->password = $data['new_password'];
            }
            $portal->save();

            $users->ensureOwner(DB::connection('tenant'), $portal);
            if ($request->file('image') || $request->boolean('clear_image')) {
                $ownerId = (int) DB::connection('tenant')->table('users')
                    ->where('user_type', PortalUserService::TYPE_OWNER)->value('id');
                $result = $users->updateOwnerImage($portal, DB::connection('tenant'), $ownerId, $request->file('image'), $request->boolean('clear_image'));
                abort_if($result !== true, 404);
            }
        }

        return redirect()->route('profile.edit')->with('success', 'Profile updated.');
    }
}
