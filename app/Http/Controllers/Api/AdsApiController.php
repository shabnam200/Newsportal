<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdsApiController extends Controller
{
    /** GET /api/v1/ads?page=HOM&position=top_banner */
    public function index(Request $request): JsonResponse
    {
        $pages = config('ads.pages');
        $validator = Validator::make($request->query(), [
            'page' => ['required', 'string', Rule::in(array_keys($pages))],
            'position' => ['required', 'string', 'max:50'],
            'category_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $filters = $validator->validate();
        $page = $pages[$filters['page']];
        if (!array_key_exists($filters['position'], $page['positions'])) {
            $validator->errors()->add('position', 'Choose a placement available on the selected page.');
        }
        if ($filters['page'] !== 'CAT' && !empty($filters['category_id'])) {
            $validator->errors()->add('category_id', 'Category targeting is only available for category-page ads.');
        }
        $db = DB::connection('tenant');
        if (!empty($filters['category_id']) && !$db->table('categories')->where('id', $filters['category_id'])->exists()) {
            $validator->errors()->add('category_id', 'The selected category does not exist.');
        }
        if ($validator->errors()->isNotEmpty()) throw new ValidationException($validator);

        $portalId = (int) $request->attributes->get('portal')->id;
        $timezone = $db->table('app_config')->value('time_zone') ?: 'Asia/Dhaka';
        $today = now($timezone)->toDateString();
        $ads = $db->table('ad_info')
            ->where('ad_page', $filters['page'])
            ->where('ad_position', $filters['position'])
            ->where('ad_status', 1)
            ->whereDate('ad_start_date', '<=', $today)
            ->whereDate('ad_end_date', '>=', $today)
            ->when($filters['page'] === 'CAT', function ($query) use ($filters) {
                if (!empty($filters['category_id'])) {
                    $query->where(function ($targeting) use ($filters) {
                        $targeting->whereNull('cat_id')->orWhere('cat_id', $filters['category_id']);
                    });
                } else {
                    $query->whereNull('cat_id');
                }
            })
            ->orderByDesc('ad_id')
            ->get([
                'ad_id', 'ad_page', 'ad_position', 'cat_id', 'ad_title', 'ad_link', 'ad_size',
                'ad_start_date', 'ad_end_date', 'img_ext',
            ])
            ->map(function ($ad) use ($portalId, $pages) {
                $extension = strtolower(ltrim((string) $ad->img_ext, '.'));
                $relativeImage = in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'], true)
                    ? "images/ads/{$portalId}/{$ad->ad_id}.{$extension}"
                    : null;
                $ad->image_url = $relativeImage && is_file(public_path($relativeImage))
                    ? url('/' . $relativeImage)
                    : null;
                $ad->page_label = $pages[$ad->ad_page]['label'];
                $ad->position_label = $pages[$ad->ad_page]['positions'][$ad->ad_position];

                return $ad;
            })
            ->filter(fn ($ad) => $ad->image_url !== null)
            ->values();

        return response()->json(['data' => $ads]);
    }
}
