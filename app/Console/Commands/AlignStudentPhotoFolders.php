<?php

namespace App\Console\Commands;

use App\Models\Student;
use App\Services\StudentPhotoCloud;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class AlignStudentPhotoFolders extends Command
{
    protected $signature = 'student-photos:align-folders {--record-id=* : Internal Student record IDs; at most 10} {--copy : Verify copies and align the selected current photos}';
    protected $description = 'Preview or align existing cloud photo copies to their public server folder paths';

    public function handle(StudentPhotoCloud $cloud): int
    {
        $ids = array_values(array_unique($this->option('record-id')));
        if (count($ids) > 10 || array_filter($ids, fn ($id) => !ctype_digit((string) $id) || (int) $id < 1) || ($this->option('copy') && !$ids)) {
            $this->error('Copy requires 1 to 10 explicit --record-id values shown in the preview.');
            return self::FAILURE;
        }
        $query = Student::whereNotNull('photo_path')->orderBy('id');
        if ($ids) $query->whereIn('id', $ids);
        else $query->whereExists(fn ($q) => $q->selectRaw('1')->from('student_photo_cloud_copies')
            ->whereColumn('source_path', 'tb_student.photo_path'))->limit(10);
        $students = $query->get();
        if ($ids && count($ids) !== $students->count()) {
            $this->error('Some students or photo paths are unavailable. No copies made.');
            return self::FAILURE;
        }
        $reviews = [];
        try {
            foreach ($students as $student) $reviews[$student->id] = $cloud->folderReview($student);
        } catch (\Throwable) {
            $this->error('Review failed for student record #'.$student->id.'. Check that the current photo has a verified cloud copy and a supported student_photos/ or students/ source path. No copies made.');
            return self::FAILURE;
        }
        $this->table(['Record ID', 'Student ID', 'Current cloud path', 'Matching folder path', 'Status'], array_map(fn ($row) => [
            $row['student_record_id'], $row['student_id'], $row['from'], $row['to'], $row['status'],
        ], array_values($reviews)));
        if (!$this->option('copy')) {
            $this->info('Preview only. No cloud requests or mapping changes. Select --record-id values and add --copy.');
            return self::SUCCESS;
        }
        foreach ($students as $student) {
            try {
                $cloud->alignFolders($student, $reviews[$student->id]);
                $this->info('Student record #'.$student->id.': matching folder copy verified and mapping aligned.');
            } catch (\Throwable $exception) {
                Log::warning('Photo folder alignment stopped.', ['student_record_id' => $student->id, 'exception_type' => get_class($exception)]);
                $this->error('Stopped at student record #'.$student->id.'. Check source/destination hashes, permissions, database migration and cloud access. Originals and old cloud copies remain; earlier selected records may have completed.');
                return self::FAILURE;
            }
        }
        $this->info('Current photo mappings aligned. Test display/editing, then run local backup. No server photos or previous cloud objects were removed.');
        return self::SUCCESS;
    }
}
