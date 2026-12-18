<?php

namespace App\Http\Controllers;

use App\Models\{GepEnrollment,GepStudent,GepTermAssignment,GepLevel,GepClass,GepClassType,GepGroup};
use App\Support\GepWithdrawalPermissions as Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GepWithdrawalController
{
    private function authorize(Request $request): void
    {
        abort_unless(Access::allows($request->user()),403);
    }

    public function index(Request $request)
    {
        $this->authorize($request);
        $filters=$request->validate(['source_term'=>['nullable','integer'],'campus_id'=>['nullable','integer'],'level_id'=>['nullable','integer'],'class_id'=>['nullable','integer'],'group_id'=>['nullable','integer'],'student_ids'=>['nullable','array','max:50'],'student_ids.*'=>['required','integer','distinct']]);
        $historyFilters=$request->validate(['history_term'=>['nullable','integer'],'history_campus'=>['nullable','integer'],'history_level'=>['nullable','integer'],'history_class'=>['nullable','integer'],'history_class_type'=>['nullable','integer'],'history_group'=>['nullable','integer'],'history_student'=>['nullable','integer'],'history_status'=>['nullable',\Illuminate\Validation\Rule::in(['pending','approved','rejected'])]]);
        $campuses=Access::campuses($request->user());
        $terms=GepTermAssignment::with(['academicYear','term'])->get()->sortByDesc(fn($t)=>sprintf('%s-%06d',$t->academicYear->academic_year,$t->sort_order))->values();
        $query=GepEnrollment::with(['gepStudent','level','schoolClass','group','campus'])->whereIn('campus_id',$campuses->pluck('id'))->whereIn('enrollment_status',['active']);
        $query->whereNotIn('id',DB::table('tb_gep_enrollment_history')->where('action','withdrawal_request')->where('after_values->withdrawal_status','pending')->select('enrollment_id'));
        $query->whereHas('termAssignment',fn($q)=>$q->whereIn('lifecycle_status',['pending','started']));
        if(empty($filters['source_term']))$query->whereRaw('1=0');
        else $query->where('term_assignment_id',$filters['source_term']);
        // Source options follow actual enrollments, not unrelated global settings.
        // Resolve parents first so stale child selections never leave an empty, invalid filter chain.
        $sourceOptions=[];$resetChildren=false;
        foreach(['campus_id','level_id','class_id','group_id'] as $field){
            $ids=(clone $query)->distinct()->pluck($field);
            $sourceOptions[$field]=match($field){
                'campus_id'=>$campuses->whereIn('id',$ids)->values(),
                'class_id'=>GepClass::whereIn('id',$ids)->orderBy('sort_order')->orderBy('class_name')->get(),
                'level_id'=>GepLevel::whereIn('id',$ids)->orderBy('sort_order')->orderBy('level_name')->get(),
                'group_id'=>GepGroup::whereIn('id',$ids)->orderBy('sort_order')->orderBy('session_name')->get(),
            };
            if($resetChildren || (!empty($filters[$field]) && !$sourceOptions[$field]->contains('id',(int)$filters[$field]))){
                unset($filters[$field]);$resetChildren=true;
            }
            if(!empty($filters[$field]))$query->where($field,$filters[$field]);
        }
        $studentFilterReady=collect(['source_term','campus_id','level_id','class_id','group_id'])->every(fn($key)=>!empty($filters[$key]));
        $sourceOptions['students']=$studentFilterReady ? GepStudent::whereIn('id',(clone $query)->select('gep_student_id'))->get(['id','student_identifier','profile'])
            ->sortBy(fn($student)=>mb_strtolower($student->profile['full_name_en']??$student->student_identifier))->values() : collect();
        if($resetChildren || !$studentFilterReady)unset($filters['student_ids']);
        if(!empty($filters['student_ids'])){
            $filters['student_ids']=array_values(array_intersect(array_map('intval',$filters['student_ids']),$sourceOptions['students']->pluck('id')->all()));
            if($filters['student_ids'])$query->whereIn('gep_student_id',$filters['student_ids']);
            else unset($filters['student_ids']);
        }
        $records=$query->orderBy('gep_student_id')->paginate(50)->withQueryString();
        $withdrawCampusIds=Access::campuses($request->user(),'withdraw')->pluck('id');
        $canWithdraw=$withdrawCampusIds->isNotEmpty();
        if($request->expectsJson())return response()->json([
            'rows'=>view('gep._withdrawal-rows',compact('records','filters','withdrawCampusIds'))->render(),
            'total'=>$records->total(),'filters'=>$filters,'selected_ids'=>$filters['student_ids']??[],'student_filter_ready'=>$studentFilterReady,
            'source_options'=>collect(['campus_id'=>'campus_name_en','level_id'=>'level_name','class_id'=>'class_name','group_id'=>'session_name'])->map(fn($label,$field)=>$sourceOptions[$field]->map(fn($item)=>['id'=>$item->id,'label'=>$item->$label])->values()),
            'student_options'=>$sourceOptions['students']->map(fn($student)=>['id'=>$student->id,'label'=>($student->profile['full_name_en']??$student->student_identifier).' / '.$student->student_identifier.(!empty($student->profile['full_name_kh'])?' / '.$student->profile['full_name_kh']:'')])->values(),
        ]);
        $historyOptions=[];$history=$this->history($request,$historyFilters,$historyOptions);
        $legacyQuery=GepEnrollment::withoutRecordedWithdrawalDuplicates()->with(['gepStudent','campus','level','schoolClass','classType','group','termAssignment.academicYear','termAssignment.term'])
            ->whereIn('campus_id',$campuses->pluck('id'))->where('enrollment_status','withdrawn')
            ->whereNotIn('id',DB::table('tb_gep_enrollment_history')->where('action','withdrawn')->select('enrollment_id'));
        foreach(['history_term'=>'term_assignment_id','history_campus'=>'campus_id','history_level'=>'level_id','history_class'=>'class_id','history_class_type'=>'class_type_id','history_group'=>'group_id','history_student'=>'gep_student_id'] as $filter=>$column)
            if($request->filled($filter))$legacyQuery->where($column,$request->integer($filter));
        if($request->filled('history_status')&&$request->input('history_status')!=='approved')$legacyQuery->whereRaw('1=0');
        $legacyWithdrawals=$legacyQuery->orderBy('id')->paginate(25,['*'],'legacy_page')->withQueryString();
        return view('gep.withdrawals',[
            'studentFilterReady'=>$studentFilterReady,'filters'=>$filters,'campuses'=>$campuses,'sourceOptions'=>$sourceOptions,'withdrawCampusIds'=>$withdrawCampusIds,'terms'=>$terms,
            'levels'=>GepLevel::where('status',1)->orderBy('sort_order')->get(),'classes'=>GepClass::where('status',1)->orderBy('sort_order')->get(),
            'types'=>GepClassType::where('status',1)->orderBy('sort_order')->get(),'groups'=>GepGroup::where('status',1)->orderBy('sort_order')->get(),
            'records'=>$records,'canWithdraw'=>$canWithdraw,'history'=>$history,'historyOptions'=>$historyOptions,'legacyWithdrawals'=>$legacyWithdrawals,
            'historyFilters'=>$historyFilters,'openWithdrawal'=>$request->boolean('open_withdrawal') || ($request->hasSession() && $request->session()->has('errors')),
        ]);
    }

    private function history(Request $request,array &$filters,array &$options)
    {
        $campuses=Access::campuses($request->user());
        $campusIds=$campuses->pluck('id');
        $legacy=GepEnrollment::withoutRecordedWithdrawalDuplicates()->whereIn('campus_id',$campusIds)->where('enrollment_status','withdrawn')
            ->whereNotIn('id',DB::table('tb_gep_enrollment_history')->where('action','withdrawn')->select('enrollment_id'))
            ->when($filters['history_term']??null,fn($query,$term)=>$query->where('term_assignment_id',$term));
        // Approved requests are represented by their final withdrawal event, once only.
        $query=DB::table('tb_gep_enrollment_history as h')->where(fn($q)=>$q->where('h.action','withdrawn')->orWhere(fn($q)=>$q->where('h.action','withdrawal_request')->whereIn('h.after_values->withdrawal_status',['pending','rejected'])))
            ->where(fn($q)=>$q->whereIn('h.before_values->campus_id',$campusIds)->orWhereIn('h.after_values->campus_id',$campusIds))
            ->when($filters['history_term']??null,fn($q,$id)=>$q->where('h.after_values->term_assignment_id',(int)$id));
        $historyCampusIds=(clone $query)->get(['h.before_values','h.after_values'])->flatMap(fn($event)=>[
            json_decode($event->before_values,true)['campus_id']??null,
            json_decode($event->after_values,true)['campus_id']??null,
        ])->filter()->unique();
        $options['campuses']=$campuses->whereIn('id',$historyCampusIds->merge((clone $legacy)->pluck('campus_id')))->values();
        $clear=false;
        if(!empty($filters['history_campus'])){
            abort_unless($campusIds->contains((int)$filters['history_campus']),403);
            if(!$options['campuses']->contains('id',(int)$filters['history_campus'])){
                unset($filters['history_campus']);$clear=true;
            }else{
                $id=(int)$filters['history_campus'];
                $query->where(fn($q)=>$q->where('h.before_values->campus_id',$id)->orWhere('h.after_values->campus_id',$id));
                $legacy->where('campus_id',$id);
            }
        }
        foreach([['history_level','level_id','levels',GepLevel::class,'level_name'],['history_class','class_id','classes',GepClass::class,'class_name'],['history_class_type','class_type_id','types',GepClassType::class,'type_name'],['history_group','group_id','groups',GepGroup::class,'session_name']] as [$key,$column,$list,$model,$label]){
            $ids=(clone $query)->pluck('h.after_values')->map(fn($json)=>json_decode($json,true)[$column]??null)->unique();
            $ids=$ids->merge((clone $legacy)->pluck($column))->unique();
            $options[$list]=$model::whereIn('id',$ids)->orderBy('sort_order')->orderBy($label)->get();
            if($clear || (!empty($filters[$key]) && !$options[$list]->contains('id',(int)$filters[$key]))){unset($filters[$key]);$clear=true;}
            if(!empty($filters[$key])){$query->where('h.after_values->'.$column,(int)$filters[$key]);$legacy->where($column,(int)$filters[$key]);}
        }
        $studentIds=(clone $query)->pluck('h.after_values')->map(fn($json)=>json_decode($json,true)['gep_student_id']??null)->filter()->unique();
        $studentIds=$studentIds->merge((clone $legacy)->pluck('gep_student_id'))->unique();
        $options['students']=GepStudent::whereIn('id',$studentIds)->get(['id','student_identifier','profile'])
            ->sortBy(fn($student)=>mb_strtolower($student->profile['full_name_en']??$student->student_identifier))->values();
        if($clear || (!empty($filters['history_student']) && !$options['students']->contains('id',(int)$filters['history_student'])))unset($filters['history_student']);
        if(!empty($filters['history_student']))$query->where('h.after_values->gep_student_id',(int)$filters['history_student']);
        if(!empty($filters['history_status'])){
            if($filters['history_status']==='approved')$query->where('h.action','withdrawn');
            else $query->where('h.action','withdrawal_request')->where('h.after_values->withdrawal_status',$filters['history_status']);
        }
        $history=$query->leftJoin('users as u','u.id','=','h.changed_by')->orderByDesc('h.id')->paginate(25,['h.*','u.name as withdrawn_by'],'history_page')->withQueryString();
        $students=GepStudent::whereIn('id',$history->map(fn($h)=>json_decode($h->after_values,true)['gep_student_id']))->get()->keyBy('id');
        $history->getCollection()->transform(function($event)use($students,$request){
            $event->before=json_decode($event->before_values,true);$event->after=json_decode($event->after_values,true);
            $event->status=$event->action==='withdrawn'?'approved':$event->after['withdrawal_status'];
            $event->can_review=$event->status==='pending' && Access::allows($request->user(),'withdraw',(int)$event->after['campus_id']);
            $event->can_edit=$event->status==='approved' && Access::allows($request->user(),'edit',(int)$event->after['campus_id']);
            if(empty($event->after['display'])){
                $snapshot=(new GepEnrollment)->forceFill($event->after);
                $snapshot->load(['campus','termAssignment.academicYear','termAssignment.term','level','schoolClass','classType','group']);
                $event->after['display']=['campus'=>$snapshot->campus?->campus_name_en,'term'=>$snapshot->termAssignment?->academicYear?->academic_year.' / '.$snapshot->termAssignment?->term?->term_name,
                    'level'=>$snapshot->level?->level_name,'class'=>$snapshot->schoolClass?->class_name,'class_type'=>$snapshot->classType?->type_name,'group'=>$snapshot->group?->session_name];
            }
            $event->version=hash('sha256',$event->after_values);
            $event->student=$students->get($event->after['gep_student_id']);return $event;
        });
        return $history;
    }

    private function snapshot(GepEnrollment $row): array
    {
        $row->load(['termAssignment.academicYear','termAssignment.term','campus','level','schoolClass','classType','group']);
        return [...$row->getAttributes(),'display'=>[
            'term'=>$row->termAssignment->academicYear->academic_year.' / '.$row->termAssignment->term->term_name,
            'campus'=>$row->campus->campus_name_en,'level'=>$row->level->level_name,'class'=>$row->schoolClass->class_name,
            'class_type'=>$row->classType->type_name,'group'=>$row->group->session_name,
        ]];
    }

    public function store(Request $request)
    {
        $this->authorize($request);
        $data=$request->validate([
            'source_term'=>['required','integer'],'enrollments'=>['required','array','min:1','max:50'],'enrollments.*'=>['required','integer','distinct'],
            'versions'=>['required','array','max:50'],'versions.*'=>['required','string','size:64'],
            'withdrawn_on'=>['required','date_format:Y-m-d','before_or_equal:today'],
            'reason'=>['required','string','max:500'],'notes'=>['nullable','string','max:2000'],
            'requested_by'=>['nullable','string','max:150'],'contact_phone'=>['nullable','string','max:50'],
            'new_school'=>['nullable','string','max:200'],
        ]);
        DB::transaction(function()use($request,$data){
            $fail=fn($message)=>throw ValidationException::withMessages(['withdrawal'=>$message]);
            $term=GepTermAssignment::whereKey($data['source_term'])->lockForUpdate()->first();
            if(!$term || !in_array($term->lifecycle_status,['pending','started'],true))$fail('Choose an open source term. Closed terms cannot be withdrawn.');
            $rows=GepEnrollment::whereIn('id',$data['enrollments'])->get();
            GepStudent::whereIn('id',$rows->pluck('gep_student_id'))->orderBy('id')->lockForUpdate()->get();
            $rows=GepEnrollment::whereIn('id',$data['enrollments'])->orderBy('id')->lockForUpdate()->get();
            if($rows->count()!==count($data['enrollments']))$fail('Some selected enrollments no longer exist. Refresh the list.');
            foreach($rows as $row){
                abort_unless(Access::allows($request->user(),'withdraw',(int)$row->campus_id),403);
                if((int)$row->term_assignment_id!==(int)$term->id || $row->enrollment_status!=='active')$fail('Only active students in the selected open term can be withdrawn. Refresh the list.');
                if(!hash_equals(hash('sha256',json_encode($row->getAttributes())),$data['versions'][$row->id]??''))$fail('A selected enrollment changed. Refresh the list and review it again.');
                if(DB::table('tb_gep_enrollment_history')->where('enrollment_id',$row->id)->where('action','withdrawal_request')->where('after_values->withdrawal_status','pending')->exists())$fail('A withdrawal request is already pending for this student.');
                if($row->enrolled_on && $data['withdrawn_on']<$row->enrolled_on->format('Y-m-d'))$fail('Withdrawal date cannot be before the enrollment date for student '.$row->gepStudent->student_identifier.'.');
                $before=$this->snapshot($row);
                $after=[...$before,'withdrawal_status'=>'pending','withdrawn_on'=>$data['withdrawn_on'],'withdrawal_reason'=>$data['reason'],
                    'withdrawal_notes'=>$data['notes']??null,'enrollment_version'=>$data['versions'][$row->id],
                    ...collect($data)->only(['requested_by','contact_phone','new_school'])->all()];
                DB::table('tb_gep_enrollment_history')->insert(['enrollment_id'=>$row->id,'action'=>'withdrawal_request','before_values'=>json_encode($before,JSON_THROW_ON_ERROR),
                    'after_values'=>json_encode($after,JSON_THROW_ON_ERROR),'changed_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            }
        });
        return redirect()->route('gep.students.section',['studentSection'=>'withdrawal'])->with('withdrawal_success',count($data['enrollments']).' withdrawal requests submitted for approval. Students remain active until approved.');
    }

    public function review(Request $request,int $withdrawal)
    {
        $this->authorize($request);
        $data=$request->validate(['action'=>['required',\Illuminate\Validation\Rule::in(['approve','reject'])],
            'version'=>['required','string','size:64'],'reason'=>['required_if:action,reject','nullable','string','max:2000']]);
        if($data['action']==='reject' && blank($data['reason']??null))throw ValidationException::withMessages(['reason'=>'Enter a rejection reason.']);
        DB::transaction(function()use($request,$withdrawal,$data){
            $event=DB::table('tb_gep_enrollment_history')->where('id',$withdrawal)->where('action','withdrawal_request')->lockForUpdate()->first();
            abort_unless($event,404);
            $details=json_decode($event->after_values,true,512,JSON_THROW_ON_ERROR);
            abort_unless(Access::allows($request->user(),'withdraw',(int)$details['campus_id']),403);
            abort_unless(($details['withdrawal_status']??null)==='pending' && hash_equals(hash('sha256',$event->after_values),$data['version']),409,'This request has changed or was already reviewed. Refresh the withdrawal history.');
            if($data['action']==='approve'){
                $term=GepTermAssignment::whereKey($details['term_assignment_id'])->lockForUpdate()->first();
                abort_unless($term && in_array($term->lifecycle_status,['started','pending'],true),422,'The source term is closed. Reject this request and review the enrollment.');
                GepStudent::whereKey($details['gep_student_id'])->lockForUpdate()->firstOrFail();
                $row=GepEnrollment::whereKey($event->enrollment_id)->lockForUpdate()->firstOrFail();
                abort_unless($row->enrollment_status==='active' && hash_equals(hash('sha256',json_encode($row->getAttributes())),$details['enrollment_version']),409,'The enrollment changed after this request. Reject it and submit a new request.');
                abort_unless(Access::allows($request->user(),'withdraw',(int)$row->campus_id),403);
                $before=$this->snapshot($row);
                $row->fill(['enrollment_status'=>'withdrawn','withdrawn_on'=>$details['withdrawn_on'],'withdrawal_reason'=>$details['withdrawal_reason'],
                    'withdrawal_notes'=>$details['withdrawal_notes']??null,'updated_by'=>$request->user()->id])->save();
                $after=[...$this->snapshot($row),...collect($details)->only(['requested_by','contact_phone','new_school'])->all(),
                    'withdrawal_request_id'=>$event->id,'withdrawal_status'=>'approved','requested_by_user_id'=>$event->changed_by];
                DB::table('tb_gep_enrollment_history')->insert(['enrollment_id'=>$row->id,'action'=>'withdrawn','before_values'=>json_encode($before,JSON_THROW_ON_ERROR),
                    'after_values'=>json_encode($after,JSON_THROW_ON_ERROR),'changed_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            }
            $details=[...$details,'withdrawal_status'=>$data['action']==='approve'?'approved':'rejected','reviewed_by'=>$request->user()->id,
                'reviewed_at'=>now()->toIso8601String(),'rejection_reason'=>$data['action']==='reject'?trim($data['reason']):null];
            $json=json_encode($details,JSON_THROW_ON_ERROR);
            // The request holds current workflow state; a separate event retains each review for audit.
            DB::table('tb_gep_enrollment_history')->where('id',$event->id)->update(['after_values'=>$json,'updated_at'=>now()]);
            DB::table('tb_gep_enrollment_history')->insert(['enrollment_id'=>$event->enrollment_id,'action'=>'withdrawal_reviewed','before_values'=>$event->after_values,
                'after_values'=>$json,'changed_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
        });
        return response()->json(['message'=>$data['action']==='approve'?'Withdrawal approved. The student is now withdrawn.':'Withdrawal rejected. The enrollment was not changed.']);
    }
}
