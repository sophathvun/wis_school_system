<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Copy-only preparation. Staged objects are never used as application file paths. */
class IdriveStorageStaging
{
    public const MAX_BYTES = 250 * 1024 * 1024;
    public const MAX_FILES = 1000;

    public function folderPlan(string $folder, array $paths): array
    {
        if (!in_array($folder, ['public', 'private'], true)) throw new RuntimeException('Choose public or private.');
        $plan = $this->plan($folder === 'private' ? 'local' : 'public', $paths);
        foreach ($plan['files'] as &$file) $file['object_key'] = $folder.'/'.$file['path'];
        unset($file);
        $plan['layout'] = 'storage-folders-v1';
        $plan['destination_folder'] = $folder;
        return $plan;
    }

    public function plan(string $disk, array $paths): array
    {
        $root = $this->root($disk);
        if ($paths === []) throw new RuntimeException('Select at least one relative file or folder with --path.');
        $selected = [];
        $bytes = 0;
        $walk = function (string $path) use (&$walk, &$selected, &$bytes, $root): void {
            $absolute = $this->resolve($root, $path);
            if (is_dir($absolute)) {
                foreach (new \FilesystemIterator($absolute, \FilesystemIterator::SKIP_DOTS) as $entry) {
                    $walk($path.'/'.$entry->getFilename());
                }
                return;
            }
            if (!is_file($absolute) || !is_readable($absolute)) throw new RuntimeException('A selected file is unavailable or unreadable.');
            if (isset($selected[$path])) return;
            $size = filesize($absolute);
            if ($size === false) throw new RuntimeException('Unable to measure a selected file.');
            $bytes += $size;
            $selected[$path] = $size;
            if (count($selected) > self::MAX_FILES || $bytes > self::MAX_BYTES) {
                throw new RuntimeException('Select a smaller batch: maximum 1,000 files and 250 MiB per run.');
            }
        };
        foreach ($paths as $path) $walk((string) $path);
        ksort($selected);
        $files = [];
        foreach ($selected as $path => $size) {
            $absolute = $this->resolve($root, $path);
            $hash = hash_file('sha256', $absolute);
            clearstatcache(true, $absolute);
            if ($hash === false || filesize($absolute) !== $size) throw new RuntimeException('A source file changed during review. Retry the preview.');
            $files[] = ['path' => $path, 'bytes' => $size, 'sha256' => $hash,
                'object_key' => 'wis-sis-staging/v1/'.$disk.'/'.hash('sha256', $path).'/'.$hash];
        }
        return ['version' => 1, 'disk' => $disk, 'files' => $files, 'total_bytes' => $bytes];
    }

    public function copy(array $plan, ?callable $progress = null): array
    {
        foreach (['key', 'secret', 'region', 'bucket', 'endpoint'] as $setting) {
            if (blank(config('filesystems.disks.idrive_test.'.$setting))) throw new RuntimeException('Configure the IDrive trial connection first.');
        }
        $root = $this->root($plan['disk']);
        $remote = Storage::disk('idrive_test');
        $result = ['copied' => 0, 'already_verified' => 0, 'verified_bytes' => 0];
        foreach ($plan['files'] as $file) {
            // Snapshot one file to temporary disk, bounding memory and ensuring the upload
            // contains exactly the reviewed bytes even if the original changes later.
            $source = fopen($this->resolve($root, $file['path']), 'rb');
            $snapshot = tmpfile();
            if ($source === false || $snapshot === false) {
                if (is_resource($source)) fclose($source);
                if (is_resource($snapshot)) fclose($snapshot);
                throw new RuntimeException('Unable to open a source file or temporary snapshot.');
            }
            try {
                $written = stream_copy_to_stream($source, $snapshot, $file['bytes'] + 1);
                rewind($snapshot);
                $hash = $this->digest($snapshot);
                if ($written !== $file['bytes'] || !hash_equals($file['sha256'], $hash)) {
                    throw new RuntimeException('A source file changed after review. Retry the preview.');
                }
                $exists = $remote->exists($file['object_key']);
                if (!$exists) {
                    rewind($snapshot);
                    if (!$remote->writeStream($file['object_key'], $snapshot, [
                        'visibility' => 'private', 'ContentType' => 'application/octet-stream',
                    ])) throw new RuntimeException('IDrive did not accept the staged file.');
                }
                $download = $remote->readStream($file['object_key']);
                if (!is_resource($download)) throw new RuntimeException('Unable to verify a staged object.');
                try {
                    $verifiedHash = $this->digest($download);
                } finally {
                    fclose($download);
                }
                if (!hash_equals($file['sha256'], $verifiedHash)) {
                    throw new RuntimeException('A staged object failed verification. No original files were removed.');
                }
                $result[$exists ? 'already_verified' : 'copied']++;
                $result['verified_bytes'] += $file['bytes'];
                if ($progress) $progress($file, $exists);
            } finally {
                fclose($source);
                fclose($snapshot);
            }
        }
        return $result;
    }

    private function digest($stream): string
    {
        $context = hash_init('sha256');
        if (hash_update_stream($context, $stream) === false || !feof($stream)) {
            throw new RuntimeException('Unable to read a complete file for verification.');
        }
        return hash_final($context);
    }

    private function root(string $disk): string
    {
        if (!in_array($disk, ['public', 'local'], true) || config('filesystems.disks.'.$disk.'.driver') !== 'local') {
            throw new RuntimeException('Source must be the existing public or local filesystem disk.');
        }
        $root = realpath(Storage::disk($disk)->path(''));
        if ($root === false || !is_readable($root)) throw new RuntimeException('The source storage root is unavailable.');
        return rtrim(str_replace('\\', '/', $root), '/');
    }

    private function resolve(string $root, string $path): string
    {
        if ($path === '' || preg_match('/[\\\\:\x00-\x1f\x7f]/', $path)) throw new RuntimeException('Use a relative path with forward slashes.');
        $absolute = $root;
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.' || $part === '..') throw new RuntimeException('Root, absolute and traversal paths are not allowed.');
            $absolute .= '/'.$part;
            if (is_link($absolute)) throw new RuntimeException('Linked files and folders cannot be staged.');
            $resolved = realpath($absolute);
            $expected = $absolute;
            if ($resolved === false) throw new RuntimeException('A selected path is missing or inaccessible.');
            $resolved = str_replace('\\', '/', $resolved);
            if (DIRECTORY_SEPARATOR === '\\') {
                $resolved = strtolower($resolved);
                $expected = strtolower($expected);
            }
            if ($resolved !== $expected) throw new RuntimeException('Redirected storage paths cannot be staged.');
        }
        return $absolute;
    }
}
