<?php

namespace App\Console\Commands;

use App\Models\Portal;
use App\Services\TenantManager;
use App\Services\TenantProvisioner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Fills ONE portal with demo data so the website can be tested without typing everything by hand:
 * categories, site settings, and 18 news (cover image, tags, source, SEO).
 *
 *   php artisan portal:seed-demo 1            add demo data (skips what already exists)
 *   php artisan portal:seed-demo 1 --reset    remove earlier demo news first, then add again
 *   php artisan portal:seed-demo              no id: uses the portal whose database exists (or lists them)
 *   php artisan portal:seed-demo 1 --repair   create the missing tenant database (schema + first rows) first
 *
 * Images are NOT uploaded: they point at ../deus-nuxt/public/img/content/grid/*.jpg, which the /image/...
 * route already serves (config/images.php additional_roots). Keep the deus-nuxt folder next to this project.
 */
class PortalSeedDemo extends Command
{
    protected $signature = 'portal:seed-demo {portal? : Portal id (optional)} {--reset : Delete earlier demo news before seeding} {--repair : Create the tenant database if it is missing}';
    protected $description = 'Seed demo categories, site settings and news into one portal (for testing)';

    private const SOURCE_MARK = 'https://example.com/';

    public function handle(TenantProvisioner $provisioner): int
    {
        $portal = $this->pickPortal($provisioner);
        if (!$portal) {
            return self::FAILURE;
        }

        if (!$portal->database_name || !$provisioner->databaseExists($portal->database_name)) {
            if (!$this->option('repair')) {
                $this->error("The database \"{$portal->database_name}\" of portal {$portal->id} does not exist in MySQL.");
                $this->line('Fix 1: create it now, then seed:   php artisan portal:seed-demo ' . $portal->id . ' --repair');
                $this->line('Fix 2: use a portal whose database exists (see the list below).');
                $this->listPortals($provisioner);
                return self::FAILURE;
            }
            $this->line("Creating database \"{$portal->database_name}\" ...");
            $provisioner->provision($portal);
        }

        TenantManager::connect($portal);
        $db = DB::connection('tenant');

        if ($this->option('reset')) {
            $this->resetDemoNews($db);
        }

        $categoryIds = $this->seedCategories($db);
        $this->seedSettings($db);
        $count = $this->seedNews($db, $categoryIds);

        $this->info("Done for \"{$portal->portal_name}\": " . count($categoryIds) . ' categories, site settings, ' . $count . ' new news added.');
        $this->line('Check:  /news/management  and  /api/v1/site-settings');

        return self::SUCCESS;
    }

    private function pickPortal(TenantProvisioner $provisioner): ?Portal
    {
        $id = $this->argument('portal');
        if ($id !== null && $id !== '') {
            $portal = Portal::find($id);
            if (!$portal) {
                $this->error("Portal {$id} not found.");
                $this->listPortals($provisioner);
            }
            return $portal;
        }

        $withDb = Portal::whereNotNull('database_name')->get()
            ->filter(fn (Portal $p) => $provisioner->databaseExists($p->database_name))->values();
        if ($withDb->count() === 1) {
            $this->line("Using portal {$withDb[0]->id} ({$withDb[0]->portal_name}).");
            return $withDb[0];
        }
        $this->error($withDb->isEmpty() ? 'No portal has a tenant database yet.' : 'More than one portal has a database - choose one.');
        $this->listPortals($provisioner);
        return null;
    }

    private function listPortals(TenantProvisioner $provisioner): void
    {
        $rows = Portal::orderBy('id')->get()->map(fn (Portal $p) => [
            $p->id, $p->portal_name, $p->database_name ?: '-',
            $p->database_name && $provisioner->databaseExists($p->database_name) ? 'yes' : 'NO',
        ])->all();
        $this->table(['Portal id', 'Name', 'Database', 'Database exists?'], $rows);
        $this->line('Run again with the id of a portal that says "yes":  php artisan portal:seed-demo <id>');
    }

