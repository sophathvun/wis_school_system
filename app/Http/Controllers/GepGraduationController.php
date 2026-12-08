<?php
namespace App\Http\Controllers;

use App\Models\{GepGraduation,GepEnrollment,GepStudent,GepTermAssignment,GepLevel,GepClass,GepClassType,GepGroup};
use App\Support\GepGraduationPermissions as Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GepGraduationController
{
    private function candidates()
    {
        return GepEnrollment::with(['gepStudent','campus','level','schoolClass','classType','group','termAssignment.academicYear','termAssignment.term'])
            ->whereIn('level_id',GepLevel::all()->filter(fn($level)=>$level->canGraduate())->pluck('id'))
            ->whereNotNull('active_slot')->whereIn('enrollment_status',['active','completed'])
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('tb_gep_graduation as g')->whereNotNull('g.active_slot')
                ->whereColumn('g.gep_student_id','tb_gep_enrollment.gep_student_id')->whereColumn('g.term_assignment_id','tb_gep_enrollment.term_assignment_id'));
    }
    private function options($query,array &$filters,string $prefix,$campuses): array
    {
        $options=[];$clear=false;
        foreach(['campus_id','level_id','class_id','class_type_id','group_id'] as $column){
            $key=$prefix.$column;$ids=(clone $query)->distinct()->pluck($column);
            $options[$column]=match($column){
                'campus_id'=>$campuses->whereIn('id',$ids)->values(),
                'level_id'=>GepLevel::whereIn('id',$ids)->orderBy('sort_order')->orderBy('level_name')->get(),
                'class_id'=>GepClass::whereIn('id',$ids)->orderBy('sort_order')->orderBy('class_name')->get(),
                'class_type_id'=>GepClassType::whereIn('id',$ids)->orderBy('sort_order')->orderBy('type_name')->get(),
                'group_id'=>GepGroup::whereIn('id',$ids)->orderBy('sort_order')->orderBy('session_name')->get(),
            };
            if($column==='campus_id'&&!empty($filters[$key]))abort_unless($campuses->contains('id',(int)$filters[$key]),403);
            if($clear||(!empty($filters[$key])&&!$options[$column]->contains('id',(int)$filters[$key]))){unset($filters[$key]);$clear=true;}
            if(!empty($filters[$key]))$query->where($column,$filters[$key]);
        }
        return [$options,$clear];
    }
    public function index(Request $request)
    {
        abort_unless(Access::allows($request->user()),403);
        $rules=array_fill_keys(['source_term','campus_id','level_id','class_id','class_type_id','group_id','history_term','history_campus_id','history_level_id','history_class_id','history_class_type_id','history_group_id','history_student'],['nullable','integer']);
        $filters=$request->validate($rules+['student_ids'=>['nullable','array','max:50'],'student_ids.*'=>['required','integer','distinct'],'history_status'=>['nullable','in:pending_result,completed,cancelled'],
            'perPage'=>['nullable',\Illuminate\Validation\Rule::in(['all',15,25,50,75,100])]]);
        $campuses=Access::campuses($request->user());$applyCampuses=Access::campuses($request->user(),'apply')->pluck('id');
        $terms=GepTermAssignment::with(['academicYear','term'])->get()->sortByDesc(fn($term)=>[$term->academicYear->academic_year,(int)$term->sort_order])->values();
        $query=$this->candidates()->whereIn('campus_id',$campuses->pluck('id'))->where('term_assignment_id',$filters['source_term']??0);
        [$sourceOptions,$clear]=$this->options($query,$filters,'',$campuses);
        $ready=collect(['source_term','campus_id','level_id','class_id','group_id'])->every(fn($key)=>!empty($filters[$key]));
        $students=$ready?(clone $query)->whereIn('campus_id',$applyCampuses)->get()->sortBy(fn($row)=>mb_strtolower($row->gepStudent->profile['full_name_en']??$row->gepStudent->student_identifier))->values():collect();
        if($clear||!$ready)unset($filters['student_ids']);
        $ids=array_values(array_intersect(array_map('intval',$filters['student_ids']??[]),$students->pluck('gep_student_id')->all()));$filters['student_ids']=$ids;
        $selected=$students->whereIn('gep_student_id',$ids)->values();
        if($request->expectsJson())return response()->json([
            'rows'=>view('gep._graduation-selected',['selected'=>$selected])->render(),
            'filters'=>$filters,'student_filter_ready'=>$ready,'selected_ids'=>$ids,
            'source_options'=>collect(['campus_id'=>'campus_name_en','level_id'=>'level_name','class_id'=>'class_name','class_type_id'=>'type_name','group_id'=>'session_name'])->map(fn($label,$field)=>$sourceOptions[$field]->map(fn($item)=>['id'=>$item->id,'label'=>$field==='level_id'?'L12':$item->$label])->values()),
            'student_options'=>$students->map(fn($row)=>['id'=>$row->gep_student_id,'label'=>$row->gepStudent->student_identifier.' / '.($row->gepStudent->profile['full_name_kh']??'').' / '.($row->gepStudent->profile['full_name_en']??'Student')])->values(),
        ]);
        $historyQuery=GepGraduation::with(['student','appliedBy','cancelledBy'])->whereIn('campus_id',$campuses->pluck('id'))
            ->when($filters['history_term']??null,fn($q,$id)=>$q->where('term_assignment_id',$id));
        [$historyOptions,$clearHistory]=$this->options($historyQuery,$filters,'history_',$campuses);
        $historyOptions['students']=GepStudent::whereIn('id',(clone $historyQuery)->select('gep_student_id'))->get(['id','profile','student_identifier'])->sortBy(fn($s)=>mb_strtolower($s->profile['full_name_en']??$s->student_identifier))->values();
        if($clearHistory||(!empty($filters['history_student'])&&!$historyOptions['students']->contains('id',(int)$filters['history_student'])))unset($filters['history_student']);
        if(!empty($filters['history_student']))$historyQuery->where('gep_student_id',$filters['history_student']);
        if(!empty($filters['history_status']))$historyQuery->where('status',$filters['history_status']);
        $stats=(clone $historyQuery)->get(['status'])->countBy('status');
        $confirmCampuses=Access::campuses($request->user(),'confirm')->pluck('id');
        $confirmable=(clone $historyQuery)->where('status','pending_result')->whereNotNull('active_slot')
            ->whereIn('campus_id',$confirmCampuses)->whereIn('level_id',GepLevel::all()->filter(fn($level)=>$level->canGraduate())->pluck('id'))
            ->orderBy('term_assignment_id')->orderBy('gep_student_id')->get(['id','version']);
        $confirmAllCount=$confirmable->count();
        $confirmAllToken=$confirmAllCount?\Illuminate\Support\Facades\Crypt::encryptString(json_encode([
            'user_id'=>$request->user()->id,'expires'=>now()->addHours(2)->timestamp,
            'records'=>$confirmable->map(fn($record)=>['id'=>$record->id,'version'=>$record->version])->all(),
        ],JSON_THROW_ON_ERROR)):null;
        $perPage=$filters['perPage']??15;$size=$perPage==='all'?max(1,(clone $historyQuery)->count()):(int)$perPage;
        $history=$historyQuery->orderByDesc('id')->paginate($size)->withQueryString();
        return view('gep.graduations',compact('filters','terms','sourceOptions','students','selected','history','historyOptions','stats','perPage','confirmAllCount','confirmAllToken')+
            ['canApply'=>$applyCampuses->isNotEmpty(),'ready'=>$ready,'confirmCampuses'=>Access::campuses($request->user(),'confirm')->pluck('id'),'cancelCampuses'=>Access::campuses($request->user(),'cancel')->pluck('id')]);
    }
    private function snapshot(GepEnrollment $row): array
    {
        $row->load(['gepStudent','campus','level','schoolClass','classType','group','termAssignment.academicYear','termAssignment.term']);
        return ['enrollment'=>$row->getAttributes(),'name_en'=>$row->gepStudent->profile['full_name_en']??'Student','name_kh'=>$row->gepStudent->profile['full_name_kh']??'',
            'identifier'=>$row->gepStudent->student_identifier,'gender'=>$row->gepStudent->profile['gender']??'',
            'display'=>['term'=>$row->termAssignment->academicYear->academic_year.' / '.$row->termAssignment->term->term_name,'campus'=>$row->campus->campus_name_en,
                'level'=>$row->level->level_name,'class'=>$row->schoolClass->class_name,'class_type'=>$row->classType->type_name,'group'=>$row->group->session_name]];
    }
    private function event(GepGraduation $graduation,string $action,?array $before,Request $request): void
    {
        DB::table('tb_gep_enrollment_history')->insert(['enrollment_id'=>$graduation->enrollment_id,'action'=>$action,'before_values'=>$before?json_encode($before,JSON_THROW_ON_ERROR):null,
            'after_values'=>json_encode($graduation->toArray(),JSON_THROW_ON_ERROR),'changed_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function apply(Request $request)
    {
        abort_unless(Access::allows($request->user(),'apply'),403);
        $data=$request->validate(['source_term'=>['required','integer'],'enrollments'=>['required','array','min:1','max:50'],'enrollments.*'=>['required','integer','distinct'],
            'versions'=>['required','array','max:50'],'versions.*'=>['required','string','size:64'],'graduation_date'=>['required','date_format:Y-m-d'],
            'notes'=>['nullable','string','max:2000'],'certificate_number'=>['prohibited']]);
        DB::transaction(function()use($data,$request){
            $fail=fn($text)=>throw ValidationException::withMessages(['graduation'=>$text]);
            if(!GepTermAssignment::whereKey($data['source_term'])->lockForUpdate()->first())$fail('Choose an existing source term.');
            $ids=GepEnrollment::whereIn('id',$data['enrollments'])->pluck('gep_student_id');GepStudent::whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get();
            $rows=$this->candidates()->whereIn('id',$data['enrollments'])->orderBy('id')->lockForUpdate()->get();
            if($rows->count()!==count($data['enrollments']))$fail('Only L12 students can graduate. Some students are no longer eligible or already have a graduation for this term. Refresh the selection.');
            foreach($rows as $row){
                abort_unless(Access::allows($request->user(),'apply',(int)$row->campus_id),403);
                if((int)$row->term_assignment_id!==(int)$data['source_term'])$fail('Every selected student must belong to the source term.');
                if(!hash_equals(hash('sha256',json_encode($row->getAttributes())),$data['versions'][$row->id]??''))$fail('An enrollment changed. Refresh the selection before applying.');
                if($row->enrolled_on && $data['graduation_date']<$row->enrolled_on->format('Y-m-d'))$fail('Graduation date cannot be before enrollment.');
                $record=GepGraduation::create([...$row->only(['gep_student_id','term_assignment_id','campus_id','level_id','class_id','class_type_id','group_id']),
                    'enrollment_id'=>$row->id,'graduation_date'=>$data['graduation_date'],'notes'=>$data['notes']??null,'status'=>'pending_result','certificate_number'=>null,
                    'snapshot'=>$this->snapshot($row),'applied_by'=>$request->user()->id,'active_slot'=>1,'version'=>1]);
                $this->event($record,'graduation_pending',null,$request);
            }
        });
        return redirect()->route('gep.students.section',['studentSection'=>'graduation','history_term'=>$data['source_term']])->with('graduation_success',count($data['enrollments']).' graduation applications recorded as Pending Result. Certificate numbers remain blank.');
    }
    public function change(Request $request,int $graduation,string $action)
    {
        abort_unless(in_array($action,['confirm','cancel'],true),404);
        $data=$request->validate(['version'=>['required','integer','min:1'],'cancellation_type'=>[$action==='cancel'?'required':'nullable','in:failed,cancelled,other'],
            'cancellation_reason'=>[$action==='cancel'?'required':'nullable','string','max:500'],'certificate_number'=>['prohibited']]);
        $initial=GepGraduation::findOrFail($graduation);abort_unless(Access::allows($request->user(),$action,(int)$initial->campus_id),403);
        $this->transition($request,$initial,$action,$data);
        return redirect()->route('gep.students.section',['studentSection'=>'graduation','history_term'=>$initial->term_assignment_id])->with('graduation_success',$action==='confirm'?'Term pass confirmed. The student is now Graduated. No certificate number has been issued.':'Graduation cancelled. The reason and previous record remain in history.');
    }
    private function transition(Request $request,GepGraduation $initial,string $action,array $data): void
    {
        $graduation=$initial->id;
        DB::transaction(function()use($request,$data,$graduation,$action,$initial){
            GepTermAssignment::whereKey($initial->term_assignment_id)->lockForUpdate()->firstOrFail();
            GepStudent::whereKey($initial->gep_student_id)->lockForUpdate()->firstOrFail();
            $row=GepEnrollment::whereKey($initial->enrollment_id)->lockForUpdate()->first();
            $record=GepGraduation::whereKey($graduation)->lockForUpdate()->firstOrFail();
            $fail=fn($text)=>throw ValidationException::withMessages(['graduation'=>$text]);
            abort_unless(Access::allows($request->user(),$action,(int)$record->campus_id),403);
            if($record->version!==(int)$data['version'])$fail('This graduation changed. Refresh the history before trying again.');
            if($record->status==='cancelled'||($action==='confirm'&&$record->status!=='pending_result'))$fail('This action is no longer available for this graduation.');
            $before=$record->toArray();
            if($action==='confirm'){
                if(!$row||!in_array($row->enrollment_status,['active','completed'],true))$fail('The source enrollment is no longer active or completed. Cancel this application and review the student.');
                if(!$row->level?->canGraduate())$fail('Only L12 students can graduate. Cancel this application and review the student level.');
                abort_unless(Access::allows($request->user(),'confirm',(int)$row->campus_id),403);
                foreach(['campus_id','level_id','class_id','class_type_id','group_id','term_assignment_id'] as $key)if((int)$row->$key!==(int)$record->$key)$fail('The student placement changed. Cancel and reapply with the correct enrollment.');
                $snapshot=$record->snapshot;$snapshot['before_confirm']=$row->getAttributes();
                $row->enrollment_status='graduated';$row->updated_by=$request->user()->id;$row->save();
                $record->fill(['snapshot'=>$snapshot,'confirmed_enrollment'=>$row->getAttributes(),'status'=>'completed','confirmed_by'=>$request->user()->id,'confirmed_at'=>now()]);
            }else{
                if($record->status==='completed'){
                    if(!$row || $row->enrollment_status!=='graduated')$fail('The confirmed enrollment status has changed. Review it before cancelling to avoid overwriting later changes.');
                    abort_unless(Access::allows($request->user(),'cancel',(int)$row->campus_id),403);
                    foreach(['campus_id','level_id','class_id','class_type_id','group_id','term_assignment_id'] as $key)if((int)$row->$key!==(int)$record->$key)$fail('The confirmed student placement changed. Review it before cancelling.');
                    $restored=$record->snapshot['before_confirm']['enrollment_status'];
                    if($restored==='active'&&in_array($row->termAssignment->lifecycle_status,['completed','finished'],true))$restored='completed';
                    $row->enrollment_status=$restored;$row->updated_by=$request->user()->id;$row->save();
                }
                $record->fill(['status'=>'cancelled','active_slot'=>null,'cancellation_type'=>$data['cancellation_type'],'cancellation_reason'=>$data['cancellation_reason'],'cancelled_by'=>$request->user()->id,'cancelled_at'=>now()]);
            }
            $record->version++;$record->save();$this->event($record,$action==='confirm'?'graduation_confirmed':'graduation_cancelled',$before,$request);
        });
    }

    public function confirmAll(Request $request)
    {
        abort_unless(Access::allows($request->user(),'confirm'),403);
        $request->validate(['selection'=>['required','string']]);
        try{$selection=json_decode(\Illuminate\Support\Facades\Crypt::decryptString($request->input('selection')),true,512,JSON_THROW_ON_ERROR);}
        catch(\Throwable $error){throw ValidationException::withMessages(['graduation'=>'The graduation selection is invalid. Refresh the list and try again.']);}
        if((int)($selection['user_id']??0)!==(int)$request->user()->id||($selection['expires']??0)<now()->timestamp||empty($selection['records']))
            throw ValidationException::withMessages(['graduation'=>'The graduation selection expired. Refresh the list and try again.']);
        DB::transaction(function()use($request,$selection){
            foreach($selection['records'] as $item){
                $record=GepGraduation::find($item['id']);
                if(!$record)throw ValidationException::withMessages(['graduation'=>'A graduation record changed. Refresh the list before confirming all.']);
                $this->transition($request,$record,'confirm',['version'=>$item['version']]);
            }
        });
        return back()->with('graduation_success',count($selection['records']).' student graduations confirmed. All students are now Graduated. No certificate numbers have been issued.');
    }

}
