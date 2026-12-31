<?php
namespace App\Services;

use App\Models\{StudentSupportCase,StudentSupportEncounter,SchoolInfo,Student,GepStudent};
use App\Support\StudentSupportPermissions as Access;
use Illuminate\Http\Request;

class StudentDisciplineReport
{
    public function build(Request $r,?array $campusIds=null): array
    {
        $program=app(StudentSupport::class)->program($r);$d=$r->validate(['from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from','case_type'=>'nullable|in:discipline,counselling,all','campus_id'=>['nullable',fn($attribute,$value,$fail)=>$value!=='all'&&(!ctype_digit((string)$value)||(int)$value<1)?$fail('Select a valid campus.'):null]]);
        $permitted=Access::campuses($r->user(),'reports');abort_unless($permitted,403);
        $campusIds??=$r->filled('campus_id')&&$r->input('campus_id')!=='all'?[$r->integer('campus_id')]:$permitted;
        abort_if(array_diff($campusIds,$permitted),403);
        if($r->filled('academic_year_id')){
            $year=$r->integer('academic_year_id');
            if($program==='gep'){$label=\App\Models\GepAcademicYear::whereKey($year)->value('academic_year');$year=$label?\App\Models\AcademicYear::regular()->where('academic_year',$label)->value('id'):null;}
            $campusIds=SchoolInfo::whereIn('id',$campusIds)->operatingInYear($year?(int)$year:null)->pluck('id')->map(fn($id)=>(int)$id)->all();
        }
        $from=$d['from']??now(StudentSupport::TIMEZONE)->startOfMonth()->toDateString();$to=$d['to']??now(StudentSupport::TIMEZONE)->toDateString();
        abort_if($from>$to,422,'The end date must be on or after the start date.');$type=$d['case_type']??'discipline';
        $caseQuery=StudentSupportCase::where('program',$program)->whereIn('campus_id',$campusIds)->when($type!=='all',fn($q)=>$q->where('kind',$type));
        app(StudentSupport::class)->filterAcademicYear($caseQuery,$r,$program);
        $cases=$caseQuery->get(['id','campus_id','student_key','student_gender'])->keyBy('id');
        $encounters=StudentSupportEncounter::whereIn('case_id',$cases->keys())->where('status','!=','cancelled')
            ->where(fn($q)=>$q->where(fn($m)=>$m->whereDate('met_on','>=',$from)->whereDate('met_on','<=',$to))
                ->orWhere(fn($a)=>$a->where('status','applied')->whereDate('applied_on','>=',$from)->whereDate('applied_on','<=',$to)))->get();
        $codes=app(StudentDiscipline::class)->options($program)->where('kind','consequence')->values();
        $legacy=$cases->filter(fn($c)=>blank($c->student_gender))->pluck('student_key')->unique();
        $genderLookup=$program==='wis'?Student::whereIn('id',$legacy)->pluck('gender','id'):GepStudent::whereIn('id',$legacy)->get(['id','profile'])->mapWithKeys(fn($s)=>[$s->id=>$s->profile['gender']??'']);
        $rows=SchoolInfo::whereIn('id',$campusIds)->orderBy('campus_name_en')->get()->map(function($campus)use($cases,$encounters,$codes,$genderLookup,$from,$to){
            $campusCases=$cases->where('campus_id',$campus->id);$meetings=$encounters->whereIn('case_id',$campusCases->keys());
            $handled=$campusCases->whereIn('id',$meetings->pluck('case_id'));$students=$handled->unique('student_key');
            $gender=fn($c)=>strtolower(trim($c->student_gender?:($genderLookup[$c->student_key]??'')));
            $male=$students->filter(fn($c)=>in_array($gender($c),['male','m'],true))->count();$female=$students->filter(fn($c)=>in_array($gender($c),['female','f'],true))->count();
            $consequences=[];foreach($codes as $code)$consequences[$code->code]=$meetings->filter(fn($m)=>$m->consequence_id===$code->id&&$m->status==='applied'&&$m->applied_on->toDateString()>=$from&&$m->applied_on->toDateString()<=$to)->count();
            return ['campus'=>$campus->campus_name_en,'cases'=>$handled->count(),'male'=>$male,'female'=>$female,'students'=>$students->count(),'unknown'=>$students->count()-$male-$female,'consequences'=>$consequences,'remarks'=>''];
        });
        $year=$r->filled('academic_year_id')?($program==='wis'?\App\Models\AcademicYear::find($r->integer('academic_year_id')):\App\Models\GepAcademicYear::find($r->integer('academic_year_id'))):null;
        return ['program'=>$program,'campus_ids'=>$campusIds,'from'=>$from,'to'=>$to,'case_type'=>$type,'academic_year_id'=>$r->input('academic_year_id'),'academic_year_label'=>$year?->academic_year??'All academic years','codes'=>$codes,'rows'=>$rows,
            'totals'=>collect(['cases','male','female','students','unknown'])->mapWithKeys(fn($key)=>[$key=>$rows->sum($key)])->all(),
            'note'=>'Cases are counted once when a meeting or applied consequence falls in the range. Students are unique per campus; campus totals may count a transferred student more than once. Only applied consequences are counted. Confidential notes are excluded.'];
    }
}
