<?php

namespace App\Console\Commands;

use App\Services\StudentPhotoLocalCleanup;
use Illuminate\Console\Command;

class CleanupReviewedStudentPhotos extends Command
{
    protected $signature = 'student-photos:cleanup-reviewed-local {--backup=} {--backup-sha256=} {--limit=25} {--after-id=0} {--confirm-fingerprint=} {--confirm-count=} {--confirm-bytes=} {--remaining : Process the complete approved remaining range in batches of 25} {--pause=3 : Seconds between automatic batches, 0..30} {--delete : Permanently remove only the freshly verified reviewed local photos} {--restore= : Restore a cleanup journal UUID from its verified ZIP}';
    protected $description = 'Remove explicitly reviewed current photo copies in bounded batches with durable ZIP recovery journals';

    public function handle(StudentPhotoLocalCleanup $cleanup): int
    {
        try {
            $restore = (string) $this->option('restore');
            if ($restore !== '') {
                if ($this->option('delete') || $this->option('backup') || $this->option('backup-sha256') || $this->option('confirm-fingerprint')
                    || $this->option('confirm-count') || $this->option('confirm-bytes') || $this->option('remaining') || (string) $this->option('pause') !== '3' || (string) $this->option('limit') !== '25' || (string) $this->option('after-id') !== '0') throw new \RuntimeException('Use --restore=RUN_UUID alone.');
                $cleanup->restore($restore);
                $this->info('Reviewed local photos restored. Database and cloud objects unchanged.');
                return self::SUCCESS;
            }
            $fingerprint = (string) $this->option('confirm-fingerprint');
            foreach (['confirm-count', 'confirm-bytes', 'limit', 'after-id'] as $name) {
                $value = (string) $this->option($name);
                if (!ctype_digit($value) || strlen($value) > 15) throw new \RuntimeException('Use the exact reviewed fingerprint, count and byte total.');
            }
            if (!$this->option('delete') || !preg_match('/^[a-f0-9]{64}$/D', $fingerprint) || (int) $this->option('limit') > 25) throw new \RuntimeException('Explicit --delete and exact review confirmations required; maximum 25 photos.');
            $pause = (string) $this->option('pause');
            if (!ctype_digit($pause) || strlen($pause) > 2 || (int) $pause > 30) throw new \RuntimeException('Use --pause=0..30.');
            $this->warn('Rechecking this exact batch before permanently removing its local copies. Filesystem removal cannot be undone by a database transaction. Keep both backup copies.');
            $options = [
                '--backup' => $this->option('backup'), '--backup-sha256' => $this->option('backup-sha256'),
                '--limit' => $this->option('limit'), '--after-id' => $this->option('after-id'),
            ];
            if ($this->option('remaining')) {
                $run = $cleanup->removeRemaining($options, $fingerprint, (int) $this->option('confirm-count'), (int) $this->option('confirm-bytes'), (int) $pause, fn ($message) => $this->line($message));
                $this->info('Automatic reviewed cleanup completed. Per-batch recovery commands and both backup ZIPs retained.');
                $this->line('Bulk journal: '.$cleanup->root().'/'.$run);
                return self::SUCCESS;
            }
            $run = $cleanup->remove($options, $fingerprint, (int) $this->option('confirm-count'), (int) $this->option('confirm-bytes'), fn ($message) => $this->line($message));
            $this->info('Removed only the reviewed local photos; post-removal IDrive checks passed. History, shared paths, cloud objects and backup ZIPs retained.');
            $this->line('Restore: sudo -u www-data /usr/bin/php artisan student-photos:cleanup-reviewed-local --restore='.$run);
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $controlled = $e instanceof \RuntimeException && in_array($e->getFile(), [__FILE__, (new \ReflectionClass(StudentPhotoLocalCleanup::class))->getFileName()], true);
            $this->error($controlled ? $e->getMessage() : 'Operation incomplete. Keep all backups and cleanup journals; inspect recovery state before retrying.');
            return self::FAILURE;
        }
    }
}
