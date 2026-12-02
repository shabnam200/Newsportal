<?php

namespace App\Http\Controllers;

use App\Services\AdImageComposer;
use App\Support\ImageResizeNotice;
use Illuminate\Http\Request;

/**
 * On-demand image resizer for every image under /public.
 *
 *   /any/path/photo.jpg?size=500   -> width = 500, height is automatic (aspect ratio kept)
 *                                     e.g. a 1186x573 image gives 500x242; size=1186 gives 1186x573
 *                                     Output is always landscape: a tall image is center-cropped to 16:9 first.
 *   /any/path/photo.jpg?size=500&ad=1 -> whole image 500x313 (16:10): photo on top, ad strip (max 200px tall) below
 *   /any/path/photo.jpg            -> no size: longest side = min(1600, original), aspect ratio kept
 *
 * Quality rules:
 *  - Imagick + Lanczos when the extension exists, otherwise GD with bicubic + gentle sharpen.
 *  - Upscaling is done with a real resampling filter (no browser-side SVG stretching).
 *  - Compact WebP output for every supported source format.
 *  - Results are cached on disk, so each size is generated only once.
 */
class ImageController extends Controller
{
    private const MAX_SIZE = 5000;
    private const MAX_RATIO_W = 16;   // tallest allowed output = 16:9 (height never above 9/16 of width)
    private const MAX_RATIO_H = 9;
    private const DEFAULT_SIZE = 1600;
    private const WEBP_QUALITY = 62;
    private const MAX_SOURCE_BYTES = 20 * 1024 * 1024;
    private const MAX_SOURCE_PIXELS = 20000000;
    private const MAX_RESIZE_MEMORY = 640 * 1024 * 1024;
    private const ALLOWED_MIMES = [
        'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/bmp', 'image/x-ms-bmp',
    ];

    public function __invoke(Request $request, ?string $path = null)
    {
        $path = $path ?? $request->query('path');
        if (!is_string($path) || $path === '') {
            abort(404);
        }

        $realPath = $this->resolveImagePath($path);
        if (!$realPath) {
            abort(404);
        }

        // AD=1: choose a creative from public/ads; an empty folder leaves the normal image path unchanged.
        $adComposer = $request->query('ad') === '1' ? app(AdImageComposer::class) : null;
        $adFile = $adComposer?->pickAdImage();
        $sizeValue = $request->query('size');
        if ($sizeValue !== null && (!is_scalar($sizeValue) || !ctype_digit((string) $sizeValue) || (int) $sizeValue < 1)) {
            abort(422, 'Image size must be between 1 and ' . self::MAX_SIZE . ' pixels.');
        }
        if ($sizeValue !== null && (int) $sizeValue > self::MAX_SIZE) {
            return ImageResizeNotice::aboveLimit(self::MAX_SIZE);
        }
        $size = $sizeValue === null ? null : (int) $sizeValue;
        // size = WIDTH. Height is calculated automatically from the original aspect ratio (no crop).

        if (filesize($realPath) > self::MAX_SOURCE_BYTES) {
            abort(422, 'This image cannot be resized.');
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($realPath);
        if (!in_array($mime, self::ALLOWED_MIMES, true)) {
            abort(415, 'This image format cannot be resized.');
        }

        $sourceInfo = @getimagesize($realPath);
        if (!$sourceInfo || $sourceInfo[0] < 1 || $sourceInfo[1] < 1 || $sourceInfo[0] * $sourceInfo[1] > self::MAX_SOURCE_PIXELS) {
            abort(422, 'This image is too large to resize on this server.');
        }

        // Normalize every format to compact WebP, including requests without an explicit size.
        $outFormat = 'webp';
        $outMime = 'image/' . $outFormat;
        $downloadName = preg_replace('/[^A-Za-z0-9._-]/', '_', pathinfo($realPath, PATHINFO_FILENAME)) . '.webp';
        $responseHeaders = [
            'Content-Type' => $outMime,
            'Content-Disposition' => 'inline; filename="' . $downloadName . '"',
            'Cache-Control' => 'public, max-age=86400',
        ];

        [$sourceWidth, $sourceHeight] = $sourceInfo;
        $resizeSize = $size ?? min(self::DEFAULT_SIZE, max($sourceWidth, $sourceHeight));
        $resizeFit = $size === null ? 'contain' : 'width';
        $geometry = $this->geometry($sourceWidth, $sourceHeight, $resizeSize, $resizeFit);
        $canvasWidth = $geometry[4];
        $canvasHeight = $geometry[5];

        // ---- disk cache: one file per (source file version, size, fit) ----
        $cacheDir = storage_path('app/image-cache');
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0775, true);
        }
        $cacheKey = $realPath . '|' . filemtime($realPath) . '|' . filesize($realPath) . '|' . $resizeSize . '|' . $resizeFit . '|v6';
        if ($adFile !== null) {
            // AD=1: keep each ad creative's cached composition separate from the normal response.
            $cacheKey .= '|ad-v12|' . $adFile . '|' . filemtime($adFile) . '|' . filesize($adFile);
        }
        $key = sha1($cacheKey);
        $cacheFile = $cacheDir . DIRECTORY_SEPARATOR . $key . '.' . $outFormat;

