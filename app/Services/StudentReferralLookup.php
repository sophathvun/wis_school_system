<?php

namespace App\Services;

use App\Models\{AcademicYear,GepAcademicYear,StudentEnrollment,GepEnrollment,SchoolInfo};
use App\Support\{StudentSupportPermissions as Access,CampusAcademicYear};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class StudentReferralLookup
{
    public function detail(Request $r): array
    {
        $program=app(StudentSupport::class)->program($r);$r->validate(['campus_id'=>'required|integer','enrollment_id'=>'required|integer']);
        $campus=$r->integer('campus_id');abort_unless(Access::allows($r->user(),'refer',$campus),403);
        $info=app(StudentSupport::class)->enrollment($program,$r->integer('enrollment_id'),$campus);
        $e=$program==='wis'?StudentEnrollment::with(['student','campus','session','schoolGroup'])->findOrFail($r->integer('enrollment_id')):GepEnrollment::with(['gepStudent.student','campus','group'])->findOrFail($r->integer('enrollment_id'));
        $parents=[];
        foreach(['mother','father'] as $role){
            $parent=$program==='wis'?ExamLanguageFamilyMembers::parent($e->student,$role):null;
            $p=$program==='gep'?($e->gepStudent->familyInformation()[$role]??[]):[];
            $parents[$role]=['name_kh'=>$parent?->full_name_kh??$p['name_kh']??'','name_en'=>$parent?->full_name_en??$p['name_en']??$p['name']??'',
                'occupation'=>$parent?->occupationRecord?->occupation_name_en?:($parent?->occupation_en?:$parent?->occupation_kh?:$parent?->occupation??$p['occupation']??''),'phone'=>$parent?->phone??$p['phone']??''];
        }
        $info['campus']=$e->campus?->campus_name_en;
        $info['group']=$program==='wis'?($e->session?->session_short_name?:$e->schoolGroup?->group_name):($e->group?->group_code?:$e->group?->session_name);
        $info['photo_url']=$program==='wis'?$e->student?->photo_url:($info['student_photo']?asset('storage/'.$info['student_photo']):null);
        return ['student'=>$info,'parents'=>$parents];
    }
    public function load(Request $r): array
    {
        $program=app(StudentSupport::class)->program($r);
        $ids=Access::campuses($r->user(),'refer');abort_unless($ids,403);
        $r->validate(['academic_year_id'=>'nullable|integer|min:1','campus_id'=>'nullable|integer|min:1','grade_id'=>['nullable','regex:/^\d+(?::\d+)?$/'],'group_filter'=>'nullable|string|max:40','q'=>'nullable|string|max:100']);
        $model=$program==='wis'?new AcademicYear:new GepAcademicYear;
        $years=$model->newQuery()->when($program==='wis',fn($q)=>$q->regular())->orderByDesc('academic_year')->get();
        $active=Schema::hasColumn($model->getTable(),'lifecycle_status')?$years->firstWhere('lifecycle_status','started'):null;
        $year=$r->integer('academic_year_id')?:($active?->id??$years->first()?->id);
        abort_unless($years->contains('id',$year),422,'Select an academic year.');
        $query=$program==='wis'
            ?StudentEnrollment::where('status',1)->where('academic_year_id',$year)
            :GepEnrollment::whereHas('termAssignment',fn($q)=>$q->where('academic_year_id',$year));
        $query->whereIn('campus_id',$ids)->whereIn('enrollment_status',['active','completed']);
        if($program==='wis')CampusAcademicYear::apply($query,$year,'tb_student_enrollment.campus_id');
        $campuses=SchoolInfo::whereIn('id',(clone $query)->select('campus_id'))->orderBy('campus_name_en')->get();
        $campus=$r->integer('campus_id');
        abort_if($campus&&!in_array($campus,$ids,true),403);
        if(!$campuses->contains('id',$campus))$campus=$campuses->first()?->id;
        $query->where('campus_id',$campus??0);
        $placements=(clone $query)->with($program==='wis'?['grade','session','schoolGroup','schoolClass','student']:['level','group','schoolClass','gepStudent.student','termAssignment.academicYear'])->get();
        $gradeOf=function($e)use($program){
            if($program!=='wis')return $e->level?['id'=>(string)$e->level->id,'label'=>$e->level->level_name]:null;
            if(!$e->grade||!$e->schoolClass)return null;
            $prefix=preg_replace('/^(?:Grade\s*|G(?=\d))/i','',trim($e->grade->grade_short_name?:$e->grade->grade));
            $class=trim($e->schoolClass->class_name);
            return ['id'=>$e->grade_id.':'.$e->class_id,'label'=>preg_match('/^\d/',$class)?$class:$prefix.$class];
        };
        $grades=$placements->map($gradeOf)->filter()->unique('id')->sortBy('label',SORT_NATURAL|SORT_FLAG_CASE)->values();
        $grade=(string)$r->input('grade_id','');if(!$grades->contains('id',$grade))$grade=null;
        if($grade)$placements=$placements->filter(fn($e)=>($gradeOf($e)['id']??null)===$grade);
        $groupOf=fn($e)=>$program==='wis'?($e->session?['id'=>'session:'.$e->session_id,'label'=>$e->session->session_short_name]:($e->schoolGroup?['id'=>'group:'.$e->group_id,'label'=>$e->schoolGroup->group_name]:null)):($e->group?['id'=>'group:'.$e->group_id,'label'=>$e->group->group_code?:$e->group->session_name]:null);
        $groups=$placements->map($groupOf)->filter()->unique('id')->sortBy('label',SORT_NATURAL|SORT_FLAG_CASE)->values();
        $group=$r->input('group_filter');if(!$groups->contains('id',$group))$group=null;
        if($group)$placements=$placements->filter(fn($e)=>($groupOf($e)['id']??null)===$group);
        $term=mb_strtolower(trim($r->input('q','')));
        $students=collect();
        if($term===''||mb_strlen($term)>=2)$students=$placements->filter(function($e)use($term,$program){
            $student=$program==='wis'?$e->student:$e->gepStudent?->student;
            $profile=$program==='gep'?($e->gepStudent?->profile??[]):[];
            foreach([$student?->student_id,$student?->full_name_en,$student?->full_name_kh,$program==='gep'?$e->gepStudent?->student_identifier:null,$profile['full_name_en']??null,$profile['full_name_kh']??null] as $value)if($value!==null&&str_contains(mb_strtolower((string)$value),$term))return true;
            return false;
        })->sortBy(fn($e)=>$program==='wis'?$e->student?->full_name_en:($e->gepStudent?->profile['full_name_en']??''),SORT_NATURAL|SORT_FLAG_CASE)->take(20)->map(function($e)use($program,$campus){
            $student=app(StudentSupport::class)->enrollment($program,$e->id,$campus);
            return ['id'=>$e->id,'photo_url'=>$program==='wis'?$e->student?->photo_url:($student['student_photo']?asset('storage/'.$student['student_photo']):null),'label'=>implode(' | ',array_filter([$student['student_code'],$student['student_name'],$student['student_name_kh']??null,$student['academic_label'],$student['class_label']]))];
        })->values();
        return ['years'=>$years->map(fn($y)=>['id'=>$y->id,'label'=>$y->academic_year])->values(),'campuses'=>$campuses->map(fn($c)=>['id'=>$c->id,'label'=>$c->campus_name_en])->values(),'grades'=>$grades,'groups'=>$groups,'selected'=>['academic_year_id'=>$year,'campus_id'=>$campus,'grade_id'=>$grade,'group_filter'=>$group],'students'=>$students,'staff'=>$campus?app(StudentReferralStaff::class)->options((int)$campus):[]];
    }
}
