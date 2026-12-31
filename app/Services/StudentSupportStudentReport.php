<?php
namespace App\Services;

use App\Models\{StudentEnrollment,GepEnrollment};
use Illuminate\Http\Request;

class StudentSupportStudentReport
{
    public function filters(Request $r,string $program,array $campusIds): array
    {
        $r->validate(['report_grade'=>'nullable|string|max:40','report_student_id'=>'nullable|integer|min:1','report_search'=>'nullable|string|max:100','student_q'=>'nullable|string|max:100']);
        $wis=$program==='wis';
        $scope=$wis?StudentEnrollment::query():GepEnrollment::withTrashed();
        $scope->whereIn('campus_id',$campusIds);
        if($r->filled('academic_year_id')){
            if($wis)$scope->where('academic_year_id',$r->integer('academic_year_id'));
            else $scope->whereHas('termAssignment',fn($q)=>$q->where('academic_year_id',$r->integer('academic_year_id')));
        }
        $placements=(clone $scope)->select($wis?['grade_id','class_id']:['level_id'])->distinct()->with($wis?['grade','schoolClass']:['level'])->get();
        $grades=$placements->map(fn($e)=>['id'=>$wis?$e->grade_id.':'.$e->class_id:(string)$e->level_id,'label'=>$this->grade($e,$wis)])->filter(fn($grade)=>filled($grade['label']))->unique('id')->sortBy('label',SORT_NATURAL|SORT_FLAG_CASE)->values();
        $grade=(string)$r->input('report_grade','');
        if($grade!==''){
            abort_unless($grades->contains('id',$grade),422,'Select a grade in the selected academic year and campus.');
            if($wis){[$gradeId,$classId]=explode(':',$grade);$scope->where('grade_id',(int)$gradeId)->where('class_id',(int)$classId);}
            else $scope->where('level_id',(int)$grade);
        }
        $relations=$wis?['student','academicYear','campus','grade','schoolClass','session','schoolGroup']:['gepStudent.student','termAssignment.academicYear','campus','level','schoolClass','group'];
        $selected=null;
        if($r->filled('report_student_id')){
            $enrollment=(clone $scope)->with($relations)->findOrFail($r->integer('report_student_id'));
            $selected=$this->student($enrollment,$wis);
        }
        $search=function($query,string $term)use($wis){
            if($term==='')return;
            $like='%'.str_replace(['\\','%','_'],['\\\\','\\%','\\_'],$term).'%';
            $query->whereHas($wis?'student':'gepStudent',function($student)use($wis,$like){
                $student->where(function($names)use($wis,$like){
                    if($wis)$names->where('student_id','like',$like)->orWhere('full_name_kh','like',$like)->orWhere('full_name_en','like',$like);
                    else $names->where('student_identifier','like',$like)->orWhere('profile->full_name_kh','like',$like)->orWhere('profile->full_name_en','like',$like)->orWhereHas('student',fn($linked)=>$linked->where('student_id','like',$like)->orWhere('full_name_kh','like',$like)->orWhere('full_name_en','like',$like));
                });
            });
        };
        $search($scope,trim((string)$r->input('report_search','')));
        $options=(clone $scope);$search($options,trim((string)$r->input('student_q','')));
        $students=$options->with($relations)->orderByDesc($wis?'academic_year_id':'id')->orderBy($wis?'student_id':'gep_student_id')->orderByDesc('id')->limit(50)->get()->map(fn($e)=>$this->student($e,$wis))->values();
        if($selected&&!$students->contains('id',$selected['id']))$students->prepend($selected);
        $caseScope=clone $scope;if($selected)$caseScope->whereKey($selected['id']);
        return ['grades'=>$grades,'students'=>$students,'selected'=>$selected,'scope'=>$caseScope,'student_key_column'=>$wis?'student_id':'gep_student_id'];
    }

    private function grade($enrollment,bool $wis): string
    {
        $grade=$wis?preg_replace('/^(?:Grade\s*|G(?=\d))/i','',trim($enrollment->grade?->grade_short_name?:$enrollment->grade?->grade??'')):($enrollment->level?->level_name??'');
        $class=trim($enrollment->schoolClass?->class_name??'');
        if(!$wis&&$class!==''&&str_ends_with(mb_strtolower($grade),mb_strtolower($class)))return $grade;
        return preg_match('/^\d/',$class)?$class:$grade.$class;
    }

    private function student($enrollment,bool $wis): array
    {
        $student=$wis?$enrollment->student:$enrollment->gepStudent;
        $profile=$wis?[]:($student?->profile??[]);$linked=$wis?$student:$student?->student;
        $code=$wis?$student?->student_id:($student?->student_identifier?:$linked?->student_id);
        $kh=$wis?$student?->full_name_kh:($profile['full_name_kh']??$linked?->full_name_kh);
        $en=$wis?$student?->full_name_en:($profile['full_name_en']??$linked?->full_name_en);
        $year=$wis?$enrollment->academicYear?->academic_year:$enrollment->termAssignment?->academicYear?->academic_year;
        $group=$wis?($enrollment->session?->session_short_name?:$enrollment->schoolGroup?->group_name):($enrollment->group?->group_code?:$enrollment->group?->session_name);
        $photo=$student?->photo_path?:$linked?->photo_path;
        $placement=implode(' - ',array_filter([$enrollment->campus?->campus_name_en,$this->grade($enrollment,$wis),$group]));
        return ['id'=>$enrollment->id,'student_key'=>$wis?$enrollment->student_id:$enrollment->gep_student_id,'student_id'=>$code,'name_kh'=>$kh,'name_en'=>$en,'academic_year'=>$year,'placement'=>$placement,'photo_url'=>$wis?$student?->photo_url:($photo?asset('storage/'.$photo):null),
            'label'=>implode(' | ',array_filter([$code,$kh,$en,$year,$placement]))];
    }
}
