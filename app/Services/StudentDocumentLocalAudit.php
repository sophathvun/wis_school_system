<?php

namespace App\Services;

use App\Models\StudentDocument;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Read-only evidence collection. A review candidate is not permission to delete. */
class StudentDocumentLocalAudit
{
    public function review(StudentDocument $document): array
    {
        if ($document->trashed() || $document->storage_cleanup_pending || $document->storage_disk !== 'idrive_documents'
            || !StudentDocumentPaths::validCloud($document->file_path ?? '')
            || $document->local_mirror_path !== StudentDocumentPaths::mirror($document->file_path)
            || !preg_match('/^[a-f0-9]{64}$/D', $document->file_sha256 ?? '')
            || $document->file_size === null || $document->file_size < 0 || $document->file_size > 20 * 1024 * 1024) {
            throw new RuntimeException('Document is not an eligible active cloud record.');
        }
        // No local fallback can conceal an unavailable/corrupt cloud object.
        $remote = Storage::disk('idrive_documents')->readStream($document->file_path);
        if (!is_resource($remote)) throw new RuntimeException('Cloud source unavailable.');
        try { $this->verify($remote, $document); } finally { fclose($remote); }

        $paths = ['local:'.$document->local_mirror_path => ['local', $document->local_mirror_path, 'current fallback; restore test required']];
        if ($document->legacy_public_path) $paths['public:'.$document->legacy_public_path] = ['public', $document->legacy_public_path, 'legacy original; reference/restore review required'];
        foreach ($document->previous_storage_locations ?? [] as $previous) {
            if (!empty($previous['local_mirror_path'])) {
                $key = 'local:'.$previous['local_mirror_path'];
                $paths[$key] ??= ['local', $previous['local_mirror_path'], 'previous fallback; recovery review required'];
            }
        }
        $rows = [];
        foreach ($paths as [$disk, $path, $role]) {
            $status = 'review candidate'; $bytes = 0;
            try {
                $absolute = $this->resolve($disk, $path);
                if ($absolute === null) $status = 'already absent';
                else {
                    $stream = @fopen($absolute, 'rb');
                    if (!$stream) throw new RuntimeException('Local copy unreadable.');
                    try { $bytes = $this->verify($stream, $document); } finally { fclose($stream); }
                    if ($this->referencedElsewhere($document, $disk, $path)) $status = 'blocked: another document references this path';
                }
            } catch (\Throwable) { $status = 'blocked: unsafe, unreadable or different local bytes'; }
            $rows[] = ['id' => $document->id, 'student_id' => $document->student_id, 'disk' => $disk, 'path' => $path,
                'bytes' => $bytes, 'status' => $status, 'role' => $role];
        }
        return $rows;
    }

    private function verify($stream, StudentDocument $document): int
    {
        $hash = hash_init('sha256'); $size = 0;
        while (!feof($stream)) {
            $chunk = fread($stream, 1024 * 1024);
            if ($chunk === false || ($chunk === '' && !feof($stream))) throw new RuntimeException('Incomplete read.');
            $size += strlen($chunk);
            if ($size > (int) $document->file_size) throw new RuntimeException('Different size.');
            hash_update($hash, $chunk);
        }
        if ($size !== (int) $document->file_size || !hash_equals($document->file_sha256, hash_final($hash))) throw new RuntimeException('Different contents.');
        return $size;
    }

    private function resolve(string $disk, string $path): ?string
    {
        if ($disk === 'public' ? !StudentDocumentPaths::validCloud($path) || str_starts_with($path, 'public/')
            : !preg_match('/^idrive-student-documents\/[a-zA-Z0-9_-]{1,180}\.(pdf|jpg|jpeg|png|doc|docx)$/D', $path)) throw new RuntimeException('Unsafe local path.');
        $root = realpath(Storage::disk($disk)->path(''));
        if (!$root) throw new RuntimeException('Local root unavailable.');
        $absolute = str_replace('\\', '/', $root);
        foreach (explode('/', $path) as $part) {
            $absolute .= '/'.$part;
            if (is_link($absolute)) throw new RuntimeException('Linked path.');
            if (!file_exists($absolute)) return null;
            $real = realpath($absolute);
            $real = $real === false ? '' : str_replace('\\', '/', $real);
            if (DIRECTORY_SEPARATOR === '\\' ? strcasecmp($absolute, $real) !== 0 : $absolute !== $real) throw new RuntimeException('Redirected path.');
        }
        if (!is_file($absolute)) throw new RuntimeException('Not a regular file.');
        return $absolute;
    }

    private function referencedElsewhere(StudentDocument $document, string $disk, string $path): bool
    {
        foreach (StudentDocument::withTrashed()->whereKeyNot($document->id)->lazyById(100) as $other) {
            if ($disk === 'public' && (($other->storage_disk ?: 'public') === 'public' && $other->file_path === $path || $other->legacy_public_path === $path)) return true;
            if ($disk === 'local') {
                if ($other->local_mirror_path === $path) return true;
                foreach ($other->previous_storage_locations ?? [] as $previous) {
                    if (($previous['local_mirror_path'] ?? null) === $path) return true;
                }
            }
        }
        return false;
    }
}
