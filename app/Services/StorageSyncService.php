<?php

namespace App\Services;

class StorageSyncService
{
    public const CHUNK_BYTES = 4 * 1024 * 1024;
    // Application runtime data, not school records. Keep these separate
    // from the original scope configuration so existing destination identity stays valid.
    public const RUNTIME_EXCLUSIONS = [
        // CLI-owned progress/lock files may be root-only and change during copying.
        'private/idrive-photo-bulk',
        'private/idrive-upload-sync',
        'private/idrive-upload-sync',
        'private/student-photo-ai/venv',
        'private/student-photo-ai/numba-cache',
        'private/student-photo-ai/tmp',
    ];

    public function root(): string
    {
        return storage_path('app');
    }

    public function source(): string
    {
        return hash('sha256', config('app.url').'|'.realpath($this->root()).'|'.json_encode(config('backups.storage_sync_exclude', [])));
    }

    public function manifest(bool $includePhotos = true): array
    {
        if (function_exists('set_time_limit')) @set_time_limit((int) config('backups.timeout', 1800));
        $root = realpath($this->root());
        if ($root === false || !is_readable($root)) throw new \RuntimeException('Storage is unavailable. No local deletions should be applied.');
        $files = [];
        $walk = function (string $directory, string $prefix = '') use (&$walk, &$files): void {
            // Do not suppress traversal failures: a partial listing must never authorize deletions.
            foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $entry) {
                $path = $prefix.$entry->getFilename();
                if ($this->excluded($path) || $entry->isLink()) continue;
                $this->validatePath($path);
                if ($entry->isDir()) {
                    $walk($entry->getPathname(), $path.'/');
                } elseif ($entry->isFile()) {
                    $files[$path] = $this->describe($entry->getPathname());
                } else {
                    throw new \RuntimeException('Unsupported storage entry: '.$path);
                }
            }
        };
        $walk($root);
        $cloud = app(IdriveDocumentBackup::class);
        $scopes = $cloud->scopes();
        if ($scopes) {
            // Reserve the virtual destination, including case aliases on Windows.
            foreach (array_keys($files) as $path) {
                if (in_array(strtolower(explode('/', $path)[0]), [rtrim(IdriveDocumentBackup::PREFIX, '/'), rtrim(StudentPhotoCloud::PREFIX, '/')], true)) {
                    throw new \RuntimeException('A server folder conflicts with the cloud backup destination.');
                }
            }
            foreach ([$cloud->files(), $includePhotos ? app(StudentPhotoCloud::class)->files() : []] as $cloudFiles) {
                foreach ($cloudFiles as $path => $file) {
                    if (isset($files[$path]) && ($files[$path]['size'] !== $file['size'] || $files[$path]['chunks'] !== $file['chunks'])) {
                        throw new \RuntimeException('Server and cloud copies differ at a shared backup path. No local deletions permitted.');
                    }
                    // Matching folder-layout copies share one restore destination.
                    // Prefer direct verified cloud download over the physical original.
                    $files[$path] = $file;
                }
            }
        }
        ksort($files);
        return ['version' => $scopes ? 2 : 1, 'source' => $this->source(), 'complete' => true,
            // Cache snapshots must contain arrays/scalars only: production cache
            // deliberately disables object deserialization.
            'chunk_bytes' => self::CHUNK_BYTES, 'files' => $files, 'scopes' => $scopes,
            'preserve_prefixes' => self::RUNTIME_EXCLUSIONS,
            'fingerprint' => hash('sha256', json_encode($files, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR))];
    }

    public function chunk(string $path, int $index, array $expected): string
    {
        $this->validatePath($path);
        abort_if($this->excluded($path), 404);
        abort_unless(isset($expected['chunks'][$index]), 409, 'File changed. Start sync again.');
        if (isset($expected['cloud_document_id'])) return app(IdriveDocumentBackup::class)->chunk($path, $index, $expected);
        if (isset($expected['cloud_photo_id'])) return app(StudentPhotoCloud::class)->chunk($path, $index, $expected);
        $root = realpath($this->root());
        $absolute = $root;
        foreach (explode('/', $path) as $part) {
            $absolute .= DIRECTORY_SEPARATOR.$part;
            abort_if(is_link($absolute), 409, 'Storage path changed. Start sync again.');
        }
        abort_unless(is_file($absolute) && is_readable($absolute), 409, 'File changed. Start sync again.');
        $handle = fopen($absolute, 'rb');
        if ($handle === false) throw new \RuntimeException('Unable to read storage file.');
        try {
            abort_unless(fstat($handle)['size'] === $expected['size'] && fseek($handle, $index * self::CHUNK_BYTES) === 0, 409, 'File changed. Start sync again.');
            $bytes = stream_get_contents($handle, self::CHUNK_BYTES);
            abort_unless(is_string($bytes) && hash_equals($expected['chunks'][$index], hash('sha256', $bytes)), 409, 'File changed. Start sync again.');
            return $bytes;
        } finally {
            fclose($handle);
        }
    }

    private function describe(string $path): array
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) throw new \RuntimeException('Unable to read a storage file.');
        try {
            $before = fstat($handle);
            $chunks = [];
            $size = 0;
            while (!feof($handle)) {
                $bytes = stream_get_contents($handle, self::CHUNK_BYTES);
                if ($bytes === false) throw new \RuntimeException('Unable to read a storage file.');
                if ($bytes === '') break;
                $size += strlen($bytes);
                $chunks[] = hash('sha256', $bytes);
            }
            $after = fstat($handle);
            if ($before['size'] !== $size || $after['size'] !== $size || $before['mtime'] !== $after['mtime']) {
                throw new \RuntimeException('A storage file changed during scanning. Please retry.');
            }
            return ['size' => $size, 'chunks' => $chunks];
        } finally {
            fclose($handle);
        }
    }

    private function excluded(string $path): bool
    {
        foreach (self::RUNTIME_EXCLUSIONS as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) return true;
        }
        foreach (config('backups.storage_sync_exclude', []) as $pattern) {
            if (fnmatch($pattern, $path, FNM_PATHNAME)) return true;
        }
        return false;
    }

    private function validatePath(string $path): void
    {
        foreach (explode('/', $path) as $part) {
            if ($part === '' || preg_match('/[<>:"\\\\|?*\x00-\x1f]/u', $part) || preg_match('/[. ]$/u', $part)
                || preg_match('/^(CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/i', $part)) {
                throw new \RuntimeException('Storage contains a filename incompatible with Windows: '.$path);
            }
        }
    }
}
