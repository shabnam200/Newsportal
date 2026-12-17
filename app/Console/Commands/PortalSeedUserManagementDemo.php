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

        $requestNewsId = $this->seedNewsRequestDemo($tenant);

        $this->info("Demo users ready for {$portal->portal_name}: {$created} created, {$skipped} already present.");
        $this->line('Login: use each listed mobile number with password ' . $password);
        foreach ($definitions as [$name, $role, $mobile]) {
            $this->line(str_pad($role, 17) . $mobile . '  ' . $name);
        }
        $this->line('Demo Reporter has direct publishing enabled; the other two reporter roles save drafts.');
        $this->line("Pending News Request demo story ready: ID {$requestNewsId}. Log in as desk-reporter to review it.");

        return self::SUCCESS;
    }

    private function seedNewsRequestDemo($tenant): int
    {
        $submitter = $tenant->table('users')
            ->where('user_type', PortalUserService::ROLE_OPINION_WRITER)
            ->where('can_auto_publish', 0)
            ->orderBy('id')->first();
        if (!$submitter) {
            throw new \RuntimeException('A demo Opinion Writer without auto-publish permission is required.');
        }

        $category = $tenant->table('categories')->where('level', 1)->where('status', 1)->orderBy('id')->first();
        if (!$category) {
            $position = (int) $tenant->table('categories')->whereNull('parent_id')->max('sort_order');
            $categoryId = (int) $tenant->table('categories')->insertGetId([
                'parent_id' => null, 'level' => 1, 'sort_order' => $position + 1,
                'title' => 'Demo', 'name' => 'Demo', 'en_name' => 'Demo', 'key_name' => 'demo-news-request',
                'keywords' => 'Demo news request', 'description' => 'Demo category for the News Request workflow.',
                'status' => 1, 'creator' => 0, 'header_visibility' => 1, 'footer_visibility' => 1,
            ]);
        } else {
            $categoryId = (int) $category->id;
        }

        $newsTypeId = (int) $tenant->table('news_type_info')->where('type_status', 1)
            ->orderBy('news_type_id')->value('news_type_id');
        if ($newsTypeId < 1) {
            throw new \RuntimeException('No active news type exists in this tenant.');
        }

        $reporter = $tenant->table('users')->where('user_type', PortalUserService::ROLE_REPORTER)
            ->orderBy('id')->first(['id', 'user_full_name']);
        $reporterId = (int) ($reporter->id ?? 0);
        $reporterName = trim((string) ($reporter->user_full_name ?? '')) ?: 'Demo Reporter';

        if ($reporterId < 1) {
            $this->warn('Skipping demo news request because no Reporter user exists.');
            return 0;
        }

        $sourceLink = 'https://example.com/demo-news-request';
        $existingNewsId = (int) ($tenant->table('news_info')->where('news_source_link', $sourceLink)->value('news_id') ?? 0);
        $zone = $tenant->table('app_config')->value('time_zone') ?: 'Asia/Dhaka';
        $now = now($zone);
        $headline = 'Demo News Request: pending editorial review';
        $brief = 'A sample story submitted by an Opinion Writer with auto publish disabled.';
        $body = '<div class="news-section" data-section="1"><p>This sample story is waiting in the News Request queue. Approve it to publish, or reject it to keep it as a draft.</p></div>';

        return (int) $tenant->transaction(function () use ($tenant, $submitter, $categoryId, $newsTypeId, $reporterId, $reporterName, $sourceLink, $existingNewsId, $now, $headline, $brief, $body) {
            if ($existingNewsId > 0) {
                $newsId = $existingNewsId;
                $tenant->table('news_common_info')->where('news_id', $newsId)->update([
                    'news_status' => 7,
                    'news_publisher' => $submitter->id,
                    'news_approver' => 0,
                    'news_mod_date' => $now->toDateString(),
                    'news_mod_time' => $now->format('H:i:s'),
                ]);
            } else {
                $newsId = (int) $tenant->table('news_common_info')->insertGetId([
                    'news_headline' => $headline, 'headline_tag' => 'Demo Request', 'news_details_brief' => $brief,
                    'news_reporter' => mb_substr($reporterName, 0, 100), 'author_id' => $reporterId, 'img_ext' => '',
                    'cat_id' => $categoryId, 'cat_child_1' => 0, 'cat_child_2' => 0, 'page_id' => null,
                    'news_status' => 7, 'news_type' => $newsTypeId, 'spc_type' => 0, 'catStatus' => 1, 'latestStatus' => 1,
                    'news_pub_date' => $now->toDateString(), 'news_pub_time' => $now->format('H:i:s'),
                    'news_mod_date' => $now->toDateString(), 'news_mod_time' => $now->format('H:i:s'),
                    'news_publisher' => $submitter->id, 'news_approver' => 0,
                ]);
                $tenant->table('news_info')->insert([
                    'news_id' => $newsId, 'news_slug' => 'demo-news-request-' . $newsId,
                    'news_sub_headline' => 'Sample story for the editorial approval flow', 'news_details' => $body,
                    'img_caption' => '', 'video_link' => null, 'video_caption' => null, 'audio_link' => null,
                    'audio_caption' => null, 'news_source' => 'News Request Demo', 'news_source_link' => $sourceLink,
                    'news_area' => null, 'news_zone' => null, 'copy_protection_status' => 0,
                    'division_id' => null, 'district_id' => null, 'upazila_id' => null,
                ]);
                $tenant->table('news_writer_info')->insert([
                    'news_id' => $newsId, 'writer_type' => 1, 'author_ids' => $reporterId, 'author_name' => $reporterName,
                ]);
                $tenant->table('news_seo_info')->insert([
                    'news_id' => $newsId, 'seo_title' => $headline, 'seo_keyword' => 'demo, news request',
                    'seo_description' => $brief, 'seo_image_path' => null,
                ]);
            }

            $request = $tenant->table('news_requests')->where('news_id', $newsId)->first();
            $requestValues = [
                'submitted_by' => $submitter->id, 'status' => 'pending', 'reviewed_by' => null,
                'reviewed_at' => null, 'updated_at' => $now,
            ];
            if ($request) {
                $tenant->table('news_requests')->where('news_id', $newsId)->update($requestValues);
            } else {
                $tenant->table('news_requests')->insert($requestValues + [
                    'news_id' => $newsId, 'created_at' => $now,
                ]);
            }

            return $newsId;
        });
    }
}
