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
        $historyFilters=$request->validate(['history_term'=>['nullable','integer'],'history_campus'=>['nullable','integer'],'history_level'=>['nullable','integer'],'history_class'=>['nullable','integer'],'history_class_type'=>['nullable','integer'],'history_group'=>['nullable','integer'],'history_student'=>['nullable','integer']]);
        $campuses=Access::campuses($request->user());
        $terms=GepTermAssignment::with(['academicYear','term'])->get()->sortByDesc(fn($t)=>sprintf('%s-%06d',$t->academicYear->academic_year,$t->sort_order))->values();
        $query=GepEnrollment::with(['gepStudent','level','schoolClass','group','campus'])->whereIn('campus_id',$campuses->pluck('id'))->whereIn('enrollment_status',['active']);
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
        if($request->expectsJson())return response()->json(['rows'=>view('gep._withdrawal-rows',compact('records','filters','withdrawCampusIds'))->render()]);
        $historyOptions=[];$history=$this->history($request,$historyFilters,$historyOptions);
        return view('gep.withdrawals',[
            'studentFilterReady'=>$studentFilterReady,'filters'=>$filters,'campuses'=>$campuses,'sourceOptions'=>$sourceOptions,'withdrawCampusIds'=>$withdrawCampusIds,'terms'=>$terms,
            'levels'=>GepLevel::where('status',1)->orderBy('sort_order')->get(),'classes'=>GepClass::where('status',1)->orderBy('sort_order')->get(),
            'types'=>GepClassType::where('status',1)->orderBy('sort_order')->get(),'groups'=>GepGroup::where('status',1)->orderBy('sort_order')->get(),
            'records'=>$records,'canWithdraw'=>$canWithdraw,'history'=>$history,'historyOptions'=>$historyOptions,
            'historyFilters'=>$historyFilters,'openWithdrawal'=>$request->boolean('open_withdrawal') || ($request->hasSession() && $request->session()->has('errors')),
        ]);
    }

    private function history(Request $request,array &$filters,array &$options)
    {
        $campuses=Access::campuses($request->user());
        $campusIds=$campuses->pluck('id');
        // Scope to either endpoint in the immutable event, not the student's current campus.
        $query=DB::table('tb_gep_enrollment_history as h')->where('h.action','withdrawn')
            ->where(fn($q)=>$q->whereIn('h.before_values->campus_id',$campusIds)->orWhereIn('h.after_values->campus_id',$campusIds))
            ->when($filters['history_term']??null,fn($q,$id)=>$q->where('h.after_values->term_assignment_id',(int)$id));
        $historyCampusIds=(clone $query)->get(['h.before_values','h.after_values'])->flatMap(fn($event)=>[
            json_decode($event->before_values,true)['campus_id']??null,
            json_decode($event->after_values,true)['campus_id']??null,
        ])->filter()->unique();
        $options['campuses']=$campuses->whereIn('id',$historyCampusIds)->values();
        $clear=false;
        if(!empty($filters['history_campus'])){
            abort_unless($campusIds->contains((int)$filters['history_campus']),403);
            if(!$options['campuses']->contains('id',(int)$filters['history_campus'])){
                unset($filters['history_campus']);$clear=true;
            }else{
                $id=(int)$filters['history_campus'];
                $query->where(fn($q)=>$q->where('h.before_values->campus_id',$id)->orWhere('h.after_values->campus_id',$id));
            }
        }
        foreach([['history_level','level_id','levels',GepLevel::class,'level_name'],['history_class','class_id','classes',GepClass::class,'class_name'],['history_class_type','class_type_id','types',GepClassType::class,'type_name'],['history_group','group_id','groups',GepGroup::class,'session_name']] as [$key,$column,$list,$model,$label]){
            $ids=(clone $query)->pluck('h.after_values')->map(fn($json)=>json_decode($json,true)[$column]??null)->unique();
            $options[$list]=$model::whereIn('id',$ids)->orderBy('sort_order')->orderBy($label)->get();
            if($clear || (!empty($filters[$key]) && !$options[$list]->contains('id',(int)$filters[$key]))){unset($filters[$key]);$clear=true;}
            if(!empty($filters[$key]))$query->where('h.after_values->'.$column,(int)$filters[$key]);
        }
        $studentIds=(clone $query)->pluck('h.after_values')->map(fn($json)=>json_decode($json,true)['gep_student_id']??null)->filter()->unique();
        $options['students']=GepStudent::whereIn('id',$studentIds)->get(['id','student_identifier','profile'])
            ->sortBy(fn($student)=>mb_strtolower($student->profile['full_name_en']??$student->student_identifier))->values();
        if($clear || (!empty($filters['history_student']) && !$options['students']->contains('id',(int)$filters['history_student'])))unset($filters['history_student']);
        if(!empty($filters['history_student']))$query->where('h.after_values->gep_student_id',(int)$filters['history_student']);
        $history=$query->leftJoin('users as u','u.id','=','h.changed_by')->orderByDesc('h.id')->paginate(25,['h.*','u.name as withdrawn_by'],'history_page')->withQueryString();
        $students=GepStudent::whereIn('id',$history->map(fn($h)=>json_decode($h->after_values,true)['gep_student_id']))->get()->keyBy('id');
        $history->getCollection()->transform(function($event)use($students){
            $event->before=json_decode($event->before_values,true);$event->after=json_decode($event->after_values,true);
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
                if($row->enrolled_on && $data['withdrawn_on']<$row->enrolled_on->format('Y-m-d'))$fail('Withdrawal date cannot be before the enrollment date for student '.$row->gepStudent->student_identifier.'.');
                $before=$this->snapshot($row);
                $row->fill(['enrollment_status'=>'withdrawn','withdrawn_on'=>$data['withdrawn_on'],'withdrawal_reason'=>$data['reason'],
                    'withdrawal_notes'=>$data['notes']??null,'updated_by'=>$request->user()->id])->save();
                $after=[...$this->snapshot($row),...collect($data)->only(['requested_by','contact_phone','new_school'])->all()];
                DB::table('tb_gep_enrollment_history')->insert(['enrollment_id'=>$row->id,'action'=>'withdrawn','before_values'=>json_encode($before,JSON_THROW_ON_ERROR),
                    'after_values'=>json_encode($after,JSON_THROW_ON_ERROR),'changed_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            }
        });
        return redirect()->route('gep.students.section',['studentSection'=>'withdrawal'])->with('withdrawal_success',count($data['enrollments']).' students withdrawn successfully.');
    }
}
