<?php

namespace App\Http\Controllers;

use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Inertia\Inertia;

class PortalSiteSettingsController extends Controller
{
    private const TEXT_FIELDS = [
        'portal_name' => ['required', 'string', 'max:50'],
        'portal_link' => ['nullable', 'string', 'max:50'],
        'news_scroll_mode' => ['required', 'string', 'in:latest,category'],
        'news_scroll_limit' => ['required', 'integer', 'min:1', 'max:50'],
        'web_title' => ['nullable', 'string', 'max:100'],
        'web_keyword' => ['nullable', 'string', 'max:255'],
        'web_description' => ['nullable', 'string', 'max:500'],
        'brand_logo_alt' => ['nullable', 'string', 'max:150'],
        'header_tagline_bn' => ['nullable', 'string', 'max:255'],
        'header_tagline_en' => ['nullable', 'string', 'max:255'],
        'portal_fb_link' => ['nullable', 'url:http,https', 'max:250'],
        'portal_tw_link' => ['nullable', 'url:http,https', 'max:250'],
        'portal_yt_link' => ['nullable', 'url:http,https', 'max:250'],
        'portal_ig_link' => ['nullable', 'url:http,https', 'max:250'],
        'portal_linkedin_link' => ['nullable', 'url:http,https', 'max:250'],
        'portal_tiktok_link' => ['nullable', 'url:http,https', 'max:250'],
        'footer_tagline_bn' => ['nullable', 'string', 'max:5000'],
        'footer_tagline_en' => ['nullable', 'string', 'max:5000'],
        'footer_social_heading' => ['nullable', 'string', 'max:100'],
        'footer_apps_heading' => ['nullable', 'string', 'max:100'],
        'footer_google_play_url' => ['nullable', 'url:http,https', 'max:500'],
        'footer_app_store_url' => ['nullable', 'url:http,https', 'max:500'],
        'registration_no' => ['nullable', 'string', 'max:100'],
        'editor_info_bn' => ['nullable', 'string', 'max:5000'],
        'editor_info_en' => ['nullable', 'string', 'max:5000'],
        'email' => ['nullable', 'email', 'max:100'],
        'contact' => ['nullable', 'string', 'max:100'],
        'address' => ['nullable', 'string', 'max:100'],
        'address_en' => ['nullable', 'string', 'max:255'],
        'footer_family_url' => ['nullable', 'url:http,https', 'max:500'],
        'footer_privacy_url' => ['nullable', 'url:http,https', 'max:500'],
        'footer_partner_name' => ['nullable', 'string', 'max:150'],
        'footer_partner_url' => ['nullable', 'url:http,https', 'max:500'],
        'footer_copyright_bn' => ['nullable', 'string', 'max:255'],
        'footer_copyright_en' => ['nullable', 'string', 'max:255'],
        'footer_builder_name' => ['nullable', 'string', 'max:150'],
        'footer_builder_url' => ['nullable', 'url:http,https', 'max:500'],
    ];

    public function edit(Request $request, SubscriptionService $subs, PortalBillingController $billing)
    {
        $settings = (array) DB::connection('tenant')->table('app_config')->where('id', 1)->first();
        foreach ([
            'footer_sites_json' => 'footer_sites',
            'footer_legal_links_json' => 'footer_legal_links',
        ] as $column => $field) {
            $decoded = json_decode((string) ($settings[$column] ?? '[]'), true, 512, JSON_THROW_ON_ERROR);
            $settings[$field] = is_array($decoded) ? $decoded : [];
            unset($settings[$column]);
        }

        return Inertia::render('Portal/SiteSettings', [
            'settings' => $settings,
            'saveUrl' => route('site-settings.update'),
        ])->rootView('dashboard')->withViewData([
            ...$billing->dashboardViewData($request, $subs),
            'module' => 'site-settings',
        ]);
    }

