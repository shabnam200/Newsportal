<?php

namespace App\Console\Commands;

use App\Models\Portal;
use App\Services\TenantManager;
use App\Services\TenantProvisioner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PortalSeedSiteSettingsDemo extends Command
{
    protected $signature = 'portal:seed-site-settings-demo {portal : Portal ID; only empty Portal Info fields are filled}';
    protected $description = 'Fill blank Portal Info fields with safe demo values for UI preview';

    public function handle(TenantProvisioner $provisioner): int
    {
        $portal = Portal::find($this->argument('portal'));
        if (!$portal) {
            $this->error('Portal not found.');
            return self::FAILURE;
        }

        if (mb_strtolower(trim((string) $portal->portal_name)) !== 'it lab') {
            $this->error('The requested portal is not the expected IT Lab portal; no settings were changed.');
            return self::FAILURE;
        }

        if (!$portal->database_name || !$provisioner->databaseExists($portal->database_name)) {
            $this->error('The selected portal database does not exist; no settings were changed.');
            return self::FAILURE;
        }

        TenantManager::connect($portal);
        $db = DB::connection('tenant');
        if (!Schema::connection('tenant')->hasTable('app_config') || !$db->table('app_config')->where('id', 1)->exists()) {
            $this->error('Portal settings row is missing; no settings were changed.');
            return self::FAILURE;
        }

        $sampleLogo = 'images/demo/logo.svg';
        $values = [
            'portal_name' => 'IT Lab সংবাদ',
            'portal_link' => 'https://itlab.example',
            'web_title' => 'IT Lab সংবাদ | সর্বশেষ খবর',
            'web_keyword' => 'আইটি ল্যাব, সংবাদ, বাংলাদেশ, প্রযুক্তি, শিক্ষা',
            'web_description' => 'IT Lab সংবাদে পড়ুন দেশ-বিদেশ, প্রযুক্তি, শিক্ষা ও জীবনযাপনের সর্বশেষ খবর।',
            'brand_logo_path' => $sampleLogo,
            'banner_logo_path' => $sampleLogo,
            'favicon_path' => $sampleLogo,
            'default_meta_image_path' => $sampleLogo,
            'brand_logo_alt' => 'IT Lab সংবাদ',
            'header_tagline_bn' => 'সত্য ও সময়ের সংবাদ',
            'header_tagline_en' => 'Trusted news, on time',
            'header_date_bn_enabled' => 1,
            'header_date_en_enabled' => 1,
            'portal_fb_link' => 'https://facebook.com/itlabnews',
            'portal_tw_link' => 'https://x.com/itlabnews',
            'portal_yt_link' => 'https://youtube.com/@itlabnews',
            'portal_ig_link' => 'https://instagram.com/itlabnews',
            'portal_linkedin_link' => 'https://linkedin.com/company/itlabnews',
            'portal_tiktok_link' => 'https://tiktok.com/@itlabnews',
            'footer_logo_path' => $sampleLogo,
            'footer_partner_logo_path' => $sampleLogo,
            'footer_tagline_bn' => 'দেশ ও বিশ্বের নির্ভরযোগ্য খবর, সবার আগে।',
            'footer_tagline_en' => 'Reliable news from home and around the world.',
            'footer_social_heading' => 'অনুসরণ করুন',
            'footer_apps_heading' => 'আমাদের অ্যাপ ডাউনলোড করুন',
            'footer_google_play_url' => 'https://play.google.com/store/apps/details?id=example.itlab',
            'footer_app_store_url' => 'https://apps.apple.com/app/it-lab-news/id0000000000',
            'footer_sites_json' => json_encode([
                ['label' => 'IT Lab শিক্ষা', 'url' => 'https://education.itlab.example'],
                ['label' => 'IT Lab প্রযুক্তি', 'url' => 'https://technology.itlab.example'],
                ['label' => 'IT Lab ব্যবসা', 'url' => 'https://business.itlab.example'],
                ['label' => 'IT Lab খেলাধুলা', 'url' => 'https://sports.itlab.example'],
                ['label' => 'IT Lab বিনোদন', 'url' => 'https://entertainment.itlab.example'],
                ['label' => 'IT Lab আন্তর্জাতিক', 'url' => 'https://world.itlab.example'],
                ['label' => 'IT Lab মতামত', 'url' => 'https://opinion.itlab.example'],
                ['label' => 'IT Lab ভিডিও', 'url' => 'https://video.itlab.example'],
                ['label' => 'IT Lab চাকরি', 'url' => 'https://jobs.itlab.example'],
                ['label' => 'IT Lab জীবনযাপন', 'url' => 'https://lifestyle.itlab.example'],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'footer_legal_links_json' => json_encode([
                ['label' => 'আমাদের সম্পর্কে', 'url' => 'https://itlab.example/about'],
                ['label' => 'গোপনীয়তা নীতি', 'url' => 'https://itlab.example/privacy'],
                ['label' => 'যোগাযোগ', 'url' => 'https://itlab.example/contact'],
                ['label' => 'শর্তাবলি', 'url' => 'https://itlab.example/terms'],
                ['label' => 'বিজ্ঞাপন', 'url' => 'https://itlab.example/advertise'],
                ['label' => 'সাইটম্যাপ', 'url' => 'https://itlab.example/sitemap'],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'registration_no' => 'DA-ITL-2026-001',
            'editor_info_bn' => 'সম্পাদক: নমুনা সম্পাদক | প্রকাশক: IT Lab',
            'editor_info_en' => 'Editor: Sample Editor | Publisher: IT Lab',
            'email' => 'news@itlab.example',
            'contact' => '০১৭০০-১২৩৪৫৬',
            'address' => 'জিন্দাবাজার, সিলেট, বাংলাদেশ',
            'address_en' => 'Zindabazar, Sylhet, Bangladesh',
            'footer_family_url' => 'https://itlab.example/about',
            'footer_privacy_url' => 'https://itlab.example/privacy',
            'footer_partner_name' => 'IT Lab Digital',
            'footer_partner_url' => 'https://digital.itlab.example',
            'footer_copyright_bn' => 'স্বত্ব © ২০২৬ IT Lab সংবাদ',
            'footer_copyright_en' => 'Copyright © 2026 IT Lab News',
            'footer_builder_name' => 'IT Lab Web Team',
            'footer_builder_url' => 'https://itlab.example',
        ];

        $columns = array_flip(Schema::connection('tenant')->getColumnListing('app_config'));
        $values = array_intersect_key($values, $columns);
        $seeded = [];

        $db->transaction(function () use ($db, $values, &$seeded) {
            foreach ($values as $column => $value) {
                $query = $db->table('app_config')->where('id', 1)
                    ->where(function ($builder) use ($column) {
                        $builder->whereNull($column)->orWhereRaw("TRIM(`{$column}`) = ''");
                    });
                if (in_array($column, ['footer_sites_json', 'footer_legal_links_json'], true)) {
                    $query->orWhere(function ($builder) use ($column) {
                        $builder->where('id', 1)->whereRaw("TRIM(`{$column}`) = '[]'");
                    });
                }
                if ($query->update([$column => $value])) $seeded[] = $column;
            }
        });

        $this->info('Portal Info demo data added to blank fields only for ' . $portal->portal_name . '.');
        $this->line(count($seeded) . ' field(s) filled; existing values were preserved.');
        $this->line('Preview the result at /site-settings. Sample URLs use the reserved .example domain.');

        return self::SUCCESS;
    }
}
