<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Archive all retained public/private files without changing application readers. */
class IdriveUploadSync
{
    public function scope(): string
    {
        $disk = config('filesystems.disks.idrive_documents');
        foreach (['key', 'secret', 'region', 'bucket', 'endpoint'] as $setting) {
            if (blank($disk[$setting] ?? null)) throw new RuntimeException('IDrive upload configuration incomplete.');
        }
        return hash('sha256', json_encode([$disk['endpoint'], $disk['bucket'], $disk['region'], config('app.url'),
            Storage::disk('public')->path(''), Storage::disk('local')->path('')], JSON_THROW_ON_ERROR));
    }

    public function files(): \Generator
    {
        foreach (['public' => 'public', 'local' => 'private'] as $disk => $prefix) {
            $root = Storage::disk($disk)->path('');
            if (!is_dir($root) || is_link(rtrim($root, '/\\'))) throw new RuntimeException('Upload root unavailable or linked.');
            $walk = function (string $directory, string $relative) use (&$walk): \Generator {
                foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $entry) {
                    $key = $relative.'/'.$entry->getFilename();
                    if ($this->excluded($key)) continue;
                    if ($entry->isLink()) throw new RuntimeException('Linked upload entry requires review.');
                    if ($entry->isDir()) yield from $walk($entry->getPathname(), $key);
                    elseif ($entry->isFile()) yield ['key' => $key, 'absolute' => $entry->getPathname()];
                    else throw new RuntimeException('Unsupported upload entry.');
                }
            };
            yield from $walk($root, $prefix);
        }
    }

    private function excluded(string $key): bool
    {
        foreach (config('idrive_uploads.exclude', []) as $prefix) {
            if ($key === $prefix || str_starts_with($key, $prefix.'/')) return true;
        }
        return false;
    }

    public function describe(array $file): array
    {
        // Do not permit prefix escape or aliases into operational storage.
        foreach (explode('/', $file['key']) as $part) {
            if ($part === '' || $part === '.' || $part === '..' || preg_match('/[\\\\\x00-\x1f]/', $part)) throw new RuntimeException('Unsafe upload path.');
        }
        $stream = @fopen($file['absolute'], 'rb');
        if (!$stream) throw new RuntimeException('Upload unreadable.');
        try {
            $before = fstat($stream);
            $hash = hash_init('sha256');
            $bytes = hash_update_stream($hash, $stream);
            $after = fstat($stream);
            if ($bytes !== $before['size'] || $bytes !== $after['size'] || $before['mtime'] !== $after['mtime']) throw new RuntimeException('Upload changed during scan.');
            return ['size' => $bytes, 'sha256' => hash_final($hash)];
        } finally { fclose($stream); }
    }

    public function receipt(string $scope, array $file): ?object
    {
        return DB::table('idrive_upload_receipts')->where('scope', $scope)->where('path_hash', hash('sha256', $file['key']))->first();
    }

    public function matches(?object $row, array $file, array $review): bool
    {
        return $row && $row->object_key === $file['key'] && $row->sha256 === $review['sha256'] && (int) $row->size === $review['size'];
    }

    public function copy(string $scope, array $file, array $review): void
    {
        if ($scope !== $this->scope()) throw new RuntimeException('Upload destination changed.');
        $source = @fopen($file['absolute'], 'rb');
        $snapshot = tmpfile();
        if (!$source || !$snapshot) {
            if (is_resource($source)) fclose($source);
            if (is_resource($snapshot)) fclose($snapshot);
            throw new RuntimeException('Cannot snapshot upload.');
        }
        try {
            if (stream_copy_to_stream($source, $snapshot) !== $review['size']) throw new RuntimeException('Upload changed before copy.');
            rewind($snapshot);
            $hash = hash_init('sha256'); hash_update_stream($hash, $snapshot);
            if (!hash_equals($review['sha256'], hash_final($hash))) throw new RuntimeException('Upload changed before copy.');
            $remote = Storage::disk('idrive_documents');
            if ($remote->exists($file['key'])) {
                $current = $this->remoteDigest($file['key']);
                if ($current !== $review) {
                    // Only replace an object owned by this sync, and retain its old bytes first.
                    $row = $this->receipt($scope, $file);
                    if (!$row || $row->object_key !== $file['key'] || $row->sha256 !== $current['sha256'] || (int) $row->size !== $current['size']) {
                        throw new RuntimeException('Unowned or modified cloud destination conflicts with upload.');
                    }
                    $history = 'wis-sis-upload-history/'.hash('sha256', $file['key']).'/'.$current['sha256'];
                    if (!$remote->exists($history)) {
                        $old = $remote->readStream($file['key']);
                        if (!is_resource($old)) throw new RuntimeException('Cannot retain previous upload.');
                        try {
                            if (!$remote->writeStream($history, $old, ['visibility' => 'private'])) throw new RuntimeException('Cannot retain previous upload.');
                        } finally { fclose($old); }
                    }
                    if ($this->remoteDigest($history) !== $current) throw new RuntimeException('Previous upload verification failed.');
                }
            } else $current = null;
            if ($current !== $review) {
                rewind($snapshot);
                if (!$remote->writeStream($file['key'], $snapshot, ['visibility' => 'private'])) throw new RuntimeException('Upload cloud write failed.');
            }
            if ($this->remoteDigest($file['key']) !== $review) throw new RuntimeException('Upload cloud verification failed.');
            DB::table('idrive_upload_receipts')->updateOrInsert(['scope' => $scope, 'path_hash' => hash('sha256', $file['key'])],
                ['object_key' => $file['key'], 'sha256' => $review['sha256'], 'size' => $review['size'], 'verified_at' => now()]);
            // The receipt describes the verified cloud bytes even if an editor changed
            // the local file meanwhile. The next pass detects that change and retains
            // this version before replacing it; a stale local version is never skipped.
            if ($this->describe($file) !== $review) throw new RuntimeException('Upload changed during copying; retry required.');
        } finally { fclose($source); fclose($snapshot); }
    }

    private function remoteDigest(string $key): array
    {
        $stream = Storage::disk('idrive_documents')->readStream($key);
        if (!is_resource($stream)) throw new RuntimeException('Cannot verify cloud upload.');
        try {
            $hash = hash_init('sha256');
            $size = hash_update_stream($hash, $stream);
            if (!feof($stream)) throw new RuntimeException('Incomplete cloud read.');
            return ['size' => $size, 'sha256' => hash_final($hash)];
        } finally { fclose($stream); }
    }
}
