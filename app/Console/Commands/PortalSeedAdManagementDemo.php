<?php

namespace App\Console\Commands;

use App\Models\Portal;
use App\Services\TenantManager;
use App\Services\TenantProvisioner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

class PortalSeedAdManagementDemo extends Command
{
    protected $signature = 'portal:seed-ad-management-demo {portal : Portal ID to receive sample ads}';
    protected $description = 'Add sample advertisements and PNG creatives to a local portal for Ad Management preview';

    public function handle(TenantProvisioner $provisioner): int
    {
        if (!app()->environment(['local', 'testing'])) {
            $this->error('This seeder only runs in local or testing environments. No data was changed.');
            return self::FAILURE;
        }

        $portal = Portal::find($this->argument('portal'));
        if (!$portal) {
            $this->error('Portal not found. No data was changed.');
            return self::FAILURE;
        }
        if (!$portal->database_name || !$provisioner->databaseExists($portal->database_name)) {
            $this->error('The portal tenant database does not exist. No data was changed.');
            return self::FAILURE;
        }

        TenantManager::connect($portal);
        $db = DB::connection('tenant');
        if (!Schema::connection('tenant')->hasTable('ad_info')
            || !Schema::connection('tenant')->hasColumn('ad_info', 'ad_position')) {
            $this->error('The ad placement schema is missing. Run php artisan tenants:migrate first. No data was changed.');
            return self::FAILURE;
        }

        $publisherId = (int) $db->table('users')
            ->where('user_mobile', $portal->editor_mobile)
            ->where('user_type', 1)
            ->value('id');
        if ($publisherId < 1) {
            $this->error('The portal publisher account is missing. No data was changed.');
            return self::FAILURE;
        }

        $categoryId = (int) $db->table('categories')->where('status', 1)->orderBy('id')->value('id');
        if ($categoryId < 1) {
            $this->error('The portal has no active category for the category ad example. No data was changed.');
            return self::FAILURE;
        }

        $now = now($db->table('app_config')->value('time_zone') ?: 'Asia/Dhaka');
        $examples = [
            [
                'key' => 'homepage-top-banner',
                'title' => 'Demo ad · Homepage top banner',
                'link' => 'https://example.test/demo-ads/homepage-top-banner',
                'page' => 'HOM',
                'position' => 'top_banner',
                'category_id' => null,
                'status' => 1,
                'start' => $now->copy()->subDay()->toDateString(),
                'end' => $now->copy()->addDays(30)->toDateString(),
                'headline' => 'HOMEPAGE SPONSOR',
                'subtitle' => 'Active · Top banner placement',
                'colors' => [[21, 53, 93], [41, 139, 174]],
            ],
            [
                'key' => 'news-detail-after-headline',
                'title' => 'Demo ad · News detail sponsor',
                'link' => 'https://example.test/demo-ads/news-detail',
                'page' => 'DET',
                'position' => 'after_headline',
                'category_id' => null,
                'status' => 1,
                'start' => $now->copy()->subDay()->toDateString(),
                'end' => $now->copy()->addDays(30)->toDateString(),
                'headline' => 'NEWS DETAIL SPONSOR',
                'subtitle' => 'Active · After headline placement',
                'colors' => [[80, 47, 105], [181, 87, 116]],
            ],
            [
                'key' => 'category-feed-inactive',
                'title' => 'Demo ad · Category feed (inactive)',
                'link' => 'https://example.test/demo-ads/category-feed',
                'page' => 'CAT',
                'position' => 'in_feed',
                'category_id' => $categoryId,
                'status' => 0,
                'start' => $now->copy()->subDay()->toDateString(),
                'end' => $now->copy()->addDays(30)->toDateString(),
                'headline' => 'CATEGORY SPONSOR',
                'subtitle' => 'Inactive · Category targeting',
                'colors' => [[112, 76, 31], [196, 143, 50]],
            ],
        ];

        $created = 0;
        $existing = 0;
        foreach ($examples as $example) {
            $ad = $db->table('ad_info')->where('ad_link', $example['link'])->first(['ad_id', 'img_ext']);
            if ($ad) {
                $existing++;
                if (strtolower(ltrim((string) $ad->img_ext, '.')) === 'png') {
                    $imagePath = public_path("images/ads/{$portal->id}/{$ad->ad_id}.png");
                    if (!is_file($imagePath)) {
                        $this->writeCreative($imagePath, $example['headline'], $example['subtitle'], $example['colors']);
                    }
                }
                continue;
            }

            $adId = (int) $db->transaction(fn () => $db->table('ad_info')->insertGetId([
                'ad_page' => $example['page'],
                'ad_position' => $example['position'],
                'cat_id' => $example['category_id'],
                'ad_title' => $example['title'],
                'ad_link' => $example['link'],
                'ad_size' => null,
                'ad_status' => $example['status'],
                'ad_start_date' => $example['start'],
                'ad_end_date' => $example['end'],
                'ad_pub_date' => $now->toDateTimeString(),
                'ad_publisher' => $publisherId,
                'img_ext' => '.png',
                'last_modify' => $now->toDateTimeString(),
            ]));

            $imagePath = public_path("images/ads/{$portal->id}/{$adId}.png");
            try {
                $this->writeCreative($imagePath, $example['headline'], $example['subtitle'], $example['colors']);
            } catch (Throwable $exception) {
                $db->table('ad_info')->where('ad_id', $adId)->where('ad_link', $example['link'])->delete();
                File::delete($imagePath);
                throw $exception;
            }
            $created++;
        }

        $this->info("Ad Management examples ready for {$portal->portal_name}: {$created} created, {$existing} already present.");
        $this->line('The examples include active homepage and news-detail ads plus an inactive category-targeted ad.');
        $this->line('Open /ads after signing into this portal to view and edit them.');

        return self::SUCCESS;
    }

