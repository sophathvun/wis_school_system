<?php

namespace App\Services;

use App\Models\{G9ExamCandidate, G9ExamCertificateFile};
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Read-only eligibility checks. This service never moves or deletes files. */
class G9DocumentCleanupReview
{
    public function preview(G9ExamCertificateFile $file): array
    {
        if (!config('g9_exam_storage.cloud_serve')) throw new RuntimeException('Cloud serving must be enabled.');
        $identity = $file->getRawOriginal();
        $sync = app(IdriveUploadSync::class); $scope = $sync->scope();
        $paths = ['master' => $file->path];
        if ($file->thumbnail_path) $paths['thumbnail'] = $file->thumbnail_path;
        if (count(array_unique($paths)) !== count($paths)) throw new RuntimeException('Master and thumbnail share a path; retain.');
        $rows = [];
        foreach ($paths as $role => $path) {
            $absolute = $this->localPath($path);
            $this->assertUnshared($file, $path);
            $source = ['key' => 'private/'.$path, 'absolute' => $absolute];
            $digest = $sync->describe($source);
            $bytes = app(G9ExamDocumentReader::class)->verifiedCloudBytes($file, $role === 'thumbnail');
            if ($bytes === null || strlen($bytes) !== $digest['size'] || !hash_equals($digest['sha256'], hash('sha256', $bytes))) {
                throw new RuntimeException('Fresh local/receipt/cloud verification failed; retain both copies.');
            }
            if ($sync->describe($source) !== $digest) throw new RuntimeException('Local bytes changed; retry.');
            $rows[] = ['file_id' => $file->id, 'role' => $role, 'path' => $path] + $digest;
        }
        foreach ($rows as $row) $this->assertUnshared($file, $row['path']);
        if ($file->fresh()?->getRawOriginal() !== $identity || $sync->scope() !== $scope) throw new RuntimeException('Record or destination changed; retry.');
        return $rows;
    }

    private function assertUnshared(G9ExamCertificateFile $file, string $path): void
    {
        if (G9ExamCertificateFile::whereKeyNot($file->id)->where(fn ($q) => $q->where('path', $path)->orWhere('thumbnail_path', $path))->exists()
            || G9ExamCandidate::where('photo_path', $path)->exists()) {
            throw new RuntimeException('Path is shared by another document or candidate portrait; retain.');
        }
    }

    private function localPath(mixed $path): string
    {
        if (!is_string($path) || !str_starts_with($path, 'g9_national_exam_documents/') || preg_match('/[\\\\:\x00-\x1f\x7f]/', $path)) {
            throw new RuntimeException('Unsupported document path; retain.');
        }
        $absolute = rtrim(Storage::disk('local')->path(''), '/\\');
        if (!is_dir($absolute) || is_link($absolute)) throw new RuntimeException('Unsafe local root.');
        foreach (explode('/', $path) as $part) {
            if (in_array($part, ['', '.', '..'], true)) throw new RuntimeException('Unsafe document path.');
            $absolute .= DIRECTORY_SEPARATOR.$part;
            if (is_link($absolute)) throw new RuntimeException('Linked document path.');
        }
        clearstatcache(true, $absolute);
        if (!is_file($absolute) || filesize($absolute) < 1 || filesize($absolute) > 20 * 1048576) throw new RuntimeException('Local copy missing or oversized; retain.');
        return $absolute;
    }
}
