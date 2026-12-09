<?php

namespace App\Services;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Support\Collection;

/**
 * Reporters live in the tenant `reporters` table, so every reporter has an id and two people
 * with the same name can be told apart. News stores that id next to the name.
 */
class ReporterService
{
    public const MAX_PER_NEWS = 20;
    public const MAX_NAME = 100;

    public function __construct(private ConnectionInterface $db)
    {
    }

    /** @return Collection<int, array{id:int,name:string,meta_title:?string,meta_description:?string,meta_keywords:?string,meta_image_url:?string}> */
    public function options(): Collection
    {
        return $this->db->table('reporters')->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'meta_title', 'meta_description', 'meta_keywords', 'meta_image_path'])
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'name' => (string) $r->name,
                'meta_title' => $r->meta_title,
                'meta_description' => $r->meta_description,
                'meta_keywords' => $r->meta_keywords,
                'meta_image_url' => $r->meta_image_path
                    ? url('/image/' . ltrim($r->meta_image_path, '/\\')) . '?size=1200'
                    : null,
            ])->values();
    }

    /** @return Collection<int, array{id:int,name:string}> */
    public function names(): Collection
    {
        return $this->db->table('reporters')->orderBy('name')->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn ($reporter) => [
                'id' => (int) $reporter->id,
                'name' => (string) $reporter->name,
            ])->values();
    }

    /** @return string[] new names typed in the box (comma or line separated, de-duplicated). */
    public function splitNames(string $value): array
    {
        $names = [];
        foreach (preg_split('/[,\n]+/u', $value) ?: [] as $item) {
            $item = trim(preg_replace('/\s+/u', ' ', $item));
            if ($item !== '' && mb_strlen($item) <= self::MAX_NAME) {
                $names[mb_strtolower($item)] ??= $item;
            }
        }

        return array_values($names);
    }

    /**
     * Check the chosen reporter ids and the typed-in new names.
     *
     * @param  array<int|string>  $ids
     * @return array{selected: array<int, array{id:int,name:string}>, new: string[], errors: array<string,string>}
     */
    public function resolve(array $ids, string $newNamesText): array
    {
        $errors = [];
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($id) => $id > 0)));

        $rows = $ids ? $this->db->table('reporters')->whereIn('id', $ids)->get(['id', 'name'])->keyBy('id') : collect();
        $selected = [];
        foreach ($ids as $id) {
            if ($rows->has($id)) {
                $selected[] = ['id' => $id, 'name' => (string) $rows[$id]->name];
            } else {
                $errors['reporter_ids'] = 'Choose reporters from the list.';
            }
        }

        $new = $this->splitNames($newNamesText);
        if ($new) {
            $existing = $this->db->table('reporters')->whereIn('name', $new)->pluck('name')
                ->map(fn ($n) => mb_strtolower((string) $n))->all();
            foreach ($new as $name) {
                if (in_array(mb_strtolower($name), $existing, true)) {
                    $errors['reporter_name'] = "A reporter named \"{$name}\" already exists. Select them from the list, "
                        . "or add a detail to tell them apart, e.g. \"{$name} (Sylhet)\".";
                    break;
                }
            }
        }

        $total = count($selected) + count($new);
        if ($total === 0 && !$errors) {
            $errors['reporter_name'] = 'Choose at least one reporter or enter a new reporter name.';
        } elseif ($total > self::MAX_PER_NEWS) {
            $errors['reporter_ids'] = 'A news item can have at most ' . self::MAX_PER_NEWS . ' reporters.';
        }

        return ['selected' => $selected, 'new' => $new, 'errors' => $errors];
    }

    /**
     * Create the new reporters (call inside the news transaction) and return everyone, with ids.
     *
     * @param  array<int, array{id:int,name:string}>  $selected
     * @param  string[]  $new
     * @return array<int, array{id:int,name:string}>
     */
    public function persist(array $selected, array $new): array
    {
        $all = $selected;
        foreach ($new as $name) {
            $all[] = ['id' => (int) $this->db->table('reporters')->insertGetId(['name' => $name]), 'name' => $name];
        }

        return $all;
    }

    /**
     * Save optional profile metadata and stage image cleanup for the caller's transaction.
     *
     * @return array{new_path:?string,old_path:?string}
     */
    public function saveMetadata(int $reporterId, int $portalId, array $metadata, ?UploadedFile $image, bool $clearImage): array
    {
        $reporter = $this->db->table('reporters')->where('id', $reporterId)->first(['meta_image_path']);
        if (!$reporter) {
            throw new \RuntimeException('The selected reporter no longer exists.');
        }

        $updates = [
            'meta_title' => trim((string) ($metadata['meta_title'] ?? '')) ?: null,
            'meta_description' => trim((string) ($metadata['meta_description'] ?? '')) ?: null,
            'meta_keywords' => trim((string) ($metadata['meta_keywords'] ?? '')) ?: null,
        ];
        $oldPath = $reporter->meta_image_path;
        $newPath = null;

        if ($image) {
            $directory = public_path("uploads/portal-reporters/{$portalId}/{$reporterId}");
            File::ensureDirectoryExists($directory);
            $filename = 'meta_' . Str::random(20) . '.' . strtolower($image->guessExtension());
            $image->move($directory, $filename);
            $newPath = "uploads/portal-reporters/{$portalId}/{$reporterId}/{$filename}";
            $updates['meta_image_path'] = $newPath;
        } elseif ($clearImage) {
            $updates['meta_image_path'] = null;
        }

        try {
            $this->db->table('reporters')->where('id', $reporterId)->update($updates);
        } catch (\Throwable $exception) {
            if ($newPath) File::delete(public_path($newPath));
            throw $exception;
        }

        return [
            'new_path' => $newPath,
            'old_path' => $newPath || $clearImage ? $oldPath : null,
        ];
    }

    public function deleteMetadataImage(?string $path, int $portalId, int $reporterId): void
    {
        $prefix = "uploads/portal-reporters/{$portalId}/{$reporterId}/";
        if (!$path || !str_starts_with($path, $prefix)) {
            return;
        }

        $filename = substr($path, strlen($prefix));
        if ($filename === '' || basename($filename) !== $filename) {
            return;
        }

        File::delete(public_path($prefix . $filename));
    }
}