    private function writeCreative(string $path, string $headline, string $subtitle, array $colors): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            throw new RuntimeException('The PHP GD extension is required to generate demo ad creatives.');
        }

        File::ensureDirectoryExists(dirname($path));
        $image = imagecreatetruecolor(900, 260);
        if (!$image) {
            throw new RuntimeException('Could not create a demo ad image.');
        }

        try {
            [$r, $g, $b] = $colors[0];
            [$accentR, $accentG, $accentB] = $colors[1];
            $background = imagecolorallocate($image, $r, $g, $b);
            $accent = imagecolorallocate($image, $accentR, $accentG, $accentB);
            $white = imagecolorallocate($image, 255, 255, 255);
            $muted = imagecolorallocate($image, 220, 230, 240);

            imagefilledrectangle($image, 0, 0, 899, 259, $background);
            imagefilledrectangle($image, 0, 0, 18, 259, $accent);
            imagefilledellipse($image, 820, 35, 360, 360, $accent);
            imagefilledrectangle($image, 48, 188, 430, 194, $accent);

            $font = $this->fontPath();
            if ($font && function_exists('imagettftext')) {
                imagettftext($image, 32, 0, 52, 110, $white, $font, $headline);
                imagettftext($image, 17, 0, 54, 154, $muted, $font, $subtitle);
                imagettftext($image, 13, 0, 54, 226, $muted, $font, 'SAMPLE CREATIVE · NOT A REAL AD');
            } else {
                imagestring($image, 5, 52, 86, $headline, $white);
                imagestring($image, 4, 52, 122, $subtitle, $muted);
                imagestring($image, 3, 52, 214, 'SAMPLE CREATIVE - NOT A REAL AD', $muted);
            }

            if (!imagepng($image, $path, 7)) {
                throw new RuntimeException('Could not save the demo ad creative.');
            }
        } finally {
            imagedestroy($image);
        }
    }

    private function fontPath(): ?string
    {
        foreach ([
            'C:\\Windows\\Fonts\\arialbd.ttf',
            'C:\\Windows\\Fonts\\arial.ttf',
            '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
        ] as $font) {
            if (is_file($font)) return $font;
        }

        return null;
    }
}
