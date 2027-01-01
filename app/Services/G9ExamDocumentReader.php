<?php

namespace App\Services;

use App\Models\G9ExamCertificateFile;
use Illuminate\Support\Facades\Storage;

/** The controller must authorize the candidate before calling this reader. */
class G9ExamDocumentReader
{
    public function read(G9ExamCertificateFile $file, bool $thumbnail = false): array
    {
        $path = $this->path($file, $thumbnail);
        abort_unless($this->validPath($path), 404);
        $cloud = $this->verifiedCloudBytes($file, $thumbnail);
        if ($cloud !== null) return ['bytes' => $cloud, 'source' => 'idrive'];
        $absolute = $this->localPath($path);
        abort_unless($absolute !== null && is_file($absolute), 404);
        $bytes = @file_get_contents($absolute);
        abort_unless(is_string($bytes), 404);
        return ['bytes' => $bytes, 'source' => 'local'];
    }

    public function verifiedCloudBytes(G9ExamCertificateFile $file, bool $thumbnail = false): ?string
    {
        if (!config('g9_exam_storage.cloud_serve')) return null;
        $path = $this->path($file, $thumbnail);
        if (!$this->validPath($path)) return null;
        try {
            $identity = $file->getRawOriginal();
            $sync = app(IdriveUploadSync::class); $scope = $sync->scope();
            $source = ['key' => 'private/'.$path];
            $receipt = $sync->receipt($scope, $source);
            $size = (int) ($receipt->size ?? 0);
            if (!$receipt || $receipt->object_key !== $source['key'] || $size < 1 || $size > 20 * 1048576
                || !preg_match('/^[a-f0-9]{64}$/', (string) $receipt->sha256)
                || ((!$thumbnail || !$file->thumbnail_path) && $size !== $file->size)) return null;
            // G9's record hash describes the original upload before optimization.
            // The transfer receipt describes the actual stored bytes.
            $absolute = $this->localPath($path);
            if ($absolute === null) return null;
            $localDigest = is_file($absolute) ? $sync->describe($source + ['absolute' => $absolute]) : null;
            if ($localDigest !== null && !$sync->matches($receipt, $source, $localDigest)) return null;
            $stream = Storage::disk('idrive_documents')->readStream($source['key']);
            if (!is_resource($stream)) return null;
            try {
                $bytes = stream_get_contents($stream, $size + 1);
                if (!is_string($bytes) || !feof($stream) || strlen($bytes) !== $size
                    || !hash_equals($receipt->sha256, hash('sha256', $bytes))) return null;
            } finally { fclose($stream); }
            if ($sync->scope() !== $scope || $file->fresh()?->getRawOriginal() !== $identity
                || !$sync->matches($sync->receipt($scope, $source), $source, ['size' => $size, 'sha256' => $receipt->sha256])) return null;
            if ($localDigest !== null && $sync->describe($source + ['absolute' => $absolute]) !== $localDigest) return null;
            return $bytes;
        } catch (\Throwable) {
            return null;
        }
    }

    private function path(G9ExamCertificateFile $file, bool $thumbnail): string
    {
        return (string) ($thumbnail ? ($file->thumbnail_path ?: $file->path) : $file->path);
    }

    private function validPath(string $path): bool
    {
        return str_starts_with($path, 'g9_national_exam_documents/') && !preg_match('/[\\\\:\x00-\x1f]/', $path)
            && !collect(explode('/', $path))->contains(fn ($part) => in_array($part, ['', '.', '..'], true));
    }

    private function localPath(string $path): ?string
    {
        $absolute = rtrim(Storage::disk('local')->path(''), '/\\');
        if (!is_dir($absolute) || is_link($absolute)) return null;
        foreach (explode('/', $path) as $part) {
            $absolute .= DIRECTORY_SEPARATOR.$part;
            if (is_link($absolute)) return null;
        }
        return $absolute;
    }
}
