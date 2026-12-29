<?php

namespace App\Services;

use App\Models\StudentDocument;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** A database-scoped, read-only cloud source. Never enumerates or deletes bucket objects. */
class IdriveDocumentBackup
{
    public const PREFIX = 'idrive-documents/';

    public function enabled(): bool
    {
        return (bool) config('backups.idrive_student_documents_sync', false);
    }

    public function scopes(): array
    {
        $photos = app(StudentPhotoCloud::class)->scope();
        if (!$this->enabled()) return $photos;
        foreach (['key', 'secret', 'region', 'bucket', 'endpoint'] as $setting) {
            if (blank(config('filesystems.disks.idrive_documents.'.$setting))) throw new RuntimeException('Cloud backup is not configured.');
        }
        return $photos + ['idrive_student_documents' => hash('sha256', json_encode([
            config('filesystems.disks.idrive_documents.endpoint'), config('filesystems.disks.idrive_documents.region'),
            config('filesystems.disks.idrive_documents.bucket'), 'student-documents/v1',
        ], JSON_THROW_ON_ERROR))];
    }

    public function files(): array
    {
        $files = [];
        if (!$this->enabled()) return $files;
        $this->scopes();
        StudentDocument::where('storage_disk', 'idrive_documents')->orderBy('id')->chunkById(100, function ($documents) use (&$files) {
            foreach ($documents as $document) {
                $this->validate($document);
                $path = StudentDocumentPaths::backup($document->file_path);
                if (isset($files[$path])) throw new RuntimeException('Cloud records have duplicate object paths.');
                $stream = Storage::disk('idrive_documents')->readStream($document->file_path);
                if (!is_resource($stream)) throw new RuntimeException('A cloud document is unavailable.');
                try {
                    $chunks = [];
                    $size = 0;
                    $digest = hash_init('sha256');
                    while (!feof($stream)) {
                        $bytes = stream_get_contents($stream, StorageSyncService::CHUNK_BYTES);
                        if ($bytes === false || ($bytes === '' && !feof($stream))) throw new RuntimeException('Incomplete cloud read.');
                        if ($bytes === '') break;
                        $size += strlen($bytes);
                        if ($size > (int) $document->file_size) throw new RuntimeException('Cloud document size changed.');
                        hash_update($digest, $bytes);
                        $chunks[] = hash('sha256', $bytes);
                    }
                    if ($size !== (int) $document->file_size || !hash_equals($document->file_sha256, hash_final($digest))) {
                        throw new RuntimeException('Cloud document failed verification.');
                    }
                    $files[$path] = ['size' => $size, 'chunks' => $chunks, 'cloud_document_id' => $document->id,
                        'cloud_path' => $document->file_path, 'sha256' => $document->file_sha256];
                } finally {
                    fclose($stream);
                }
            }
        });
        return $files;
    }

    public function chunk(string $path, int $index, array $expected): string
    {
        abort_unless($this->enabled() && isset($expected['cloud_document_id'], $expected['cloud_path'], $expected['sha256']), 409, 'Cloud backup configuration changed. Restart sync.');
        $document = StudentDocument::find($expected['cloud_document_id']);
        abort_unless($document && $document->storage_disk === 'idrive_documents'
            && $document->file_path === $expected['cloud_path'] && $path === StudentDocumentPaths::backup($document->file_path)
            && $document->file_sha256 === $expected['sha256'] && (int) $document->file_size === $expected['size'],
            409, 'Cloud document changed. Restart sync.');
        $this->validate($document);
        $stream = Storage::disk('idrive_documents')->readStream($document->file_path);
        if (!is_resource($stream)) throw new RuntimeException('A cloud document is unavailable.');
        try {
            for ($offset = 0; $offset <= $index; $offset++) {
                $bytes = stream_get_contents($stream, StorageSyncService::CHUNK_BYTES);
                if (!is_string($bytes) || $bytes === '') throw new RuntimeException('Incomplete cloud download.');
            }
            abort_unless(strlen($bytes) === min(StorageSyncService::CHUNK_BYTES, $expected['size'] - $index * StorageSyncService::CHUNK_BYTES)
                && hash_equals($expected['chunks'][$index], hash('sha256', $bytes)), 409, 'Cloud document changed. Restart sync.');
            return $bytes;
        } finally {
            fclose($stream);
        }
    }

    private function validate(StudentDocument $document): void
    {
        if (!StudentDocumentPaths::validCloud($document->file_path ?? '')
            || !preg_match('/^[a-f0-9]{64}$/D', $document->file_sha256 ?? '')
            || $document->file_size === null || $document->file_size < 0 || $document->file_size > 20 * 1024 * 1024) {
            throw new RuntimeException('Invalid cloud document metadata.');
        }
    }
}
