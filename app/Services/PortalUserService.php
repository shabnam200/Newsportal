<?php

namespace App\Services;

use App\Models\Portal;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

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

    /**
     * User Management module: the four editorial roles. The role is stored in `users.user_type`, which is how
     * one table keeps all four kinds of user apart. (3 = Staff is an older role, kept so existing rows still show a label.)
     */
    public const ROLE_EDITOR = 2;
    public const ROLE_DESK_REPORTER = 4;
    public const ROLE_REPORTER = 5;
    public const ROLE_OPINION_WRITER = 6;

    /** Sub-module slug (the URL) => [user_type, label, plural label]. */
    public const PROFILE_ROLES = [
        'editor' => [self::ROLE_EDITOR, 'Editor', 'Editors'],
        'desk-reporter' => [self::ROLE_DESK_REPORTER, 'Desk Reporter', 'Desk Reporters'],
        'reporter' => [self::ROLE_REPORTER, 'Reporter', 'Reporters'],
        'opinion-writer' => [self::ROLE_OPINION_WRITER, 'Opinion Writer', 'Opinion Writers'],
    ];

    /** Columns added by the User Management migration (tenant + main `users`). */
    public const PROFILE_COLUMNS = [
        'user_emails', 'user_phones', 'user_description', 'user_image_path',
        'meta_title', 'meta_description', 'meta_keywords', 'meta_image_path', 'can_auto_publish',
    ];

    public const MAX_EMAILS = 5;
    public const MAX_PHONES = 5;

    /**
     * Role slugs a logged-in user may add / edit / switch on-off in User Management.
     *  - owner (no staff row) and Editor: all four roles;
     *  - Desk Reporter: only Reporter and Opinion Writer (never Desk Reporter or Editor);
     *  - Reporter: Reporter only; Opinion Writer: Opinion Writer only.
     *
     * @return string[]
     */
    public static function assignableRoleSlugs(?int $actorType): array
    {
        if ($actorType === null || $actorType === self::ROLE_EDITOR) {
            return array_keys(self::PROFILE_ROLES);
        }
        if ($actorType === self::ROLE_DESK_REPORTER) {
            return ['reporter', 'opinion-writer'];
        }
        if ($actorType === self::ROLE_REPORTER) {
            return ['reporter'];
        }
        if ($actorType === self::ROLE_OPINION_WRITER) {
            return ['opinion-writer'];
        }

        return [];
    }

    /** @return int[] */
    public static function profileRoleIds(): array
    {
        return array_map(fn ($r) => $r[0], array_values(self::PROFILE_ROLES));
    }

    public static function roleSlug(int $userType): ?string
    {
        foreach (self::PROFILE_ROLES as $slug => $role) {
            if ($role[0] === $userType) return $slug;
        }

        return null;
    }

    public static function roleLabel(int $userType): string
    {
        if ($userType === self::TYPE_OWNER) return 'Owner';
        foreach (self::PROFILE_ROLES as $role) {
            if ($role[0] === $userType) return $role[1];
        }

        return self::ROLES[$userType] ?? 'User';
    }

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
                'role' => self::roleLabel((int) $u->user_type),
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
                // The main table may not have the profile columns yet (SQL not imported): copy only what it has.
                $mainChanges = array_intersect_key($changes, array_flip($this->mainColumns()));
                if ($mainChanges) {
                    DB::table('users')->where('portal_id', $portal->id)->where('tenant_user_id', $id)->update($mainChanges);
                }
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
        foreach (self::PROFILE_COLUMNS as $column) {
            if (in_array($column, $this->mainColumns(), true)) {
                $copy[$column] = $tenantRow->{$column} ?? null;
            }
        }

        $key = ['portal_id' => $portal->id, 'tenant_user_id' => $tenantUserId];

        if (DB::table('users')->where($key)->exists()) {
            DB::table('users')->where($key)->update($copy);
        } else {
            DB::table('users')->insert($copy + $key);
        }
    }

    // ------------------------------------------------------------------------------------------------
    // User Management module (Editor / Desk Reporter / Reporter / Opinion Writer)
    // ------------------------------------------------------------------------------------------------

    /** Column names of the main `users` table (read once per request). */
    private function mainColumns(): array
    {
        static $columns = null;

        return $columns ??= Schema::getColumnListing('users');
    }

    /** Has the main `users` table got the profile columns (database/main/2026_12_09_000001_*.sql)? */
    public function mainProfileReady(): bool
    {
        return !array_diff(self::PROFILE_COLUMNS, $this->mainColumns());
    }

    /**
     * Users of one role of this portal, newest first, read from the portal's own database.
     *
     * @return Collection<int, array<string,mixed>>
     */
    public function profiles(ConnectionInterface $tenant, int $userType): Collection
    {
        return $tenant->table('users')->where('user_type', $userType)
            ->orderByDesc('id')->get()
            ->map(fn ($u) => $this->profileRow($u))->values();
    }

    /** @return array<string,mixed> one user the way the User Management page needs it. */
    private function profileRow(object $u): array
    {
        $phones = $this->decodeList($u->user_phones ?? null) ?: array_values(array_filter([(string) $u->user_mobile]));
        $emails = $this->decodeList($u->user_emails ?? null) ?: array_values(array_filter([(string) $u->email]));

        return [
            'id' => (int) $u->id,
            'name' => (string) $u->user_full_name,
            'emails' => $emails,
            'phones' => $phones,
            'description' => (string) ($u->user_description ?? ''),
            'image_url' => $this->imageUrl($u->user_image_path ?? null, 200),
            'meta_title' => $u->meta_title ?? null,
            'meta_description' => $u->meta_description ?? null,
            'meta_keywords' => $u->meta_keywords ?? null,
            'meta_image_url' => $this->imageUrl($u->meta_image_path ?? null, 1200),
            'user_type' => (int) $u->user_type,
            'role_key' => self::roleSlug((int) $u->user_type),
            'role' => self::roleLabel((int) $u->user_type),
            'can_auto_publish' => (bool) ($u->can_auto_publish ?? false),
            'active' => !$u->banned,
            'created' => $u->created,
        ];
    }

    private function imageUrl(?string $path, int $size): ?string
    {
        return $path ? url('/image/' . ltrim($path, '/\\')) . '?size=' . $size : null;
    }

    /** @return string[] */
    private function decodeList(?string $json): array
    {
        $list = $json ? json_decode($json, true) : null;

        return is_array($list) ? array_values(array_filter(array_map('strval', $list), fn ($v) => $v !== '')) : [];
    }

    /** The columns of a profile form that go straight into `users` (images are handled separately). */
    private function profileFields(array $data): array
    {
        $phones = array_values($data['phones']);
        $emails = array_values($data['emails'] ?? []);
        $text = fn (string $key) => trim((string) ($data[$key] ?? '')) ?: null;

        return [
            // The first phone is the primary one: it is the mobile number (login id) and must be unique.
            'username' => mb_substr($phones[0], 0, 50),
            'user_mobile' => $phones[0],
            'email' => (string) ($emails[0] ?? ''),
            'user_full_name' => $data['name'],
            'user_type' => (int) $data['user_type'],
            'can_auto_publish' => in_array((int) $data['user_type'], [self::ROLE_DESK_REPORTER, self::ROLE_REPORTER, self::ROLE_OPINION_WRITER], true)
                && !empty($data['can_auto_publish']) ? 1 : 0,
            'user_phones' => json_encode($phones, JSON_UNESCAPED_UNICODE),
            'user_emails' => $emails ? json_encode($emails, JSON_UNESCAPED_UNICODE) : null,
            'user_description' => $text('description'),
            'meta_title' => $text('meta_title'),
            'meta_description' => $text('meta_description'),
            'meta_keywords' => $text('meta_keywords'),
        ];
    }

    /** Add a user with a role. Returns the new tenant user id. */
    public function createProfile(Portal $portal, ConnectionInterface $tenant, array $data, ?UploadedFile $image, ?UploadedFile $metaImage): int
    {
        $row = $this->profileFields($data) + ['password' => Hash::make($data['password'])] + $this->defaults();
        $saved = [];
        $id = 0;

        try {
            DB::transaction(function () use ($portal, $tenant, $row, $image, $metaImage, &$saved, &$id) {
                $tenant->transaction(function () use ($portal, $tenant, $row, $image, $metaImage, &$saved, &$id) {
                    $id = (int) $tenant->table('users')->insertGetId($row);
                    $paths = $this->storeImages($portal, $id, $image, $metaImage, $saved);
                    if ($paths) {
                        $tenant->table('users')->where('id', $id)->update($paths);
                    }
                    $this->mirror($portal, $id, $tenant->table('users')->where('id', $id)->first());
                });
            });
        } catch (Throwable $e) {
            foreach ($saved as $path) File::delete(public_path($path));
            throw $e;
        }

        return $id;
    }

    /**
     * Change a user created through User Management. Returns false if there is no such user in this portal's
     * four editorial roles, 'owner' for the owner, true on success.
     */
    public function updateProfile(
        Portal $portal, ConnectionInterface $tenant, int $id, array $data,
        ?UploadedFile $image, ?UploadedFile $metaImage, bool $clearImage, bool $clearMetaImage
    ): bool|string {
        $row = $this->own($portal, $tenant, $id);
        if (!$row) {
            return false;
        }
        if ($row->user_type == self::TYPE_OWNER) {
            return 'owner';
        }
        if (!in_array((int) $row->user_type, self::profileRoleIds(), true)) {
            return false;
        }

        $changes = $this->profileFields($data);
        if (!empty($data['password'])) {
            $changes['password'] = Hash::make($data['password']);
        }
        $saved = [];
        $oldPaths = [];

        try {
            $paths = $this->storeImages($portal, $id, $image, $metaImage, $saved);
            $changes += $paths;
            foreach (['user_image_path' => $clearImage, 'meta_image_path' => $clearMetaImage] as $column => $clear) {
                if ($clear && !isset($paths[$column])) {
                    $changes[$column] = null;
                }
                if (array_key_exists($column, $changes) && $row->{$column}) {
                    $oldPaths[] = $row->{$column};
                }
            }

            $this->write($portal, $tenant, $id, $changes);
        } catch (Throwable $e) {
            foreach ($saved as $path) File::delete(public_path($path));
            throw $e;
        }

        // Only after everything is saved: remove the pictures that were replaced or cleared.
        foreach ($oldPaths as $path) $this->deleteImage($path, (int) $portal->id, $id);

        return true;
    }

    /** Save the portal owner's avatar through the existing tenant/main user profile image columns. */
    public function updateOwnerImage(Portal $portal, ConnectionInterface $tenant, int $id, ?UploadedFile $image, bool $clearImage): bool|string
    {
        if (!Schema::connection($tenant->getName())->hasColumn('users', 'user_image_path')) {
            return 'image_column_missing';
        }

        $row = $tenant->table('users')->where('id', $id)->first();
        if (!$row || (int) $row->user_type !== self::TYPE_OWNER) {
            return false;
        }

        $saved = [];
        $oldPath = null;
        try {
            $paths = $this->storeImages($portal, $id, $image, null, $saved);
            $changes = $paths;
            if ($clearImage && !isset($paths['user_image_path'])) {
                $changes['user_image_path'] = null;
            }
            if (array_key_exists('user_image_path', $changes)) {
                $oldPath = $row->user_image_path ?? null;
                $this->write($portal, $tenant, $id, $changes);
            }
        } catch (Throwable $e) {
            foreach ($saved as $path) File::delete(public_path($path));
            throw $e;
        }

        if ($oldPath) {
            $this->deleteImage($oldPath, (int) $portal->id, $id);
        }

        return true;
    }

    /**
     * Move the uploaded pictures into this user's own folder. $saved receives every new path (so the caller can
     * remove them again if the database write fails).
     *
     * @param  string[]  $saved
     * @return array<string,string> column => new path
     */
    private function storeImages(Portal $portal, int $userId, ?UploadedFile $image, ?UploadedFile $metaImage, array &$saved): array
    {
        $paths = [];
        foreach ([['user_image_path', 'profile_', $image], ['meta_image_path', 'meta_', $metaImage]] as [$column, $prefix, $file]) {
            if (!$file) continue;

            $folder = "uploads/portal-users/{$portal->id}/{$userId}";
            File::ensureDirectoryExists(public_path($folder));
            $filename = $prefix . Str::random(20) . '.' . (strtolower((string) $file->guessExtension()) ?: 'jpg');
            $file->move(public_path($folder), $filename);

            $paths[$column] = $saved[] = "{$folder}/{$filename}";
        }

        return $paths;
    }

    /** Delete a picture, but only one that lives inside this user's own folder. */
    private function deleteImage(?string $path, int $portalId, int $userId): void
    {
        $prefix = "uploads/portal-users/{$portalId}/{$userId}/";
        if (!$path || !str_starts_with($path, $prefix)) {
            return;
        }

        $filename = substr($path, strlen($prefix));
        if ($filename === '' || basename($filename) !== $filename) {
            return;
        }

        File::delete(public_path($prefix . $filename));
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
