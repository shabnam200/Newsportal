<?php

namespace App\Services;

use App\Models\Portal;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

/**
 * Users of a portal.
 *
 *  - tenant database `users`: only this portal's own users (the owner and the editors/staff the owner adds);
 *  - main database `users`: a copy of the users of EVERY portal, tagged with `portal_id` (which portal) and
 *    `tenant_user_id` (the id of the same user in that portal's database).
 *
 * Every write goes to both tables in one go. A tenant row is only ever reached through the tenant connection of
 * the logged-in portal, and a main row only together with that portal's `portal_id`, so one portal can never read
 * or change another portal's users.
 */
class PortalUserService
{
    public const TYPE_OWNER = 1;

    /** Roles the owner can give to users he adds (the owner role is created at sign up). */
    public const ROLES = [2 => 'Editor', 3 => 'Staff'];

    /** Has the main `users` table got the portal_id / tenant_user_id columns (database/main/2026_11_30_000001_*.sql)? */
    public function mainReady(): bool
    {
        return Schema::hasColumn('users', 'portal_id') && Schema::hasColumn('users', 'tenant_user_id');
    }

    /**
     * Make sure the owner exists in the tenant `users` table and in the main `users` table, and that both match the
     * portal account. Safe to run again (used by the tenant seeder, so also by `tenants:migrate` and the admin panel).
     */
    public function ensureOwner(ConnectionInterface $tenant, Portal $portal): void
    {
        $mobile = (string) $portal->editor_mobile;
        if ($mobile === '') {
            return;
        }

        $mainReady = $this->mainReady();
        $link = $mainReady
            ? DB::table('users')->where('portal_id', $portal->id)->where('user_type', self::TYPE_OWNER)->first()
            : null;

        $tenantId = null;
        if ($link && $link->tenant_user_id) {
            $tenantId = $tenant->table('users')->where('id', $link->tenant_user_id)->value('id');
        }
        $tenantId = $tenantId ?: $tenant->table('users')->where('user_mobile', $mobile)->value('id');

        $profile = [
            'username' => mb_substr($mobile, 0, 50),
            'user_full_name' => mb_substr(trim((string) $portal->editor_name) ?: $portal->portal_name, 0, 150),
            'user_type' => self::TYPE_OWNER,
            'email' => (string) $portal->editor_email,
            'user_mobile' => $mobile,
            'password' => (string) $portal->password,
        ];

        if ($tenantId) {
            $tenant->table('users')->where('id', $tenantId)->update($profile);
        } else {
            $tenantId = (int) $tenant->table('users')->insertGetId($profile + $this->defaults());
        }

        // Until the main-database SQL has been imported only the tenant row is kept (sign up must not fail because of it).
        if ($mainReady) {
            $this->mirror($portal, (int) $tenantId, $tenant->table('users')->where('id', $tenantId)->first());
        }
    }

    /** @return Collection<int, array<string,mixed>> the users of this portal (read from its own database). */
    public function all(ConnectionInterface $tenant): Collection
    {
        return $tenant->table('users')->orderBy('user_type')->orderBy('user_full_name')->orderBy('id')
            ->get(['id', 'user_full_name', 'user_mobile', 'email', 'user_type', 'activated', 'banned', 'created'])
            ->map(fn ($u) => [
                'id' => (int) $u->id,
                'name' => (string) $u->user_full_name,
                'mobile' => (string) $u->user_mobile,
                'email' => (string) $u->email,
                'user_type' => (int) $u->user_type,
                'role' => $u->user_type == self::TYPE_OWNER ? 'Owner' : (self::ROLES[$u->user_type] ?? 'User'),
                'is_owner' => $u->user_type == self::TYPE_OWNER,
                'active' => !$u->banned,
                'created' => $u->created,
            ])->values();
    }

    /** Is this mobile number (the login id) already used by any portal owner or any user of any portal? */
    public function mobileTaken(string $mobile, ?int $exceptTenantUserId = null, ?Portal $portal = null): bool
    {
        $inUsers = DB::table('users')->where('user_mobile', $mobile)
            ->when($exceptTenantUserId !== null && $portal, fn ($q) => $q->where(function ($w) use ($portal, $exceptTenantUserId) {
                $w->whereNull('portal_id')->orWhere('portal_id', '!=', $portal->id)->orWhere('tenant_user_id', '!=', $exceptTenantUserId);
            }))
            ->exists();

        return $inUsers || Portal::where('editor_mobile', $mobile)->exists();
    }

