<?php

namespace App\Console\Commands;

use App\Models\Portal;
use App\Services\PortalUserService;
use App\Services\TenantManager;
use App\Services\TenantProvisioner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Seed predictable, local-only accounts for exercising the four User Management role paths. */
class PortalSeedUserManagementDemo extends Command
{
    protected $signature = 'portal:seed-user-management-demo {portal? : Portal ID (defaults to the uniquely named Demo Test Portal)}';
    protected $description = 'Seed local demo users for Editor, Desk Reporter, Reporter and Opinion Writer testing';

    public function handle(TenantProvisioner $provisioner, PortalUserService $users): int
    {
        if (!app()->environment(['local', 'testing'])) {
            $this->error('This seeder only runs in local or testing environments. No data was changed.');
            return self::FAILURE;
        }

        $portal = $this->argument('portal')
            ? Portal::find($this->argument('portal'))
            : Portal::whereRaw('LOWER(portal_name) = ?', ['demo test portal'])->first();

        if (!$portal) {
            $this->error('Portal not found. No data was changed.');
            return self::FAILURE;
        }
        if (!$portal->database_name || !$provisioner->databaseExists($portal->database_name)) {
            $this->error('The demo portal tenant database does not exist. No data was changed.');
            return self::FAILURE;
        }
        if (!$users->mainReady()) {
            $this->error('Main users table is missing portal_id / tenant_user_id. Import database/main/2026_11_30_000001_link_users_to_portals.sql first.');
            return self::FAILURE;
        }

        TenantManager::connect($portal);
        $tenant = DB::connection('tenant');
        $provisioner->runMigrations($tenant);
        app(config('tenancy.seeder'))->seed($tenant, $portal);

        $roleSpecs = [
            ['Editor', 'editor', false],
            ['Desk Reporter', 'desk-reporter', false],
            ['Reporter', 'reporter', true],
            ['Opinion Writer', 'opinion-writer', false],
        ];
        $definitions = [];
        foreach ($roleSpecs as $index => [$label, $role, $canAutoPublish]) {
            if ((int) $portal->id === 6) {
                // Keep the original Demo Test Portal logins stable.
                $mobile = '0197000000' . ($index + 1);
                $emailKey = ['editor', 'deck', 'reporter', 'opinion'][$index];
                $email = "demo.{$emailKey}@example.test";
                $name = "Demo {$label}";
            } else {
                $mobile = '01970000' . str_pad((string) (((int) $portal->id * 4) + $index + 1), 3, '0', STR_PAD_LEFT);
                $email = 'demo.portal' . $portal->id . '.' . str_replace('-', '.', $role) . '@example.test';
                $name = trim($portal->portal_name) . ' Test ' . $label;
            }
            $definitions[] = [$name, $role, $mobile, $email, $canAutoPublish];
        }
        $password = 'DemoPass123!';
        foreach ($definitions as [$name, $role, $mobile, $email]) {
            $existing = $tenant->table('users')->where('user_mobile', $mobile)->first();
            if ($existing && ((int) $existing->user_type !== PortalUserService::PROFILE_ROLES[$role][0]
                || mb_strtolower((string) $existing->email) !== $email)) {
                $this->error("Test mobile {$mobile} is already used by a different tenant account. No test user was changed.");
                return self::FAILURE;
            }
            if (!$existing && $users->mobileTaken($mobile, null, $portal)) {
                $this->error("Test mobile {$mobile} is already in use outside this demo account. No test user was changed.");
                return self::FAILURE;
            }
        }

        $created = 0;
        $skipped = 0;

        foreach ($definitions as [$name, $role, $mobile, $email, $canAutoPublish]) {
            $type = PortalUserService::PROFILE_ROLES[$role][0];
            $existing = $tenant->table('users')->where('user_mobile', $mobile)->first();
            if ($existing) {
                if ((int) $existing->user_type === $type && mb_strtolower((string) $existing->email) === $email) {
                    $skipped++;
                    continue;
                }
                $this->error("Test mobile {$mobile} is already used by a different tenant account. No account was overwritten.");
                return self::FAILURE;
            }
            $users->createProfile($portal, $tenant, [
                'name' => $name,
                'role' => $role,
                'user_type' => $type,
                'emails' => [$email],
                'phones' => [$mobile],
                'description' => "Local test profile for the {$role} portal workflow.",
                'password' => $password,
                'can_auto_publish' => $canAutoPublish,
            ], null, null);
            $created++;
        }

        $this->info("Demo users ready for {$portal->portal_name}: {$created} created, {$skipped} already present.");
        $this->line('Login: use each listed mobile number with password ' . $password);
        foreach ($definitions as [$name, $role, $mobile]) {
            $this->line(str_pad($role, 17) . $mobile . '  ' . $name);
        }
        $this->line('Demo Reporter has direct publishing enabled; the other two reporter roles save drafts.');

        return self::SUCCESS;
    }
}
