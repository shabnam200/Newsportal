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
    protected $signature = 'portal:seed-demo {portal? : Portal id (optional)} {--reset : Delete earlier demo news before seeding} {--repair : Create the tenant database if it is missing} {--keep-settings : Preserve the portal\'s existing site settings and branding}';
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
        if ($this->option('keep-settings')) {
            $this->line('Existing site settings preserved.');
        } else {
            $this->seedSettings($db);
        }
        $count = $this->seedNews($db, $categoryIds);

        $this->info("Done for \"{$portal->portal_name}\": " . count($categoryIds) . ' top-level categories with demo sub-categories, site settings, ' . $count . ' new news added.');
        $this->line('Check:  /news/management  and  /api/v1/site-settings');

        return self::SUCCESS;
    }

    /** key, Bangla name, English name, desk (source), 10 headlines each */
    private function catalog(): array
    {
        return [
            ['bangladesh', 'বাংলাদেশ', 'Bangladesh', 'নিজস্ব প্রতিবেদক', ['রাজধানীতে শীতের সকালে বাড়ছে যানজট', 'সিলেটে নদীভাঙনে ঝুঁকিতে কয়েকটি পরিবার', 'তেঁতুলিয়ায় মৌসুমের সর্বনিম্ন তাপমাত্রা', 'খুলনায় সড়ক সংস্কারকাজ শুরু', 'চট্টগ্রাম বন্দরে কনটেইনার জট কমেছে', 'বরিশালে নতুন সেতুর উদ্বোধন', 'রাজশাহীতে আমের বাগানে নতুন প্রযুক্তির ব্যবহার', 'কক্সবাজারে পর্যটকের ভিড় বেড়েছে', 'ময়মনসিংহে বন্যার্তদের মধ্যে ত্রাণ বিতরণ', 'রংপুরে শীতবস্ত্র বিতরণ কার্যক্রম শুরু']],
            ['politics', 'রাজনীতি', 'Politics', 'রাজনীতি ডেস্ক', ['সংসদে নতুন বিল নিয়ে আলোচনা', 'রাজনৈতিক দলগুলোর মধ্যে সংলাপের আহ্বান', 'স্থানীয় সরকার নির্বাচনের প্রস্তুতি জোরদার', 'সংস্কার প্রস্তাব নিয়ে দলগুলোর মতবিনিময়', 'নির্বাচন কমিশনের নতুন সময়সূচি ঘোষণা', 'তৃণমূল পর্যায়ে দলের সম্মেলন শুরু', 'বাজেট অধিবেশনের প্রস্তুতি সভা', 'সংসদীয় কমিটির বৈঠকে গুরুত্বপূর্ণ সিদ্ধান্ত', 'তরুণ নেতাদের নিয়ে রাজনৈতিক প্রশিক্ষণ কর্মশালা', 'জনমত জরিপে ভোটারদের আগ্রহ বেড়েছে']],
            ['world', 'বিশ্ব', 'World', 'আন্তর্জাতিক ডেস্ক', ['জলবায়ু তহবিল নিয়ে নতুন প্রস্তাব', 'ইউরোপে জ্বালানির দাম কমার ইঙ্গিত', 'এশিয়ার বাজারে মুদ্রার ওঠানামা', 'প্রশান্ত মহাসাগরে ঘূর্ণিঝড়ের সতর্কতা', 'আফ্রিকায় নতুন টিকা কর্মসূচি শুরু', 'লাতিন আমেরিকায় বন্যায় বহু মানুষ বাস্তুচ্যুত', 'জাতিসংঘে শান্তি আলোচনার নতুন উদ্যোগ', 'মধ্যপ্রাচ্যে মানবিক সহায়তা বাড়ানোর আহ্বান', 'আন্তর্জাতিক সম্মেলনে বৈশ্বিক বাণিজ্য নিয়ে আলোচনা', 'উত্তর গোলার্ধে এবার তীব্র শীতের পূর্বাভাস']],
            ['business', 'বাণিজ্য', 'Business', 'অর্থনীতি ডেস্ক', ['শেয়ারবাজারে সূচকের উত্থান', 'রপ্তানি আয় বেড়েছে ১২ শতাংশ', 'ক্ষুদ্র ব্যবসায় নতুন ঋণ সুবিধা', 'সোনার দামে পরিবর্তন', 'ডলারের বিনিময় হার স্থিতিশীল', 'চালের বাজারে দাম কমার প্রবণতা', 'তৈরি পোশাক খাতে নতুন অর্ডার', 'ব্যাংকে আমানতের সুদের হারে পরিবর্তন', 'ই-কমার্সে শীতকালীন ছাড়ের ঘোষণা', 'কৃষিপণ্য রপ্তানিতে নতুন বাজারের সন্ধান']],
            ['opinion', 'মতামত', 'Opinion', 'মতামত ডেস্ক', ['শহরের যানজট কমাতে কী করা যায়', 'তরুণদের কর্মসংস্থান ও আমাদের করণীয়', 'নদী রক্ষায় সম্মিলিত উদ্যোগ জরুরি', 'শিক্ষাব্যবস্থায় সৃজনশীলতার জায়গা কোথায়', 'ডিজিটাল নিরাপত্তা নিয়ে সচেতনতা বাড়াতে হবে', 'কৃষকের ন্যায্য দাম নিশ্চিত করার উপায়', 'স্বাস্থ্যসেবা সবার কাছে পৌঁছাতে হলে', 'পরিবেশবান্ধব উন্নয়নের পথে চ্যালেঞ্জ', 'গণপরিবহনে নারীর নিরাপত্তা প্রসঙ্গে', 'স্থানীয় সরকারকে শক্তিশালী করার প্রয়োজন']],
            ['sports', 'খেলা', 'Sports', 'ক্রীড়া ডেস্ক', ['টাইগারদের জয়ে সিরিজ নিশ্চিত', 'প্রিমিয়ার লিগে শীর্ষে সিলেট', 'জাতীয় ক্রীড়া প্রতিযোগিতার সূচি ঘোষণা', 'ফুটবলে নতুন কোচ নিয়োগ', 'টেনিসে বাংলাদেশের তরুণ প্রতিভা', 'আন্তঃজেলা হকি টুর্নামেন্টের উদ্বোধন', 'নারী ক্রিকেট দলের অনুশীলন শুরু', 'স্কুল পর্যায়ে ফুটবল প্রতিযোগিতার ফাইনাল', 'অ্যাথলেটিকসে নতুন জাতীয় রেকর্ড', 'কাবাডি লিগের প্রস্তুতি ম্যাচ অনুষ্ঠিত']],
            ['entertainment', 'বিনোদন', 'Entertainment', 'বিনোদন ডেস্ক', ['নতুন সিনেমার ট্রেলার প্রকাশ', 'সংগীত উৎসবে মাতালেন শিল্পীরা', 'বইমেলায় নতুন নাটকের মঞ্চায়ন', 'ওটিটিতে আসছে নতুন ওয়েব সিরিজ', 'পুরস্কার পেলেন প্রবীণ অভিনেত্রী', 'নতুন গানের মিউজিক ভিডিও প্রকাশ', 'চলচ্চিত্র উৎসবে দেশীয় ছবির প্রদর্শনী', 'মঞ্চনাটকে দর্শকের ভিড়', 'তরুণ নির্মাতাদের স্বল্পদৈর্ঘ্য চলচ্চিত্র প্রতিযোগিতা', 'টেলিভিশনে নতুন ধারাবাহিক শুরু']],
            ['jobs', 'চাকরি', 'Jobs', 'চাকরি ডেস্ক', ['সরকারি দপ্তরে নতুন নিয়োগ বিজ্ঞপ্তি', 'ব্যাংকে ট্রেইনি অফিসার নিয়োগ', 'বেসরকারি খাতে তথ্যপ্রযুক্তি কর্মীর চাহিদা বাড়ছে', 'চাকরির সাক্ষাৎকারে যেসব ভুল এড়ানো উচিত', 'ফ্রিল্যান্সিং শুরু করার সহজ ধাপ', 'শিক্ষক নিয়োগে আবেদনের সময় বাড়ল', 'স্বাস্থ্য বিভাগে নার্স পদে নিয়োগ', 'সিভি লেখার কিছু কার্যকর কৌশল', 'চাকরিমেলায় শত শত প্রার্থীর অংশগ্রহণ', 'নতুন স্নাতকদের জন্য দক্ষতা উন্নয়ন কোর্স']],
            ['lifestyle', 'জীবনযাপন', 'Lifestyle', 'জীবনযাপন ডেস্ক', ['শীতে ত্বকের যত্নে সহজ কিছু উপায়', 'ঘরে বসে স্বাস্থ্যকর নাস্তার রেসিপি', 'ভ্রমণে যাওয়ার আগে যা জানা দরকার', 'ঘুমের মান বাড়াতে ছোট অভ্যাস', 'শীতের পোশাক গুছিয়ে রাখার টিপস', 'ঘরোয়া বাগানে সবজি চাষের সহজ উপায়', 'শিশুদের স্ক্রিন টাইম কমানোর কৌশল', 'সকালের হাঁটার উপকারিতা', 'কম খরচে ঘর সাজানোর ভাবনা', 'শীতের পিঠা তৈরির সহজ পদ্ধতি']],
            ['video', 'ভিডিও', 'Video', 'ভিডিও ডেস্ক', ['শীতের সকালে নদীর ধারের দৃশ্য', 'বইমেলার প্রস্তুতির ভিডিও প্রতিবেদন', 'শহরের ব্যস্ত সড়কে একদিন', 'হস্তশিল্পীর হাতের কাজ', 'গ্রামের হাটে শীতের সবজি', 'তরুণ উদ্যোক্তার সাফল্যের গল্প', 'বন্দরে জাহাজের আনাগোনা', 'লোকসংগীতের আসরের ঝলক', 'ফুটবল মাঠে কিশোরদের উচ্ছ্বাস', 'পাহাড়ি পথে ভ্রমণের অভিজ্ঞতা']],
            ['education', 'শিক্ষা', 'Education', 'শিক্ষা ডেস্ক', ['স্কুলে ভর্তির আবেদনের সময় বাড়ল', 'উচ্চ মাধ্যমিক পরীক্ষার সময়সূচি প্রকাশ', 'বিশ্ববিদ্যালয়ে ভর্তি পরীক্ষার নতুন নিয়ম', 'শিক্ষার্থীদের জন্য বৃত্তির আবেদন শুরু', 'প্রাথমিক বিদ্যালয়ে নতুন পাঠ্যবই বিতরণ', 'অনলাইন ক্লাসে শিক্ষকদের প্রশিক্ষণ', 'বিজ্ঞান মেলায় শিক্ষার্থীদের উদ্ভাবন', 'পরীক্ষার্থীদের জন্য স্বাস্থ্যবিধি নির্দেশনা', 'গ্রামীণ স্কুলে গ্রন্থাগার স্থাপনের উদ্যোগ', 'উচ্চশিক্ষায় বিদেশে স্কলারশিপের সুযোগ']],
            ['technology', 'প্রযুক্তি', 'Technology', 'প্রযুক্তি ডেস্ক', ['দেশে ৫জি সেবা সম্প্রসারণ', 'এআই নিয়ে নতুন নীতিমালার খসড়া', 'স্টার্টআপ প্রতিযোগিতায় তরুণ উদ্যোক্তাদের জয়', 'সাইবার নিরাপত্তা নিয়ে সচেতনতা কর্মসূচি', 'ইন্টারনেটের গতি বাড়াতে নতুন ক্যাবল সংযোগ', 'সফটওয়্যার রপ্তানিতে নতুন সম্ভাবনা', 'স্কুল শিক্ষার্থীদের জন্য কোডিং কর্মশালা', 'মোবাইল ব্যাংকিংয়ে নতুন সুবিধা চালু', 'ক্লাউড প্রযুক্তি ব্যবহারে আগ্রহ বাড়ছে', 'রোবটিক্স প্রতিযোগিতায় দেশের দল']],
            ['gadgets', 'গ্যাজেটস', 'Gadgets', 'প্রযুক্তি ডেস্ক', ['নতুন স্মার্টফোনে উন্নত ক্যামেরা সুবিধা', 'ওয়্যারলেস হেডফোনের নতুন সংস্করণ বাজারে', 'স্মার্টওয়াচে স্বাস্থ্য পর্যবেক্ষণের আধুনিক ফিচার', 'কম দামে ভালো ল্যাপটপ বেছে নেওয়ার পরামর্শ', 'ট্যাবলেট কেনার আগে যা দেখে নেবেন', 'স্মার্ট স্পিকারের নতুন মডেল উন্মোচন', 'পাওয়ার ব্যাংক কেনার সময় কী খেয়াল রাখবেন', 'গেমিং কিবোর্ডের নতুন সংগ্রহ', 'ঘরের নিরাপত্তায় স্মার্ট ক্যামেরা', 'ই-বুক রিডারে বই পড়ার অভিজ্ঞতা']],
            ['onno_alo', 'অন্য আলো', 'Onno Alo', 'অন্য আলো ডেস্ক', ['লোকনাট্যের ঐতিহ্য ফিরিয়ে আনার চেষ্টা', 'পুরোনো বইয়ের দোকানে একদিন', 'কবিতা পাঠের আসরে তরুণদের ভিড়', 'গল্পে গল্পে শৈশবের স্মৃতি', 'নদীর পাড়ের মেলায় লোকজ গান', 'শহরের দেয়ালে নতুন চিত্রকর্ম', 'হারিয়ে যাওয়া খেলার গল্প', 'গ্রামের বাউলের সুরে মুগ্ধ শ্রোতারা', 'ভাষা ও সংস্কৃতি নিয়ে আলোচনা সভা', 'নতুন প্রজন্মের হাতে পুরোনো শিল্পের ছোঁয়া']],
            ['probash', 'দূর পরবাস', 'Dur Probash', 'প্রবাস ডেস্ক', ['প্রবাসীদের নিয়ে সাংস্কৃতিক সন্ধ্যা', 'বিদেশে বাংলা ভাষা শেখানোর উদ্যোগ', 'প্রবাসী শ্রমিকদের জন্য নতুন সুবিধা', 'ইউরোপে বাংলাদেশি উদ্যোক্তার সাফল্য', 'মধ্যপ্রাচ্যে প্রবাসীদের কল্যাণে কর্মসূচি', 'প্রবাসী শিক্ষার্থীদের মিলনমেলা', 'রেমিট্যান্স পাঠানোর সহজ উপায়', 'প্রবাসে বইমেলার আয়োজন', 'বিদেশে বাংলা নাটকের মঞ্চায়ন', 'প্রবাসী তরুণদের নতুন উদ্ভাবন']],
            ['citizen_news', 'নাগরিক সংবাদ', 'Citizen News', 'নাগরিক প্রতিবেদক', ['পাড়ার সড়কে দীর্ঘদিনের জলাবদ্ধতা', 'স্থানীয় বাজারে সবজির দামে অস্থিরতা', 'স্কুলের সামনে ধীরগতির যান চলাচলের দাবি', 'নদীর ঘাটে নতুন জেটি নির্মাণের অনুরোধ', 'পার্কের পরিচ্ছন্নতা নিয়ে এলাকাবাসীর উদ্যোগ', 'গ্রামীণ সড়কে বাতি স্থাপনের দাবি', 'কমিউনিটি ক্লিনিকে ওষুধ সংকটের অভিযোগ', 'পাড়ার তরুণদের গাছ লাগানো কর্মসূচি', 'খেলার মাঠ দখলমুক্ত করার দাবি', 'বর্ষায় ভাঙা সেতু মেরামতের আবেদন']],
            ['religion', 'ধর্ম', 'Religion', 'ধর্ম ডেস্ক', ['শীতে ফজরের নামাজের গুরুত্ব', 'দান-সদকার সামাজিক উপকারিতা', 'পারস্পরিক সহমর্মিতা নিয়ে ধর্মীয় আলোচনা', 'নৈতিক শিক্ষায় পরিবারের ভূমিকা', 'প্রতিবেশীর অধিকার নিয়ে আলোচনা', 'ধর্মীয় উৎসবে সম্প্রীতির বার্তা', 'সততা ও আমানতদারি নিয়ে বক্তব্য', 'ধৈর্য ও কৃতজ্ঞতার শিক্ষা', 'পবিত্র গ্রন্থ পাঠের আসর', 'তরুণদের জন্য আত্মশুদ্ধির পরামর্শ']],
            ['bishesh_alo', 'বিশেষ আলো', 'Bishesh Alo', 'বিশেষ প্রতিবেদক', ['শীতের শুরুতে হাওরপাড়ের জীবন', 'হারিয়ে যাওয়া নৌকাশিল্পের কারিগরেরা', 'চা-বাগানের শ্রমিকদের দিনরাত', 'ভোরের বাজারে একদিন', 'পাহাড়ি জনপদের উৎসব', 'শহরের ছাদে বাগান করার গল্প', 'সুন্দরবনের জেলেদের জীবনসংগ্রাম', 'হস্তশিল্পে স্বাবলম্বী নারীরা', 'ঐতিহ্যবাহী মসলিনের নতুন ভাবনা', 'নদীপথে লঞ্চযাত্রার অভিজ্ঞতা']],
            ['science', 'বিজ্ঞানচিন্তা', 'Science Thought', 'বিজ্ঞান ডেস্ক', ['কৃত্রিম বুদ্ধিমত্তা কীভাবে কাজ করে', 'মহাকাশে নতুন তারার সন্ধান', 'জলবায়ু পরিবর্তনের বৈজ্ঞানিক ব্যাখ্যা', 'মানবদেহের অণুজীবের রহস্য', 'নবায়নযোগ্য জ্বালানির ভবিষ্যৎ', 'গাছেরা কীভাবে যোগাযোগ করে', 'সমুদ্রের গভীরে নতুন প্রাণীর সন্ধান', 'স্কুলের বিজ্ঞান প্রকল্প করার সহজ উপায়', 'টিকা কীভাবে শরীরকে রক্ষা করে', 'কোয়ান্টাম কম্পিউটার নিয়ে সহজ আলোচনা']],
            ['bostuta', 'বস্তুতা', 'Bostuta', 'নিজস্ব প্রতিবেদক', ['শীতের শুরুতে মাঠে ফিরল সবুজের ছোঁয়া', 'বৃষ্টির পর খেলার মাঠে প্রাণ ফিরল', 'গ্রামের মাঠে ছেলেমেয়েদের খেলাধুলা', 'নদীর চরজুড়ে সবুজ ফসলের সমারোহ', 'পরিবেশ রক্ষায় বৃক্ষরোপণ অভিযান', 'মাঠে মাঠে ধান কাটার উৎসব', 'স্থানীয় উদ্যোগে মাঠ সংস্কারের কাজ', 'পাখির কলরবে মুখর শীতের ভোর', 'কৃষকের হাতে নতুন জাতের বীজ', 'জলাশয় পুনরুদ্ধারে এলাকাবাসীর উদ্যোগ']],
            ['protishtha', 'প্রতিষ্ঠা', 'Protishtha', 'নিজস্ব প্রতিবেদক', ['নতুন বিশ্ববিদ্যালয়ের শিক্ষার্থীদের সাফল্য', 'গবেষণায় তরুণ শিক্ষকের কৃতিত্ব', 'স্থানীয় প্রতিষ্ঠানের শতবর্ষ উদযাপন', 'প্রতিষ্ঠা বার্ষিকীতে বর্ণাঢ্য আয়োজন', 'শিক্ষা প্রতিষ্ঠানে নতুন ভবন উদ্বোধন', 'সংবিধান ও গণতন্ত্র নিয়ে সেমিনার', 'বিতর্ক প্রতিযোগিতায় শিক্ষার্থীদের জয়', 'প্রাক্তন শিক্ষার্থীদের পুনর্মিলনী', 'সামাজিক সংগঠনের বৃক্ষমেলা', 'নতুন গ্রন্থাগারের উদ্বোধন']],
        ];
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

    /** @return array<string,int> key => category id */
    private function seedCategories($db): array
    {
        $ids = [];
        $position = (int) $db->table('categories')->whereNull('parent_id')->max('sort_order');
        foreach ($this->catalog() as [$key, $name, $en, $desk, $headlines]) {
            $existing = $db->table('categories')->where('level', 1)->where(fn ($q) => $q->where('key_name', $key)->orWhere('name', $name))->first();
            if ($existing) {
                if ((int) $existing->status !== 1) {
                    $db->table('categories')->where('id', $existing->id)->update(['status' => 1]);
                }
                $ids[$key] = (int) $existing->id;
                if ((int) ($existing->sort_order ?? 0) === 0) {
                    $db->table('categories')->where('id', $existing->id)->update(['sort_order' => ++$position]);
                } else {
                    $position = max($position, (int) $existing->sort_order);
                }
            } else {
                $ids[$key] = (int) $db->table('categories')->insertGetId([
                    'parent_id' => null, 'level' => 1, 'sort_order' => ++$position,
                    'title' => $name, 'name' => $name, 'en_name' => $en, 'key_name' => $key,
                    'keywords' => $name . ', ' . $en, 'description' => $name . ' বিভাগের সর্বশেষ খবর',
                    'status' => 1, 'creator' => 0, 'header_visibility' => 1, 'footer_visibility' => 1,
                ]);
            }
            $this->seedSubcategories($db, $ids[$key], $key);
        }

        return $ids;
    }

    private function seedSubcategories($db, int $parentId, string $parentKey): void
    {
        $catalog = [
            'bangladesh' => [['capital', 'রাজধানী', 'Capital'], ['district', 'জেলা', 'District']],
            'politics' => [['parliament', 'সংসদ', 'Parliament'], ['election', 'নির্বাচন', 'Election']],
            'world' => [['india', 'ভারত', 'India'], ['asia', 'এশিয়া', 'Asia']],
            'business' => [['economy', 'অর্থনীতি', 'Economy'], ['share_market', 'শেয়ারবাজার', 'Share Market']],
            'opinion' => [['editorial', 'সম্পাদকীয়', 'Editorial'], ['column', 'কলাম', 'Column']],
            'sports' => [['cricket', 'ক্রিকেট', 'Cricket'], ['football', 'ফুটবল', 'Football']],
            'entertainment' => [['cinema', 'চলচ্চিত্র', 'Cinema'], ['music', 'সংগীত', 'Music']],
            'jobs' => [['recruitment', 'নিয়োগ', 'Recruitment'], ['career', 'ক্যারিয়ার', 'Career']],
            'lifestyle' => [['travel', 'ভ্রমণ', 'Travel'], ['wellness', 'সুস্থতা', 'Wellness']],
            'education' => [['admission', 'ভর্তি', 'Admission'], ['exams', 'পরীক্ষা', 'Exams']],
            'technology' => [['artificial_intelligence', 'কৃত্রিম বুদ্ধিমত্তা', 'Artificial Intelligence'], ['cyber_security', 'সাইবার নিরাপত্তা', 'Cyber Security']],
            'gadgets' => [['smartphones', 'স্মার্টফোন', 'Smartphones'], ['laptops', 'ল্যাপটপ', 'Laptops']],
        ];
        $position = (int) $db->table('categories')->where('parent_id', $parentId)->max('sort_order');

        foreach ($catalog[$parentKey] ?? [] as [$key, $name, $en]) {
            $existing = $db->table('categories')->where('parent_id', $parentId)->where('key_name', $key)->first();
            if ($existing) {
                $updates = [];
                if ((int) $existing->status !== 1) {
                    $updates['status'] = 1;
                }
                if ((int) ($existing->sort_order ?? 0) === 0) {
                    $updates['sort_order'] = ++$position;
                } else {
                    $position = max($position, (int) $existing->sort_order);
                }
                if ($updates) {
                    $db->table('categories')->where('id', $existing->id)->update($updates);
                }
                continue;
            }

            $db->table('categories')->insert([
                'parent_id' => $parentId, 'level' => 2, 'sort_order' => ++$position,
                'title' => $name, 'name' => $name, 'en_name' => $en, 'key_name' => $key,
                'keywords' => $name . ', ' . $en, 'description' => $name . ' বিভাগ',
                'status' => 1, 'creator' => 0, 'header_visibility' => 1, 'footer_visibility' => 1,
            ]);
        }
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
            'footer_logo_path' => 'images/demo/logo.svg', 'footer_partner_logo_path' => 'images/demo/logo.svg',
            'footer_tagline_bn' => 'দেশ ও বিশ্বের খবর, সবার আগে', 'footer_tagline_en' => 'News from home and the world, first',
            'footer_social_heading' => 'অনুসরণ করুন', 'footer_apps_heading' => 'আমাদের অ্যাপ ডাউনলোড করুন',
            'footer_google_play_url' => 'https://play.google.com/store/apps/details?id=example.news',
            'footer_app_store_url' => 'https://apps.apple.com/app/example-news/id0000000000',
            'footer_sites_json' => json_encode([
                ['label' => 'আমাদের শিক্ষা', 'url' => 'https://example.com/education'],
                ['label' => 'আমাদের প্রযুক্তি', 'url' => 'https://example.com/technology'],
                ['label' => 'আমাদের খেলাধুলা', 'url' => 'https://example.com/sports'],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'footer_legal_links_json' => json_encode([
                ['label' => 'আমাদের সম্পর্কে', 'url' => 'https://example.com/about'],
                ['label' => 'গোপনীয়তা নীতি', 'url' => 'https://example.com/privacy'],
                ['label' => 'যোগাযোগ', 'url' => 'https://example.com/contact'],
                ['label' => 'শর্তাবলি', 'url' => 'https://example.com/terms'],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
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

        $hasReporters = Schema::connection('tenant')->hasTable('reporters');
        $reporterId = null;
        if ($hasReporters) {
            $reporterId = $db->table('reporters')->where('name', 'নমুনা প্রতিবেদক')->value('id')
                ?: $db->table('reporters')->insertGetId(['name' => 'নমুনা প্রতিবেদক']);
        }

        $briefs = [
            '%s - এটি পরীক্ষামূলক সংবাদ, আসল খবর পরে বসানো হবে।',
            '%s নিয়ে সংশ্লিষ্ট মহলে আলোচনা চলছে।',
            'বিস্তারিত জানা গেছে: %s।',
            '%s - সর্বশেষ পরিস্থিতি জানাচ্ছেন আমাদের প্রতিবেদক।',
            'আজকের আলোচিত বিষয়: %s।',
        ];

        // Flatten: round-robin over categories so every category has fresh stories.
        $catalog = $this->catalog();
        $list = [];
        for ($j = 0; $j < 10; $j++) {
            foreach ($catalog as $ci => [$key, $name, $en, $desk, $headlines]) {
                $list[] = [$ci, $j, $key, $name, $en, $desk, $headlines[$j]];
            }
        }

        $videoUrl = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';
        $added = 0;
        foreach ($list as $k => [$ci, $j, $catKey, $catName, $en, $desk, $headline]) {
            if ($db->table('news_common_info')->where('news_headline', $headline)->exists()) {
                continue; // already there
            }
            // status: 1 Lead, 2 Top, 3 Breaking, 5 General, 6 Selective (Draft/Inactive are not seeded: they stay hidden)
            if ($j === 0) {
                $status = $ci < 3 ? 1 : 2;          // first story: Lead (first 3 categories) or Top
            } elseif ($j === 1 && $ci % 4 === 0) {
                $status = 3;                         // Breaking in every 4th category
            } elseif ($j === 2 && $ci % 3 === 0) {
                $status = 6;                         // Selective in every 3rd category
            } else {
                $status = 5;                         // General
            }
            // type: 1 Normal, 2 Photo (every 9th), 3 Video (whole "ভিডিও" category)
            $type = $catKey === 'video' ? 3 : (($k + 1) % 9 === 0 ? 2 : 1);
            $brief = sprintf($briefs[$k % count($briefs)], $headline);
            $body = "{$headline}। এটি {$catName} বিভাগের একটি পরীক্ষামূলক সংবাদ। এখানে আসল সংবাদের বিস্তারিত লেখা বসানো হবে। "
                . 'বিষয়টি নিয়ে সংশ্লিষ্ট কর্তৃপক্ষের সঙ্গে যোগাযোগ করা হয়েছে এবং পরবর্তী তথ্য জানানো হবে।';
            $subs = ['সংশ্লিষ্ট মহলে আলোচনা, সর্বশেষ পরিস্থিতি জানাচ্ছেন প্রতিবেদক', 'বিস্তারিত তথ্য ও প্রতিক্রিয়াসহ পূর্ণাঙ্গ প্রতিবেদন', 'ঘটনার পটভূমি ও সামনের সম্ভাবনা নিয়ে বিশ্লেষণ', 'স্থানীয়দের প্রতিক্রিয়া ও কর্তৃপক্ষের বক্তব্য', 'আজকের গুরুত্বপূর্ণ খবরের সারসংক্ষেপ'];
            $subHeading = $subs[$k % count($subs)];
            $tags = [$catName, $en, 'নমুনা সংবাদ'];
            $source = $desk;
            $link = $catKey . '/' . ($j + 1);
            $img = ($k % 38) + 1;
            // newest first: each next story is 7 minutes older
            $when = now($zone)->subMinutes(($k + 1) * 7);
            $imagePath = "img/content/grid/grid_post_{$img}.jpg";

            $db->transaction(function () use ($db, $cat, $catKey, $status, $type, $headline, $brief, $subHeading, $catName, $body, $tags, $source, $link, $imagePath, $when, $videoUrl, $reporterId) {
                $id = $db->table('news_common_info')->insertGetId([
                    'news_headline' => $headline, 'headline_tag' => $catName, 'news_details_brief' => $brief,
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
                    'news_id' => $id, 'news_slug' => $slug, 'news_sub_headline' => $subHeading, 'news_details' => $details,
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