        if (!is_file($cacheFile)) {
            @set_time_limit(120);
            try {
                // AD=1: compose at response time; never replace the original upload.
                $contents = $adFile !== null
                    ? $adComposer->composeFixedRatio($realPath, $adFile, $resizeSize, $outFormat)
                    : (extension_loaded('imagick')
                        ? $this->resizeWithImagick($realPath, $resizeSize, $resizeFit, $outFormat)
                        : $this->resizeWithGd($realPath, $resizeSize, $resizeFit, $outFormat));
            } catch (\RuntimeException $e) {
                abort(422, $e->getMessage());
            }

            $tmp = $cacheFile . '.' . bin2hex(random_bytes(4)) . '.tmp';
            if (@file_put_contents($tmp, $contents) !== false) {
                @rename($tmp, $cacheFile);
            } else {
                // cache dir not writable: still answer the request
                return response($contents, 200, $responseHeaders);
            }
        }

        return response()->file($cacheFile, $responseHeaders);
    }

    /** Resolve an image from Laravel public or a configured shared frontend asset root. */
    private function resolveImagePath(string $path): ?string
    {
        $roots = [public_path(), ...config('images.additional_roots', [])];
        foreach ($roots as $root) {
            $publicRoot = realpath($root);
            if (!$publicRoot) {
                continue;
            }

            $candidate = realpath($publicRoot . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path));
            $prefix = rtrim($publicRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            if ($candidate && is_file($candidate) && str_starts_with(strtolower($candidate), strtolower($prefix))) {
                return $candidate;
            }
        }

        return null;
    }

    /** Work out source crop rectangle and destination size. */
    private function geometry(int $srcW, int $srcH, int $size, string $fit): array
    {
        if ($fit === 'width') {
            // width is fixed to $size, height follows the original aspect ratio.
            // A taller image is center-cropped to 16:9 first so the result is always landscape.
            $cropH = $srcH;
            $cropY = 0;
            if ($srcH * self::MAX_RATIO_W > $srcW * self::MAX_RATIO_H) {
                $cropH = max(1, (int) floor($srcW * self::MAX_RATIO_H / self::MAX_RATIO_W));
                $cropY = (int) floor(($srcH - $cropH) / 2);
            }
            return [0, $cropY, $srcW, $cropH, $size, max(1, (int) round($cropH * $size / $srcW))];
        }
        // no size given: longest side = $size, aspect ratio kept
        $scale = $size / max($srcW, $srcH);
        return [0, 0, $srcW, $srcH, max(1, (int) round($srcW * $scale)), max(1, (int) round($srcH * $scale))];
    }

    private function resizeWithImagick(string $file, int $size, string $fit, string $outFormat): string
    {
        try {
            // [0] = first frame only (animated gif / multi-page)
            $img = new \Imagick($file . '[0]');
            if (method_exists($img, 'autoOrient')) {
                $img->autoOrient();
            }
            $img->setImageAlphaChannel(\Imagick::ALPHACHANNEL_ACTIVATE);

            [$sx, $sy, $sw, $sh, $dw, $dh] = $this->geometry($img->getImageWidth(), $img->getImageHeight(), $size, $fit);
            if ($sw !== $img->getImageWidth() || $sh !== $img->getImageHeight()) {
                $img->cropImage($sw, $sh, $sx, $sy);
                $img->setImagePage(0, 0, 0, 0);
            }

            $img->resizeImage($dw, $dh, \Imagick::FILTER_LANCZOS, 1);

            switch ($outFormat) {
                case 'jpeg':
                    $img->setImageBackgroundColor('white');
                    $img = $img->mergeImageLayers(\Imagick::LAYERMETHOD_FLATTEN);
                    $img->setImageFormat('jpeg');
                    $img->setImageCompression(\Imagick::COMPRESSION_JPEG);
                    $img->setImageCompressionQuality(self::WEBP_QUALITY);
                    $img->setSamplingFactors(['1x1', '1x1', '1x1']); // no colour bleeding on sharp edges
                    $img->setInterlaceScheme(\Imagick::INTERLACE_PLANE);
                    break;
                case 'webp':
                    $img->setImageFormat('webp');
                    $img->setImageCompressionQuality(76);
                    break;
                default:
                    $img->setImageFormat('png');
                    $img->setImageCompressionQuality(95);
            }

            $blob = $img->getImageBlob();
            $img->clear();

            return $blob;
        } catch (\ImagickException $e) {
            abort(422, 'This image cannot be resized.');
        }
    }

    private function resizeWithGd(string $file, int $size, string $fit, string $outFormat): string
    {
        if (!function_exists('imagecreatefromstring')) {
            abort(422, 'This image cannot be resized.');
        }

        $info = @getimagesize($file);
        if (!$info) {
            abort(422, 'This image cannot be resized.');
        }
        [$srcW, $srcH] = $info;
        [$sx, $sy, $sw, $sh, $dw, $dh] = $this->geometry($srcW, $srcH, $size, $fit);

        // GD keeps every image as a raw 4-bytes-per-pixel bitmap, so a 5000x5000 photo needs ~96 MB
        // even if the file is only 4 MB. Work out what we need and raise PHP's limit; the crop is
        // sampled straight from the source, avoiding full-size intermediate copies when enlarging.
        $workingCopies = 1;
        $needed = ($srcW * $srcH * 4)                       // decoded source
            + ($dw * $dh * 4 * $workingCopies)              // result and optional sharpen buffer
            + memory_get_usage() + 48 * 1024 * 1024;        // current use + safety margin
        if ($needed > self::MAX_RESIZE_MEMORY) {
            abort(422, 'This image is too large to resize on this server.');
        }
        $limit = $this->memoryLimitBytes();
        if ($limit > 0 && $needed > $limit) {
            @ini_set('memory_limit', (string) $needed);
            $limit = $this->memoryLimitBytes();
            if ($limit > 0 && $needed > $limit) {
                abort(422, 'Image is too large for this server memory. Enable the Imagick PHP extension or raise memory_limit.');
            }
        }

        $source = @imagecreatefromstring(file_get_contents($file));
        if (!$source) {
            abort(422, 'This image cannot be resized.');
        }

        $final = imagecreatetruecolor($dw, $dh);
        if (!$final) {
            imagedestroy($source);
            abort(422, 'This image cannot be resized.');
        }

        imagealphablending($final, false);
        imagesavealpha($final, true);
        imagefill($final, 0, 0, imagecolorallocatealpha($final, 0, 0, 0, 127));
        $copied = imagecopyresampled($final, $source, 0, 0, $sx, $sy, $dw, $dh, $sw, $sh);
        imagedestroy($source);
        if (!$copied) {
            imagedestroy($final);
            abort(422, 'This image cannot be resized.');
        }

        imagealphablending($final, false);
        imagesavealpha($final, true);

        ob_start();
        $written = match ($outFormat) {
            'jpeg' => $this->gdJpeg($final),
            'webp' => function_exists('imagewebp') ? imagewebp($final, null, self::WEBP_QUALITY) : false,
            default => imagepng($final, null, 9),
        };
        $contents = ob_get_clean();
        imagedestroy($final);

        if (!$written || $contents === '' || $contents === false) {
            abort(422, 'This image format cannot be resized.');
        }

        return $contents;
    }

    private function gdJpeg(\GdImage $image): bool
    {
        // flatten transparency onto white, JPEG has no alpha
        $flat = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
        imagealphablending($flat, true);
        imagecopy($flat, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        imageinterlace($flat, true);
        $ok = imagejpeg($flat, null, 82);
        imagedestroy($flat);

        return $ok;
    }

    private function memoryLimitBytes(): int
    {
        $v = trim((string) ini_get('memory_limit'));
        if ($v === '' || $v === '-1') {
            return 0;
        }
        $n = (int) $v;
        return match (strtolower(substr($v, -1))) {
            'g' => $n * 1024 ** 3,
            'm' => $n * 1024 ** 2,
            'k' => $n * 1024,
            default => $n,
        };
    }
}