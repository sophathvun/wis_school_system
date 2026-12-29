<?php

namespace App\Services;

use App\Models\StudentDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class StudentDocumentFolderAlignment
{
    public function review(StudentDocument $document): array
    {
        if ($document->trashed() || $document->storage_disk !== 'idrive_documents'
            || !StudentDocumentPaths::validCloud($document->file_path ?? '')
            || $document->local_mirror_path !== StudentDocumentPaths::mirror($document->file_path)
            || !preg_match('/^[a-f0-9]{64}$/D', $document->file_sha256 ?? '')
            || $document->file_size === null || $document->file_size < 0 || $document->file_size > 20 * 1024 * 1024) throw new RuntimeException('Invalid cloud document.');
        if (str_starts_with($document->file_path, 'public/')) $target = $document->file_path;
        else {
            $relative = $document->legacy_public_path ?: $document->file_path;
            $target = 'public/'.$relative;
        }
        if (!StudentDocumentPaths::validCloud($target)) throw new RuntimeException('Unsupported original folder or filename.');
        if (StudentDocument::withTrashed()->where('storage_disk', 'idrive_documents')->where('file_path', $target)
            ->whereKeyNot($document->id)->exists()) throw new RuntimeException('Destination belongs to another document.');
        return ['id' => $document->id, 'from' => $document->file_path, 'to' => $target,
            'mirror_from' => $document->local_mirror_path, 'mirror_to' => StudentDocumentPaths::mirror($target),
            'size' => (int) $document->file_size, 'sha256' => $document->file_sha256,
            'status' => $document->file_path === $target ? 'already-aligned' : 'ready'];
    }

    public function align(StudentDocument $document, array $review): void
    {
        if ($review !== $this->review($document)) throw new RuntimeException('Document changed after review.');
        if ($review['status'] === 'already-aligned') return;
        foreach (['key', 'secret', 'bucket', 'region', 'endpoint'] as $setting) {
            if (blank(config('filesystems.disks.idrive_documents.'.$setting))) throw new RuntimeException('Cloud configuration incomplete.');
        }
        $remote = Storage::disk('idrive_documents');
        // Read remote first: no local fallback can conceal a missing cloud source.
        $snapshot = $this->snapshot($remote, $review['from'], $review);
        try {
            if (!$remote->exists($review['to'])) {
                rewind($snapshot);
                if (!$remote->writeStream($review['to'], $snapshot, ['visibility' => 'private', 'ContentType' => $document->mime_type ?: 'application/octet-stream'])) throw new RuntimeException('Destination write failed.');
            }
            $verified = $this->snapshot($remote, $review['to'], $review); fclose($verified);
            $local = Storage::disk('local');
            if (!$local->exists($review['mirror_to'])) {
                rewind($snapshot);
                if (!$local->writeStream($review['mirror_to'], $snapshot)) throw new RuntimeException('Fallback write failed.');
            }
            $verified = $this->snapshot($local, $review['mirror_to'], $review); fclose($verified);
            DB::transaction(function () use ($document, $review) {
                $locked = StudentDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
                if ($this->review($locked) !== $review) throw new RuntimeException('Document changed during alignment.');
                $history = $locked->previous_storage_locations ?? [];
                $history[] = ['disk' => 'idrive_documents', 'path' => $review['from'],
                    'local_mirror_path' => $review['mirror_from'], 'sha256' => $review['sha256'], 'changed_at' => now()->toIso8601String()];
                $locked->file_path = $review['to'];
                $locked->local_mirror_path = $review['mirror_to'];
                $locked->previous_storage_locations = $history;
                $locked->save();
            });
        } finally { fclose($snapshot); }
        // Retain old keys, fallback files and any existing destination. Never purge
        // them on failure: another concurrent attempt may have committed the key.
    }

    private function snapshot($disk, string $path, array $review)
    {
        $source = $disk->readStream($path);
        if (!is_resource($source)) throw new RuntimeException('Source unavailable.');
        $snapshot = tmpfile();
        if (!is_resource($snapshot)) { fclose($source); throw new RuntimeException('No temporary space.'); }
        try {
            $size = stream_copy_to_stream($source, $snapshot, 20 * 1024 * 1024 + 1);
            rewind($snapshot);
            $hash = hash_init('sha256'); hash_update_stream($hash, $snapshot);
            if ($size !== $review['size'] || !hash_equals($review['sha256'], hash_final($hash))) throw new RuntimeException('Copy contents differ.');
            rewind($snapshot);
            return $snapshot;
        } catch (\Throwable $exception) { fclose($snapshot); throw $exception; }
        finally { fclose($source); }
    }
}
