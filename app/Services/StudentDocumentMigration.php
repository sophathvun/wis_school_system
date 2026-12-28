<?php

namespace App\Services;

use App\Models\StudentDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class StudentDocumentMigration
{
    public function review(StudentDocument $document): array
    {
        if ($document->trashed()) throw new RuntimeException('Deleted records cannot be migrated.');
        if ($document->storage_disk === 'idrive_documents') return ['id' => $document->id, 'status' => 'already-cloud'];
        if ($document->storage_disk && $document->storage_disk !== 'public') throw new RuntimeException('Unsupported source disk.');
        $path = $this->source($document);
        $bytes = filesize($path);
        if ($bytes === false || $bytes > 20 * 1024 * 1024) throw new RuntimeException('Document exceeds the 20 MiB limit.');
        $hash = hash_file('sha256', $path);
        if (!$hash) throw new RuntimeException('Cannot hash source.');
        return ['id' => $document->id, 'status' => 'ready', 'path' => $document->file_path,
            'bytes' => $bytes, 'sha256' => $hash];
    }

    public function migrate(StudentDocument $document, array $review): void
    {
        if (($review['status'] ?? '') === 'already-cloud') return;
        if ($this->review($document) !== $review) throw new RuntimeException('Source changed since preview.');
        $temporary = tempnam(sys_get_temp_dir(), 'sis-migrate-');
        if ($temporary === false) throw new RuntimeException('Cannot create migration snapshot.');
        $stored = null;
        try {
            $source = fopen($this->source($document), 'rb');
            $output = fopen($temporary, 'wb');
            if (!is_resource($source) || !is_resource($output)) {
                if (is_resource($source)) fclose($source);
                if (is_resource($output)) fclose($output);
                throw new RuntimeException('Cannot read source snapshot.');
            }
            try { $bytes = stream_copy_to_stream($source, $output, 20 * 1024 * 1024 + 1); }
            finally { fclose($source); fclose($output); }
            if ($bytes !== $review['bytes'] || !hash_equals($review['sha256'], hash_file('sha256', $temporary))) throw new RuntimeException('Source changed during copying.');
            $upload = new UploadedFile($temporary, $document->original_filename ?: basename($review['path']), null, null, true);
            if (!in_array($upload->extension(), ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'], true)) throw new RuntimeException('Unsupported source file type.');
            $storage = app(StudentDocumentStorage::class);
            $stored = $storage->store($upload, 'idrive_documents');
            DB::transaction(function () use ($document, $review, $stored, $upload) {
                $locked = StudentDocument::whereKey($document->id)->lockForUpdate()->firstOrFail();
                if ($this->review($locked) !== $review) throw new RuntimeException('Document changed during migration.');
                $locked->fill($stored);
                $locked->mime_type = $upload->getMimeType();
                $locked->legacy_public_path = $review['path'];
                $locked->cloud_migrated_at = now();
                $locked->save();
            });
        } catch (\Throwable $exception) {
            if ($stored) app(StudentDocumentStorage::class)->discard(new StudentDocument($stored));
            throw $exception;
        } finally {
            unlink($temporary);
        }
    }

    private function source(StudentDocument $document): string
    {
        $path = $document->file_path;
        if (!$path || preg_match('/[\\\\:\x00-\x1f]/', $path)) throw new RuntimeException('Invalid source path.');
        $root = realpath(Storage::disk('public')->path(''));
        if (!$root) throw new RuntimeException('Source disk unavailable.');
        $absolute = str_replace('\\', '/', $root);
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.' || $part === '..') throw new RuntimeException('Invalid source path.');
            $absolute .= '/'.$part;
            if (is_link($absolute)) throw new RuntimeException('Linked sources are excluded.');
            $real = realpath($absolute);
            if (!$real) throw new RuntimeException('Source is missing.');
            $real = str_replace('\\', '/', $real);
            if (DIRECTORY_SEPARATOR === '\\' ? strcasecmp($real, $absolute) !== 0 : $real !== $absolute) throw new RuntimeException('Redirected source excluded.');
        }
        if (!is_file($absolute) || !is_readable($absolute)) throw new RuntimeException('Unreadable source.');
        return $absolute;
    }
}