    public function update(Request $request)
    {
        $validator = Validator::make($request->all(), self::TEXT_FIELDS + [
            'header_date_bn_enabled' => ['nullable', 'boolean'],
            'header_date_en_enabled' => ['nullable', 'boolean'],
            'footer_sites' => ['nullable', 'array', 'max:30'],
            'footer_sites.*' => ['array:label,url'],
            'footer_sites.*.label' => ['nullable', 'string', 'max:150'],
            'footer_sites.*.url' => ['nullable', 'url:http,https', 'max:500'],
            'footer_legal_links' => ['nullable', 'array', 'max:12'],
            'footer_legal_links.*' => ['array:label,url'],
            'footer_legal_links.*.label' => ['nullable', 'string', 'max:150'],
            'footer_legal_links.*.url' => ['nullable', 'url:http,https', 'max:500'],
            'brand_logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
            'banner_logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif,bmp', 'max:5120'],
            'favicon' => ['nullable', 'file', 'mimes:ico,png,jpg,jpeg,webp,gif,bmp', 'max:2048'],
            'default_meta_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif,bmp', 'max:5120'],
            'footer_logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
            'footer_partner_logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
            'remove_brand_logo' => ['nullable', 'boolean'],
            'remove_banner_logo' => ['nullable', 'boolean'],
            'remove_favicon' => ['nullable', 'boolean'],
            'remove_default_meta_image' => ['nullable', 'boolean'],
            'remove_footer_logo' => ['nullable', 'boolean'],
            'remove_footer_partner_logo' => ['nullable', 'boolean'],
        ]);
        $validator->after(function ($validator) use ($request) {
            foreach (['footer_sites', 'footer_legal_links'] as $field) {
                $items = $request->input($field, []);
                if (!is_array($items)) continue;
                foreach ($items as $index => $item) {
                    if (!is_array($item)) continue;
                    $hasLabel = trim((string) ($item['label'] ?? '')) !== '';
                    $hasUrl = trim((string) ($item['url'] ?? '')) !== '';
                    if ($hasLabel === $hasUrl) continue;

                    $missingField = $field . '.' . $index . '.' . ($hasLabel ? 'url' : 'label');
                    $validator->errors()->add($missingField, 'Enter both the label and URL for each footer link.');
                }
            }
        });
        $data = $validator->validate();

        $db = DB::connection('tenant');
        $current = $db->table('app_config')->where('id', 1)->first();
        abort_unless($current, 500, 'Portal settings row is missing.');

        $portalId = (int) $request->attributes->get('portal')->id;
        $directory = public_path('images/portal-settings/' . $portalId);
        $updates = [];
        foreach (array_keys(self::TEXT_FIELDS) as $field) {
            $updates[$field] = $data[$field] ?? null;
        }
        $updates['header_date_bn_enabled'] = $request->boolean('header_date_bn_enabled') ? 1 : 0;
        $updates['header_date_en_enabled'] = $request->boolean('header_date_en_enabled') ? 1 : 0;
        foreach ([
            'footer_sites' => 'footer_sites_json',
            'footer_legal_links' => 'footer_legal_links_json',
        ] as $input => $column) {
            $links = [];
            foreach ($data[$input] ?? [] as $item) {
                $label = trim((string) ($item['label'] ?? ''));
                $url = trim((string) ($item['url'] ?? ''));
                if ($label !== '' && $url !== '') $links[] = ['label' => $label, 'url' => $url];
            }
            $updates[$column] = json_encode($links, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }

        $files = [
            'brand_logo' => 'brand_logo_path',
            'banner_logo' => 'banner_logo_path',
            'favicon' => 'favicon_path',
            'default_meta_image' => 'default_meta_image_path',
            'footer_logo' => 'footer_logo_path',
            'footer_partner_logo' => 'footer_partner_logo_path',
        ];
        $newPaths = [];
        $changedLogoColumns = [];
        foreach ($files as $input => $column) {
            $remove = $request->boolean('remove_' . $input);
            if (!$request->hasFile($input) && !$remove) continue;

            $old = (string) ($current->{$column} ?? '');
            $changedLogoColumns[] = $column;
            if ($request->hasFile($input)) {
                File::ensureDirectoryExists($directory);
                $file = $request->file($input);
                $filename = $input . '_' . Str::random(20) . '.' . strtolower($file->guessExtension());
                $file->move($directory, $filename);
                $path = 'images/portal-settings/' . $portalId . '/' . $filename;
                $updates[$column] = $path;
                $newPaths[$column] = $path;
            } else {
                $updates[$column] = null;
            }
        }

        try {
            $db->table('app_config')->where('id', 1)->update($updates);
        } catch (\Throwable $exception) {
            foreach ($newPaths as $path) File::delete(public_path($path));
            throw $exception;
        }

        foreach ($changedLogoColumns as $column) {
            $old = (string) ($current->{$column} ?? '');
            if (!$old || isset($newPaths[$column]) && $old === $newPaths[$column]) continue;
            $expectedPrefix = 'images/portal-settings/' . $portalId . '/';
            if (str_starts_with($old, $expectedPrefix) && !str_contains($old, '..')) File::delete(public_path($old));
        }

        return back()->with('success', 'Portal settings saved.');
    }
}