    private function resetDemoNews($db): void
    {
        $ids = $db->table('news_info')->where('news_source_link', 'like', self::SOURCE_MARK . '%')->pluck('news_id')->all();
        foreach ($ids as $id) {
            foreach (['news_image_info', 'news_tag_info', 'news_writer_info', 'news_seo_info', 'news_info', 'news_common_info'] as $table) {
                if (Schema::connection('tenant')->hasTable($table)) {
                    $db->table($table)->where('news_id', $id)->delete();
                }
            }
        }
        $this->line('Removed ' . count($ids) . ' earlier demo news.');
    }

    /** @return array<string,int> key_name => category id */
    private function seedCategories($db): array
    {
        $rows = [
            ['বাংলাদেশ', 'Bangladesh', 'বাংলাদেশ, দেশের খবর, জাতীয়', 'বাংলাদেশের সর্বশেষ খবর'],
            ['বিশ্ব', 'World', 'বিশ্ব, আন্তর্জাতিক, বিদেশ', 'বিশ্বের সর্বশেষ খবর'],
            ['খেলা', 'Sports', 'খেলা, ক্রিকেট, ফুটবল', 'খেলার সর্বশেষ খবর'],
            ['বিনোদন', 'Entertainment', 'বিনোদন, সিনেমা, গান', 'বিনোদন জগতের খবর'],
            ['জীবনযাপন', 'Lifestyle', 'জীবনযাপন, স্বাস্থ্য, ভ্রমণ', 'জীবনযাপনের নানা পরামর্শ'],
            ['বাণিজ্য', 'Business', 'বাণিজ্য, অর্থনীতি, বাজার', 'অর্থনীতি ও বাজারের খবর'],
        ];

        $ids = [];
        foreach ($rows as [$name, $en, $keywords, $description]) {
            $key = Str::lower($en);
            $existing = $db->table('categories')->where('level', 1)->where(fn ($q) => $q->where('key_name', $key)->orWhere('name', $name))->first();
            if ($existing) {
                if ((int) $existing->status !== 1) {
                    $db->table('categories')->where('id', $existing->id)->update(['status' => 1]);
                }
                $ids[$key] = (int) $existing->id;
                continue;
            }
            $ids[$key] = (int) $db->table('categories')->insertGetId([
                'parent_id' => null, 'level' => 1, 'title' => $name, 'name' => $name, 'en_name' => $en, 'key_name' => $key,
                'keywords' => $keywords, 'description' => $description, 'status' => 1, 'creator' => 0,
            ]);
        }

        return $ids;
    }

