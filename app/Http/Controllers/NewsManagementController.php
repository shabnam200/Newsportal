<?php

namespace App\Http\Controllers;

use App\Services\ReporterService;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class NewsManagementController extends Controller
{
    public function index(Request $request, SubscriptionService $subs, PortalBillingController $billing)
    {
        $db = DB::connection('tenant');
        $bannerLogoPath = $db->table('app_config')->where('id', 1)->value('banner_logo_path');
        $q = trim((string) $request->query('q', ''));
        $status = $request->query('status', '');
        $cover = $db->table('news_image_info')->select('news_id')->selectRaw('MIN(img_path) AS img_path')
            ->where('is_cover', 1)->groupBy('news_id');

        $news = $db->table('news_common_info as n')
            ->leftJoin('news_info as i', 'i.news_id', '=', 'n.news_id')
            ->leftJoin('categories as c', 'c.id', '=', 'n.cat_id')
            ->leftJoin('news_type_info as t', 't.news_type_id', '=', 'n.news_type')
            ->leftJoinSub($cover, 'cover', fn ($join) => $join->on('cover.news_id', '=', 'n.news_id'))
            ->select([
                'n.news_id', 'n.news_headline', 'n.news_details_brief', 'n.news_reporter', 'n.news_status',
                'n.news_type', 'n.news_pub_date', 'n.news_pub_time', 'c.name as category_name',
                't.type_name', 'cover.img_path as cover_path', 'i.news_sub_headline',
            ])
            ->when($q !== '', fn ($query) => $query->where(function ($where) use ($q) {
                $where->where('n.news_headline', 'like', "%{$q}%")
                    ->orWhere('n.news_details_brief', 'like', "%{$q}%")
                    ->orWhere('n.news_reporter', 'like', "%{$q}%");
            }))
            ->when(array_key_exists((int) $status, config('news.status')) && (string) $status !== '', fn ($query) => $query->where('n.news_status', (int) $status))
            ->orderByDesc('n.news_pub_date')->orderByDesc('n.news_pub_time')->orderByDesc('n.news_id')
            ->paginate(20)->withQueryString();

        $news->through(function ($item) {
            $frontendUrl = rtrim((string) config('news.frontend_url'), '/');
            $item->frontend_url = $frontendUrl . '/news?' . http_build_query(['id' => $item->news_id]);
            $item->edit_url = route('news.edit', $item->news_id);
            $item->delete_url = route('news.destroy', $item->news_id);
            $item->cover_url = $item->cover_path ? $this->thumbnailUrl($item->cover_path) : null;
            $item->cover_original_url = $item->cover_path ? $this->mediaUrl($item->cover_path) : null;
            $item->status_label = config('news.status')[(int) $item->news_status] ?? 'Unknown';
            $item->published_at = trim((string) $item->news_pub_date . ' ' . substr((string) $item->news_pub_time, 0, 5));

            return $item;
        });

        return Inertia::render('Portal/NewsManagement', [
            'news' => $news,
            'bannerLogoUrl' => $bannerLogoPath ? $this->thumbnailUrl((string) $bannerLogoPath) : null,
            'filters' => ['q' => $q, 'status' => $status],
            'statusOptions' => config('news.status'),
            'createUrl' => route('news.create'),
            'managementUrl' => route('news.index'),
        ])->rootView('dashboard')->withViewData([
            ...$billing->dashboardViewData($request, $subs),
            'module' => 'news-management',
        ]);
    }

    public function edit(int $id, Request $request, SubscriptionService $subs, PortalBillingController $billing)
    {
        $db = DB::connection('tenant');
        $news = $db->table('news_common_info')->where('news_id', $id)->first();
        abort_unless($news, 404);

        $info = $db->table('news_info')->where('news_id', $id)->first();
        $mediaRows = $db->table('news_image_info')->where('news_id', $id)->orderBy('section_no')->get();
        $texts = $this->sectionTexts((string) ($info->news_details ?? ''));
        $sections = $mediaRows->map(function ($media) use ($texts) {
            return [
                'media_id' => (int) $media->id,
                'section_no' => (int) $media->section_no,
                'media_type' => (int) $media->media_type,
                'caption' => $media->caption,
                'is_cover' => (bool) $media->is_cover,
                'media_url' => $media->img_path ? $this->mediaUrl($media->img_path) : null,
                'image_url' => $media->img_path && preg_match('~^https?://~i', $media->img_path) ? $media->img_path : '',
                'video_link' => $media->video_link,
                'text' => $this->sanitizeHtml($texts[(int) $media->section_no] ?? ''),
            ];
        })->values();
        if ($sections->isEmpty()) {
            $sections = collect([[
                'section_no' => 1, 'media_type' => 0, 'caption' => '', 'is_cover' => false,
                'media_url' => null, 'video_link' => '', 'text' => $this->sanitizeHtml($texts[1] ?? (string) ($info->news_details ?? '')),
            ]]);
        }

        $writerIds = $db->table('news_writer_info')->where('news_id', $id)->where('writer_type', 1)
            ->whereNotNull('author_ids')->where('author_ids', '<>', '')->orderBy('news_writer_id')->pluck('author_ids')
            ->map(fn ($v) => (int) $v)->filter(fn ($v) => $v > 0)->unique()->values();
        $seo = $db->table('news_seo_info')->where('news_id', $id)->first();

        return Inertia::render('Portal/NewsEdit', [
            'newsId' => $id,
            'article' => [
                'news_headline' => $news->news_headline,
                'headline_tag' => $news->headline_tag,
                'news_sub_headline' => $info->news_sub_headline ?? '',
                'news_details_brief' => $news->news_details_brief,
                'news_status' => (int) $news->news_status,
                'news_type' => (int) $news->news_type,
                'cat_id' => (int) $news->cat_id,
                'cat_child_1' => (int) $news->cat_child_1,
                'cat_child_2' => (int) $news->cat_child_2,
                'reporter_ids' => $writerIds->all(),
                'reporter_name' => '',
                'tags' => $db->table('news_tag_info')->where('news_id', $id)->orderBy('news_tag_id')->pluck('news_tag')->implode(', '),
                'news_source' => $info->news_source ?? '',
                'news_source_link' => $info->news_source_link ?? '',
                'seo_title' => $seo->seo_title ?? '',
                'seo_keyword' => $seo->seo_keyword ?? '',
                'seo_description' => $seo->seo_description ?? '',
                'seo_image_url' => !empty($seo->seo_image_path) ? $this->mediaUrl($seo->seo_image_path) : null,
            ],
            'sections' => $sections,
            'categories' => $db->table('categories')->orderBy('level')->orderBy('parent_id')->orderBy('sort_order')->orderBy('id')
                ->get(['id', 'parent_id', 'level', 'name', 'status']),
            'newsTypes' => $db->table('news_type_info')->orderBy('news_type_id')->get(['news_type_id', 'type_name', 'type_status']),
            'statusOptions' => config('news.status'),
            'reporterOptions' => (new ReporterService($db))->options(),
            'jqueryUrl' => asset('vendors/jquery/jquery.min.js'),
            'summernoteUrl' => asset('vendors/summernote/summernote-lite.min.js'),
            'summernoteCssUrl' => asset('vendors/summernote/summernote-lite.min.css'),
            'updateUrl' => route('news.update', $id),
            'managementUrl' => route('news.index'),
        ])->rootView('dashboard')->withViewData([
            ...$billing->dashboardViewData($request, $subs),
            'module' => 'news-management',
        ]);
    }

    public function update(Request $request, int $id)
    {
        $db = DB::connection('tenant');
        $common = $db->table('news_common_info')->where('news_id', $id)->first();
        abort_unless($common, 404);

        $mediaRows = $db->table('news_image_info')->where('news_id', $id)->orderBy('section_no')->get();
        $seoRow = $db->table('news_seo_info')->where('news_id', $id)->first();
        $validator = Validator::make($request->all(), [
            'cat_id' => ['required', 'integer'], 'cat_child_1' => ['nullable', 'integer'], 'cat_child_2' => ['nullable', 'integer'],
            'news_status' => ['required', 'integer'], 'news_type' => ['required', 'integer'],
            'headline_tag' => ['nullable', 'string', 'max:100'], 'news_headline' => ['required', 'string', 'max:250'],
            'news_sub_headline' => ['nullable', 'string', 'max:400'], 'news_details_brief' => ['nullable', 'string', 'max:400'],
            'reporter_ids' => ['nullable', 'array', 'max:20'], 'reporter_ids.*' => ['integer'], 'reporter_name' => ['nullable', 'string', 'max:1000'], 'tags' => ['nullable', 'string', 'max:5000'],
            'reporter_metadata' => ['nullable', 'array', 'max:20'],
            'reporter_metadata.*.meta_title' => ['nullable', 'string', 'max:255'],
            'reporter_metadata.*.meta_description' => ['nullable', 'string', 'max:500'],
            'reporter_metadata.*.meta_keywords' => ['nullable', 'string', 'max:500'],
            'reporter_metadata.*.meta_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif,bmp', 'max:5120'],
            'reporter_metadata.*.clear_meta_image' => ['nullable', 'boolean'],
            'new_reporter_metadata' => ['nullable', 'array', 'max:20'],
            'new_reporter_metadata.*.meta_title' => ['nullable', 'string', 'max:255'],
            'new_reporter_metadata.*.meta_description' => ['nullable', 'string', 'max:500'],
            'new_reporter_metadata.*.meta_keywords' => ['nullable', 'string', 'max:500'],
            'new_reporter_metadata.*.meta_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif,bmp', 'max:5120'],
            'news_source' => ['nullable', 'string', 'max:150'], 'news_source_link' => ['nullable', 'url:http,https', 'max:500'],
            'seo_title' => ['nullable', 'string', 'max:250'], 'seo_keyword' => ['nullable', 'string', 'max:350'], 'seo_description' => ['nullable', 'string', 'max:400'],
            'seo_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif,bmp', 'max:5120'],
            'clear_seo_image' => ['nullable', 'boolean'],
            'sections' => ['required', 'array', 'min:1', 'max:30'], 'sections.*.media_id' => ['nullable', 'integer'],
            'sections.*.media_type' => ['required', 'integer', 'in:0,1,2'], 'sections.*.is_cover' => ['nullable', 'boolean'],
            'sections.*.video_link' => ['nullable', 'url:http,https', 'max:255'], 'sections.*.text' => ['nullable', 'string'],
            'sections.*.caption' => ['nullable', 'string', 'max:300'],
            'sections.*.image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:10240'],
            'sections.*.image_url' => ['nullable', 'url:http,https', 'max:500'],
        ]);
        $data = $validator->validate();

        $existingMedia = $mediaRows->keyBy('id');
        $retainedIds = [];
        $coverCount = 0;
        foreach ($data['sections'] as $index => $section) {
            $mediaId = (int) ($section['media_id'] ?? 0);
            if ($mediaId > 0) {
                if (!$existingMedia->has($mediaId)) $validator->errors()->add("sections.{$index}.media_id", 'This media section does not belong to this news item.');
                else $retainedIds[] = $mediaId;
            }
            $kind = (int) $section['media_type'];
            $old = $mediaId > 0 ? $existingMedia->get($mediaId) : null;
            $file = $request->file("sections.{$index}.image");
            if ($kind === 1 && !$file && empty($section['image_url']) && (!$old || (int) $old->media_type !== 1 || !$old->img_path)) $validator->errors()->add("sections.{$index}.image", 'Choose an image or enter an image URL.');
            if ($kind === 2 && empty($section['video_link'])) $validator->errors()->add("sections.{$index}.video_link", 'Enter a video link.');
            if ($kind === 1 && !empty($section['is_cover'])) $coverCount++;
        }
        $imageCount = count(array_filter($data['sections'], fn ($section) => (int) $section['media_type'] === 1));
        if (($imageCount > 0 && $coverCount !== 1) || ($imageCount === 0 && $coverCount > 0)) $validator->errors()->add('sections', 'Choose exactly one cover image when the story has images.');
        if (count($retainedIds) !== count(array_unique($retainedIds))) $validator->errors()->add('sections', 'A media section was submitted more than once.');
        if ($validator->errors()->isNotEmpty()) throw new ValidationException($validator);

        $category = $db->table('categories')->where('id', $data['cat_id'])->where('level', 1)->first();
        if (!$category) $validator->errors()->add('cat_id', 'Choose a valid category.');
        if (!empty($data['cat_child_1']) && !$db->table('categories')->where('id', $data['cat_child_1'])->where('parent_id', $data['cat_id'])->where('level', 2)->exists()) {
            $validator->errors()->add('cat_child_1', 'Choose a sub-category under the selected category.');
        }
        if (!empty($data['cat_child_2']) && !$db->table('categories')->where('id', $data['cat_child_2'])->where('parent_id', $data['cat_child_1'] ?? 0)->where('level', 3)->exists()) {
            $validator->errors()->add('cat_child_2', 'Choose a sub-sub-category under the selected sub-category.');
        }
        if (!array_key_exists((int) $data['news_status'], config('news.status'))) $validator->errors()->add('news_status', 'Choose a valid status.');
        if (!$db->table('news_type_info')->where('news_type_id', $data['news_type'])->exists()) $validator->errors()->add('news_type', 'Choose a valid news type.');
        if ($validator->errors()->isNotEmpty()) throw new ValidationException($validator);

        $tags = $this->splitNames($data['tags'] ?? '', 20, 250);
        $reporterSvc = new ReporterService($db);
        $resolved = $reporterSvc->resolve($data['reporter_ids'] ?? [], (string) ($data['reporter_name'] ?? ''));
        foreach ($resolved['errors'] as $field => $message) $validator->errors()->add($field, $message);
        $selectedReporterIds = array_column($resolved['selected'], 'id');
        foreach (array_keys($data['reporter_metadata'] ?? []) as $reporterId) {
            if (!in_array((int) $reporterId, $selectedReporterIds, true)) {
                $validator->errors()->add('reporter_metadata', 'Metadata can only be changed for selected reporters.');
                break;
            }
        }
        if (count($data['new_reporter_metadata'] ?? []) > count($resolved['new'])) {
            $validator->errors()->add('new_reporter_metadata', 'Reporter metadata does not match the entered reporter names.');
        }
        if ($validator->errors()->isNotEmpty()) throw new ValidationException($validator);

        $zone = $db->table('app_config')->value('time_zone') ?: 'Asia/Dhaka';
        $now = now($zone);
        $portalId = (int) $request->attributes->get('portal')->id;
        $preparedSections = [];
        $newFiles = [];
        $oldFiles = [];
        $oldReporterImages = [];
        foreach ($data['sections'] as $index => $section) {
            $mediaId = (int) ($section['media_id'] ?? 0);
            $media = $mediaId > 0 ? $existingMedia->get($mediaId) : null;
            $kind = (int) $section['media_type'];
            $file = $request->file("sections.{$index}.image");
            $path = $kind === 1 ? (string) ($media->img_path ?? '') : '';
            if ($kind === 1 && $file) {
                $directory = public_path('images/news/' . $portalId . '/' . $now->format('Y/m'));
                File::ensureDirectoryExists($directory);
                $filename = $id . '_' . ($index + 1) . '_' . Str::random(12) . '.' . strtolower($file->guessExtension());
                $file->move($directory, $filename);
                $path = 'images/news/' . $portalId . '/' . $now->format('Y/m') . '/' . $filename;
                $newFiles[] = public_path($path);
                if ($media && $media->img_path && !preg_match('~^https?://~i', $media->img_path)) $oldFiles[] = $media->img_path;
            } elseif ($kind === 1 && !empty($section['image_url'])) {
                $path = trim((string) $section['image_url']);
                if ($media && $media->img_path && $media->img_path !== $path && !preg_match('~^https?://~i', $media->img_path)) $oldFiles[] = $media->img_path;
            }
            if ($media && (int) $media->media_type === 1 && $kind !== 1 && $media->img_path && !preg_match('~^https?://~i', $media->img_path)) $oldFiles[] = $media->img_path;
            $preparedSections[] = [
                'media_id' => $mediaId ?: null, 'media_type' => $kind, 'section_no' => $index + 1,
                'img_path' => $path, 'video_link' => $kind === 2 ? trim((string) ($section['video_link'] ?? '')) : '',
                'caption' => trim((string) ($section['caption'] ?? '')), 'is_cover' => $kind === 1 && !empty($section['is_cover']),
                'text' => $this->sanitizeHtml((string) ($section['text'] ?? '')),
            ];
        }
        foreach ($mediaRows as $media) if (!in_array((int) $media->id, $retainedIds, true) && $media->img_path) $oldFiles[] = $media->img_path;
        $seoImagePath = $seoRow->seo_image_path ?? null;
        $seoImageFile = $request->file('seo_image');
        if ($seoImageFile || $request->boolean('clear_seo_image')) {
            if ($seoImagePath) $oldFiles[] = $seoImagePath;
            $seoImagePath = null;
        }
        $info = $db->table('news_info')->where('news_id', $id)->first();
        $details = '';
        $coverCaption = $info->img_caption ?? '';
        foreach ($preparedSections as $section) {
            $number = $section['section_no'];
            $caption = $section['caption'];
            $details .= '<div class="news-section" data-section="' . $number . '">' . $section['text'];

            if ($section['media_type'] === 1) {
                $imageUrl = $this->mediaUrl($section['img_path']);
                $details .= '<figure class="news-media"><img src="' . e($imageUrl) . '" alt="' . e($caption) . '">';
                if ($caption !== '') $details .= '<figcaption>' . e($caption) . '</figcaption>';
                $details .= '</figure>';
                if ($section['is_cover']) $coverCaption = $caption;
            } elseif ($section['media_type'] === 2) {
                $details .= $this->videoHtml($section['video_link']);
                if ($caption !== '') $details .= '<p class="news-video-caption">' . e($caption) . '</p>';
            }
            $details .= '</div>';
        }

        try {
        if ($seoImageFile) {
            $directory = public_path('images/news/' . $portalId . '/' . $now->format('Y/m'));
            File::ensureDirectoryExists($directory);
            $filename = $id . '_seo_' . Str::random(12) . '.' . strtolower($seoImageFile->guessExtension());
            $seoImageFile->move($directory, $filename);
            $seoImagePath = 'images/news/' . $portalId . '/' . $now->format('Y/m') . '/' . $filename;
            $newFiles[] = public_path($seoImagePath);
        }
        $db->transaction(function () use ($db, $request, $id, $data, $reporterSvc, $resolved, $tags, $now, $details, $coverCaption, $preparedSections, $seoImagePath, $portalId, &$newFiles, &$oldReporterImages) {
            $reporters = $reporterSvc->persist($resolved['selected'], $resolved['new']);
            foreach ($reporters as $index => $reporter) {
                $isExisting = $index < count($resolved['selected']);
                $metadataIndex = $isExisting ? (string) $reporter['id'] : $index - count($resolved['selected']);
                $metadata = $isExisting
                    ? ($data['reporter_metadata'][$metadataIndex] ?? null)
                    : ($data['new_reporter_metadata'][$metadataIndex] ?? null);
                if (!is_array($metadata)) continue;

                $fileField = $isExisting
                    ? "reporter_metadata.{$reporter['id']}.meta_image"
                    : "new_reporter_metadata.{$metadataIndex}.meta_image";
                $result = $reporterSvc->saveMetadata(
                    $reporter['id'],
                    $portalId,
                    $metadata,
                    $request->file($fileField),
                    filter_var($metadata['clear_meta_image'] ?? false, FILTER_VALIDATE_BOOLEAN)
                );
                if ($result['new_path']) $newFiles[] = public_path($result['new_path']);
                if ($result['old_path']) $oldReporterImages[] = [$reporter['id'], $result['old_path']];
            }
            $reporterText = implode(', ', array_column($reporters, 'name'));
            $coverReplacement = '';
            foreach ($preparedSections as $section) {
                if ($section['is_cover']) {
                    $coverReplacement = $section['img_path'] !== '' ? '.' . pathinfo($section['img_path'], PATHINFO_EXTENSION) : '';
                    break;
                }
            }
            $commonUpdate = [
                'news_headline' => $data['news_headline'], 'headline_tag' => $data['headline_tag'] ?? '',
                'news_details_brief' => $data['news_details_brief'] ?? '', 'news_reporter' => mb_substr($reporterText, 0, 100),
                'author_id' => $reporters[0]['id'],
                'cat_id' => $data['cat_id'], 'cat_child_1' => $data['cat_child_1'] ?? 0, 'cat_child_2' => $data['cat_child_2'] ?? 0,
                'news_status' => $data['news_status'], 'news_type' => $data['news_type'],
                'news_mod_date' => $now->toDateString(), 'news_mod_time' => $now->format('H:i:s'),
            ];
            $commonUpdate['img_ext'] = $coverReplacement;
            $db->table('news_common_info')->where('news_id', $id)->update($commonUpdate);

            $infoUpdate = [
                'news_slug' => Str::slug($data['news_headline']) ?: 'news-' . $id,
                'news_sub_headline' => $data['news_sub_headline'] ?? '', 'news_details' => $details,
                'img_caption' => mb_substr($coverCaption, 0, 150), 'news_source' => $data['news_source'] ?? '',
                'news_source_link' => $data['news_source_link'] ?? '',
            ];
            $db->table('news_image_info')->where('news_id', $id)->delete();
            foreach ($preparedSections as $section) {
                $db->table('news_image_info')->insert([
                    'news_id' => $id, 'section_no' => $section['section_no'], 'media_type' => $section['media_type'],
                    'img_path' => $section['img_path'], 'video_link' => $section['video_link'],
                    'caption' => $section['caption'], 'is_cover' => $section['is_cover'] ? 1 : 0,
                ]);
            }
            if ($db->table('news_info')->where('news_id', $id)->exists()) {
                $db->table('news_info')->where('news_id', $id)->update($infoUpdate);
            } else {
                $slug = Str::slug($data['news_headline']) ?: 'news-' . $id;
                $db->table('news_info')->insert($infoUpdate + [
                    'news_id' => $id, 'news_slug' => $slug, 'video_link' => null, 'video_caption' => null,
                    'audio_link' => null, 'audio_caption' => null, 'news_area' => null, 'news_zone' => null,
                    'copy_protection_status' => 0, 'division_id' => null, 'district_id' => null, 'upazila_id' => null,
                ]);
            }

            $db->table('news_tag_info')->where('news_id', $id)->delete();
            foreach ($tags as $tag) $db->table('news_tag_info')->insert(['news_id' => $id, 'news_tag' => $tag, 'relevant_article' => '']);

            $db->table('news_writer_info')->where('news_id', $id)->where('writer_type', 1)->delete();
            foreach ($reporters as $reporter) $db->table('news_writer_info')->insert([
                'news_id' => $id, 'writer_type' => 1, 'author_ids' => $reporter['id'], 'author_name' => $reporter['name'],
            ]);

            $seo = [
                'seo_title' => $data['seo_title'] ?? '', 'seo_keyword' => $data['seo_keyword'] ?? '',
                'seo_description' => $data['seo_description'] ?? '',
                'seo_image_path' => $seoImagePath,
            ];
            $seoId = $db->table('news_seo_info')->where('news_id', $id)->value('news_seo_id');
            if ($seoId) $db->table('news_seo_info')->where('news_seo_id', $seoId)->update($seo);
            else $db->table('news_seo_info')->insert($seo + ['news_id' => $id]);
        });
        } catch (\Throwable $exception) {
            File::delete($newFiles);
            throw $exception;
        }

        foreach ($oldReporterImages as [$reporterId, $path]) {
            $reporterSvc->deleteMetadataImage($path, $portalId, $reporterId);
        }

        $base = realpath(public_path("images/news/{$portalId}"));
        if ($base) {
            foreach ($oldFiles as $path) {
                $relative = ltrim(str_replace('\\', '/', (string) $path), '/');
                if (str_contains($relative, '..') || !str_starts_with($relative, "images/news/{$portalId}/")) continue;
                $real = realpath(public_path($relative));
                if ($real && str_starts_with($real, $base . DIRECTORY_SEPARATOR) && is_file($real)) File::delete($real);
            }
        }

        return redirect()->route('news.index')->with('success', 'News updated successfully.');
    }

    public function destroy(Request $request, int $id)
    {
        $db = DB::connection('tenant');
        abort_unless($db->table('news_common_info')->where('news_id', $id)->exists(), 404);
        $portalId = (int) $request->attributes->get('portal')->id;
        $paths = $db->table('news_image_info')->where('news_id', $id)->pluck('img_path');
        $seoImagePath = $db->table('news_seo_info')->where('news_id', $id)->value('seo_image_path');
        if ($seoImagePath) $paths->push($seoImagePath);

        $db->transaction(function () use ($db, $id) {
            $db->table('news_image_info')->where('news_id', $id)->delete();
            $db->table('news_tag_info')->where('news_id', $id)->delete();
            $db->table('news_writer_info')->where('news_id', $id)->delete();
            $db->table('news_seo_info')->where('news_id', $id)->delete();
            $db->table('news_reader_info')->where('news_id', $id)->delete();
            $db->table('common_details')->where('news_id', $id)->delete();
            $db->table('news_info')->where('news_id', $id)->delete();
            $db->table('news_common_info')->where('news_id', $id)->delete();
        });

        $base = realpath(public_path("images/news/{$portalId}"));
        if ($base) {
            foreach ($paths as $path) {
                $relative = ltrim(str_replace('\\', '/', (string) $path), '/');
                if (str_contains($relative, '..') || !str_starts_with($relative, "images/news/{$portalId}/")) continue;
                $real = realpath(public_path($relative));
                if ($real && str_starts_with($real, $base . DIRECTORY_SEPARATOR) && is_file($real)) File::delete($real);
            }
        }

        return redirect()->route('news.index')->with('success', 'News deleted successfully.');
    }

    private function sectionTexts(string $html): array
    {
        if (trim($html) === '') return [];
        $previous = libxml_use_internal_errors(true);
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->loadHTML('<?xml encoding="utf-8" ?><main>' . $html . '</main>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $texts = [];
        foreach ($doc->getElementsByTagName('div') as $section) {
            if (!str_contains(' ' . $section->getAttribute('class') . ' ', ' news-section ')) continue;
            $number = (int) $section->getAttribute('data-section');
            if ($number < 1) continue;
            $content = '';
            foreach (iterator_to_array($section->childNodes) as $child) {
                if ($child instanceof \DOMElement) {
                    $classes = ' ' . $child->getAttribute('class') . ' ';
                    if (str_contains($classes, ' news-media ') || str_contains($classes, ' news-video ') || str_contains($classes, ' news-video-caption ')) continue;
                }
                $content .= $doc->saveHTML($child);
            }
            $texts[$number] = $content;
        }
        if (!$texts) $texts[1] = $html;

        return $texts;
    }

    private function splitNames(string $value, int $limit, int $maxLength): array
    {
        $values = [];
        foreach (preg_split('/[,\n]+/u', $value) ?: [] as $item) {
            $item = trim(preg_replace('/\s+/u', ' ', $item));
            if ($item !== '' && mb_strlen($item) <= $maxLength) $values[mb_strtolower($item)] ??= $item;
        }

        return array_slice(array_values($values), 0, $limit);
    }

    private function mediaUrl(string $path): string
    {
        return preg_match('~^https?://~i', $path) ? $path : url('/' . ltrim($path, '/\\'));
    }

    private function thumbnailUrl(string $path): string
    {
        if (preg_match('~^https?://~i', $path)) {
            return $path;
        }

        return route('media.show', ['path' => ltrim($path, '/\\')]) . '?size=112';
    }

    private function sanitizeHtml(string $html): string
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8" ?><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        $allowed = ['p','br','strong','b','em','i','u','s','ul','ol','li','a','h2','h3','h4','blockquote','span'];
        $walk = function ($node) use (&$walk, $allowed, $doc) {
            foreach (iterator_to_array($node->childNodes) as $child) {
                if (!$child instanceof \DOMElement) continue;
                if (!in_array(strtolower($child->tagName), $allowed, true)) {
                    $child->parentNode->replaceChild($doc->createTextNode($child->textContent), $child);
                    continue;
                }
                foreach (iterator_to_array($child->attributes) as $attr) {
                    if ($child->tagName !== 'a' || $attr->name !== 'href') $child->removeAttribute($attr->name);
                }
                if ($child->tagName === 'a') {
                    $href = $child->getAttribute('href');
                    if (!preg_match('/^(https?:|mailto:)/i', $href)) $child->removeAttribute('href');
                    else $child->setAttribute('rel', 'nofollow noopener');
                }
                $walk($child);
            }
        };
        $root = $doc->getElementsByTagName('div')->item(0);
        $walk($root);
        $result = '';
        foreach ($root->childNodes as $child) $result .= $doc->saveHTML($child);

        return $result;
    }

    private function videoHtml(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);
        $id = null;
        if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) $id = trim(parse_url($url, PHP_URL_PATH), '/');
        elseif (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
            $id = $query['v'] ?? null;
            if (!$id && preg_match('~^/(?:shorts|embed)/([^/]+)~', parse_url($url, PHP_URL_PATH), $matches)) $id = $matches[1];
        }
        if ($id && preg_match('/^[A-Za-z0-9_-]{6,20}$/', $id)) return '<div class="news-video"><iframe src="https://www.youtube.com/embed/' . e($id) . '" allowfullscreen loading="lazy"></iframe></div>';

        return '<div class="news-video"><a href="' . e($url) . '" rel="nofollow noopener">' . e($url) . '</a></div>';
    }
}
