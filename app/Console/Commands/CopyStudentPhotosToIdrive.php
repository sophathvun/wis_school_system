<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Services\StudentPhotoCloud;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class CopyStudentPhotosToIdrive extends Command
{
    protected $signature = 'student-photos:copy-idrive {--record-id=* : Internal student record IDs shown by preview; maximum 10} {--after-id= : Preview the next 10 records after this internal Record ID} {--copy : Copy selected photos and verify them}';
    protected $description = 'Preview or copy WIS student photos to IDrive while preserving local display and report paths';

    public function handle(StudentPhotoCloud $cloud): int
    {
        $ids = array_values(array_unique($this->option('record-id')));
        $after = $this->option('after-id');
        if ($after !== null && (!ctype_digit((string) $after) || (int) $after < 1 || $ids || $this->option('copy'))) {
            $this->error('--after-id requires a positive Record ID and is only for preview without --record-id or --copy.');
            return self::FAILURE;
        }
        if (count($ids) > 10 || array_filter($ids, fn ($id) => !ctype_digit((string) $id) || (int) $id < 1)
            || ($this->option('copy') && !$ids)) {
            $this->error('Copy requires 1 to 10 explicit --record-id values. Preview without IDs lists the first 10 students with photos.');
            return self::FAILURE;
        }
        $query = Student::whereNotNull('photo_path')->where('photo_path', '!=', '')->orderBy('id');
        if ($after !== null) $query->where('id', '>', $after);
        if ($ids) $query->whereIn('id', $ids); else $query->limit(10);
        $students = $query->get();
        if ($students->isEmpty() && !$ids) {
            $this->info('No more student photos found in this preview range. No cloud requests made.');
            return self::SUCCESS;
        }
        if ($ids && count($ids) !== $students->count()) {
            $this->error('Some records or photos are missing. No cloud requests made.');
            return self::FAILURE;
        }
        $reviews = [];
        try {
            foreach ($students as $student) $reviews[$student->id] = $cloud->review($student);
        } catch (\Throwable) {
            $this->error('Cannot review student record #'.$student->id.'. Check the image type, source path, permissions and 5 MiB limit. No cloud requests made.');
            return self::FAILURE;
        }
        $this->table(['Record ID', 'Student ID', 'Photo path', 'Bytes'], array_map(fn ($row) => [
            $row['student_record_id'], $row['student_id'], $row['path'], $row['size'],
        ], array_values($reviews)));
        if (!$this->option('copy')) {
            $this->info('Preview only. Select --record-id values and add --copy. Local photo paths remain unchanged.');
            $this->line('Next preview: php artisan student-photos:copy-idrive --after-id='.$students->last()->id);
            return self::SUCCESS;
        }
        foreach ($students as $student) {
            try {
                $result = $cloud->copy($student, $reviews[$student->id]);
                $this->info('Student record #'.$student->id.': '.($result['already_copied'] ? 'existing copy verified' : 'copied and verified').'.');
            } catch (\Throwable $exception) {
                Log::warning('Student photo copy stopped.', ['student_record_id' => $student->id, 'exception_type' => get_class($exception)]);
                $this->error('Copy stopped at record #'.$student->id.'. Original photos remain. Earlier copies may be complete; retry the selected IDs.');
                return self::FAILURE;
            }
        }
        $this->info('Photo copies verified. Local display, editors, ID cards and reports still use retained originals.');
        return self::SUCCESS;
    }
}
