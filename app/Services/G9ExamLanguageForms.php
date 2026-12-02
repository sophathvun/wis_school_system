<?php

namespace App\Services;

use App\Models\{BrandingSetting,StudentEnrollment};
use App\Support\{G9CandidateReport,G9NationalExamPermissions as Access};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class G9ExamLanguageForms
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
        return str_starts_with($name,'9')?$name:'9'.$name;
    }
    public function base(Request $request,string $action='exam-language')
    {
        $campuses=$action==='exam-language-edit'
            ?Access::campusIds($request->user(),$action)
            :Access::reportCampuses($request->user(),'exam-language');
        abort_unless($campuses,403);
        return StudentEnrollment::query()->whereIn('campus_id',$campuses)
            ->where('status',1)->whereIn('enrollment_status',['active','completed'])
            ->whereHas('student',fn($q)=>$q->where('status',1))
            ->whereHas('academicYear',fn($q)=>$q->regular())
            ->whereHas('grade',fn($q)=>$q->whereRaw("UPPER(TRIM(REPLACE(COALESCE(NULLIF(TRIM(grade_short_name), ''), grade), '-', ''))) IN (?, ?)",['9','G9']));
    }

    public function rows(Request $request,string $action='exam-language')
    {
        $query=$this->base($request,$action)->where('academic_year_id',$request->integer('academic_year_id'));
        \App\Support\CampusAcademicYear::apply($query,$request->integer('academic_year_id'),'tb_student_enrollment.campus_id');
        foreach(['campus_id','class_id','student_id'] as $filter)if($request->filled($filter))$query->where($filter,$request->integer($filter));
        if($request->filled('exam_language')){
            $selected=\App\Models\G9ExamLanguageSelection::where('academic_year_id',$request->integer('academic_year_id'));
            if($request->input('exam_language')==='unselected')$query->whereNotIn('student_id',$selected->select('student_id'));
            else $query->whereIn('student_id',$selected->where('exam_language',$request->input('exam_language'))->select('student_id'));
        }
        if($search=trim((string)$request->input('search'))) $query->whereHas('student',fn($q)=>$q->where(fn($q)=>$q->where('student_id','like','%'.$search.'%')->orWhere('full_name_kh','like','%'.$search.'%')->orWhere('full_name_en','like','%'.$search.'%')));
        // One current placement per student, even when duplicate enrollment rows exist.
        return $query->with(['student','campus','grade','schoolClass','schoolGroup','session','academicYear'])->orderByDesc('id')->get()->unique('student_id')
            ->filter(fn($e)=>!$request->filled('group_id')||self::matchesGroup($e,(string)$request->input('group_id')))
            ->sortBy(fn($e)=>mb_strtolower(($e->campus?->campus_name_en??'').'|'.($e->schoolClass?->class_name??'').'|'.($e->student?->full_name_kh?:$e->student?->full_name_en)))->values();
    }

    public function logo(): ?string
    {
        $path=BrandingSetting::query()->first()?->report_logo_1_path;
        if(!$path)return null;
        $disk=Storage::disk('public');$root=realpath($disk->path(''));$file=realpath($disk->path($path));
        if(!$root||!$file||!str_starts_with(strtolower($file),strtolower($root.DIRECTORY_SEPARATOR))||!is_file($file))return null;
        $mime=mime_content_type($file);if(!in_array($mime,['image/png','image/jpeg','image/webp'],true))return null;
        return 'data:'.$mime.';base64,'.base64_encode(file_get_contents($file));
    }

    public function form(StudentEnrollment $enrollment): array
    {
        $student=$enrollment->student;
        $student->loadMissing(['nationalityCountry','familyMembers.occupationRecord','addressVillage','addressCommune','addressDistrict','addressProvince','birthVillage','birthCommune','birthDistrict','birthProvince']);
        $parent=fn($type)=>ExamLanguageFamilyMembers::parent($student,$type);
        $father=$parent('father');$mother=$parent('mother');
        $occupation=fn($member)=>$member?->occupationRecord?->occupation_name_kh?:$member?->occupation_kh?:$member?->occupationRecord?->occupation_name_en?:$member?->occupation_en?:$member?->occupation;
        $address=fn($level)=>(string)($student->getAttribute('address_'.$level.'_kh')?:$student->{'address'.ucfirst($level)}?->getAttribute($level.'_name_kh')?:'');
        return [
            'nationality'=>$student->nationalityCountry?->nationality_name_kh ?: $student->nationalityCountry?->country_name_kh ?: $student->nationalityCountry?->nationality_name_en ?: $student->nationalityCountry?->country_name_en ?: '',
            'name_kh'=>$student->full_name_kh,'name_en'=>$student->full_name_en,'student_code'=>$student->student_id,
            'dob'=>$student->date_of_birth?G9CandidateReport::khmerDate($student->date_of_birth->format('Y-m-d')):'',
            'gender'=>$student->gender,'birthplace'=>implode(' ',array_filter(array_map(fn($level)=>$student->getAttribute('birth_'.$level.'_kh')?:$student->{'birth'.ucfirst($level)}?->getAttribute($level.'_name_kh'),['village','commune','district','province']))),
            'grade'=>self::classLabel($enrollment->schoolClass?->class_name),'campus'=>$enrollment->campus?->campus_name_en,
            'house'=>$student->address_house_no_kh?:$student->address_house_no_en,'street'=>$student->address_street_kh?:$student->address_street_en,
            'village'=>$address('village'),'commune'=>$address('commune'),'district'=>$address('district'),'province'=>$address('province'),
            'father'=>$father?->full_name_kh?:$father?->full_name_en,'mother'=>$mother?->full_name_kh?:$mother?->full_name_en,
            'father_occupation'=>$occupation($father),
            'mother_occupation'=>$occupation($mother),
            'phone'=>$mother?->phone?:$father?->phone?:$student->home_phone,
        ];
    }
}
