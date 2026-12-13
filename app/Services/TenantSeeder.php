<?php

namespace App\Services;

use App\Models\Portal;

/**
 * Fills a tenant database with its first rows. Safe to run again (every step checks first), so it is
 * also run by `php artisan tenants:migrate` and by "Create / repair tenant database".
 * To reuse this code for a different system, write your own class with a seed() method
 * and set it in config/tenancy.php ('seeder').
 */
class TenantSeeder
{
    public function seed($connection, Portal $portal): void
    {
        $this->seedAppConfig($connection, $portal);
        $this->seedSectionSubcategories($connection);
        $this->seedEditor($connection, $portal);
        $this->backfillNewsPublishers($connection, $portal);
    }

    /**
     * Keep the section subcategories used by the Nuxt frontend available in every tenant.
     * Existing category rows are preserved; only missing parent/key pairs are inserted.
     */
    private function seedSectionSubcategories($connection): void
    {
        $sections = [
            'bangladesh' => [
                ['capital', 'রাজধানী'], ['district', 'জেলা'], ['coronavirus', 'করোনাভাইরাস'],
                ['crime', 'অপরাধ'], ['environment', 'পরিবেশ'],
            ],
            'world' => [
                ['iran-war', 'ইরান যুদ্ধ'], ['india', 'ভারত'], ['pakistan', 'পাকিস্তান'],
                ['china', 'চীন'], ['middle-east', 'মধ্যপ্রাচ্য'], ['united-states', 'যুক্তরাষ্ট্র'],
                ['asia', 'এশিয়া'], ['europe', 'ইউরোপ'], ['africa', 'আফ্রিকা'],
                ['latin-america', 'লাতিন আমেরিকা'],
            ],
            'business' => [
                ['share-market', 'শেয়ারবাজার'], ['bank', 'ব্যাংক'], ['industry', 'শিল্প'],
                ['economy', 'অর্থনীতি'], ['world-trade', 'বিশ্ববাণিজ্য'], ['analysis', 'বিশ্লেষণ'],
                ['your-money', 'আপনার টাকা'], ['entrepreneur', 'উদ্যোক্তা'],
                ['corporate-news', 'করপোরেট সংবাদ'], ['budget-2026-27', 'বাজেট ২০২৬-২৭'],
                ['hat-bazaar', 'হাটবাজার'],
            ],
            'opinion' => [
                ['editorial', 'সম্পাদকীয়'], ['column', 'কলাম'], ['interview', 'সাক্ষাৎকার'],
                ['tribute', 'স্মরণ'], ['response', 'প্রতিক্রিয়া'], ['letters', 'চিঠি'],
            ],
            'sports' => [
                ['cricket', 'ক্রিকেট'], ['football', 'ফুটবল'], ['tennis', 'টেনিস'],
                ['other-sports', 'অন্যান্য খেলা'], ['interview', 'সাক্ষাৎকার'],
                ['photo-feature', 'ফটো ফিচার'], ['quiz', 'কুইজ'], ['saat-rong', 'সাত রং'],
                ['video', 'ভিডিও'], ['todays-games', 'আজকের খেলা'],
            ],
            'entertainment' => [
                ['television', 'টেলিভিশন'], ['ott', 'ওটিটি'], ['tollywood', 'টালিউড'],
                ['dhallywood', 'ঢালিউড'], ['bollywood', 'বলিউড'], ['hollywood', 'হলিউড'],
                ['world-cinema', 'বিশ্ব চলচ্চিত্র'], ['music', 'গান'], ['drama', 'নাটক'],
                ['alapon', 'আলাপন'],
            ],
            'jobs' => [
                ['news', 'খবর'], ['recruitment', 'নিয়োগ'], ['advice', 'পরামর্শ'],
                ['interview', 'সাক্ষাৎকার'],
            ],
            'lifestyle' => [
                ['travel', 'ভ্রমণ'], ['relationships', 'সম্পর্ক'], ['wellness', 'সুস্থতা'],
                ['horoscope', 'রাশি'], ['fashion', 'ফ্যাশন'], ['style', 'স্টাইল'],
                ['beauty', 'রূপচর্চা'], ['home-decor', 'গৃহসজ্জা'], ['cooking', 'রান্না'],
                ['shopping', 'কেনাকাটা'],
            ],
            'video' => [
                ['bangladesh', 'বাংলাদেশ'], ['bishal-bangla', 'বিশাল বাংলা'],
                ['entertainment', 'বিনোদন'], ['international', 'আন্তর্জাতিক'],
                ['peoples-stories', 'মানুষের গল্প'], ['lifestyle', 'জীবনযাত্রা'],
                ['why-how', 'কী যে কেন'], ['sports', 'খেলা'], ['miscellaneous', 'বিচিত্র'],
            ],
        ];

        foreach ($sections as $parentKey => $children) {
            $parentId = $connection->table('categories')
                ->whereNull('parent_id')
                ->where('level', 1)
                ->where('key_name', $parentKey)
                ->value('id');

            if (!$parentId) {
                continue;
            }

            $hasSortOrder = $connection->getSchemaBuilder()->hasColumn('categories', 'sort_order');
            $nextSortOrder = $hasSortOrder
                ? ((int) $connection->table('categories')->where('parent_id', $parentId)->max('sort_order') + 1)
                : 0;

            foreach ($children as [$key, $label]) {
                $exists = $connection->table('categories')
                    ->where('parent_id', $parentId)
                    ->where(function ($query) use ($key, $label) {
                        $query->where('key_name', $key)->orWhere('name', $label);
                    })
                    ->exists();

                if ($exists) {
                    continue;
                }

                $row = [
                    'parent_id' => $parentId,
                    'level' => 2,
                    'title' => $label,
                    'name' => $label,
                    'en_name' => null,
                    'key_name' => $key,
                    'status' => 1,
                    'creator' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                if ($hasSortOrder) {
                    $row['sort_order'] = $nextSortOrder++;
                }

                $connection->table('categories')->insert($row);
            }
        }
    }

    private function seedAppConfig($connection, Portal $portal): void
    {
        if ($connection->table('app_config')->exists()) {
            return;
        }

        $connection->table('app_config')->insert([
            'id' => 1,
            'time_zone' => config('tenancy.default_time_zone', 'Asia/Dhaka'),
            'portal_name' => mb_substr($portal->portal_name, 0, 50),
            'email' => $portal->editor_email,
            'contact' => $portal->editor_mobile,
            'last_modifier' => 0,
        ]);
    }

    /**
     * The portal's owner is the first user of the tenant `users` table, and is also copied into the main
     * `users` table (tagged with this portal's id). Later users the owner adds go to both tables too.
     */
    private function seedEditor($connection, Portal $portal): void
    {
        app(PortalUserService::class)->ensureOwner($connection, $portal);
    }

    /** Link legacy unassigned news to this tenant's owner after the owner row is ensured. */
    private function backfillNewsPublishers($connection, Portal $portal): void
    {
        $ownerId = $connection->table('users')
            ->where('user_mobile', $portal->editor_mobile)
            ->where('user_type', PortalUserService::TYPE_OWNER)
            ->value('id');

        if ($ownerId) {
            $connection->table('news_common_info')
                ->where('news_publisher', 0)
                ->update(['news_publisher' => (int) $ownerId]);
        }
    }
}
