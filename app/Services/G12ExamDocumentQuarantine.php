<?php

namespace App\Services;

use App\Models\G12ExamFile;
use App\Models\G12ExamRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** One-file pilot only. Moves recovery bytes outside storage/app; never deletes them. */
class G12ExamDocumentQuarantine
{
    public function root(): string { return storage_path('idrive-g12-document-quarantine'); }

    public function preview(G12ExamFile $file): array
    {
        if (!config('g12_exam_storage.cloud_serve') || $file->kind === 'portrait') {
            throw new RuntimeException('Enable G12 cloud serving first; portraits cannot be staged.');
        }
        $rows = [];
        foreach ($this->paths($file) as $role => $path) {
            $absolute = $this->localPath($path);
            $shared = G12ExamFile::where('id', '!=', $file->id)->where(function ($query) use ($path) {
                $query->where('path', $path)->orWhere('thumbnail_path', $path);
            })->exists();
            if ($shared || G12ExamRecord::where('photo_path', $path)->exists()) {
                throw new RuntimeException('A local path is shared by another G12 record; retain it.');
            }
            $digest = $this->digest($absolute);
            $bytes = app(G12ExamDocumentReader::class)->verifiedCloudBytes($file, $role === 'thumbnail');
            if ($bytes === null || strlen($bytes) !== $digest['size'] || hash('sha256', $bytes) !== $digest['sha256']) {
                throw new RuntimeException('Fresh cloud/local verification failed; retain both copies.');
            }
            $rows[] = ['role' => $role, 'path' => $path] + $digest;
        }
        return $rows;
    }

    public function stage(int $id): string
    {
        return DB::transaction(function () use ($id) {
            $file = G12ExamFile::whereKey($id)->lockForUpdate()->firstOrFail();
            $rows = $this->preview($file);
            $identity = $this->identity($file);
            $this->safeDirectory($this->root(), true);
            // rename must be on the same filesystem to avoid copy/unlink behavior.
            if (stat($this->root())['dev'] !== stat(Storage::disk('local')->path(''))['dev']) {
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
            $file = G12ExamFile::whereKey($state['identity']['id'] ?? 0)->lockForUpdate()->firstOrFail();
            if ($this->identity($file) !== $state['identity']) throw new RuntimeException('File mapping changed; review recovery manually.');
            $paths = $this->paths($file);
            $rows = $state['rows'] ?? [];
            if (count($rows) !== count($paths) || array_column($rows, 'role') !== array_keys($paths)) {
                throw new RuntimeException('Invalid recovery file list.');
            }
            // Validate the whole restore before moving either copy.
            foreach ($rows as $row) {
                if (($paths[$row['role']] ?? null) !== ($row['path'] ?? null)
                    || !is_int($row['size'] ?? null) || $row['size'] < 1 || $row['size'] > 20 * 1048576
                    || !preg_match('/^[a-f0-9]{64}$/', $row['sha256'] ?? '')) throw new RuntimeException('Invalid recovery entry.');
                $expectedSize = $row['role'] === 'master' ? $file->size : $file->thumbnail_size;
                if ($row['size'] !== $expectedSize || ($row['role'] === 'master' && $row['sha256'] !== $file->sha256)) {
                    throw new RuntimeException('Recovery entry differs from document metadata.');
                }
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
                if (!file_exists($target) && !rename($directory.'/'.$row['role'].'.bin', $target)) {
                    throw new RuntimeException('Restore interrupted; rerun the same restore command.');
                }
            }
            $state['status'] = 'restored';
            $this->save($directory, $state);
        });
    }

    private function paths(G12ExamFile $file): array
    {
        $paths = ['master' => $file->path];
        if (filled($file->thumbnail_path)) $paths['thumbnail'] = $file->thumbnail_path;
        if (count(array_unique($paths)) !== count($paths)) throw new RuntimeException('Master and thumbnail share a path.');
        return $paths;
    }

    private function localPath(string $path): string
    {
        if (!str_starts_with($path, 'g12_national_exam_documents/') || preg_match('/[\\\\\x00-\x1f]/', $path)) {
            throw new RuntimeException('Unsupported local document path.');
        }
        $absolute = rtrim(Storage::disk('local')->path(''), '/\\');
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
        if (is_link($absolute) || !is_file($absolute) || filesize($absolute) < 1 || filesize($absolute) > 20 * 1048576) {
            throw new RuntimeException('Local/recovery file unavailable or oversized.');
        }
        return app(IdriveUploadSync::class)->describe(['key' => 'private/check', 'absolute' => $absolute]);
    }

    private function identity(G12ExamFile $file): array
    {
        return ['id' => $file->id, 'record_id' => $file->record_id, 'kind' => $file->kind, 'path' => $file->path,
            'thumbnail_path' => $file->thumbnail_path, 'size' => $file->size, 'thumbnail_size' => $file->thumbnail_size,
            'sha256' => $file->sha256, 'scope' => app(IdriveUploadSync::class)->scope(),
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
        File::replace($directory.'/manifest.json', json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), 0600);
    }
}
