<?php

namespace App\Services;

use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** One-file pilot only. Moves recovery bytes outside storage/app; never deletes them. */
class StudentPhotoQuarantine
{
    public function root(): string { return storage_path('idrive-student-photo-quarantine'); }

    public function preview(Student $file): array
    {
        if (!config('student_photos.cloud_serve')) throw new RuntimeException('Enable cloud photo delivery before this pilot.');
        $review = app(StudentPhotoCloud::class)->review($file);
        if (DB::table('tb_student')->where('photo_path', $review['path'])->count() !== 1) throw new RuntimeException('Shared current photo path; choose another record.');
        StudentPhotoPaths::folderKey($review['path']);
        $response = app(StudentPhotoCloud::class)->image($file);
        if ($response->headers->get('X-Student-Photo-Source') !== 'idrive'
            || hash('sha256', $response->getContent()) !== $review['sha256']) throw new RuntimeException('Fresh cloud bytes must match the local photo.');
        return [['role' => 'photo', 'path' => $review['path'], 'size' => $review['size'], 'sha256' => $review['sha256']]];
    }

    public function stage(int $id): string
    {
        return $this->locked(fn () => $this->stageUnlocked($id), true);
    }

    private function stageUnlocked(int $id): string
    {
        return DB::transaction(function () use ($id) {
            $file = Student::whereKey($id)->lockForUpdate()->firstOrFail();
            $rows = $this->preview($file);
            $identity = $this->identity($file);
            $this->safeDirectory($this->root(), true);
            // rename must be on the same filesystem to avoid copy/unlink behavior.
            if (stat($this->root())['dev'] !== stat(Storage::disk('public')->path(''))['dev']) {
                throw new RuntimeException('Quarantine and local storage must share a filesystem.');
            }
            $run = (string) Str::uuid();
            $directory = $this->root().'/'.$run;
            $this->safeDirectory($directory, true);
            $state = ['version' => 1, 'identity' => $identity, 'rows' => $rows, 'status' => 'planned', 'created_at' => now()->toIso8601String()];
            $this->save($directory, $state);
            try {
                foreach ($rows as $row) {
                    $source = $this->localPath($row['path']);
                    if ($this->digest($source) !== ['size' => $row['size'], 'sha256' => $row['sha256']]
                        || $this->identity($file->fresh()) !== $identity) {
                        throw new RuntimeException('Source changed before staging.');
                    }
                    if (!rename($source, $directory.'/'.$row['role'].'.bin')) throw new RuntimeException('Move failed.');
                }
                // Exercise delivery only after the working photo is absent.
                foreach ($rows as $row) {
                    $result = app(StudentPhotoCloud::class)->image($file->fresh());
                    if ($result->headers->get('X-Student-Photo-Source') !== 'idrive' || strlen($result->getContent()) !== $row['size']
                        || !hash_equals($row['sha256'], hash('sha256', $result->getContent()))) {
                        throw new RuntimeException('Cloud-only reader check failed.');
                    }
                }
                if ($this->identity($file->fresh()) !== $identity) throw new RuntimeException('Photo mapping changed during staging.');
                $state['status'] = 'staged';
                $this->save($directory, $state);
            } catch (\Throwable) {
                throw new RuntimeException('Staging interrupted. Recovery run: '.$run.'. Restore this run before continuing.');
            }
            return $run;
        });
    }

    public function restore(string $run): void
    {
        $this->locked(fn () => $this->restoreUnlocked($run));
    }