    /** Add an editor/staff user to this portal. Returns the new tenant user id. */
    public function create(Portal $portal, ConnectionInterface $tenant, array $data): int
    {
        $row = [
            'username' => mb_substr($data['mobile'], 0, 50),
            'user_full_name' => $data['name'],
            'user_type' => (int) $data['user_type'],
            'email' => (string) ($data['email'] ?? ''),
            'user_mobile' => $data['mobile'],
            'password' => Hash::make($data['password']),
        ] + $this->defaults();

        $id = 0;
        // Main transaction outside, tenant inside: the tenant commits first, the main row last. If anything fails both roll back.
        DB::transaction(function () use ($portal, $tenant, $row, &$id) {
            $tenant->transaction(function () use ($portal, $tenant, $row, &$id) {
                $id = (int) $tenant->table('users')->insertGetId($row);
                $this->mirror($portal, $id, (object) $row);
            });
        });

        return $id;
    }

    /**
     * Change a user of this portal. Returns false if no such user belongs to this portal.
     * The owner cannot be changed here (his data comes from the portal account).
     */
    public function update(Portal $portal, ConnectionInterface $tenant, int $id, array $data): bool|string
    {
        $row = $this->own($portal, $tenant, $id);
        if (!$row) {
            return false;
        }
        if ($row->user_type == self::TYPE_OWNER) {
            return 'owner';
        }

        $changes = [
            'username' => mb_substr($data['mobile'], 0, 50),
            'user_full_name' => $data['name'],
            'user_type' => (int) $data['user_type'],
            'email' => (string) ($data['email'] ?? ''),
            'user_mobile' => $data['mobile'],
        ];
        if (!empty($data['password'])) {
            $changes['password'] = Hash::make($data['password']);
        }

        $this->write($portal, $tenant, $id, $changes);

        return true;
    }

    /** Switch a user of this portal on/off. Returns false if not found, 'owner' for the owner, else the new "active" state. */
    public function toggle(Portal $portal, ConnectionInterface $tenant, int $id): bool|string
    {
        $row = $this->own($portal, $tenant, $id);
        if (!$row) {
            return false;
        }
        if ($row->user_type == self::TYPE_OWNER) {
            return 'owner';
        }

        $banned = $row->banned ? 0 : 1;
        $this->write($portal, $tenant, $id, ['banned' => $banned]);

        return $banned === 0;
    }

    /** The tenant row, but only if the main table also says it belongs to this portal. */
    private function own(Portal $portal, ConnectionInterface $tenant, int $id): ?object
    {
        $row = $tenant->table('users')->where('id', $id)->first();
        $linked = DB::table('users')->where('portal_id', $portal->id)->where('tenant_user_id', $id)->exists();

        return $row && $linked ? $row : null;
    }

    private function write(Portal $portal, ConnectionInterface $tenant, int $id, array $changes): void
    {
        DB::transaction(function () use ($portal, $tenant, $id, $changes) {
            $tenant->transaction(function () use ($portal, $tenant, $id, $changes) {
                $tenant->table('users')->where('id', $id)->update($changes);
                DB::table('users')->where('portal_id', $portal->id)->where('tenant_user_id', $id)->update($changes);
            });
        });
    }

    /** Insert or refresh the main-table copy of a tenant user. */
    private function mirror(Portal $portal, int $tenantUserId, object $tenantRow): void
    {
        $copy = [];
        foreach (['username', 'user_full_name', 'user_address', 'user_type', 'email', 'user_mobile', 'password', 'activated', 'banned', 'last_ip', 'created'] as $column) {
            $copy[$column] = $tenantRow->{$column} ?? ($this->defaults()[$column] ?? null);
        }

        $key = ['portal_id' => $portal->id, 'tenant_user_id' => $tenantUserId];

        if (DB::table('users')->where($key)->exists()) {
            DB::table('users')->where($key)->update($copy);
        } else {
            DB::table('users')->insert($copy + $key);
        }
    }

    /** Values of the NOT NULL columns of `users` that this app does not use. */
    private function defaults(): array
    {
        return [
            'user_address' => '',
            'activated' => 1,
            'banned' => 0,
            'last_ip' => '',
            'created' => now(),
        ];
    }
}
