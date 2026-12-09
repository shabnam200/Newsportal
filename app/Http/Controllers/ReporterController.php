<?php

namespace App\Http\Controllers;

use App\Services\ReporterService;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

class ReporterController extends Controller
{
    public function index(Request $request, SubscriptionService $subs, PortalBillingController $billing)
    {
        return Inertia::render('Portal/Reporters', [
            'reporterOptions' => (new ReporterService(DB::connection('tenant')))->options(),
            'storeUrl' => route('reporters.store'),
            'updateUrl' => url('/reporters'),
        ])->rootView('dashboard')->withViewData([
            ...$billing->dashboardViewData($request, $subs),
            'module' => 'reporters',
        ]);
    }

    public function store(Request $request)
    {
        $db = DB::connection('tenant');
        $data = $this->validated($request);
        $this->ensureUniqueName($db, $data['name']);
        $portalId = (int) $request->attributes->get('portal')->id;
        $service = new ReporterService($db);
        $newImagePath = null;

        try {
            $db->transaction(function () use ($db, $request, $data, $portalId, $service, &$newImagePath) {
                $id = (int) $db->table('reporters')->insertGetId(['name' => trim($data['name'])]);
                $saved = $service->saveMetadata(
                    $id,
                    $portalId,
                    $data,
                    $request->file('meta_image'),
                    false
                );
                $newImagePath = $saved['new_path'];
            });
        } catch (Throwable $exception) {
            if ($newImagePath) File::delete(public_path($newImagePath));
            throw $exception;
        }

        return redirect()->route('reporters.index')->with('success', 'Reporter added successfully.');
    }

    public function update(Request $request, int $id)
    {
        $db = DB::connection('tenant');
        $reporter = $db->table('reporters')->where('id', $id)->first(['id', 'meta_image_path']);
        abort_unless($reporter, 404);

        $data = $this->validated($request);
        $this->ensureUniqueName($db, $data['name'], $id);
        $portalId = (int) $request->attributes->get('portal')->id;
        $service = new ReporterService($db);
        $newImagePath = null;
        $oldImagePath = null;

        try {
            $db->transaction(function () use ($db, $request, $data, $id, $portalId, $service, &$newImagePath, &$oldImagePath) {
                $db->table('reporters')->where('id', $id)->update(['name' => trim($data['name'])]);
                $saved = $service->saveMetadata(
                    $id,
                    $portalId,
                    $data,
                    $request->file('meta_image'),
                    $request->boolean('clear_meta_image')
                );
                $newImagePath = $saved['new_path'];
                $oldImagePath = $saved['old_path'];
            });
        } catch (Throwable $exception) {
            if ($newImagePath) File::delete(public_path($newImagePath));
            throw $exception;
        }

        if ($oldImagePath) $service->deleteMetadataImage($oldImagePath, $portalId, $id);

        return redirect()->route('reporters.index')->with('success', 'Reporter updated successfully.');
    }

    private function validated(Request $request): array
    {
        return Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:100'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
            'meta_keywords' => ['nullable', 'string', 'max:500'],
            'meta_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif,bmp', 'max:5120'],
            'clear_meta_image' => ['nullable', 'boolean'],
        ])->validate();
    }

    private function ensureUniqueName($db, string $name, ?int $exceptId = null): void
    {
        $query = $db->table('reporters')->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))]);
        if ($exceptId !== null) $query->where('id', '<>', $exceptId);

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'name' => 'A reporter with this name already exists. Add a detail to distinguish them.',
            ]);
        }
    }
}
