<?php

namespace App\Http\Controllers;

use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use RuntimeException;
use Throwable;

class AdManagementController extends Controller
{
    public function index(Request $request, SubscriptionService $subs, PortalBillingController $billing)
    {
        $db = DB::connection('tenant');
        $portalId = (int) $request->attributes->get('portal')->id;
        $ads = $db->table('ad_info as a')
            ->leftJoin('categories as c', 'c.id', '=', 'a.cat_id')
            ->select([
                'a.ad_id', 'a.ad_page', 'a.ad_position', 'a.cat_id', 'a.ad_title', 'a.ad_link',
                'a.ad_size', 'a.ad_status', 'a.ad_start_date', 'a.ad_end_date', 'a.ad_pub_date',
                'a.ad_publisher', 'a.img_ext', 'a.last_modify', 'c.name as category_name',
            ])
            ->orderByDesc('a.ad_id')->paginate(15)->withQueryString();
        $pages = config('ads.pages');

        $ads->through(function ($ad) use ($portalId, $pages) {
            $page = $pages[$ad->ad_page] ?? null;
            $ad->page_label = $page['label'] ?? $ad->ad_page;
            $ad->position_label = $page['positions'][$ad->ad_position] ?? ($ad->ad_position ?: 'Not set');
            $ad->image_url = $this->imageUrl($portalId, (int) $ad->ad_id, $ad->img_ext);
            $ad->update_url = route('ads.update', $ad->ad_id);
            $ad->delete_url = route('ads.destroy', $ad->ad_id);

            return $ad;
        });

        return Inertia::render('Portal/AdManagement', [
            'ads' => $ads,
            'categories' => $db->table('categories')->where('status', 1)->orderBy('name')->get(['id', 'name']),
            'pages' => $pages,
            'storeUrl' => route('ads.store'),
        ])->rootView('dashboard')->withViewData([
            ...$billing->dashboardViewData($request, $subs),
            'module' => 'ad-management',
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, true);
        $db = DB::connection('tenant');
        $portal = $request->attributes->get('portal');
        $publisherId = (int) ($db->table('users')
            ->where('user_mobile', $portal->editor_mobile)
            ->where('user_type', 1)
            ->value('id') ?? 0);
        if ($publisherId < 1) {
            abort(503, 'The portal publisher account is not ready. Please contact support.');
        }

        $portalId = (int) $portal->id;
        $now = now($db->table('app_config')->value('time_zone') ?: 'Asia/Dhaka');
        $file = $request->file('ad_image');
        $extension = $this->uploadExtension($file);
        $writtenPath = null;

        try {
            $id = $db->transaction(function () use ($db, $data, $portalId, $publisherId, $now, $file, $extension, &$writtenPath) {
                $id = (int) $db->table('ad_info')->insertGetId([
                    'ad_page' => $data['ad_page'],
                    'ad_position' => $data['ad_position'],
                    'cat_id' => $data['cat_id'] ?? null,
                    'ad_title' => trim($data['ad_title']),
                    'ad_link' => trim((string) ($data['ad_link'] ?? '')),
                    'ad_size' => $data['ad_size'] ?? null,
                    'ad_status' => filter_var($data['ad_status'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0,
                    'ad_start_date' => $data['ad_start_date'],
                    'ad_end_date' => $data['ad_end_date'],
                    'ad_pub_date' => $now->format('Y-m-d H:i:s'),
                    'ad_publisher' => $publisherId,
                    'img_ext' => '.' . $extension,
                    'last_modify' => $now->toDateTimeString(),
                ]);

                $directory = public_path("images/ads/{$portalId}");
                File::ensureDirectoryExists($directory);
                $filename = $id . '.' . $extension;
                $file->move($directory, $filename);
                $writtenPath = "images/ads/{$portalId}/{$filename}";

                return $id;
            });
        } catch (Throwable $exception) {
            if ($writtenPath) File::delete(public_path($writtenPath));
            throw $exception;
        }

        return redirect()->route('ads.index')->with('success', 'Ad created successfully.');
    }

    public function update(Request $request, int $id)
    {
        $db = DB::connection('tenant');
        $ad = $db->table('ad_info')->where('ad_id', $id)->first();
        abort_unless($ad, 404);
        $data = $this->validated($request, false);

        $portalId = (int) $request->attributes->get('portal')->id;
        $now = now($db->table('app_config')->value('time_zone') ?: 'Asia/Dhaka');
        $file = $request->file('ad_image');
        $oldPath = $this->imageFilePath($portalId, $id, $ad->img_ext);
        if (!$file && !$oldPath) {
            throw ValidationException::withMessages([
                'ad_image' => 'Upload a replacement creative because the current image file is unavailable.',
            ]);
        }
        $newPath = null;
        $stagedPath = null;
        $backupPath = null;
        $newExtension = $file ? $this->uploadExtension($file) : null;

        if ($file) {
            $directory = public_path("images/ads/{$portalId}");
            File::ensureDirectoryExists($directory);
            $stagedPath = $directory . DIRECTORY_SEPARATOR . $id . '_upload_' . Str::random(12) . '.' . $newExtension;
            $file->move($directory, basename($stagedPath));
            $newPath = $directory . DIRECTORY_SEPARATOR . $id . '.' . $newExtension;

            if (is_file($newPath)) {
                $backupPath = $directory . DIRECTORY_SEPARATOR . $id . '_backup_' . Str::random(12) . '.' . $newExtension;
                if (!@rename($newPath, $backupPath)) {
                    File::delete($stagedPath);
                    throw new RuntimeException('The existing ad image could not be preserved.');
                }
            }
            if (!@rename($stagedPath, $newPath)) {
                if ($backupPath && is_file($backupPath)) @rename($backupPath, $newPath);
                File::delete($stagedPath);
                throw new RuntimeException('The new ad image could not be saved.');
            }
        }

        try {
            $db->transaction(function () use ($db, $id, $data, $now, $newExtension) {
                $updates = [
                    'ad_page' => $data['ad_page'],
                    'ad_position' => $data['ad_position'],
                    'cat_id' => $data['cat_id'] ?? null,
                    'ad_title' => trim($data['ad_title']),
                    'ad_link' => trim((string) ($data['ad_link'] ?? '')),
                    'ad_size' => $data['ad_size'] ?? null,
                    'ad_status' => filter_var($data['ad_status'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0,
                    'ad_start_date' => $data['ad_start_date'],
                    'ad_end_date' => $data['ad_end_date'],
                    'last_modify' => $now->toDateTimeString(),
                ];
                if ($newExtension) $updates['img_ext'] = '.' . $newExtension;

                $db->table('ad_info')->where('ad_id', $id)->update($updates);
            });
        } catch (Throwable $exception) {
            if ($newPath) File::delete($newPath);
            if ($backupPath && is_file($backupPath)) @rename($backupPath, $newPath);
            if ($stagedPath) File::delete($stagedPath);
            throw $exception;
        }

        $cleanupFailed = false;
        if ($backupPath) $cleanupFailed = !File::delete($backupPath) || $cleanupFailed;
        if ($oldPath && $newPath && $oldPath !== $newPath) $cleanupFailed = !File::delete($oldPath) || $cleanupFailed;

        return redirect()->route('ads.index')->with(
            $cleanupFailed ? 'warning' : 'success',
            $cleanupFailed
                ? 'Ad updated successfully, but an old image could not be removed.'
                : 'Ad updated successfully.'
        );
    }

    public function destroy(Request $request, int $id)
    {
        $db = DB::connection('tenant');
        $ad = $db->table('ad_info')->where('ad_id', $id)->first();
        abort_unless($ad, 404);

        $path = $this->imageFilePath((int) $request->attributes->get('portal')->id, $id, $ad->img_ext);
        $db->transaction(fn () => $db->table('ad_info')->where('ad_id', $id)->delete());
        $imageRemoved = !$path || File::delete($path);

        return redirect()->route('ads.index')->with(
            $imageRemoved ? 'success' : 'warning',
            $imageRemoved ? 'Ad deleted successfully.' : 'Ad deleted, but its image could not be removed.'
        );
    }

    private function validated(Request $request, bool $creating): array
    {
        $validator = Validator::make($request->all(), [
            'ad_page' => ['required', 'string', Rule::in(array_keys(config('ads.pages')))],
            'ad_position' => ['required', 'string', 'max:50'],
            'cat_id' => ['nullable', 'integer', 'min:1'],
            'ad_title' => ['required', 'string', 'max:250'],
            'ad_link' => ['nullable', 'url:http,https', 'max:500'],
            'ad_size' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'ad_status' => ['required', 'boolean'],
            'ad_start_date' => ['required', 'date_format:Y-m-d'],
            'ad_end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:ad_start_date'],
            'ad_image' => [$creating ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif,bmp', 'max:10240'],
        ]);
        $data = $validator->validate();
        $page = config('ads.pages.' . $data['ad_page']);
        if (!array_key_exists($data['ad_position'], $page['positions'] ?? [])) {
            $validator->errors()->add('ad_position', 'Choose a placement available on the selected page.');
        }

        $db = DB::connection('tenant');
        if (!empty($data['cat_id']) && !$db->table('categories')->where('id', $data['cat_id'])->exists()) {
            $validator->errors()->add('cat_id', 'Choose a valid category.');
        }
        if ($data['ad_page'] !== 'CAT' && !empty($data['cat_id'])) {
            $validator->errors()->add('cat_id', 'Category targeting is only available for category-page ads.');
        }
        if ($validator->errors()->isNotEmpty()) throw new ValidationException($validator);

        return $data;
    }

    private function uploadExtension($file): string
    {
        $extension = strtolower((string) $file->guessExtension());
        if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'], true)) {
            throw new RuntimeException('The uploaded ad image format is not supported.');
        }

        return $extension;
    }

    private function imageUrl(int $portalId, int $adId, ?string $imageExtension): ?string
    {
        $extension = strtolower(ltrim((string) $imageExtension, '.'));
        if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'], true)) return null;
        $relativePath = "images/ads/{$portalId}/{$adId}.{$extension}";
        if (!is_file(public_path($relativePath))) return null;

        return url('/image/' . $relativePath) . '?size=600';
    }

    private function imageFilePath(int $portalId, int $adId, ?string $imageExtension): ?string
    {
        $extension = strtolower(ltrim((string) $imageExtension, '.'));
        if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'], true)) return null;

        $path = public_path("images/ads/{$portalId}/{$adId}.{$extension}");

        return is_file($path) ? $path : null;
    }
}
