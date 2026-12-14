<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Schema};
use RuntimeException;

class CorrectStudent2423321Grade extends Command
{
    protected $signature = 'students:correct-2423321-grade {--apply : Apply the historical correction} {--by= : Responsible staff login email}';
    protected $description = 'Preview or correct LENG SIVHENG, DNG, 2019-2020 from Grade 2B to K1-E';

    public function handle(): int
    {
        try {
            DB::transaction(function () {
                $student = $this->unique(DB::table('tb_student')->where('student_id', '2423321')->lockForUpdate()->get(), 'student 2423321');
                if ((int) $student->id !== 63646 || strtoupper(trim($student->full_name_en)) !== 'LENG SIVHENG') {
                    throw new RuntimeException('Student identity differs from the reviewed merge. Nothing changed.');
                }
                $year = $this->unique(DB::table('tb_academic_year')->where('academic_year', '2019-2020')->get(), 'academic year 2019-2020');
                $campus = $this->unique(DB::table('tb_school_info')->where('campus_name_en', 'DNG')->get(), 'DNG campus');
                $record = $this->unique(DB::table('tb_student_enrollment')->where('student_id', $student->id)
                    ->where('academic_year_id', $year->id)->where('campus_id', $campus->id)->lockForUpdate()->get(), 'historical enrollment');
                if ((int) $record->id !== 48837 || $record->enrollment_status !== 'completed') {
                    throw new RuntimeException('Expected reviewed completed enrollment 48837. Nothing changed.');
                }
                // Historical settings may be OFF; deleted settings must not be reused.
                // Kindergarten abbreviations also use a trailing separator (K1-), rendered as K1-E.
                $grade = $this->unique(DB::table('tb_grade')->whereNull('deleted_at')->get()
                    ->filter(fn ($grade) => strtoupper(rtrim(trim($grade->grade_short_name ?? ''), '- ')) === 'K1'), 'K1 grade');
                $class = $this->unique(DB::table('tb_class')->whereNull('deleted_at')->whereRaw('UPPER(TRIM(class_name)) = ?', ['E'])
                    ->where(fn ($q) => $q->whereNull('grade_id')->orWhere('grade_id', $grade->id))
                    ->where(fn ($q) => $q->whereNull('academic_year_id')->orWhere('academic_year_id', $year->id))
                    ->where(fn ($q) => $q->whereNull('session_id')->orWhere('session_id', $record->session_id))->get(), 'compatible K1 class E');
                if ((int) $record->grade_id === (int) $grade->id && (int) $record->class_id === (int) $class->id) {
                    $this->info('Already corrected: 2423321 | DNG | 2019-2020 | K1-E. No changes made.');
                    return;
                }
                $oldGrade = DB::table('tb_grade')->find($record->grade_id);
                $oldClass = DB::table('tb_class')->find($record->class_id);
                if (!$oldGrade || !$oldClass || trim($oldClass->class_name) !== 'B'
                    || (!in_array(trim($oldGrade->grade_short_name ?? ''), ['2', 'G2'], true) && trim($oldGrade->grade) !== 'Grade 2')) {
                    throw new RuntimeException('Expected original Grade 2B assignment. Nothing changed.');
                }
                if ($record->academic_track_id !== null || $record->group_id !== null) {
                    throw new RuntimeException('Grade-specific track or group links require review. Nothing changed.');
                }
                if (Schema::hasTable('tb_student_skipping_grade') && DB::table('tb_student_skipping_grade')
                    ->where(fn ($q) => $q->where('enrollment_id', $record->id)->orWhere('target_enrollment_id', $record->id))->exists()) {
                    throw new RuntimeException('This enrollment is referenced by a grade-skipping request; review its placement before correcting. Nothing changed.');
                }
                $this->line('Student: 2423321 | LENG SIVHENG | DNG | 2019-2020 | Enrollment 48837 | Grade 2B -> K1-E');
                if (!$this->option('apply')) {
                    $this->info('Preview only. No data changed. Apply with --apply --by="your-staff-login-email".');
                    return;
                }
                if (blank($this->option('by'))) throw new RuntimeException('Specify --by with the responsible staff login email. Nothing changed.');
                $actor = $this->unique(User::where('email', $this->option('by'))->get(), 'responsible staff login');
                if (DB::getDriverName() === 'mysql') {
                    foreach (Schema::getTables(Schema::getCurrentSchemaName()) as $table) {
                        if (in_array($table['name'], ['tb_student_enrollment', 'tb_student_enrollment_history'], true)
                            && strtolower($table['engine'] ?? '') !== 'innodb') throw new RuntimeException('Correction requires transactional enrollment and history tables.');
                    }
                }
                $fields = ['student_id', 'campus_id', 'academic_year_id', 'grade_id', 'class_id', 'academic_track_id', 'session_id', 'enrollment_status', 'student_type'];
                $before = array_intersect_key((array) $record, array_flip($fields));
                $after = array_replace($before, ['grade_id' => $grade->id, 'class_id' => $class->id]);
                $base = ['enrollment_id' => $record->id, 'changed_by' => $actor->id, 'created_at' => now(), 'updated_at' => now()];
                DB::table('tb_student_enrollment_history')->insert($before + $base + [
                    'action_type' => 'historical_original', 'effective_on' => $record->enrolled_on,
                    'reason' => 'Assignment before correcting historical data-entry error: Grade 2B to K1-E',
                    'notes' => json_encode(['original_enrollment' => $record], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ]);
                DB::table('tb_student_enrollment')->where('id', $record->id)->update(['grade_id' => $grade->id, 'class_id' => $class->id, 'updated_at' => now()]);
                DB::table('tb_student_enrollment_history')->insert($after + $base + [
                    'action_type' => 'historical_correction', 'effective_on' => now('Asia/Phnom_Penh')->toDateString(),
                    'reason' => 'Correct historical data-entry error: Grade 2B to K1-E',
                    'notes' => json_encode(['before' => $before, 'after' => $after], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ]);
                $this->info('Correction committed: 2423321 | DNG | 2019-2020 | K1-E. Original and corrected assignments saved in activity history.');
            });
            return self::SUCCESS;
        } catch (\Throwable $error) {
            $this->error($error->getMessage());
            $this->warn('Database changes were not committed.');
            return self::FAILURE;
        }
    }

    private function unique($records, string $description)
    {
        if ($records->count() !== 1) throw new RuntimeException('Expected exactly one '.$description.'; found '.$records->count().'. Nothing changed.');
        return $records->first();
    }
}