    private function restoreUnlocked(string $run): void
    {
        if (!Str::isUuid($run)) throw new RuntimeException('Invalid recovery run.');
        $this->safeDirectory($this->root());
        $directory = $this->root().'/'.$run;
        $this->safeDirectory($directory);
        $manifest = $directory.'/manifest.json';
        if (is_link($manifest) || !is_file($manifest) || filesize($manifest) > 65536) throw new RuntimeException('Invalid recovery manifest.');
        $state = json_decode(File::get($manifest), true, 512, JSON_THROW_ON_ERROR);
        if (($state['version'] ?? null) !== 1 || !in_array($state['status'] ?? '', ['planned', 'staged', 'restored'], true)) {
            throw new RuntimeException('Invalid recovery state.');
        }
        DB::transaction(function () use ($state, $directory) {
            $file = Student::whereKey($state['identity']['id'] ?? 0)->lockForUpdate()->firstOrFail();
            if ($this->identity($file) !== $state['identity']) throw new RuntimeException('File mapping changed; review recovery manually.');
            $paths = $this->paths($file);
            $rows = $state['rows'] ?? [];
            if (count($rows) !== count($paths) || array_column($rows, 'role') !== array_keys($paths)) {
                throw new RuntimeException('Invalid recovery file list.');
            }
            // Validate the whole restore before moving either copy.
            foreach ($rows as $row) {
                if (($paths[$row['role']] ?? null) !== ($row['path'] ?? null)
                    || !is_int($row['size'] ?? null) || $row['size'] < 1 || $row['size'] > StudentPhotoCloud::MAX_BYTES
                    || !preg_match('/^[a-f0-9]{64}$/', $row['sha256'] ?? '')) throw new RuntimeException('Invalid recovery entry.');
                $target = $this->localPath($row['path']);
                $source = $directory.'/'.$row['role'].'.bin';
                if (is_link($source)) throw new RuntimeException('Linked recovery file.');
                $expected = ['size' => $row['size'], 'sha256' => $row['sha256']];
                if (file_exists($target)) {
                    if ($this->digest($target) !== $expected) throw new RuntimeException('Destination differs; nothing overwritten.');
                } elseif ($this->digest($source) !== $expected) throw new RuntimeException('Recovery bytes differ.');
            }
            foreach ($rows as $row) {
                $target = $this->localPath($row['path']);
                if (!file_exists($target) && !link($directory.'/'.$row['role'].'.bin', $target)) {
                    throw new RuntimeException('Restore interrupted; rerun the same restore command.');
                }
            }
            $state['status'] = 'restored';
            $this->save($directory, $state);
        });
    }

    private function paths(Student $file): array
    {
        return ['photo' => $file->photo_path];
    }

    private function localPath(string $path): string
    {
        StudentPhotoPaths::folderKey($path);
        $absolute = rtrim(Storage::disk('public')->path(''), '/\\');
        if (!is_dir($absolute) || is_link($absolute)) throw new RuntimeException('Unsafe local root.');
        $parts = explode('/', $path);
        foreach ($parts as $index => $part) {
            if (in_array($part, ['', '.', '..'], true)) throw new RuntimeException('Unsafe local path.');
            $absolute .= DIRECTORY_SEPARATOR.$part;
            if (is_link($absolute) || ($index < count($parts) - 1 && !is_dir($absolute))) throw new RuntimeException('Local directory missing or linked.');
        }
        return $absolute;
    }

    private function digest(string $absolute): array
    {
        clearstatcache(true, $absolute);
        if (is_link($absolute) || !is_file($absolute) || filesize($absolute) < 1 || filesize($absolute) > StudentPhotoCloud::MAX_BYTES) {
            throw new RuntimeException('Local/recovery file unavailable or oversized.');
        }
        return app(IdriveUploadSync::class)->describe(['key' => 'private/check', 'absolute' => $absolute]);
    }

    private function identity(Student $file): array
    {
        return ['id' => $file->id, 'student_id' => $file->student_id, 'path' => $file->photo_path,
            'scope' => app(IdriveUploadSync::class)->scope(),
            'mappings' => DB::table('student_photo_cloud_copies')->where('source_path_hash', hash('sha256', $file->photo_path))
                ->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'database' => hash('sha256', DB::connection()->getDatabaseName())];
    }

    private function safeDirectory(string $directory, bool $create = false): void
    {
        if ($create && !file_exists($directory) && !is_link($directory)) {
            if (!is_dir(dirname($directory)) || !mkdir($directory, 0700)) throw new RuntimeException('Cannot create recovery directory.');
        }
        if (is_link($directory) || !is_dir($directory)) throw new RuntimeException('Recovery directory missing or linked.');
    }

    private function save(string $directory, array $state): void
    {
        if (is_link($directory.'/manifest.json')) throw new RuntimeException('Linked recovery manifest.');
        File::replace($directory.'/manifest.json', json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), 0600);
        $stream = fopen($directory.'/manifest.json', 'r+b');
        if (!$stream) throw new RuntimeException('Cannot flush recovery manifest.');
        try {
            if (!fflush($stream) || !fsync($stream)) throw new RuntimeException('Cannot flush recovery manifest.');
        } finally { fclose($stream); }
    }

    private function locked(callable $operation, bool $create = false): mixed
    {
        $this->safeDirectory($this->root(), $create);
        $path = $this->root().'/operation.lock';
        if (is_link($path)) throw new RuntimeException('Linked recovery lock.');
        $stream = fopen($path, 'c');
        if (!$stream) throw new RuntimeException('Cannot open recovery lock.');
        try {
            if (!flock($stream, LOCK_EX | LOCK_NB)) throw new RuntimeException('Another recovery operation is running.');
            return $operation();
        } finally { flock($stream, LOCK_UN); fclose($stream); }
    }
}
