<?php

namespace App\Console\Commands;

use App\Services\StudentPhotoCloud;
use Illuminate\Console\Command;

class VerifyStudentPhotoCloud extends Command
{
    protected $signature = 'student-photos:verify-cloud {--after-id=0 : Cloud mapping ID after which to audit} {--limit=100 : Maximum cloud objects to read back, 1..10000}';
    protected $description = 'Read-only full byte verification of cloud photo objects, separate from routine local sync';

    public function handle(StudentPhotoCloud $photos): int
    {
        $after = (string) $this->option('after-id'); $limit = (string) $this->option('limit');
        if (!ctype_digit($after) || strlen($after) > 18 || !ctype_digit($limit) || strlen($limit) > 5 || (int) $limit < 1 || (int) $limit > 10000) {
            $this->error('Use a nonnegative --after-id and --limit=1..10000.'); return self::FAILURE;
        }
        if (!$photos->enabled()) { $this->error('Enable STORAGE_SYNC_IDRIVE_PHOTOS for cloud photo auditing.'); return self::FAILURE; }
        try {
            $files = $photos->files((int) $after, (int) $limit);
            $this->info(count($files).' cloud photo objects read back and verified. No files or mappings changed.');
            if ($files) {
                $last = max(array_column($files, 'cloud_photo_id'));
                $this->line('Next audit batch: php artisan student-photos:verify-cloud --after-id='.$last.' --limit='.$limit);
            }
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('Cloud photo audit failed. Check object availability, stored hashes and cloud access. No files removed.');
            return self::FAILURE;
        }
    }
}
