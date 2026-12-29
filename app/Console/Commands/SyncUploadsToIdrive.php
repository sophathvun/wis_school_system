<?php

namespace App\Console\Commands;

use App\Services\IdriveUploadSync;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class SyncUploadsToIdrive extends Command
{
    protected $signature = 'idrive:sync-uploads {--copy : Copy new/changed retained files and verify cloud bytes} {--limit=250 : Maximum pending files per copy run, 1..100000}';
    protected $description = 'Sync retained public/private files to private IDrive objects, keeping local working copies';

    public function handle(IdriveUploadSync $sync): int
    {
        $limit = (string) $this->option('limit');
        if (!ctype_digit($limit) || strlen($limit) > 6 || (int) $limit < 1 || (int) $limit > 100000) {
            $this->error('Use --limit=1..100000.'); return self::FAILURE;
        }
        $lock = null;
        $seen = $unchanged = $pending = $copied = $failed = 0;
        try {
            if ($this->option('copy')) {
                $directory = Storage::disk('local')->path('idrive-upload-sync');
                File::ensureDirectoryExists($directory, 0700);
                $lock = fopen($directory.'/run.lock', 'c');
                if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new \RuntimeException('Another upload sync may be running.');
            }
            $scope = $sync->scope();
            foreach ($sync->files() as $file) {
                $seen++;
                try {
                    $review = $sync->describe($file);
                    if ($sync->matches($sync->receipt($scope, $file), $file, $review)) { $unchanged++; continue; }
                    $pending++;
                    if ($this->option('copy')) {
                        $sync->copy($scope, $file, $review);
                        $copied++;
                        $this->line('Verified: '.$file['key']);
                    } elseif ($pending <= 20) $this->line('Pending: '.$file['key']);
                } catch (\Throwable $exception) {
                    $failed++;
                    if ($failed <= 20) $this->error('Needs retry/review: '.$file['key']);
                    Log::warning('IDrive upload sync file failed.', ['path_hash' => hash('sha256', $file['key']), 'exception_type' => get_class($exception)]);
                }
                if ($this->option('copy') && $copied + $failed >= (int) $limit) break;
            }
            $this->info("Scanned: {$seen}; unchanged receipts: {$unchanged}; pending selected: {$pending}; verified this run: {$copied}; failures: {$failed}.");
            $this->line($this->option('copy') ? 'Repeat this command to continue/retry. Local files and older cloud copies are retained.'
                : 'Preview only. No cloud requests or file changes. Use --copy to sync; pending sample is limited to 20 paths.');
            return $failed ? self::FAILURE : self::SUCCESS;
        } catch (\Throwable $exception) {
            Log::warning('IDrive upload inventory stopped.', ['exception_type' => get_class($exception)]);
            $this->error('Upload scan stopped. Check migration, source permissions, excluded runtime folders, lock and cloud configuration. No source files removed.');
            return self::FAILURE;
        } finally {
            if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
        }
    }
}
