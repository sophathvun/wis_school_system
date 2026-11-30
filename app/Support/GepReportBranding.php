<?php

namespace App\Support;

use App\Models\BrandingSetting;
use Illuminate\Support\Facades\Storage;

/** Shared logo source for all GEP report print, PDF and workbook renderers. */
class GepReportBranding
{
    public function logo(): ?string
    {
        $relative = BrandingSetting::current()->getAttribute('gep_report_logo_path');
        if (!$relative) return null;
        $disk = Storage::disk('public');
        $root = realpath($disk->path(''));
        $path = realpath($disk->path(ltrim($relative, '/\\')));
        if (!$root || !$path || !str_starts_with(strtolower($path), strtolower($root.DIRECTORY_SEPARATOR)) || !is_file($path)) return null;
        $mime = mime_content_type($path);
        if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml'], true)) return null;
        return 'data:'.$mime.';base64,'.base64_encode(file_get_contents($path));
    }
}
