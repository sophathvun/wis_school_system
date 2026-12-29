<?php

namespace App\Services;

use App\Models\G12ExamFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** Called only after the controller has authorized access to the exam record. */
class G12ExamDocumentReader
{
    public function bytes(G12ExamFile $file, bool $thumbnail = false): string
    {
        $bytes = $this->verifiedCloudBytes($file, $thumbnail);
        if ($bytes !== null) return $bytes;
        $path = $this->path($file, $thumbnail);
        abort_unless(Storage::disk('local')->exists($path), 404);
        return Storage::disk('local')->get($path);
    }

    public function response(G12ExamFile $file, bool $thumbnail, string $name, array $headers, string $disposition)
    {
        $bytes = $this->verifiedCloudBytes($file, $thumbnail);
        if ($bytes === null) {
            $path = $this->path($file, $thumbnail);
            abort_unless(Storage::disk('local')->exists($path), 404);
            return Storage::disk('local')->response($path, $name, $headers, $disposition);
        }
        $headers['Content-Disposition'] = HeaderUtils::makeDisposition($disposition, $name, Str::ascii($name));
        $headers['Content-Length'] = (string) strlen($bytes);
        return response($bytes, 200, $headers);
    }

    private function path(G12ExamFile $file, bool $thumbnail): string
    {
        return $thumbnail ? ($file->thumbnail_path ?: $file->path) : $file->path;
    }

    /** Fresh cloud bytes only; null means unverified/unavailable, with no local fallback. */
    public function verifiedCloudBytes(G12ExamFile $file, bool $thumbnail = false): ?string
    {
        if (!config('g12_exam_storage.cloud_serve') || $file->kind === 'portrait') return null;
        $path = $this->path($file, $thumbnail);
        if (!str_starts_with($path, 'g12_national_exam_documents/') || preg_match('/[\\\\\x00-\x1f]/', $path)
            || collect(explode('/', $path))->contains(fn ($part) => in_array($part, ['', '.', '..'], true))) return null;
        try {
            $sync = app(IdriveUploadSync::class);
            $scope = $sync->scope();
            $key = 'private/'.$path;
            $receipt = $sync->receipt($scope, ['key' => $key]);
            $isThumbnail = $thumbnail && filled($file->thumbnail_path);
            $size = $isThumbnail ? $file->thumbnail_size : $file->size;
            if (!$receipt || $receipt->object_key !== $key || !$size || $size > 20 * 1048576
                || (int) $receipt->size !== $size || !preg_match('/^[a-f0-9]{64}$/', $receipt->sha256)
                || (!$isThumbnail && !hash_equals($receipt->sha256, (string) $file->sha256))) return null;
            $stream = Storage::disk('idrive_documents')->readStream($key);
            if (!is_resource($stream)) return null;
            try {
                $bytes = stream_get_contents($stream, $size + 1);
                if (!is_string($bytes) || !feof($stream) || strlen($bytes) !== $size
                    || !hash_equals($receipt->sha256, hash('sha256', $bytes))) return null;
            } finally { fclose($stream); }
            if ($sync->scope() !== $scope) return null;
            return $bytes;
        } catch (\Throwable) {
            // Never expose provider errors, credentials or object URLs to clients.
            return null;
        }
    }
}
