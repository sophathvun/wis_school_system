<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WmiExamCenterMap
{
    public const MAX_BYTES = 40_000;

    public function store(UploadedFile $file): string
    {
        if (!function_exists('imagewebp') || !(imagetypes() & IMG_WEBP)) {
            $this->fail('WebP conversion is unavailable. Enable PHP GD WebP support and try again.');
        }
        $bytes = file_get_contents($file->getRealPath());
        $size = @getimagesizefromstring($bytes);
        if (!$size || $size[0] * $size[1] > 16_000_000 || !in_array($size['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $this->fail('Choose a readable JPG, PNG or WebP map up to 16 megapixels.');
        }
        $image = @imagecreatefromstring($bytes);
        if (!$image) $this->fail('This map image could not be read. Please choose another image.');
        try {
            if ($size['mime'] === 'image/jpeg') $image = $this->orient($image, $file);
            $scale = min(1, 1600 / max(imagesx($image), imagesy($image)));
            for ($attempt = 0; $attempt < 14; $attempt++) {
                $width = max(1, (int) round(imagesx($image) * $scale));
                $height = max(1, (int) round(imagesy($image) * $scale));
                $canvas = imagecreatetruecolor($width, $height);
                try {
                    imagefill($canvas, 0, 0, 0xffffff);
                    imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));
                    // Keep text quality high; reduce dimensions instead of using very low quality.
                    foreach ([95, 90, 85, 80, 75] as $quality) {
                        $webp = $this->encode($canvas, $quality);
                        if (strlen($webp) < self::MAX_BYTES) {
                            $path = 'wmi/exam-center-maps/'.Str::uuid().'.webp';
                            if (!Storage::disk('public')->put($path, $webp)) $this->fail('The map could not be saved. Please try again.');
                            return $path;
                        }
                    }
                } finally {
                    imagedestroy($canvas);
                }
                $scale *= .8;
            }
        } finally {
            imagedestroy($image);
        }
        $this->fail('This map could not be compressed below 40 KB. Please upload a clearer, cropped map.');
    }

    private function encode(\GdImage $image, int $quality): string
    {
        ob_start();
        try {
            $ok = imagewebp($image, null, $quality);
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (!$ok || !$bytes) $this->fail('This map could not be converted to WebP. Please choose another image.');
        return $bytes;
    }

    private function orient(\GdImage $image, UploadedFile $file): \GdImage
    {
        if (!function_exists('exif_read_data')) return $image;
        $exif = @exif_read_data($file->getRealPath(), 'IFD0', true);
        $orientation = (int) ($exif['IFD0']['Orientation'] ?? 1);
        if (in_array($orientation, [2, 5, 7], true)) imageflip($image, IMG_FLIP_HORIZONTAL);
        if ($orientation === 4) imageflip($image, IMG_FLIP_VERTICAL);
        $angle = match ($orientation) {3 => 180, 5, 8 => 90, 6, 7 => -90, default => 0};
        if ($angle) {
            $rotated = imagerotate($image, $angle, 0xffffff);
            if (!$rotated) $this->fail('This map could not be rotated. Please choose another image.');
            imagedestroy($image);
            return $rotated;
        }
        return $image;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['map_image' => $message]);
    }
}
