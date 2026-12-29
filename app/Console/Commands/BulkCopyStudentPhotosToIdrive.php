<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Services\StudentPhotoCloud;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class BulkCopyStudentPhotosToIdrive extends Command
{
    protected $signature = 'student-photos:bulk-copy-idrive {--copy : Start copying all current photo records} {--resume : Resume the saved run; requires --copy} {--limit=0 : Maximum records this invocation; 0 processes the remaining run}';
    protected $description = 'Copy and verify student photos sequentially with a durable resume checkpoint';

    public function handle(StudentPhotoCloud $cloud): int
    {
        $limit = (string) $this->option('limit');
        if (!ctype_digit($limit) || strlen($limit) > 6 || (int) $limit > 100000 || ($this->option('resume') && !$this->option('copy'))) {
            $this->error('Use --limit=0..100000. --resume requires --copy.');
            return self::FAILURE;
        }
        $query = fn () => Student::whereNotNull('photo_path')->where('photo_path', '!=', '');
        if (!$this->option('copy')) {
            $this->info('Current student records with photos: '.$query()->count());
            $this->line('Preview only. No cloud requests or checkpoint changes. Start: php artisan student-photos:bulk-copy-idrive --copy');
            return self::SUCCESS;
        }
        $path = Storage::disk('local')->path('idrive-photo-bulk/progress.json');
        File::ensureDirectoryExists(dirname($path), 0700);
        $lock = fopen(dirname($path).'/run.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) fclose($lock);
            $this->error('Another bulk photo copy is running.');
            return self::FAILURE;
        }
        $recordId = null;
        try {
            // Bind progress to this database, source root and destination, without storing credentials.
            $disk = config('filesystems.disks.idrive_documents');
            $scope = hash('sha256', json_encode([DB::connection()->getDatabaseName(), config('database.default'),
                config('database.connections.'.config('database.default').'.host'), Storage::disk('public')->path(''),
                config('app.url'), $disk, config('student_photos.cloud_layout', 'legacy')], JSON_THROW_ON_ERROR));
            if (is_file($path)) {
                if (!$this->option('resume')) throw new RuntimeException('Progress exists. Use --copy --resume to continue; do not delete the checkpoint.');
                $state = json_decode(File::get($path), true, 512, JSON_THROW_ON_ERROR);
                if (($state['version'] ?? null) !== 1 || ($state['scope'] ?? null) !== $scope
                    || !is_int($state['last_id'] ?? null) || !is_int($state['upper_id'] ?? null)
                    || $state['last_id'] < 0 || $state['last_id'] > $state['upper_id']) {
                    throw new RuntimeException('Checkpoint or storage configuration changed. Restore the run configuration before resuming.');
                }
            } else {
                if ($this->option('resume')) throw new RuntimeException('No saved run exists. Start with --copy.');
                $upper = (int) ($query()->max('id') ?? 0);
                $state = ['version' => 1, 'scope' => $scope, 'upper_id' => $upper, 'last_id' => 0,
                    'total_at_start' => $query()->where('id', '<=', $upper)->count(), 'verified' => 0,
                    'copied' => 0, 'reused' => 0, 'complete' => false, 'started_at' => now()->toIso8601String()];
                $this->save($path, $state);
            }
            $processed = 0;
            $this->info('Saved verified: '.$state['verified'].'; original run total: '.$state['total_at_start'].'.');
            foreach ($query()->where('id', '>', $state['last_id'])->where('id', '<=', $state['upper_id'])->lazyById(100) as $student) {
                if ((int) $limit && $processed >= (int) $limit) break;
                $recordId = $student->id;
                $result = $cloud->copy($student, $cloud->review($student));
                // Advance only after read-back verification and the mapping transaction succeed.
                // A crash before this save merely re-verifies the same record on resume.
                $state['last_id'] = (int) $student->id;
                $state['verified']++;
                $state[$result['already_copied'] ? 'reused' : 'copied']++;
                $this->save($path, $state);
                $processed++;
                $this->line('Record #'.$student->id.': '.($result['already_copied'] ? 'existing copy verified' : 'copied and verified').'; run verified '.$state['verified'].'.');
            }
            $state['complete'] = !$query()->where('id', '>', $state['last_id'])->where('id', '<=', $state['upper_id'])->exists();
            $this->save($path, $state);
            $this->info(($state['complete'] ? 'Run complete. ' : 'Paused at invocation limit. ').$state['verified'].' verified; '.$state['copied'].' copied; '.$state['reused'].' existing copies verified.');
            if (!$state['complete']) $this->line('Continue: php artisan student-photos:bulk-copy-idrive --copy --resume');
            $this->line('Server originals retained. Run local backup after copying. New or changed records behind the cursor need a separate review.');
            return self::SUCCESS;
        } catch (\Throwable $exception) {
            Log::warning('Bulk photo copy stopped.', ['student_record_id' => $recordId, 'exception_type' => get_class($exception)]);
            if ($recordId === null && $exception instanceof RuntimeException) $this->error($exception->getMessage());
            else $this->error('Stopped'.($recordId ? ' at record #'.$recordId : '').'. Check the source, cloud access, destination contents and checkpoint disk space. No failed record is skipped.');
            $this->line('After resolving the issue: php artisan student-photos:bulk-copy-idrive --copy --resume');
            return self::FAILURE;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function save(string $path, array $state): void
    {
        $state['updated_at'] = now()->toIso8601String();
        File::replace($path, json_encode($state, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), 0600);
    }
}
