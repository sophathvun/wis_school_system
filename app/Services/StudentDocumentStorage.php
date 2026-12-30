<?php

namespace App\Services;

use App\Models\StudentDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class StudentDocumentStorage
{
    public function store(UploadedFile $file, ?string $disk = null): array
    {
        $disk ??= config('student_documents.upload_disk', 'public');
        abort_unless(in_array($disk, ['public', 'idrive_documents'], true), 503, 'Document storage is not configured.');
        if ($disk === 'public') {
            $path = $file->store('student-documents', 'public');
            abort_unless($path, 503, 'Unable to save the document. Please retry.');
            return ['storage_disk' => 'public', 'file_path' => $path];
        }

        $name = Str::uuid().'.'.$file->extension();
        $layout = config('student_documents.cloud_layout', 'legacy');
        abort_unless(in_array($layout, ['legacy', 'folders'], true), 503, 'Document cloud layout is not configured.');
        $attributes = ['storage_disk' => 'idrive_documents', 'file_path' => ($layout === 'folders' ? 'public/' : '').'student-documents/'.$name,
            'local_mirror_path' => 'idrive-student-documents/'.$name,
            'file_sha256' => hash_file('sha256', $file->getRealPath()), 'file_size' => $file->getSize()];
        $document = new StudentDocument($attributes);
        try {
            foreach (['key', 'secret', 'region', 'bucket', 'endpoint'] as $setting) {
                if (blank(config('filesystems.disks.idrive_documents.'.$setting))) throw new RuntimeException('Missing storage configuration.');
            }
            $source = fopen($file->getRealPath(), 'rb');
            if (!is_resource($source)) throw new RuntimeException('Cannot read upload.');
            try {
                if (!Storage::disk('local')->writeStream($attributes['local_mirror_path'], $source)) throw new RuntimeException('Cannot save mirror.');
            } finally {
                fclose($source);
            }
            $source = Storage::disk('local')->readStream($attributes['local_mirror_path']);
            if (!is_resource($source)) throw new RuntimeException('Cannot read mirror.');
            try {
                if (!Storage::disk('idrive_documents')->writeStream($attributes['file_path'], $source,
                    ['visibility' => 'private', 'ContentType' => $file->getMimeType()])) throw new RuntimeException('Upload failed.');
            } finally {
                fclose($source);
            }
            $verified = $this->verifiedStream('idrive_documents', $attributes['file_path'], $document);
            fclose($verified);
            // Verify the fallback as well before accepting the record.
            $verified = $this->verifiedStream('local', $attributes['local_mirror_path'], $document);
            fclose($verified);
            return $attributes;
        } catch (\Throwable) {
            $this->discard($document);
            abort(503, 'The document could not be saved and verified. Please retry.');
        }
    }

    public function response(StudentDocument $document, bool $download = false)
    {
        $disk = $this->disk($document);
        abort_unless($document->file_path, 404);
        if ($disk === 'public') {
            abort_unless(Storage::disk('public')->exists($document->file_path), 404);
            $stream = Storage::disk('public')->readStream($document->file_path);
            abort_unless(is_resource($stream), 404);
        } else {
            try {
                $stream = $this->verifiedStream($disk, $document->file_path, $document);
            } catch (\Throwable) {
                Log::warning('Student document served from local fallback.', ['document_id' => $document->id]);
                try {
                    $stream = $this->verifiedStream('local', $document->local_mirror_path, $document);
                } catch (\Throwable) {
                    abort(503, 'The document is temporarily unavailable. Please try again later.');
                }
            }
        }
        $mime = $document->mime_type ?: 'application/octet-stream';
        $inline = !$download && in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true);
        $filename = preg_replace('/[\x00-\x1f\x7f]/', '', basename(str_replace('\\', '/', $document->original_filename ?: 'document'))) ?: 'document';
        return response()->streamDownload(function () use ($stream) {
            try { fpassthru($stream); } finally { fclose($stream); }
        }, $filename, [
            'Content-Type' => $mime, 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer',
            // Chromium's built-in PDF viewer cannot load a sandboxed document response.
            // Keep sandboxing for downloads and other content; only allowlisted inline PDFs need this exception.
            'Content-Security-Policy' => ($inline && $mime === 'application/pdf' ? '' : 'sandbox; ')."default-src 'none'; style-src 'unsafe-inline'",
        ], $inline ? 'inline' : 'attachment');
    }

    public function purge(StudentDocument $document): void
    {
        $disk = $this->disk($document);
        if ($document->file_path) {
            $storage = Storage::disk($disk);
            if (!$storage->delete($document->file_path) && $storage->exists($document->file_path)) throw new RuntimeException('Unable to remove file.');
            if ($storage->exists($document->file_path)) throw new RuntimeException('File deletion could not be verified.');
        }
        if ($disk === 'idrive_documents' && $document->local_mirror_path) {
            $local = Storage::disk('local');
            if (!$local->delete($document->local_mirror_path) && $local->exists($document->local_mirror_path)) throw new RuntimeException('Unable to remove mirror.');
        }
    }

    public function discard(StudentDocument $document): void
    {
        try { $this->purge($document); } catch (\Throwable) {
            // No provider message or signed request details are logged.
            Log::warning('Uncommitted student document needs storage cleanup.', ['file_path' => $document->file_path]);
        }
    }

    private function disk(StudentDocument $document): string
    {
        $disk = $document->storage_disk ?: 'public';
        abort_unless(in_array($disk, ['public', 'idrive_documents'], true), 503, 'Unknown document storage location.');
        if ($disk === 'idrive_documents') {
            abort_unless(StudentDocumentPaths::validCloud($document->file_path ?? '')
                && $document->local_mirror_path === StudentDocumentPaths::mirror($document->file_path),
                503, 'Invalid document storage location.');
        }
        return $disk;
    }

    private function verifiedStream(string $disk, ?string $path, StudentDocument $document)
    {
        if (!$path || !preg_match('/^[a-f0-9]{64}$/D', $document->file_sha256 ?? '')) throw new RuntimeException('Missing verification metadata.');
        $source = Storage::disk($disk)->readStream($path);
        if (!is_resource($source)) throw new RuntimeException('Cannot read document.');
        $snapshot = tmpfile();
        if (!is_resource($snapshot)) { fclose($source); throw new RuntimeException('Cannot open verification snapshot.'); }
        try {
            $bytes = stream_copy_to_stream($source, $snapshot, 20 * 1024 * 1024 + 1);
            rewind($snapshot);
            $context = hash_init('sha256');
            hash_update_stream($context, $snapshot);
            if ($bytes !== (int) $document->file_size || !hash_equals($document->file_sha256, hash_final($context))) {
                throw new RuntimeException('Document verification failed.');
            }
            rewind($snapshot);
            return $snapshot;
        } catch (\Throwable $exception) {
            fclose($snapshot);
            throw $exception;
        } finally {
            fclose($source);
        }
    }
}