    private function seedSettings($db): void
    {
        // A simple demo logo, written under public/ (the API returns it as brand_logo_path_url).
        $dir = public_path('images/demo');
        File::ensureDirectoryExists($dir);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="320" height="80" viewBox="0 0 320 80"><circle cx="40" cy="40" r="22" fill="#f6a21a"/>'
            . '<text x="76" y="52" font-family="Arial, sans-serif" font-size="34" font-weight="700" fill="#111">Amar News</text></svg>';
        File::put($dir . '/logo.svg', $svg);

        $values = [
            'portal_name' => 'আমার নিউজ', 'portal_link' => 'https://example.com',
            'web_title' => 'আমার নিউজ | সর্বশেষ সংবাদ', 'web_keyword' => 'খবর, বাংলাদেশ, বিশ্ব, খেলা, বিনোদন',
            'web_description' => 'আমার নিউজে পড়ুন দেশ-বিদেশের সর্বশেষ সংবাদ, খেলা, বিনোদন ও বাণিজ্যের খবর।',
            'brand_logo_path' => 'images/demo/logo.svg', 'brand_logo_alt' => 'আমার নিউজ',
            'header_tagline_bn' => 'সত্য ও নিরপেক্ষ সংবাদ', 'header_tagline_en' => 'Truth and impartial news',
            'header_date_bn_enabled' => 1, 'header_date_en_enabled' => 1,
            'portal_fb_link' => 'https://facebook.com/', 'portal_tw_link' => 'https://x.com/',
            'portal_yt_link' => 'https://youtube.com/', 'portal_ig_link' => 'https://instagram.com/',
            'portal_linkedin_link' => 'https://linkedin.com/',
            'footer_tagline_bn' => 'দেশ ও বিশ্বের খবর, সবার আগে', 'footer_tagline_en' => 'News from home and the world, first',
            'registration_no' => 'DA-12345', 'editor_info_bn' => 'সম্পাদক ও প্রকাশক: নমুনা সম্পাদক',
            'editor_info_en' => 'Editor & Publisher: Sample Editor',
            'email' => 'info@example.com', 'contact' => '০১৭০০-০০০০০০', 'address' => 'সিলেট, বাংলাদেশ', 'address_en' => 'Sylhet, Bangladesh',
            'footer_family_url' => 'https://example.com/', 'footer_privacy_url' => 'https://example.com/privacy',
            'footer_partner_name' => 'নমুনা পার্টনার', 'footer_partner_url' => 'https://example.com/partner',
            'footer_copyright_bn' => 'স্বত্ব © ২০২৬ আমার নিউজ', 'footer_copyright_en' => 'Copyright © 2026 Amar News',
            'footer_builder_name' => 'Built by Sample Dev', 'footer_builder_url' => 'https://example.com/',
        ];

        // Only columns that exist in this tenant database are written (older tenants may lack some).
        $columns = array_flip(Schema::connection('tenant')->getColumnListing('app_config'));
        $values = array_intersect_key($values, $columns);

        if ($db->table('app_config')->where('id', 1)->exists()) {
            $db->table('app_config')->where('id', 1)->update($values);
        } else {
            $db->table('app_config')->insert(['id' => 1, 'time_zone' => 'Asia/Dhaka', 'last_modifier' => 0] + $values);
        }
        $this->line('Site settings saved.');
    }

