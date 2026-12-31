<?php

namespace App\Services;

use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/** Copy-only portrait pilot. Public paths remain valid for editing and reports. */
class StudentPhotoCloud
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    public const PREFIX = 'idrive-photos/';

    /** Historical case paths must resolve their own mapping, never a newer student's path. */
    public function pathUrl(?string $path): ?string
    {
        if (!$path) return null;
        if (!config('student_photos.cloud_serve') || !$this->cloudPath($path)) return asset('storage/'.ltrim($path, '/'));
        return \Illuminate\Support\Facades\URL::temporarySignedRoute('student-photos.path-image', now()->addHours(8), ['photo_path' => $path]);
    }

    public function cloudPath(string $path): bool
    {
        try { StudentPhotoPaths::folderKey($path); return true; }
        catch (\Throwable) { return false; }
    }

    /** Embedded exports cannot use a browser's authenticated image URL. */
    public function reportPhoto(?string $path): ?array
    {
        if (!$path) return null;
        try {
            $response = $this->image(new Student(['photo_path' => $path]));
            return ['bytes' => $response->getContent(), 'mime' => $response->headers->get('Content-Type')];
        } catch (\Throwable) { return null; }
    }

    public function reportDataUri(?string $path): ?string
    {
        $photo = $this->reportPhoto($path);
        return $photo ? 'data:'.$photo['mime'].';base64,'.base64_encode($photo['bytes']) : null;
    }

    public function review(Student $student): array
    {
        $bytes = $this->localBytes($student->photo_path);
        $info = @getimagesizefromstring($bytes);
        $mime = $info['mime'] ?? '';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) throw new RuntimeException('Unsupported portrait format.');
        return ['student_record_id' => $student->id, 'student_id' => $student->student_id,
            'path' => $student->photo_path, 'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes), 'mime_type' => $mime];
    }

    public function copy(Student $student, array $review, ?string $layout = null): array
    {
        $this->configuration();
        $bytes = $this->localBytes($review['path']);
        if (!hash_equals($review['sha256'], hash('sha256', $bytes)) || strlen($bytes) !== $review['size']) throw new RuntimeException('Photo changed after review.');
        $extension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$review['mime_type']] ?? throw new RuntimeException('Unsupported portrait.');
        $pathHash = hash('sha256', $review['path']);
        $key = 'student-photos/'.$pathHash.'/'.$review['sha256'].'.'.$extension;
        $layout ??= config('student_photos.cloud_layout', 'legacy');
        if (!in_array($layout, ['legacy', 'folders'], true)) throw new RuntimeException('Invalid photo cloud layout.');
        $existing = DB::table('student_photo_cloud_copies')->where('source_path_hash', $pathHash)->where('sha256', $review['sha256'])->first();
        // Turning off folder mode must not move already aligned mappings backwards.
        if ($layout === 'folders') $key = StudentPhotoPaths::folderKey($review['path']);
        elseif ($existing && str_starts_with($existing->object_key, 'public/')) $key = $existing->object_key;
        $disk = Storage::disk('idrive_documents');
        $exists = $disk->exists($key);
        if (!$exists && !$disk->put($key, $bytes, ['visibility' => 'private', 'ContentType' => $review['mime_type']])) throw new RuntimeException('Photo cloud copy failed.');
        $this->cloudBytes((object) ['object_key' => $key, 'source_path' => $review['path'], 'sha256' => $review['sha256'], 'size' => $review['size']]);
        DB::transaction(function () use ($student, $review, $pathHash, $key) {
            $current = Student::whereKey($student->id)->lockForUpdate()->firstOrFail();
            if ($this->review($current) !== $review) throw new RuntimeException('Student photo changed during copying.');
            $previous = DB::table('student_photo_cloud_copies')->where('source_path_hash', $pathHash)->where('sha256', $review['sha256'])->lockForUpdate()->first();
            $values = ['source_path' => $review['path'], 'object_key' => $key, 'size' => $review['size'],
                'mime_type' => $review['mime_type'], 'updated_at' => now()];
            if (!$previous) $values['created_at'] = now();
            if ($previous && $previous->object_key !== $key) {
                $history = $previous->previous_object_keys ? json_decode($previous->previous_object_keys, true, 512, JSON_THROW_ON_ERROR) : [];
                if (!is_array($history)) throw new RuntimeException('Invalid photo history.');
                $history[] = ['object_key' => $previous->object_key, 'changed_at' => now()->toIso8601String()];
                $values['previous_object_keys'] = json_encode($history, JSON_THROW_ON_ERROR);
            }
            DB::table('student_photo_cloud_copies')->updateOrInsert(
                ['source_path_hash' => $pathHash, 'sha256' => $review['sha256']],
                $values);
        });
        return ['object_key' => $key, 'already_copied' => $exists];
    }

    public function enabled(): bool { return (bool) config('backups.idrive_student_photos_sync', false); }

    public function folderReview(Student $student): array
    {
        $review = $this->review($student);
        $row = DB::table('student_photo_cloud_copies')->where('source_path_hash', hash('sha256', $review['path']))
            ->where('source_path', $review['path'])->where('sha256', $review['sha256'])->first();
        if (!$row || !StudentPhotoPaths::validKey($row)) throw new RuntimeException('Copy this current photo before aligning it.');
        $target = StudentPhotoPaths::folderKey($review['path']);
        return $review + ['from' => $row->object_key, 'to' => $target, 'status' => $row->object_key === $target ? 'already-aligned' : 'ready'];
    }

    public function alignFolders(Student $student, array $review): array
    {
        if ($this->folderReview($student) !== $review) throw new RuntimeException('Photo mapping changed after review.');
        $row = DB::table('student_photo_cloud_copies')->where('source_path_hash', hash('sha256', $review['path']))
            ->where('sha256', $review['sha256'])->first();
        // An alignment must verify the old cloud source too, not conceal its loss
        // by using the retained server image.
        $this->cloudBytes($row);
        return $this->copy($student, $this->review($student), 'folders');
    }

    public function image(Student $student)
    {
        abort_unless($student->photo_path, 404);
        $local = null;
        try { $local = $this->localBytes($student->photo_path); } catch (\Throwable) {}
        $row = null;
        if (config('student_photos.cloud_serve')) {
            $query = DB::table('student_photo_cloud_copies')->where('source_path_hash', hash('sha256', $student->photo_path))
                ->where('source_path', $student->photo_path);
            // A file changed in place must never show a stale archived portrait.
            if ($local !== null) $query->where('sha256', hash('sha256', $local));
            $row = $query->orderByDesc('id')->first();
        }
        $bytes = null;
        $source = 'local';
        if ($row) {
            try {
                $this->configuration();
                $bytes = $this->cloudBytes($row);
                $source = 'idrive';
            } catch (\Throwable) {
                Log::warning('Student photo using local delivery fallback.', ['student_record_id' => $student->id]);
            }
        }
        $bytes ??= $local;
        abort_unless(is_string($bytes), 503, 'Student photo is temporarily unavailable.');
        $info = @getimagesizefromstring($bytes);
        $mime = $info['mime'] ?? '';
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 503, 'Student photo is temporarily unavailable.');
        return response($bytes)->withHeaders([
            'Content-Type' => $mime, 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer',
            'X-Student-Photo-Source' => $source,
        ]);
    }

    public function scope(): array
    {
        if (!$this->enabled()) return [];
        $this->configuration();
        return ['idrive_student_photos' => hash('sha256', json_encode([
            config('filesystems.disks.idrive_documents.endpoint'), config('filesystems.disks.idrive_documents.region'),
            config('filesystems.disks.idrive_documents.bucket'), 'student-photos/v1',
        ], JSON_THROW_ON_ERROR))];
    }

    public function files(int $afterId = 0, ?int $limit = null, ?int $upperId = null, bool $metadataOnly = false): array
    {
        if (!$this->enabled()) return [];
        $this->configuration();
        $files = [];
        // Retained historical versions remain backed up until a separately reviewed
        // retention policy is introduced. No deletion is inferred from a photo edit.
        $query = DB::table('student_photo_cloud_copies')->where('id', '>', $afterId)->orderBy('id');
        if ($upperId !== null) $query->where('id', '<=', $upperId);
        $rows = $limit === null ? $query->lazyById(100) : $query->limit($limit)->get();
        foreach ($rows as $row) {
            $this->validateMapping($row);
            // For a one-chunk portrait the verified whole-file hash IS the chunk
            // hash. Routine backup need not download it just to rediscover that.
            // Larger historical portraits still require exact per-chunk hashes.
            if ($metadataOnly && (int) $row->size <= StorageSyncService::CHUNK_BYTES) $chunks = [$row->sha256];
            else {
                $bytes = $this->cloudBytes($row);
                $chunks = [];
                for ($i = 0; $i < strlen($bytes); $i += StorageSyncService::CHUNK_BYTES) $chunks[] = hash('sha256', substr($bytes, $i, StorageSyncService::CHUNK_BYTES));
            }
            $backupPath = StudentPhotoPaths::backup($row->object_key);
            if (isset($files[$backupPath])) throw new RuntimeException('Duplicate cloud photo destinations.');
            $files[$backupPath] = ['size' => (int) $row->size, 'chunks' => $chunks,
                'cloud_photo_id' => $row->id, 'cloud_path' => $row->object_key, 'sha256' => $row->sha256];
        }
        return $files;
    }

    public function chunk(string $path, int $index, array $expected): string
    {
        abort_unless($this->enabled(), 409, 'Cloud photo backup was disabled. Restart sync.');
        $row = DB::table('student_photo_cloud_copies')->find($expected['cloud_photo_id']);
        abort_unless($row && StudentPhotoPaths::backup($row->object_key) === $path && $row->object_key === $expected['cloud_path']
            && $row->sha256 === $expected['sha256'] && (int) $row->size === $expected['size'], 409, 'Photo backup mapping changed. Restart sync.');
        $bytes = substr($this->cloudBytes($row), $index * StorageSyncService::CHUNK_BYTES, StorageSyncService::CHUNK_BYTES);
        abort_unless(isset($expected['chunks'][$index]) && hash_equals($expected['chunks'][$index], hash('sha256', $bytes)), 409, 'Photo backup changed. Restart sync.');
        return $bytes;
    }

    private function cloudBytes(object $row): string
    {
        $this->validateMapping($row);
        $stream = Storage::disk('idrive_documents')->readStream($row->object_key);
        if (!is_resource($stream)) throw new RuntimeException('Photo cloud copy unavailable.');
        try { $bytes = stream_get_contents($stream, self::MAX_BYTES + 1); }
        finally { fclose($stream); }
        if (!is_string($bytes) || strlen($bytes) !== (int) $row->size || !hash_equals($row->sha256, hash('sha256', $bytes))) throw new RuntimeException('Photo cloud verification failed.');
        return $bytes;
    }

    private function validateMapping(object $row): void
    {
        if (!StudentPhotoPaths::validKey($row)
            || !preg_match('/^[a-f0-9]{64}$/D', $row->sha256 ?? '') || $row->size < 1 || $row->size > self::MAX_BYTES) throw new RuntimeException('Invalid photo mapping.');
    }

    private function configuration(): void
    {
        foreach (['key', 'secret', 'region', 'bucket', 'endpoint'] as $setting) {
            if (blank(config('filesystems.disks.idrive_documents.'.$setting))) throw new RuntimeException('Photo cloud configuration incomplete.');
        }
    }

    private function localBytes(?string $path): string
    {
        if (!$path || preg_match('/[\\\\:\x00-\x1f]/', $path)) throw new RuntimeException('Invalid portrait path.');
        $root = realpath(Storage::disk('public')->path(''));
        if (!$root) throw new RuntimeException('Photo disk unavailable.');
        $absolute = str_replace('\\', '/', $root);
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.' || $part === '..') throw new RuntimeException('Invalid portrait path.');
            $absolute .= '/'.$part;
            $real = realpath($absolute);
            if (!$real || is_link($absolute)) throw new RuntimeException('Missing or linked portrait.');
            $real = str_replace('\\', '/', $real);
            if (DIRECTORY_SEPARATOR === '\\' ? strcasecmp($real, $absolute) !== 0 : $real !== $absolute) throw new RuntimeException('Redirected portrait.');
        }
        $handle = fopen($absolute, 'rb');
        if (!is_resource($handle)) throw new RuntimeException('Unreadable portrait.');
        try { $bytes = stream_get_contents($handle, self::MAX_BYTES + 1); }
        finally { fclose($handle); }
        if (!is_string($bytes) || $bytes === '' || strlen($bytes) > self::MAX_BYTES) throw new RuntimeException('Portrait exceeds 5 MiB or is empty.');
        return $bytes;
    }
}
