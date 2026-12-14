<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Support\AdminInertiaPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AdminManagementController extends Controller
{
    public function index(Request $request)
    {
        $admins = Admin::query()
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Admin $admin) => [
                'id' => $admin->id,
                'name' => $admin->name,
                'email' => $admin->email,
                'created_at' => $admin->created_at?->format('d M Y'),
            ]);

        return AdminInertiaPage::render('Admin/Admins/Index', [
            'title' => 'Super Admins | Admin',
            'pageTitle' => 'Super Admins',
            'pageSubtitle' => 'Manage who can access the full admin panel.',
            'admins' => $admins,
            'currentAdminId' => (int) $request->session()->get('admin_id'),
            'adminCount' => Admin::count(),
            'adminManagementUrls' => [
                'store' => route('admin.admins.store'),
                'updateBase' => url('/admin/admins'),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', Rule::unique('admins', 'email')],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        Admin::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        return redirect()->route('admin.admins.index')->with('success', 'Super Admin account created.');
    }

    public function update(Request $request, Admin $admin)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', Rule::unique('admins', 'email')->ignore($admin->id)],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ]);

        $admin->name = $data['name'];
        $admin->email = $data['email'];
        if (!empty($data['password'])) {
            $admin->password = Hash::make($data['password']);
        }
        $admin->save();

        return redirect()->route('admin.admins.index')->with('success', 'Super Admin account updated.');
    }

    public function destroy(Request $request, Admin $admin)
    {
        if ((int) $request->session()->get('admin_id') === (int) $admin->id) {
            return redirect()->route('admin.admins.index')->with('warning', 'You cannot delete your own account while signed in.');
        }

        $deleted = DB::transaction(function () use ($admin) {
            // Lock the admin rows so concurrent deletes cannot remove the final account.
            $lockedAdmins = Admin::query()->lockForUpdate()->get();
            if ($lockedAdmins->count() <= 1) {
                return false;
            }

            $target = $lockedAdmins->firstWhere('id', $admin->id);
            if (!$target) {
                return false;
            }

            $target->delete();
            return true;
        });

        if (!$deleted) {
            return redirect()->route('admin.admins.index')->with('warning', 'The final Super Admin account cannot be deleted.');
        }

        return redirect()->route('admin.admins.index')->with('success', 'Super Admin account deleted.');
    }
}
