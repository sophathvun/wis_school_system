<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Process;

class DatabaseBackupService
{
    private const STORAGE_USAGE_CACHE_KEY = 'database-backups:storage-usage:v2';

    public function directory(): string
    {
        $directory = storage_path('app/private/backups');
        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new \RuntimeException('Unable to create the private backup directory.');
        }
        return $directory;
    }
    public function normalizeMisplacedBackups(): void
    {
        $privateDirectory = storage_path('app/private');
        if (!is_dir($privateDirectory)) {
            return;
        }

        foreach (scandir($privateDirectory) ?: [] as $entry) {
            if (!str_starts_with($entry, 'backups\\') || !preg_match('/\.(sql|zip)$/i', $entry)) {
                continue;
            }

            $source = $privateDirectory.DIRECTORY_SEPARATOR.$entry;
            if (!is_file($source)) {
                continue;
            }

            $filename = basename(str_replace('\\', '/', $entry));
            if (!preg_match('/^[A-Za-z0-9_.-]+\.(sql|zip)$/', $filename)) {
                continue;
            }

            $target = $this->directory().DIRECTORY_SEPARATOR.$filename;
            if (is_file($target)) {
                $info = pathinfo($filename);
                $target = $this->directory().DIRECTORY_SEPARATOR.$info['filename'].'_moved_'.now('Asia/Phnom_Penh')->format('Ymd_His').'.'.$info['extension'];
            }

            @rename($source, $target);
        }
    }

    /** Capacity checks are cheap; never walk uploaded files while opening the page. */
    public function storageOverview(): array
    {
        $path = $this->applicationStoragePath();
        $total = @disk_total_space($path);
        $available = @disk_free_space($path);
        $total = is_numeric($total) ? (int) $total : 0;
        $available = is_numeric($available) ? (int) $available : 0;
        $used = max(0, $total - $available);
        $cached = Cache::get(self::STORAGE_USAGE_CACHE_KEY, []);

        return [
            'total' => $total, 'used' => $used, 'available' => $available,
            'used_percent' => $total > 0 ? round(($used / $total) * 100, 1) : 0,
            'application_bytes' => $cached['application_bytes'] ?? null,
            'application_files' => $cached['application_files'] ?? null,
            'measured_at' => $cached['measured_at'] ?? null,
        ];
    }

    /** Expensive calculation, requested explicitly from the storage card. */
    public function storageUsage(): array
    {
        return Cache::rememberForever(self::STORAGE_USAGE_CACHE_KEY, function (): array {
            $path = $this->applicationStoragePath();
            $applicationBytes = 0;
            $applicationFiles = 0;

            if (is_dir($path)) {
                try {
                    $files = new \RecursiveIteratorIterator(
                        new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
                        \RecursiveIteratorIterator::LEAVES_ONLY,
                        \RecursiveIteratorIterator::CATCH_GET_CHILD,
                    );
                    foreach ($files as $file) {
                        if (!$file->isFile() || $file->isLink()) continue;
                        $applicationBytes += $file->getSize();
                        $applicationFiles++;
                    }
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }

            return array_replace($this->storageOverview(), [
                'application_bytes' => $applicationBytes,
                'application_files' => $applicationFiles,
                'measured_at' => now()->toIso8601String(),
            ]);
        });
    }

    protected function applicationStoragePath(): string
    {
        return storage_path('app');
    }

    public function clearStorageUsageCache(): void
    {
        Cache::forget(self::STORAGE_USAGE_CACHE_KEY);
    }

    public function zip(string $source): string
    {
        if(!class_exists(\ZipArchive::class))throw new \RuntimeException('ZIP downloads require the PHP ZIP extension.');
        if(function_exists('set_time_limit'))@set_time_limit(max(1,(int)config('backups.timeout',1800))+60);
        $directory=storage_path('app/private/backup-downloads');
        if(!is_dir($directory)&&!mkdir($directory,0700,true)&&!is_dir($directory))throw new \RuntimeException('Unable to create the temporary download directory.');
        $temporary=tempnam($directory,'backup-');
        if($temporary===false)throw new \RuntimeException('Unable to create the temporary ZIP file.');
        @chmod($temporary,0600);
        try{
            $this->createArchive($source, $temporary, basename($source));
            return $temporary;
        }catch(\Throwable $exception){
            if(is_file($temporary))unlink($temporary);
            throw $exception;
        }
    }

    /** Verify the decompressed SQL against its source before publishing the archive. */
    protected function createArchive(string $source, string $target, string $entryName): void
    {
        if (!class_exists(\ZipArchive::class)) throw new \RuntimeException('Database backups require the PHP ZIP extension.');
        $zip = new \ZipArchive;
        try {
            if ($zip->open($target, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('Unable to create the backup ZIP file.');
            @chmod($target, 0600);
            if (!$zip->addFile($source, $entryName) || !$zip->setCompressionName($entryName, \ZipArchive::CM_DEFLATE, 6) || !$zip->close()) {
                throw new \RuntimeException('Unable to finish compressing the database backup. Check available disk space.');
            }
            @chmod($target, 0600);
            if ($zip->open($target, \ZipArchive::CHECKCONS) !== true || $zip->numFiles !== 1 || $zip->getNameIndex(0) !== $entryName) {
                throw new \RuntimeException('Backup ZIP verification failed.');
            }
            $stream = $zip->getStream($entryName);
            if ($stream === false) throw new \RuntimeException('Unable to verify the compressed SQL backup.');
            try {
                $hash = hash_init('sha256');
                $size = hash_update_stream($hash, $stream);
                $sourceHash = hash_file('sha256', $source);
                if ($size !== filesize($source) || $sourceHash === false || !hash_equals($sourceHash, hash_final($hash))) {
                    throw new \RuntimeException('Compressed SQL backup does not match the original dump.');
                }
            } finally { fclose($stream); }
            $zip->close();
        } catch (\Throwable $exception) {
            try { $zip->close(); } catch (\Throwable) {}
            throw $exception;
        }
    }

    public function create(): array
    {
        if (!class_exists(\ZipArchive::class)) throw new \RuntimeException('Database backups require the PHP ZIP extension.');
        $connection = config('database.default');
        $settings = config("database.connections.{$connection}");
        if (!in_array($settings['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            throw new \RuntimeException('Database backups currently support MySQL and MariaDB only.');
        }

        $timeout = max(1, (int) config('backups.timeout', 1800));
        // PHP must allow the dump process to finish and leave time for cleanup.
        if (function_exists('set_time_limit')) {
            @set_time_limit($timeout + 60);
        }

        $filename = ($settings['database'] ?? 'school_system').'_'.now('Asia/Phnom_Penh')->format('Ymd_His_u').'_'.bin2hex(random_bytes(4)).'.sql';
        $safeFilename = preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename);
        $sqlPath = $this->directory().DIRECTORY_SEPARATOR.$safeFilename;
        $path = substr($sqlPath, 0, -4).'.zip';
        $temporaryPath = $sqlPath.'.partial';
        $archivePath = $path.'.partial';
        $binary = config('backups.binary') ?: $this->findBinary();
        $arguments = [
            $binary,
            '--host='.($settings['host'] ?? '127.0.0.1'),
            '--port='.($settings['port'] ?? 3306),
            '--user='.($settings['username'] ?? 'root'),
            '--single-transaction', '--routines', '--triggers', '--events',
            '--result-file='.$temporaryPath,
            $settings['database'],
        ];
        $process = $this->dumpProcess($arguments, (string) ($settings['password'] ?? ''), $timeout);
        try {
            $process->run();
            clearstatcache(true, $temporaryPath);
            if (!$process->isSuccessful() || !is_file($temporaryPath) || filesize($temporaryPath) === 0) {
                throw new \RuntimeException(trim($process->getErrorOutput()) ?: 'The database backup command failed.');
            }
            $this->createArchive($temporaryPath, $archivePath, $safeFilename);
            if (!rename($archivePath, $path)) {
                throw new \RuntimeException('Unable to finalize the database backup file.');
            }
        } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException $exception) {
            throw new \RuntimeException("The database backup exceeded the {$timeout}-second limit. Ask the server administrator to increase DB_BACKUP_TIMEOUT or run php artisan database:backup from the server terminal.", 0, $exception);
        } finally {
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
            if (is_file($archivePath)) {
                unlink($archivePath);
            }
            $this->clearStorageUsageCache();
        }

        return ['path' => 'backups/'.basename($path), 'filename' => basename($path), 'size' => filesize($path), 'created_at' => now('Asia/Phnom_Penh')];
    }

    protected function dumpProcess(array $arguments, string $password, int $timeout): Process
    {
        return new Process($arguments, base_path(), ['MYSQL_PWD' => $password], input: null, timeout: $timeout);
    }

    private function findBinary(): string
    {
        $candidates = array_merge(
            glob('C:\\laragon\\bin\\mysql\\*\\bin\\mysqldump.exe') ?: [],
            glob('C:\\xampp\\mysql\\bin\\mysqldump.exe') ?: []
        );
        return $candidates[0] ?? 'mysqldump';
    }
}

