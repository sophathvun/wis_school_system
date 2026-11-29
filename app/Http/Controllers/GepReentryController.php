<?php

namespace App\Http\Controllers;

use App\Models\{GepEnrollment,GepStudent,GepTermAssignment,GepLevel,GepClass,GepClassType,GepGroup};
use App\Services\GepReentryCandidates;
use App\Support\GepReentryPermissions as Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GepReentryController
{
    public function index(Request $request)
    {
        abort_unless(Access::allows($request->user()),403);
        $filters=$request->validate(['target_term'=>['nullable','integer'],'campus_id'=>['nullable','integer'],'search'=>['nullable','string','max:100']]);
        $sizes=$request->validate(['perPage'=>['nullable',\Illuminate\Validation\Rule::in(['all',15,25,50,75,100])],'historyPerPage'=>['nullable',\Illuminate\Validation\Rule::in(['all',15,25,50,75,100])]]);
        $pageSize=$sizes['perPage']??15;$historyPageSize=$sizes['historyPerPage']??15;
        $service=app(GepReentryCandidates::class);
        $terms=$service->terms()->filter(fn($term)=>in_array($term->lifecycle_status,['started','pending'],true)&&$term->academicYear->status&&$term->term->status)->reverse()->values();
        $target=$request->filled('target_term')?$terms->firstWhere('id',(int)$filters['target_term']):($terms->firstWhere('lifecycle_status','started')??$terms->first());
        if($request->filled('target_term') && !$target)throw ValidationException::withMessages(['target_term'=>'Choose an enabled, open return term.']);
        $filters['target_term']=$target?->id;
        $campuses=Access::campuses($request->user());$targetCampuses=Access::campuses($request->user(),'reenter');
        if(!empty($filters['campus_id']))abort_unless($campuses->contains('id',(int)$filters['campus_id']),403);
        $query=$service->query($target)->whereIn('campus_id',$campuses->pluck('id'))
            ->when($filters['campus_id']??null,fn($q,$id)=>$q->where('campus_id',$id));
        $candidates=(clone $query)->with(['gepStudent','termAssignment.academicYear','termAssignment.term','campus','level','schoolClass','classType','group'])->orderByDesc('id')->get();
        $records=$candidates->filter(function($row)use($filters){
            $search=mb_strtolower(trim($filters['search']??''));
            return $search==='' || str_contains(mb_strtolower(implode(' ',[$row->gepStudent->student_identifier,$row->gepStudent->profile['full_name_en']??'',$row->gepStudent->profile['full_name_kh']??''])),$search);
        });
        $perPage=$pageSize==='all'?max(1,$records->count()):(int)$pageSize;
        $page=min(max(1,$request->integer('page',1)),max(1,(int)ceil($records->count()/$perPage)));
        $records=new \Illuminate\Pagination\LengthAwarePaginator($records->forPage($page,$perPage)->values(),$records->count(),$perPage,$page,['path'=>$request->url(),'query'=>$request->query()]);
        $historyQuery=DB::table('tb_gep_enrollment_history as h')->where('h.action','reentered')
            ->whereIn('h.before_values->campus_id',$campuses->pluck('id'))->whereIn('h.after_values->campus_id',$campuses->pluck('id'))
            ->when($target,fn($q)=>$q->where('h.after_values->term_assignment_id',$target->id))
            ->when($filters['campus_id']??null,fn($q,$id)=>$q->where('h.after_values->campus_id',$id))
            ->leftJoin('users as u','u.id','=','h.changed_by')->orderByDesc('h.id');
        $historyTotal=(clone $historyQuery)->count();
        $historyPerPage=$historyPageSize==='all'?max(1,$historyTotal):(int)$historyPageSize;
        $historyPage=min(max(1,$request->integer('history_page',1)),max(1,(int)ceil($historyTotal/$historyPerPage)));
        $history=$historyQuery->paginate($historyPerPage,['h.*','u.name as recorded_by'],'history_page',$historyPage)->withQueryString();
        $searchStudents=$candidates->map(fn($row)=>[
            'id'=>$row->id,'identifier'=>$row->gepStudent->student_identifier,
            'name'=>$row->gepStudent->profile['full_name_en']??'Student','khmer'=>$row->gepStudent->profile['full_name_kh']??'',
            'photo'=>$row->gepStudent->photo_url,'return_type'=>$row->enrollment_status==='withdrawn'?'Withdrawn':'Study gap',
            'detail'=>implode(' / ',[$row->termAssignment->academicYear->academic_year,$row->termAssignment->term->term_name,$row->campus->campus_name_en,$row->level->level_name,$row->schoolClass->class_name,$row->classType->type_name,$row->group->session_name]),
            'can_reenter'=>$targetCampuses->contains('id',$row->campus_id),
        ])->values();
        return view('gep.reentries',[
            'pageSize'=>$pageSize,'historyPageSize'=>$historyPageSize,
            'searchStudents'=>$searchStudents,
            'filters'=>$filters,'terms'=>$terms,'campuses'=>$campuses,'targetCampuses'=>$targetCampuses,'candidates'=>$candidates,'records'=>$records,'history'=>$history,
            'levels'=>GepLevel::where('status',1)->orderBy('sort_order')->get(),'classes'=>GepClass::where('status',1)->orderBy('sort_order')->get(),
            'types'=>GepClassType::where('status',1)->orderBy('sort_order')->get(),'groups'=>GepGroup::where('status',1)->orderBy('sort_order')->get(),
            'actionCampuses'=>$targetCampuses->pluck('id'),'canReenter'=>$targetCampuses->isNotEmpty(),
        ]);
    }

    private function snapshot(GepEnrollment $row): array
    {
        $row->load(['gepStudent','termAssignment.academicYear','termAssignment.term','campus','level','schoolClass','classType','group']);
        return [...$row->getAttributes(),'student_identifier'=>$row->gepStudent->student_identifier,'student_name'=>$row->gepStudent->profile['full_name_en']??'',
            'display'=>['term'=>$row->termAssignment->academicYear->academic_year.' / '.$row->termAssignment->term->term_name,
                'campus'=>$row->campus->campus_name_en,'level'=>$row->level->level_name,'class'=>$row->schoolClass->class_name,'class_type'=>$row->classType->type_name,'group'=>$row->group->session_name]];
    }

    public function store(Request $request)
    {
        abort_unless(Access::allows($request->user(),'reenter'),403);
        $data=$request->validate([
            'source_enrollment_id'=>['required','integer'],'version'=>['required','string','size:64'],
            'term_assignment_id'=>['required','integer'],'campus_id'=>['required','integer'],'level_id'=>['required','integer'],
            'class_id'=>['required','integer'],'class_type_id'=>['required','integer'],'group_id'=>['required','integer'],
            'enrolled_on'=>['required','date_format:Y-m-d'],'notes'=>['nullable','string','max:2000'],
        ]);
        abort_unless(Access::allows($request->user(),'reenter',(int)$data['campus_id']),403);
        $result=DB::transaction(function()use($request,$data){
            $fail=fn($message)=>throw ValidationException::withMessages(['reentry'=>$message]);
            // Match the locking order of promotion and withdrawal: term, student, enrollment.
            GepTermAssignment::orderBy('id')->lockForUpdate()->get();
            $target=GepTermAssignment::with(['academicYear','term'])->find($data['term_assignment_id']);
            if(!$target || !in_array($target->lifecycle_status,['started','pending'],true)||!$target->academicYear->status||!$target->term->status)$fail('Choose an enabled, open return term.');
            $source=GepEnrollment::find($data['source_enrollment_id']);
            if(!$source)$fail('The previous enrollment no longer exists. Refresh the list.');
            GepStudent::whereKey($source->gep_student_id)->lockForUpdate()->firstOrFail();
            $source=GepEnrollment::whereKey($source->id)->lockForUpdate()->first();
            if(!$source)$fail('The previous enrollment no longer exists. Refresh the list.');
            abort_unless(Access::allows($request->user(),'reenter',(int)$source->campus_id),403);
            if(!hash_equals(hash('sha256',json_encode($source->getAttributes())),$data['version']))$fail('The previous enrollment changed. Refresh the list before confirming.');
            if(!app(GepReentryCandidates::class)->query($target)->whereKey($source->id)->exists())$fail('This student is no longer eligible for this return term. Review their latest enrollment.');
            if(GepEnrollment::where('gep_student_id',$source->gep_student_id)->where('term_assignment_id',$target->id)->where('id','!=',$source->id)->exists())$fail('This student already has an enrollment in the return term.');
            $ended=$source->enrollment_status==='completed' && $source->termAssignment->end_date
                ? \Carbon\Carbon::parse($source->termAssignment->end_date) : ($source->withdrawn_on??$source->enrolled_on);
            if($ended && $data['enrolled_on']<$ended->format('Y-m-d'))$fail('The re-entry date cannot be before the previous enrollment ended.');
            foreach(['level_id'=>GepLevel::class,'class_id'=>GepClass::class,'class_type_id'=>GepClassType::class,'group_id'=>GepGroup::class] as $key=>$model)
                if(!$model::whereKey($data[$key])->where('status',1)->exists())$fail('Choose enabled enrollment settings.');
            $before=$this->snapshot($source);
            // A same-term return gets its own record; retain the withdrawn record and its audit trail.
            if((int)$source->term_assignment_id===(int)$target->id){$source->active_slot=null;$source->updated_by=$request->user()->id;$source->save();}
            $new=GepEnrollment::create([...collect($data)->only(['term_assignment_id','campus_id','level_id','class_id','class_type_id','group_id','enrolled_on','notes'])->all(),
                'gep_student_id'=>$source->gep_student_id,'student_type'=>'old','enrollment_status'=>$target->lifecycle_status==='started'?'active':'pending',
                'active_slot'=>1,'created_by'=>$request->user()->id,'updated_by'=>$request->user()->id]);
            $after=[...$this->snapshot($new),'source_enrollment_id'=>$source->id,'return_reason'=>$source->enrollment_status==='withdrawn'?'Returned after withdrawal':'Returned after a study gap'];
            DB::table('tb_gep_enrollment_history')->insert(['enrollment_id'=>$new->id,'action'=>'reentered','before_values'=>json_encode($before,JSON_THROW_ON_ERROR),
                'after_values'=>json_encode($after,JSON_THROW_ON_ERROR),'changed_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            return $new;
        });
        return redirect()->route('gep.students.section',['studentSection'=>'reentry','target_term'=>$result->term_assignment_id])->with('reentry_success','Student re-entered successfully. The enrollment is '.ucfirst($result->enrollment_status).'.');
    }
}
