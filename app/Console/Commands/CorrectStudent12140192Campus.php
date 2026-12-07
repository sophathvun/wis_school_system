<?php

namespace App\Console\Commands;

use App\Models\{AcademicYear,SchoolInfo,Student,StudentEnrollment,StudentEnrollmentHistory,User};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CorrectStudent12140192Campus extends Command
{
    protected $signature='students:correct-12140192-campus {--apply : Apply the verified correction} {--by= : Email of the user responsible for the correction}';
    protected $description='Preview or correct student 12140192, 2022-2023 campus SUN to STD with audit history';

    public function handle(): int
    {
        try{
            DB::transaction(function(){
                $student=$this->unique(Student::where('student_id','12140192')->lockForUpdate()->get(),'student 12140192');
                $year=$this->unique(AcademicYear::where('academic_year','2022-2023')->get(),'academic year 2022-2023');
                $source=$this->unique(SchoolInfo::where('campus_name_en','SUN')->get(),'SUN campus');
                $target=$this->unique(SchoolInfo::where('campus_name_en','STD')->get(),'STD campus');
                $record=$this->unique(StudentEnrollment::where('student_id',$student->id)->where('academic_year_id',$year->id)->lockForUpdate()->get(),'target historical enrollment');
                if((int)$record->campus_id===(int)$target->id){$this->info('Already corrected: 12140192 | 2022-2023 | STD. No changes made.');return;}
                if((int)$record->campus_id!==(int)$source->id || $record->enrollment_status!=='completed')
                    throw new RuntimeException('Expected a completed SUN enrollment. No changes made.');
                if($record->group_id!==null)throw new RuntimeException('This enrollment has a campus-specific group. Review before correcting. No changes made.');
                $this->line('Student: 12140192 | Year: 2022-2023 | Completed | Campus: SUN -> STD');
                if(!$this->option('apply')){$this->info('Preview only. Add --apply --by="your-login-email" to apply.');return;}
                if(blank($this->option('by')))throw new RuntimeException('--by must identify the responsible user by login email. No changes made.');
                $actor=$this->unique(User::where('email',$this->option('by'))->get(),'responsible user');
                $fields=['student_id','campus_id','academic_year_id','grade_id','class_id','academic_track_id','session_id','enrollment_status','student_type'];
                $before=$record->only($fields);
                if(!$record->history()->exists())StudentEnrollmentHistory::create([...$before,'enrollment_id'=>$record->id,
                    'action_type'=>'historical_original','effective_on'=>$record->enrolled_on?->toDateString(),
                    'reason'=>'Original assignment before historical correction','notes'=>'Original imported campus: SUN.','changed_by'=>$actor->id]);
                $record->campus_id=$target->id;$record->save();
                StudentEnrollmentHistory::create([...$record->only($fields),'enrollment_id'=>$record->id,
                    'action_type'=>'historical_correction','effective_on'=>now('Asia/Phnom_Penh')->toDateString(),
                    'reason'=>'Correct historical data-entry error: campus SUN to STD',
                    'notes'=>'Student 12140192, 2022-2023: corrected campus SUN to STD. Before: '.json_encode($before,JSON_THROW_ON_ERROR).'. After: '.json_encode($record->only($fields),JSON_THROW_ON_ERROR),
                    'changed_by'=>$actor->id]);
                $this->info('Campus corrected to STD. Activity history saved. Other enrollment fields and years were not changed.');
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
