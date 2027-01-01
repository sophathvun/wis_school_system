<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Services\StudentPhotoQuarantine;
use Illuminate\Console\Command;

class StageStudentPhoto extends Command
{
    protected $signature = 'student-photos:stage-local-photo {--id= : One current WIS student record ID} {--stage : Reversibly quarantine its verified current photo} {--restore= : Restore a saved recovery run UUID}';
    protected $description = 'Preview or reversibly quarantine one current WIS photo for cloud-only delivery testing; never deletes files';

    public function handle(StudentPhotoQuarantine $quarantine): int
    {
        $id = (string) $this->option('id'); $restore = (string) $this->option('restore');
        if (($restore !== '' && ($id !== '' || $this->option('stage'))) || ($restore === '' && (!ctype_digit($id) || strlen($id) > 15 || (int) $id < 1))) {
            $this->error('Use --id=STUDENT_RECORD_ID [--stage], or --restore=RUN_UUID alone.'); return self::FAILURE;
        }
        try {
            if ($restore !== '') {
                $quarantine->restore($restore);
                $this->info('Local photo copy restored. Cloud and database mappings unchanged.');
            } elseif ($this->option('stage')) {
                $run = $quarantine->stage((int) $id);
                $this->info('Verified local photo quarantined; cloud-only reader passed. No permanent deletion or disk space freed.');
                $this->line('Restore: sudo -u www-data /usr/bin/php artisan student-photos:stage-local-photo --restore='.$run);
            } else {
                $file = Student::findOrFail((int) $id);
                $rows = $quarantine->preview($file);
                $this->table(['Student Record ID', 'Student Code', 'Copy', 'Exact local path', 'Bytes'],
                    array_map(fn ($row) => [$file->id, $file->student_id, $row['role'], $row['path'], $row['size']], $rows));
                $this->line('Preview only. With --stage, only these copies move outside storage/app. Other modules and files are not approved for cleanup.');
            }
            return self::SUCCESS;
        } catch (\Throwable $e) {
            // Only controlled service messages are printed; provider errors are suppressed.
            if ($e instanceof \RuntimeException && $e->getFile() === (new \ReflectionClass(StudentPhotoQuarantine::class))->getFileName()) {
                $this->error($e->getMessage());
            } else $this->error('Operation incomplete. Retain all files and check configuration, record ID and permissions. Check recovery manifests before retrying staging.');
            return self::FAILURE;
        }
    }
}
