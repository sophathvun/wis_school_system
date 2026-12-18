<?php

namespace App\Services;

use App\Models\StudentEnrollment;
use App\Support\G12NationalExamPermissions as Access;
use Illuminate\Http\Request;

class G12ExamLanguageChoices
{
    public static function currentAddress(\App\Models\Student $student): string
    {
        if(filled($student->current_address_kh))return trim($student->current_address_kh);
        $parts=[$student->address_house_no_kh,$student->address_street_kh];
        foreach(['village','commune','district','province'] as $level)$parts[]=$student->getAttribute('address_'.$level.'_kh')?:$student->{'address'.ucfirst($level)}?->getAttribute($level.'_name_kh');
        return implode(' ',array_filter($parts,fn($value)=>filled($value)));
    }
    public static function groupLabel(StudentEnrollment $enrollment): string
    {
        return trim((string)($enrollment->session?->session_short_name ?: $enrollment->schoolGroup?->group_name));
    }

    public static function groupKey(StudentEnrollment $enrollment): string
    {
        return filled($enrollment->session?->session_short_name)?'session:'.$enrollment->session_id:($enrollment->group_id?'group:'.$enrollment->group_id:'');
    }

    public static function matchesGroup(StudentEnrollment $enrollment,string $value): bool
    {
        return self::groupKey($enrollment)===(ctype_digit($value)?'group:'.$value:$value);
    }
    public static function classLabel(?string $name): string
    {
        $name=ltrim(trim((string)$name),'-');
        return str_starts_with($name,'12')?$name:'12'.$name;
    }
    public function base(Request $request,string $action='exam-language')
    {
        $campuses=in_array($action,['exam-language-edit','exam-language-g9-edit'],true)
            ?Access::campusIds($request->user(),$action)
            :Access::reportCampuses($request->user(),'exam-language');
        abort_unless($campuses,403);
        return StudentEnrollment::query()->whereIn('campus_id',$campuses)
            ->where('status',1)->whereIn('enrollment_status',['active','completed'])
            ->whereHas('student',fn($q)=>$q->where('status',1))
            ->whereHas('academicYear',fn($q)=>$q->regular())
            ->whereHas('grade',fn($q)=>$q->whereRaw("UPPER(TRIM(REPLACE(COALESCE(NULLIF(TRIM(grade_short_name), ''), grade), '-', ''))) IN (?, ?)",['12','G12']));
    }

    public function rows(Request $request,string $action='exam-language')
    {
        $query=$this->base($request,$action)->where('academic_year_id',$request->integer('academic_year_id'));
        \App\Support\CampusAcademicYear::apply($query,$request->integer('academic_year_id'),'tb_student_enrollment.campus_id');
        foreach(['campus_id','class_id','student_id'] as $filter)if($request->filled($filter))$query->where($filter,$request->integer($filter));
        if($request->filled('exam_language')){
            $selected=\App\Models\G12ExamLanguageSelection::where('academic_year_id',$request->integer('academic_year_id'));
            if($request->input('exam_language')==='unselected')$query->whereNotIn('student_id',$selected->select('student_id'));
            else $query->whereIn('student_id',$selected->where('exam_language',$request->input('exam_language'))->select('student_id'));
        }
        if($request->filled('exam_stream'))$query->whereIn('student_id',\App\Models\G12ExamLanguageSelection::where('academic_year_id',$request->integer('academic_year_id'))->where('exam_stream',$request->input('exam_stream'))->select('student_id'));
        if($search=trim((string)$request->input('search'))) $query->whereHas('student',fn($q)=>$q->where(fn($q)=>$q->where('student_id','like','%'.$search.'%')->orWhere('full_name_kh','like','%'.$search.'%')->orWhere('full_name_en','like','%'.$search.'%')));
        // One current placement per student, even when duplicate enrollment rows exist.
        return $query->with(['student','campus','grade','schoolClass','schoolGroup','session','academicYear'])->orderByDesc('id')->get()->unique('student_id')
            ->filter(fn($e)=>!$request->filled('group_id')||self::matchesGroup($e,(string)$request->input('group_id')))
            ->sortBy(fn($e)=>mb_strtolower(($e->campus?->campus_name_en??'').'|'.($e->schoolClass?->class_name??'').'|'.($e->student?->full_name_kh?:$e->student?->full_name_en)))->values();
    }

}