    private function seedNews($db, array $cat): int
    {
        $zone = $db->table('app_config')->value('time_zone') ?: 'Asia/Dhaka';
        $text = 'এটি পরীক্ষামূলক সংবাদের বিস্তারিত অংশ। পরে এখানে আসল সংবাদ বসানো হবে।';

        $hasReporters = Schema::connection('tenant')->hasTable('reporters');
        $reporterId = null;
        if ($hasReporters) {
            $reporterId = $db->table('reporters')->where('name', 'নমুনা প্রতিবেদক')->value('id')
                ?: $db->table('reporters')->insertGetId(['name' => 'নমুনা প্রতিবেদক']);
        }

        // [category key, status, type, headline, brief, body, tags, source, link, image no.]
        // status: 1 Lead, 2 Top, 5 General | type: 1 Normal, 2 Photo, 3 Video
        $news = [
            ['bangladesh', 1, 1, 'রাজধানীতে শীতের সকালে বাড়ছে যানজট', 'সকালের ব্যস্ত সময়ে প্রধান সড়কগুলোতে যান চলাচল ধীর হয়ে পড়ছে।', 'রাজধানীর কয়েকটি প্রধান সড়কে সকালের ব্যস্ত সময়ে যান চলাচল ধীর হয়ে পড়ছে। শীতের কুয়াশায় দৃষ্টিসীমা কমে যাওয়ায় চালকেরা সাবধানে গাড়ি চালাচ্ছেন। এতে অফিসগামী মানুষের ভোগান্তি বেড়েছে।', ['যানজট', 'রাজধানী', 'ঢাকা', 'শীত', 'কর্মজীবী'], 'নিজস্ব প্রতিবেদক', 'news/1', 9],
            ['bangladesh', 2, 1, 'সিলেটে নদীভাঙনে ঝুঁকিতে কয়েকটি পরিবার', 'নদীর পানি বাড়ায় ভাঙন দেখা দিয়েছে, প্রশাসন পরিস্থিতি দেখছে।', 'সিলেটের কয়েকটি এলাকায় নদীর পানি বাড়ার ফলে ভাঙন দেখা দিয়েছে। স্থানীয় বাসিন্দারা ঝুঁকিতে থাকা বাড়িঘর থেকে জিনিসপত্র সরিয়ে নিচ্ছেন। প্রশাসন পরিস্থিতি পর্যবেক্ষণ করছে।', ['নদীভাঙন', 'সিলেট', 'বন্যা', 'ঝুঁকি', 'প্রশাসন'], 'সিলেট প্রতিনিধি', 'news/2', 21],
            ['bangladesh', 5, 2, 'তেঁতুলিয়ায় মৌসুমের সর্বনিম্ন তাপমাত্রা', 'শীতের কারণে উত্তরাঞ্চলে জনজীবনে প্রভাব পড়েছে।', 'উত্তরাঞ্চলে এ মৌসুমের সর্বনিম্ন তাপমাত্রা রেকর্ড করা হয়েছে। ঘন কুয়াশা ও হিমেল হাওয়ায় জনজীবনে প্রভাব পড়েছে। নিম্ন আয়ের মানুষের জন্য শীতবস্ত্র বিতরণ চলছে।', ['তাপমাত্রা', 'তেঁতুলিয়া', 'শীত', 'কুয়াশা', 'উত্তরাঞ্চল'], 'পঞ্চগড় প্রতিনিধি', 'news/3', 28],
            ['bangladesh', 5, 1, 'খুলনায় সড়ক সংস্কারকাজ শুরু', 'কাজ চলায় কয়েকটি এলাকায় যান চলাচলে ধীরগতি।', 'খুলনা শহরের কয়েকটি সড়কে সংস্কারকাজ শুরু হয়েছে। কাজ চলাকালে যান চলাচলে ধীরগতি দেখা যাচ্ছে। কর্তৃপক্ষ বিকল্প সড়ক ব্যবহারের পরামর্শ দিয়েছে।', ['খুলনা', 'সড়ক সংস্কার', 'যান চলাচল', 'উন্নয়ন'], 'খুলনা প্রতিনিধি', 'news/4', 10],
            ['world', 2, 1, 'জলবায়ু তহবিল নিয়ে নতুন প্রস্তাব', 'আলোচনায় উন্নয়নশীল দেশগুলোর জন্য তহবিল বাড়ানোর কথা উঠেছে।', 'জলবায়ু পরিবর্তন মোকাবিলায় নতুন তহবিল নিয়ে আলোচনা হয়েছে। উন্নয়নশীল দেশগুলোর জন্য সহায়তা বাড়ানোর প্রস্তাব এসেছে। বিষয়টি নিয়ে পরবর্তী বৈঠকে আরও আলোচনা হবে।', ['জলবায়ু', 'জলবায়ু তহবিল', 'পরিবেশ', 'আন্তর্জাতিক'], 'আন্তর্জাতিক ডেস্ক', 'world/5', 14],
            ['world', 5, 3, 'ইউরোপে জ্বালানির দাম কমার ইঙ্গিত', 'সরবরাহ বাড়ায় বাজারে স্বস্তি ফিরছে বলে মনে করছেন বিশ্লেষকেরা।', 'ইউরোপে জ্বালানির সরবরাহ বাড়ায় দাম কিছুটা কমার ইঙ্গিত পাওয়া যাচ্ছে। বিশ্লেষকেরা বলছেন, শীতের চাহিদা মেটাতে মজুত যথেষ্ট রয়েছে। বাজার পরিস্থিতির ওপর নজর রাখা হচ্ছে।', ['ইউরোপ', 'জ্বালানি', 'তেলের দাম', 'অর্থনীতি'], 'আন্তর্জাতিক ডেস্ক', 'world/6', 15],
            ['world', 5, 1, 'এশিয়ার বাজারে মুদ্রার ওঠানামা', 'সপ্তাহজুড়ে বিনিময় হারে সামান্য পরিবর্তন দেখা গেছে।', 'এশিয়ার বিভিন্ন দেশের মুদ্রার বিনিময় হারে সপ্তাহজুড়ে সামান্য ওঠানামা দেখা গেছে। অর্থনীতিবিদেরা বলছেন, বৈশ্বিক বাজারের পরিস্থিতির প্রভাব এতে পড়েছে।', ['এশিয়া', 'মুদ্রা', 'বিনিময় হার', 'বাজার'], 'অর্থনীতি ডেস্ক', 'world/7', 16],
            ['world', 5, 2, 'প্রশান্ত মহাসাগরে ঘূর্ণিঝড়ের সতর্কতা', 'উপকূলীয় এলাকায় সতর্কবার্তা জারি করা হয়েছে।', 'প্রশান্ত মহাসাগরে সৃষ্ট ঘূর্ণিঝড়ের কারণে উপকূলীয় এলাকাগুলোতে সতর্কবার্তা জারি করা হয়েছে। জেলেদের সাগরে না যাওয়ার পরামর্শ দেওয়া হয়েছে। আশ্রয়কেন্দ্র প্রস্তুত রাখা হয়েছে।', ['ঘূর্ণিঝড়', 'প্রশান্ত মহাসাগর', 'সতর্কতা', 'উপকূল'], 'আন্তর্জাতিক ডেস্ক', 'world/8', 20],
            ['sports', 1, 1, 'টাইগারদের জয়ে সিরিজ নিশ্চিত', 'শেষ ম্যাচে দারুণ খেলে সিরিজ নিজেদের করে নিয়েছে দল।', 'শেষ ম্যাচে দারুণ খেলে সিরিজ নিজেদের করে নিয়েছে বাংলাদেশ দল। ব্যাটার ও বোলারদের সম্মিলিত পারফরম্যান্সে জয় এসেছে। সমর্থকেরা মাঠে উচ্ছ্বাসে মেতে ওঠেন।', ['ক্রিকেট', 'বাংলাদেশ দল', 'সিরিজ', 'টাইগার'], 'ক্রীড়া প্রতিবেদক', 'sports/9', 11],
            ['sports', 5, 1, 'প্রিমিয়ার লিগে শীর্ষে সিলেট', 'টানা জয়ে পয়েন্ট তালিকার শীর্ষে উঠেছে দলটি।', 'টানা জয়ে পয়েন্ট তালিকার শীর্ষে উঠেছে সিলেটের দল। কোচ খেলোয়াড়দের পারফরম্যান্সে সন্তোষ প্রকাশ করেছেন। পরের ম্যাচের প্রস্তুতি শুরু হয়েছে।', ['প্রিমিয়ার লিগ', 'সিলেট', 'ফুটবল', 'পয়েন্ট তালিকা'], 'সিলেট প্রতিনিধি', 'sports/10', 12],
            ['sports', 5, 3, 'জাতীয় ক্রীড়া প্রতিযোগিতার সূচি ঘোষণা', 'আগামী মাসে শুরু হবে প্রতিযোগিতা।', 'জাতীয় ক্রীড়া প্রতিযোগিতার সূচি ঘোষণা করা হয়েছে। আগামী মাসে শুরু হবে প্রতিযোগিতা, যেখানে বিভিন্ন জেলার খেলোয়াড়েরা অংশ নেবেন। আয়োজকেরা প্রস্তুতি প্রায় শেষ করেছেন।', ['জাতীয় ক্রীড়া', 'প্রতিযোগিতা', 'ক্রীড়া সূচি'], 'ক্রীড়া ডেস্ক', 'sports/11', 13],
            ['entertainment', 5, 1, 'নতুন সিনেমার ট্রেলার প্রকাশ', 'দর্শকদের মধ্যে ছবিটি নিয়ে আগ্রহ তৈরি হয়েছে।', 'নতুন সিনেমার ট্রেলার প্রকাশের পর দর্শকদের মধ্যে ছবিটি নিয়ে আগ্রহ তৈরি হয়েছে। নির্মাতারা জানিয়েছেন, ছবিটি আগামী মাসে মুক্তি পেতে পারে।', ['সিনেমা', 'ট্রেলার', 'চলচ্চিত্র', 'বিনোদন'], 'বিনোদন প্রতিবেদক', 'entertainment/12', 17],
            ['entertainment', 5, 2, 'সংগীত উৎসবে মাতালেন শিল্পীরা', 'তিন দিনের উৎসবে দর্শকের ভিড় ছিল চোখে পড়ার মতো।', 'তিন দিনের সংগীত উৎসবে দেশের নামী শিল্পীরা পরিবেশনা করেছেন। দর্শকের ভিড় ছিল চোখে পড়ার মতো। শেষ দিনে বিশেষ কনসার্টের আয়োজন ছিল।', ['সংগীত', 'উৎসব', 'কনসার্ট', 'শিল্পী'], 'বিনোদন ডেস্ক', 'entertainment/13', 18],
            ['entertainment', 5, 1, 'ওটিটিতে আসছে নতুন ওয়েব সিরিজ', 'আগামী সপ্তাহে প্রথম পর্ব দেখা যাবে।', 'আগামী সপ্তাহে একটি নতুন ওয়েব সিরিজের প্রথম পর্ব ওটিটি প্ল্যাটফর্মে দেখা যাবে। সিরিজটিতে পরিচিত কয়েকজন অভিনেতা কাজ করেছেন।', ['ওটিটি', 'ওয়েব সিরিজ', 'নাটক', 'বিনোদন'], 'বিনোদন প্রতিবেদক', 'entertainment/14', 19],
            ['lifestyle', 5, 1, 'শীতে ত্বকের যত্নে সহজ কিছু উপায়', 'পর্যাপ্ত পানি পান ও ময়শ্চারাইজার ব্যবহারের পরামর্শ চিকিৎসকদের।', 'শীতে ত্বক শুষ্ক হয়ে যায়, তাই পর্যাপ্ত পানি পান করা জরুরি। চিকিৎসকেরা নিয়মিত ময়শ্চারাইজার ব্যবহারের পরামর্শ দিয়েছেন। গোসলের জন্য কুসুম গরম পানি ব্যবহার করা ভালো।', ['ত্বকের যত্ন', 'শীত', 'স্বাস্থ্য', 'জীবনযাপন'], 'স্বাস্থ্য ডেস্ক', 'lifestyle/15', 22],
            ['lifestyle', 5, 1, 'ঘরে বসে স্বাস্থ্যকর নাস্তার রেসিপি', 'অল্প সময়ে তৈরি করা যায় এমন কিছু পদ।', 'অল্প সময়ে ঘরে তৈরি করা যায় এমন কিছু স্বাস্থ্যকর নাস্তার পদ আছে। সবজি, ডিম ও বাদাম দিয়ে সহজেই পুষ্টিকর নাস্তা বানানো সম্ভব।', ['রেসিপি', 'স্বাস্থ্যকর খাবার', 'নাস্তা', 'রান্না'], 'জীবনযাপন ডেস্ক', 'lifestyle/16', 23],
            ['business', 5, 1, 'শেয়ারবাজারে সূচকের উত্থান', 'লেনদেনের শেষ দিকে সূচক বেড়েছে।', 'লেনদেনের শেষ দিকে শেয়ারবাজারে সূচক বেড়েছে। বিনিয়োগকারীদের অংশগ্রহণ বাড়ায় লেনদেনের পরিমাণও বেড়েছে। বিশ্লেষকেরা সতর্ক থেকে বিনিয়োগের পরামর্শ দিয়েছেন।', ['শেয়ারবাজার', 'সূচক', 'বিনিয়োগ', 'অর্থনীতি'], 'অর্থনীতি ডেস্ক', 'business/17', 24],
            ['business', 5, 3, 'রপ্তানি আয় বেড়েছে ১২ শতাংশ', 'গত মাসের তুলনায় আয় বাড়ার তথ্য দিয়েছে কর্তৃপক্ষ।', 'গত মাসের তুলনায় রপ্তানি আয় ১২ শতাংশ বেড়েছে বলে জানিয়েছে কর্তৃপক্ষ। তৈরি পোশাক খাতে আয় বাড়ায় সামগ্রিক রপ্তানি বেড়েছে।', ['রপ্তানি', 'রপ্তানি আয়', 'তৈরি পোশাক', 'বাণিজ্য'], 'বাণিজ্য প্রতিবেদক', 'business/18', 25],
        ];
        $videoUrl = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';

        $added = 0;
        foreach ($news as $i => [$catKey, $status, $type, $headline, $brief, $body, $tags, $source, $link, $img]) {
            if ($db->table('news_common_info')->where('news_headline', $headline)->exists()) {
                continue; // already there
            }
            // newest first: story 1 is the latest, each next one 17 minutes older
            $when = now($zone)->subMinutes(($i + 1) * 17);
            $imagePath = "img/content/grid/grid_post_{$img}.jpg";

            $db->transaction(function () use ($db, $cat, $catKey, $status, $type, $headline, $brief, $body, $tags, $source, $link, $imagePath, $when, $videoUrl, $reporterId) {
                $id = $db->table('news_common_info')->insertGetId([
                    'news_headline' => $headline, 'headline_tag' => '', 'news_details_brief' => $brief,
                    'news_reporter' => 'নমুনা প্রতিবেদক', 'author_id' => $reporterId, 'img_ext' => '.jpg',
                    'cat_id' => $cat[$catKey], 'cat_child_1' => 0, 'cat_child_2' => 0, 'page_id' => null,
                    'news_status' => $status, 'news_type' => $type, 'spc_type' => 0, 'catStatus' => 1, 'latestStatus' => 1,
                    'news_pub_date' => $when->toDateString(), 'news_pub_time' => $when->format('H:i:s'),
                    'news_mod_date' => $when->toDateString(), 'news_mod_time' => $when->format('H:i:s'),
                    'news_publisher' => 0, 'news_approver' => 0,
                ]);

                $slug = preg_replace('/[^\p{L}\p{N}\p{M}-]+/u', '', preg_replace('/\s+/u', '-', Str::lower(trim($headline))));
                $slug = mb_substr(preg_replace('/-+/u', '-', $slug), 0, 200) ?: 'news-' . $id;

                $details = '<div class="news-section" data-section="1"><p>' . e($body) . '</p>'
                    . '<figure class="news-media"><img src="/' . e($imagePath) . '" alt="' . e($headline) . '"></figure></div>';
                $db->table('news_image_info')->insert([
                    'news_id' => $id, 'section_no' => 1, 'media_type' => 1, 'img_path' => $imagePath, 'video_link' => '',
                    'caption' => $headline, 'is_cover' => 1,
                ]);
                if ((int) $type === 3) { // video news: a second section with a YouTube link
                    $details .= '<div class="news-section" data-section="2"><div class="news-video"><iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ" allowfullscreen loading="lazy"></iframe></div></div>';
                    $db->table('news_image_info')->insert([
                        'news_id' => $id, 'section_no' => 2, 'media_type' => 2, 'img_path' => '', 'video_link' => $videoUrl,
                        'caption' => '', 'is_cover' => 0,
                    ]);
                }

                $db->table('news_info')->insert([
                    'news_id' => $id, 'news_slug' => $slug, 'news_sub_headline' => '', 'news_details' => $details,
                    'img_caption' => mb_substr($headline, 0, 150), 'video_link' => null, 'video_caption' => null,
                    'audio_link' => null, 'audio_caption' => null,
                    'news_source' => $source, 'news_source_link' => self::SOURCE_MARK . $link,
                    'news_area' => null, 'news_zone' => null, 'copy_protection_status' => 0,
                    'division_id' => null, 'district_id' => null, 'upazila_id' => null,
                ]);
                foreach ($tags as $tag) {
                    $db->table('news_tag_info')->insert(['news_id' => $id, 'news_tag' => $tag, 'relevant_article' => '']);
                }
                if ($reporterId) {
                    $db->table('news_writer_info')->insert(['news_id' => $id, 'writer_type' => 1, 'author_ids' => $reporterId, 'author_name' => 'নমুনা প্রতিবেদক']);
                }
                $db->table('news_seo_info')->insert([
                    'news_id' => $id, 'seo_title' => mb_substr($headline, 0, 250),
                    'seo_keyword' => mb_substr(implode(', ', $tags), 0, 350), 'seo_description' => mb_substr($brief, 0, 400),
                ]);
            });
            $added++;
        }

        return $added;
    }
}
