<?php

namespace App\Console\Commands;

use App\Models\{AcademicYear,Grade,SchoolInfo,Student,StudentEnrollment,StudentEnrollmentHistory,User};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CorrectStudent2215259Grade extends Command
{
    protected $signature='students:correct-2215259-grade {--apply : Apply the verified correction} {--by= : Email of the user responsible for the correction}';
    protected $description='Preview or correct student 2215259, BKK, 2022-2023 from Grade 10A to Grade 1A with audit history';

    public function handle(): int
    {
        try{
            DB::transaction(function(){
                $student=$this->unique(Student::where('student_id','2215259')->lockForUpdate()->get(),'student 2215259');
                $year=$this->unique(AcademicYear::where('academic_year','2022-2023')->get(),'academic year 2022-2023');
                $campus=$this->unique(SchoolInfo::where('campus_name_en','BKK')->get(),'BKK campus');
                $record=$this->unique(StudentEnrollment::where('student_id',$student->id)->where('academic_year_id',$year->id)->where('campus_id',$campus->id)->lockForUpdate()->get(),'target historical enrollment');
                $target=$this->unique(Grade::where('grade','Grade 1')->get(),'Grade 1');
                $class=$record->schoolClass;
                if(!$class || trim($class->class_name)!=='A')throw new RuntimeException('Expected class A. No changes made.');
                if($record->grade_id===$target->id){$this->info('Already corrected: 2215259 | BKK | 2022-2023 | 1A. No changes made.');return;}
                if($record->grade?->grade!=='Grade 10' || $record->enrollment_status!=='completed')
                    throw new RuntimeException('Expected a completed Grade 10A enrollment. No changes made.');
                if($class->grade_id!==null || $class->academic_year_id!==null || $record->academic_track_id!==null || $record->group_id!==null)
                    throw new RuntimeException('This enrollment has grade-specific class, track or group links. Review before correcting. No changes made.');
                $this->line('Student: 2215259 | Campus: BKK | Year: 2022-2023 | Completed | 10A → 1A');
                if(!$this->option('apply')){$this->info('Preview only. To apply, add --apply --by="your-login-email".');return;}
                if(blank($this->option('by')))throw new RuntimeException('--by must identify the responsible user by login email. No changes made.');
                $actor=$this->unique(User::where('email',$this->option('by'))->get(),'responsible user');
                $fields=['student_id','campus_id','academic_year_id','grade_id','class_id','academic_track_id','session_id','enrollment_status','student_type'];
                $before=$record->only($fields);
                // Preserve an original snapshot where imported enrollments have no history yet.
                if(!$record->history()->exists())StudentEnrollmentHistory::create([...$before,'enrollment_id'=>$record->id,
                    'action_type'=>'historical_original','effective_on'=>$record->enrolled_on?->toDateString(),
                    'reason'=>'Original assignment before historical correction','notes'=>'Original imported assignment: Grade 10A.','changed_by'=>$actor->id]);
                $record->grade_id=$target->id;$record->save();
                StudentEnrollmentHistory::create([...$record->only($fields),'enrollment_id'=>$record->id,
                    'action_type'=>'historical_correction','effective_on'=>now('Asia/Phnom_Penh')->toDateString(),
                    'reason'=>'Correct historical data-entry error: Grade 10A to Grade 1A',
                    'notes'=>'Student 2215259, BKK, 2022-2023: corrected 10A to 1A. Before: '.json_encode($before,JSON_THROW_ON_ERROR).'. After: '.json_encode($record->only($fields),JSON_THROW_ON_ERROR),
                    'changed_by'=>$actor->id]);
                $this->info('Corrected to Grade 1A. Activity history saved. Other enrollments were not changed.');
            });
            return self::SUCCESS;
        }catch(\Throwable $error){$this->error($error->getMessage());return self::FAILURE;}
    }

    private function unique($records,string $description)
    {
        if($records->count()!==1)throw new RuntimeException('Expected exactly one '.$description.'; found '.$records->count().'. No changes made.');
        return $records->first();
    }
}
