<?php
namespace App\Http\Controllers;

use App\Models\{GepEnrollment,GepStudent,GepTermAssignment,GepLevel,GepClass,GepClassType,GepGroup};
use App\Support\GepAttendancePermissions as Access;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\{Rule,ValidationException};

class GepAttendanceController
{
    public const STATUSES=['P'=>'Present','T'=>'Tardy','E'=>'Excused Absence','U'=>'Unexcused Absence'];
    protected const FIELDS=['campus_id','level_id','class_id','class_type_id','group_id'];

    public function downloadPhoto(Request $request,GepEnrollment $enrollment)
    {
        abort_unless(Access::allows($request->user(),'view',(int)$enrollment->campus_id),403);
        return app(\App\Support\GepStudentPhotoDownload::class)->response($enrollment->gepStudent);
    }

    protected function filters(Request $request): array
    {
        return $request->validate(array_fill_keys(['term_assignment_id',...self::FIELDS,'student_id'],['nullable','integer'])+[
            'date'=>['nullable','date_format:Y-m-d'],'from'=>['nullable','date_format:Y-m-d'],'to'=>['nullable','date_format:Y-m-d','after_or_equal:from'],
            'tab'=>['nullable',Rule::in(['daily','records','settings'])],'status'=>['nullable',Rule::in(array_keys(self::STATUSES))],
            'perPage'=>['nullable',Rule::in(['all',15,25,50,75,100])],
            'report'=>['nullable',Rule::in(['detail','statistics'])],
        ]);
    }
    protected function enrollmentQuery(array $f,$campusIds)
    {
        return GepEnrollment::with(['gepStudent','campus','level','schoolClass','classType','group'])
            ->whereIn('campus_id',$campusIds)->where('term_assignment_id',$f['term_assignment_id']??0);
    }
    private function rosterQuery(array $f)
    {
        $q=$this->enrollmentQuery($f,[$f['campus_id']]);
        foreach(array_diff(self::FIELDS,['campus_id']) as $field)$q->where($field,$f[$field]);
        return $q->whereIn('enrollment_status',['active','completed','graduated','withdrawn'])
            ->where(fn($q)=>$q->whereNull('enrolled_on')->orWhereDate('enrolled_on','<=',$f['date']))
            ->where(fn($q)=>$q->where('enrollment_status','!=','withdrawn')->orWhereDate('withdrawn_on','>',$f['date']));
    }
    private function calendarData(int $term,int $campus): array
    {
        $row=DB::table('tb_gep_attendance_calendar')->where('term_assignment_id',$term)->where('campus_id',$campus)->first();
        return ['weekdays'=>$row?json_decode($row->weekdays,true):[1,2,3,4,5],'holidays'=>$row?json_decode($row->holidays,true):[],'version'=>(int)($row->version??0)];
    }
    private function availability(array $f): array
    {
        $calendar=$this->calendarData((int)$f['term_assignment_id'],(int)$f['campus_id']);
        $date=CarbonImmutable::parse($f['date']);$term=GepTermAssignment::findOrFail($f['term_assignment_id']);$reason=null;
        if(($term->start_date&&$f['date']<$term->start_date)||($term->end_date&&$f['date']>$term->end_date))$reason='This date is outside the selected term.';
        elseif(isset($calendar['holidays'][$f['date']]))$reason='Public holiday: '.$calendar['holidays'][$f['date']];
        elseif(!in_array($date->dayOfWeek,$calendar['weekdays'],true))$reason=$date->format('l').' is not a school day in this GEP calendar.';
        elseif($f['date']>now('Asia/Phnom_Penh')->toDateString())$reason='Future attendance cannot be recorded.';
        return ['allowed'=>$reason===null,'reason'=>$reason];
    }
    protected function options($query,array &$filters,$campuses): array
    {
        $options=[];$clear=false;
        foreach(self::FIELDS as $field){
            $ids=(clone $query)->distinct()->pluck($field);
            $options[$field]=match($field){
                'campus_id'=>$campuses->whereIn('id',$ids)->values(),
                'level_id'=>GepLevel::whereIn('id',$ids)->orderBy('sort_order')->orderBy('level_name')->get(),
                'class_id'=>GepClass::whereIn('id',$ids)->orderBy('sort_order')->orderBy('class_name')->get(),
                'class_type_id'=>GepClassType::whereIn('id',$ids)->orderBy('sort_order')->orderBy('type_name')->get(),
                'group_id'=>GepGroup::whereIn('id',$ids)->orderBy('sort_order')->orderBy('session_name')->get(),
            };
            if($clear||(!empty($filters[$field])&&!$options[$field]->contains('id',(int)$filters[$field]))){unset($filters[$field]);$clear=true;}
            if(!empty($filters[$field]))$query->where($field,$filters[$field]);
            if($field==='level_id'&&!empty($filters['level_ids']))$query->whereIn('level_id',$filters['level_ids']);
        }
        $options['students']=GepStudent::whereIn('id',(clone $query)->select('gep_student_id'))->get()->sortBy(fn($s)=>$s->profile['full_name_en']??$s->student_identifier)->values();
        if($clear||(!empty($filters['student_id'])&&!$options['students']->contains('id',(int)$filters['student_id'])))unset($filters['student_id']);
        return $options;
    }
    protected function records(array $f,$campuses)
    {
        $q=DB::table('tb_gep_attendance as a')->join('tb_gep_student as s','s.id','=','a.gep_student_id')->leftJoin('users as u','u.id','=','a.updated_by')
            ->leftJoin('tb_school_info as c','c.id','=','a.campus_id')->leftJoin('tb_gep_level as l','l.id','=','a.level_id')
            ->leftJoin('tb_gep_class as cl','cl.id','=','a.class_id')->leftJoin('tb_gep_class_type as ct','ct.id','=','a.class_type_id')->leftJoin('tb_gep_group as g','g.id','=','a.group_id')
            ->whereIn('a.campus_id',$campuses)->where('a.term_assignment_id',$f['term_assignment_id']??0)->whereNull('a.deleted_at');
        foreach(self::FIELDS as $field)if(!empty($f[$field]))$q->where('a.'.$field,$f[$field]);
        return $q->when($f['student_id']??null,fn($q,$v)=>$q->where('a.gep_student_id',$v))
            ->when($f['status']??null,fn($q,$v)=>$q->where('a.status',$v))->whereBetween('a.attendance_date',[$f['from'],$f['to']]);
    }
    public function index(Request $request)
    {
        if($request->input('tab')==='records')return app(GepAttendanceReportController::class)->index($request);
        abort_unless(Access::allows($request->user()),403);
        $filters=$this->filters($request);$tab=$filters['tab']??'daily';$campuses=Access::campuses($request->user());
        $calendarCampuses=Access::campuses($request->user(),'settings');
        $allCampuses=$tab==='settings'&&isset($filters['campus_id'])&&(int)$filters['campus_id']===0;
        if($allCampuses)abort_unless($calendarCampuses->isNotEmpty(),403);
        if(!empty($filters['campus_id']))abort_unless($campuses->contains('id',(int)$filters['campus_id']),403);
        $terms=GepTermAssignment::with(['academicYear','term'])->get()->sortByDesc(fn($t)=>[$t->academicYear->academic_year,(int)$t->sort_order])->values();
        if(!isset($filters['term_assignment_id']))$filters['term_assignment_id']=$terms->firstWhere('lifecycle_status','started')?->id??$terms->first()?->id;
        $filters['date']=$filters['date']??now('Asia/Phnom_Penh')->toDateString();
        $filters['from']=$filters['from']??substr($filters['date'],0,7).'-01';$filters['to']=$filters['to']??$filters['date'];
        $q=$this->enrollmentQuery($filters,$campuses->pluck('id'));
        // Record filters use stored placements, so later transfers do not hide historical classes.
        if($tab==='records')$q=DB::table('tb_gep_attendance')->whereIn('campus_id',$campuses->pluck('id'))->where('term_assignment_id',$filters['term_assignment_id']??0)->whereNull('deleted_at');
        if($tab==='settings'){$options=['campus_id'=>$campuses];foreach(array_diff(self::FIELDS,['campus_id']) as $key){unset($filters[$key]);$options[$key]=collect();}$options['students']=collect();unset($filters['student_id']);}
        else $options=$this->options($q,$filters,$campuses);
        $ready=collect(['term_assignment_id',...self::FIELDS])->every(fn($key)=>!empty($filters[$key]));
        $calendar=!empty($filters['campus_id'])&&!empty($filters['term_assignment_id'])?$this->calendarData((int)$filters['term_assignment_id'],(int)$filters['campus_id']):null;
        $calendarVersions=[];$calendarSource=null;$calendarMixed=false;
        if($allCampuses&&!empty($filters['term_assignment_id'])){
            foreach($calendarCampuses as $campus){
                $saved=$this->calendarData((int)$filters['term_assignment_id'],(int)$campus->id);
                $calendarVersions[$campus->id]=$saved['version'];
                if($calendar===null){$calendar=$saved;$calendarSource=$campus->campus_name_en;}
                elseif($calendar['weekdays']!==$saved['weekdays']||$calendar['holidays']!==$saved['holidays'])$calendarMixed=true;
            }
        }
        $availability=$calendar&&!$allCampuses?$this->availability($filters):['allowed'=>false,'reason'=>null];
        $students=$ready?$this->rosterQuery($filters)->get()->unique('gep_student_id')->sortBy(fn($e)=>$e->gepStudent->profile['full_name_en']??'')->values():collect();
        if(!empty($filters['student_id']))$students=$students->where('gep_student_id',(int)$filters['student_id'])->values();
        $families=\App\Models\GepFamily::whereIn('family_number',$students->map(fn($row)=>$row->gepStudent->profile['family_number']??'')->filter()->unique())->get()->keyBy('family_number');
        $familyInformation=$students->mapWithKeys(function($row)use($families,$campuses){
            $student=$row->gepStudent;
            $family=$families->get($student->profile['family_number']??'');
            $parents=$family?($family->parent_information??[]):$student->familyInformation();
            if(!$parents&&$student->student_id&&$student->student?->enrollments()->whereIn('campus_id',$campuses->pluck('id'))->exists())
                $parents=\App\Support\GepWesternFamily::parents($student->student);
            return [$student->id=>$parents];
        });
        $marks=DB::table('tb_gep_attendance as a')->leftJoin('users as author','author.id','=','a.created_by')->where('a.attendance_date',$filters['date'])->whereIn('a.gep_student_id',$students->pluck('gep_student_id'))->select('a.*','author.name as added_by_name')->get()->keyBy('gep_student_id');
        $flags=collect(['view',...array_keys(Access::ACTIONS)])->mapWithKeys(fn($action)=>[$action=>!empty($filters['campus_id'])&&Access::allows($request->user(),$action,(int)$filters['campus_id'])])->all();
        if($allCampuses)$flags['settings']=true;
        $perPage=$filters['perPage']??15;$recordQuery=$this->records($filters,$campuses->pluck('id'));$size=$perPage==='all'?max(1,(clone $recordQuery)->count()):(int)$perPage;
        $records=$recordQuery->select('a.*','s.student_identifier','s.profile','u.name as updated_name','c.campus_name_en','l.level_name','cl.class_name','ct.type_name','g.session_name')->orderByDesc('a.attendance_date')->orderBy('s.student_identifier')->paginate($size)->withQueryString();
        $summary=$tab==='records'?(clone $recordQuery)->reorder()->select('a.status',DB::raw('count(*) as total'))->groupBy('a.status')->pluck('total','status'):
            $marks->filter(fn($m)=>!$m->deleted_at&&(int)$m->term_assignment_id===(int)($filters['term_assignment_id']??0)&&collect(self::FIELDS)->every(fn($key)=>(int)$m->$key===(int)($filters[$key]??0)))->countBy('status');
        $leaves=DB::table('tb_gep_attendance_leave as l')->join('tb_gep_student as s','s.id','=','l.gep_student_id')->leftJoin('users as u','u.id','=','l.created_by')
            ->whereIn('l.campus_id',$campuses->pluck('id'))->where('l.term_assignment_id',$filters['term_assignment_id']??0)
            ->when($filters['campus_id']??null,fn($q,$id)=>$q->where('l.campus_id',$id))->when($filters['student_id']??null,fn($q,$id)=>$q->where('l.gep_student_id',$id))
            ->orderByDesc('l.id')->limit(100)->get(['l.*','s.student_identifier','s.profile','u.name as created_name']);
        $leaveStudents=$ready?$this->rosterQuery($filters)->get()->unique('gep_student_id')->values():collect();
        return view('gep.attendance',compact('filters','tab','campuses','terms','options','ready','calendar','availability','students','familyInformation','marks','flags','records','perPage','summary','allCampuses','calendarCampuses','calendarVersions','calendarSource','calendarMixed','leaves','leaveStudents')+['statuses'=>self::STATUSES]);
    }
    private function scope(Request $request): array
    {
        $f=$request->validate(array_fill_keys(['term_assignment_id',...self::FIELDS],['required','integer'])+['date'=>['required','date_format:Y-m-d']]);
        abort_unless(Access::allows($request->user(),'view',(int)$f['campus_id']),403);
        return $f;
    }
    private function event(?object $before,?object $after,string $action,Request $request,?string $reason=null): void
    {
        $row=$after??$before;
        DB::table('tb_gep_attendance_events')->insert(['attendance_id'=>$row->id,'campus_id'=>$row->campus_id,'gep_student_id'=>$row->gep_student_id,'action'=>$action,
            'before_values'=>$before?json_encode($before,JSON_THROW_ON_ERROR):null,'after_values'=>$after?json_encode($after,JSON_THROW_ON_ERROR):null,
            'reason'=>$reason,'user_id'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function save(Request $request)
    {
        $f=$this->scope($request);
        $data=$request->validate(['marks'=>['required','array','min:1','max:500'],'marks.*.enrollment_id'=>['required','integer','distinct'],
            'marks.*.version'=>['required','integer','min:0'],'marks.*.status'=>['required',Rule::in(array_keys(self::STATUSES))],
            'marks.*.missed_sessions'=>['required','integer','between:0,99'],'marks.*.remarks'=>['nullable','string','max:500'],
            'only_blank'=>['sometimes','boolean']]);
        $saved=DB::transaction(function()use($f,$data,$request){
            DB::table('tb_school_info')->where('id',$f['campus_id'])->lockForUpdate()->first();
            GepTermAssignment::whereKey($f['term_assignment_id'])->lockForUpdate()->firstOrFail();
            $availability=$this->availability($f);
            if(!$availability['allowed'])throw ValidationException::withMessages(['date'=>$availability['reason']]);
            if(!\App\Support\AttendanceEntryWindow::recent($f['date']))abort_unless(Access::allows($request->user(),'edit',(int)$f['campus_id']),403,'Attendance older than seven days requires Edit permission.');
            $rows=$this->rosterQuery($f)->whereIn('id',array_column($data['marks'],'enrollment_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if($rows->count()!==count($data['marks']))throw ValidationException::withMessages(['marks'=>'The class roster changed. Refresh the page before saving.']);
            $seen=[];
            foreach($data['marks'] as $mark){
                $row=$rows[$mark['enrollment_id']];
                if(isset($seen[$row->gep_student_id]))throw ValidationException::withMessages(['marks'=>'A student cannot be marked twice on the same date.']);$seen[$row->gep_student_id]=true;
                $old=DB::table('tb_gep_attendance')->where('gep_student_id',$row->gep_student_id)->where('attendance_date',$f['date'])->lockForUpdate()->first();
                // A different term/class register must never be silently overwritten, including deleted records.
                if($old&&((int)$old->term_assignment_id!==(int)$f['term_assignment_id']||(int)$old->campus_id!==(int)$f['campus_id']||(int)$old->enrollment_id!==$row->id))
                    throw ValidationException::withMessages(['marks'=>'This student already has attendance in another register on this date. Correct the original record.']);
                if($old&&collect(self::FIELDS)->contains(fn($key)=>(int)$old->$key!==(int)$f[$key]))throw ValidationException::withMessages(['marks'=>'This student has attendance in a different class or group. The original placement must be preserved.']);
                if(($data['only_blank']??false)&&$old&&!$old->deleted_at)continue;
                if($old&&!$old->deleted_at&&$old->leave_id)throw ValidationException::withMessages(['marks'=>'This attendance belongs to approved leave. Cancel the remaining leave before changing it.']);
                abort_if((int)($old->version??0)!==(int)$mark['version'],409,'Another staff member changed attendance. Reload before saving.');
                abort_unless(Access::allows($request->user(),$old&&!$old->deleted_at?'edit':'create',(int)$f['campus_id']),403);
                $values=['enrollment_id'=>$row->id,'gep_student_id'=>$row->gep_student_id,'term_assignment_id'=>$f['term_assignment_id'],'attendance_date'=>$f['date'],
                    'status'=>$mark['status'],'missed_sessions'=>$mark['status']==='P'?0:$mark['missed_sessions'],'remarks'=>$mark['remarks']??null,'version'=>(int)($old->version??0)+1,
                    'updated_by'=>$request->user()->id,'updated_at'=>now(),'deleted_at'=>null,'leave_id'=>null];
                foreach(self::FIELDS as $key)$values[$key]=$row->$key;
                if($old){$id=$old->id;DB::table('tb_gep_attendance')->where('id',$id)->update($values);}
                else $id=DB::table('tb_gep_attendance')->insertGetId($values+['created_by'=>$request->user()->id,'created_at'=>now()]);
                $this->event($old,DB::table('tb_gep_attendance')->where('id',$id)->first(),$old?($old->deleted_at?'restored':'updated'):'created',$request);
            }
        return DB::table('tb_gep_attendance as a')->leftJoin('users as author','author.id','=','a.created_by')->where('a.attendance_date',$f['date'])->where('a.campus_id',$f['campus_id'])->where('a.term_assignment_id',$f['term_assignment_id'])
            ->whereIn('a.enrollment_id',array_column($data['marks'],'enrollment_id'))->whereNull('a.deleted_at')->select('a.*','author.name as added_by_name')->get()->map(fn($mark)=>[
                'enrollment_id'=>(int)$mark->enrollment_id,'version'=>(int)$mark->version,
                'added_by'=>['name'=>$mark->added_by_name??'Former user','at'=>CarbonImmutable::parse($mark->created_at)->format('d-M-Y H:i')],
                'can_edit'=>!$mark->leave_id&&Access::allows($request->user(),'edit',(int)$mark->campus_id),
                'history_url'=>route('gep.attendance.history',$mark->id),
                'delete_url'=>!$mark->leave_id&&Access::allows($request->user(),'delete',(int)$mark->campus_id)?route('gep.attendance.delete',$mark->id):null,
            ]);
        });
        return response()->json(['message'=>'GEP attendance saved successfully.','saved'=>$saved]);
    }
    public function present(Request $request)
    {
        $f=$this->scope($request);abort_unless(Access::allows($request->user(),'create',(int)$f['campus_id']),403);
        $count=DB::transaction(function()use($request,$f){
            DB::table('tb_school_info')->where('id',$f['campus_id'])->lockForUpdate()->first();
            $availability=$this->availability($f);if(!$availability['allowed'])throw ValidationException::withMessages(['date'=>$availability['reason']]);
            if($f['date']<now('Asia/Phnom_Penh')->toDateString())abort_unless(Access::allows($request->user(),'edit',(int)$f['campus_id']),403);
            $rows=$this->rosterQuery($f)->get()->unique('gep_student_id');
            $existing=DB::table('tb_gep_attendance')->where('attendance_date',$f['date'])->whereIn('gep_student_id',$rows->pluck('gep_student_id'))->lockForUpdate()->get()->keyBy('gep_student_id');
            $marks=[];
            foreach($rows as $row){$old=$existing->get($row->gep_student_id);
                if($old&&(!$old->deleted_at||(int)$old->enrollment_id!==$row->id||collect(self::FIELDS)->contains(fn($key)=>(int)$old->$key!==(int)$f[$key])))continue;
                $marks[]=['enrollment_id'=>$row->id,'version'=>(int)($old->version??0),'status'=>'P','missed_sessions'=>0,'remarks'=>null];
            }
            foreach(array_chunk($marks,500) as $batch){$nested=Request::create('/gep/attendance/marks','POST',$f+['marks'=>$batch,'only_blank'=>true]);$nested->setUserResolver(fn()=>$request->user());$this->save($nested);}
            return count($marks);
        });
        return response()->json(['message'=>$count.' blank student records marked Present. Existing attendance and approved leave were preserved.','count'=>$count]);
    }
    public function leave(Request $request)
    {
        $f=$this->scope($request);abort_unless(Access::allows($request->user(),'leave-create',(int)$f['campus_id']),403);
        $data=$request->validate(['enrollment_id'=>['required','integer'],'start_date'=>['required','date_format:Y-m-d'],'end_date'=>['required','date_format:Y-m-d','after_or_equal:start_date'],
            'reason'=>['required','string','max:500'],'missed_sessions'=>['required','integer','between:0,99']]);
        $start=CarbonImmutable::parse($data['start_date']);$end=CarbonImmutable::parse($data['end_date']);
        if($start->diffInDays($end)>89)throw ValidationException::withMessages(['end_date'=>'Record up to 90 calendar days per leave request.']);
        if($data['start_date']<now('Asia/Phnom_Penh')->toDateString())abort_unless(Access::allows($request->user(),'edit',(int)$f['campus_id']),403,'Past leave requires Edit permission.');
        $count=DB::transaction(function()use($f,$data,$request,$start,$end){
            DB::table('tb_school_info')->where('id',$f['campus_id'])->lockForUpdate()->first();
            $term=GepTermAssignment::whereKey($f['term_assignment_id'])->lockForUpdate()->firstOrFail();
            if(($term->start_date&&$data['start_date']<$term->start_date)||($term->end_date&&$data['end_date']>$term->end_date))throw ValidationException::withMessages(['end_date'=>'The entire leave period must be within the selected term.']);
            $calendar=$this->calendarData((int)$f['term_assignment_id'],(int)$f['campus_id']);$days=[];
            for($day=$start;$day->lessThanOrEqualTo($end);$day=$day->addDay()){
                $date=$day->toDateString();if(!in_array($day->dayOfWeek,$calendar['weekdays'],true)||isset($calendar['holidays'][$date]))continue;
                $row=$this->rosterQuery([...$f,'date'=>$date])->whereKey($data['enrollment_id'])->lockForUpdate()->first();
                if(!$row)throw ValidationException::withMessages(['enrollment_id'=>'The student is not enrolled in this class for the whole leave period.']);
                $old=DB::table('tb_gep_attendance')->where('gep_student_id',$row->gep_student_id)->where('attendance_date',$date)->lockForUpdate()->first();
                if($old&&(!$old->deleted_at||(int)$old->enrollment_id!==$row->id||collect(self::FIELDS)->contains(fn($key)=>(int)$old->$key!==(int)$f[$key])))
                    throw ValidationException::withMessages(['start_date'=>'Attendance or leave already exists on '.$day->format('d-M-Y').'. No leave was saved.']);
                $days[]=[$date,$row,$old];
            }
            if(!$days)throw ValidationException::withMessages(['start_date'=>'No school days fall within this leave period.']);
            $first=$days[0][1];$id=DB::table('tb_gep_attendance_leave')->insertGetId(['enrollment_id'=>$first->id,'gep_student_id'=>$first->gep_student_id,'term_assignment_id'=>$f['term_assignment_id'],'campus_id'=>$f['campus_id'],
                'start_date'=>$data['start_date'],'end_date'=>$data['end_date'],'reason'=>$data['reason'],'missed_sessions'=>$data['missed_sessions'],'created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            foreach($days as [$date,$row,$old]){
                $values=['enrollment_id'=>$row->id,'gep_student_id'=>$row->gep_student_id,'term_assignment_id'=>$f['term_assignment_id'],'attendance_date'=>$date,'status'=>'E',
                    'missed_sessions'=>$data['missed_sessions'],'remarks'=>$data['reason'],'leave_id'=>$id,'deleted_at'=>null,'version'=>(int)($old->version??0)+1,'updated_by'=>$request->user()->id,'updated_at'=>now()];
                foreach(self::FIELDS as $key)$values[$key]=$row->$key;
                if($old){$markId=$old->id;DB::table('tb_gep_attendance')->where('id',$markId)->update($values);}
                else $markId=DB::table('tb_gep_attendance')->insertGetId($values+['created_by'=>$request->user()->id,'created_at'=>now()]);
                $this->event($old,DB::table('tb_gep_attendance')->where('id',$markId)->first(),'approved_leave',$request);
            }
            return count($days);
        });
        return response()->json(['message'=>'Approved leave recorded for '.$count.' school days as E — Excused Absence. Weekends and holidays follow the campus calendar.','count'=>$count]);
    }
    public function cancelLeave(Request $request,int $leave)
    {
        $data=$request->validate(['version'=>['required','integer','min:1'],'reason'=>['required','string','max:500']]);
        $initial=DB::table('tb_gep_attendance_leave')->where('id',$leave)->first();abort_unless($initial,404);
        abort_unless(Access::allows($request->user(),'leave-cancel',(int)$initial->campus_id),403);
        DB::transaction(function()use($initial,$data,$request){
            DB::table('tb_school_info')->where('id',$initial->campus_id)->lockForUpdate()->first();
            $row=DB::table('tb_gep_attendance_leave')->where('id',$initial->id)->lockForUpdate()->first();
            abort_if($row->status!=='approved'||(int)$row->version!==(int)$data['version'],409,'This leave record changed. Reload before cancelling.');
            $marks=DB::table('tb_gep_attendance')->where('leave_id',$row->id)->whereNull('deleted_at')->where('attendance_date','>=',now('Asia/Phnom_Penh')->toDateString())->lockForUpdate()->get();
            if($marks->isEmpty())throw ValidationException::withMessages(['leave'=>'This leave has no remaining days to cancel. Past attendance is preserved.']);
            foreach($marks as $mark){DB::table('tb_gep_attendance')->where('id',$mark->id)->update(['deleted_at'=>now(),'version'=>$mark->version+1,'updated_by'=>$request->user()->id,'updated_at'=>now()]);
                $this->event($mark,DB::table('tb_gep_attendance')->where('id',$mark->id)->first(),'leave_cancelled',$request,$data['reason']);}
            DB::table('tb_gep_attendance_leave')->where('id',$row->id)->update(['status'=>'cancelled','version'=>$row->version+1,'cancelled_by'=>$request->user()->id,'cancelled_at'=>now(),'cancellation_reason'=>$data['reason'],'updated_at'=>now()]);
        });
        return response()->json(['message'=>'Remaining leave cancelled. Earlier attendance and all audit history were preserved.']);
    }
    public function delete(Request $request,int $attendance)
    {
        $data=$request->validate(['version'=>['required','integer','min:1'],'reason'=>['required','string','max:500']]);
        $initial=DB::table('tb_gep_attendance')->where('id',$attendance)->first();abort_unless($initial,404);
        abort_unless(Access::allows($request->user(),'delete',(int)$initial->campus_id),403);
        DB::transaction(function()use($attendance,$initial,$data,$request){
            DB::table('tb_school_info')->where('id',$initial->campus_id)->lockForUpdate()->first();
            $old=DB::table('tb_gep_attendance')->where('id',$attendance)->lockForUpdate()->first();
            abort_if($old->deleted_at||(int)$old->version!==(int)$data['version'],409,'This record changed. Reload before deleting.');
            abort_if($old->leave_id,422,'Cancel the remaining approved leave first. Leave attendance cannot be deleted individually.');
            DB::table('tb_gep_attendance')->where('id',$attendance)->update(['deleted_at'=>now(),'version'=>$old->version+1,'updated_by'=>$request->user()->id,'updated_at'=>now()]);
            $this->event($old,DB::table('tb_gep_attendance')->where('id',$attendance)->first(),'deleted',$request,$data['reason']);
        });
        return response()->json(['message'=>'Attendance deleted. The audit history is retained.']);
    }
    public function history(Request $request,int $attendance)
    {
        $mark=DB::table('tb_gep_attendance')->where('id',$attendance)->first();abort_unless($mark,404);
        abort_unless(Access::allows($request->user(),'view',(int)$mark->campus_id),403);
        $events=DB::table('tb_gep_attendance_events as e')->leftJoin('users as u','u.id','=','e.user_id')->where('e.attendance_id',$attendance)->where('e.campus_id',$mark->campus_id)->orderByDesc('e.id')->get(['e.*','u.name']);
        return response()->json(['events'=>$events->map(function($e){
            $before=json_decode($e->before_values??'null',true);$after=json_decode($e->after_values??'null',true);
            return ['action'=>ucfirst($e->action),'by'=>$e->name??'Former user','at'=>CarbonImmutable::parse($e->created_at)->format('d-M-Y H:i'),
                'before'=>$before?['status'=>$before['status'],'sessions'=>$before['missed_sessions'],'remarks'=>$before['remarks']]:null,
                'after'=>$after?['status'=>$after['status'],'sessions'=>$after['missed_sessions'],'remarks'=>$after['remarks']]:null,'reason'=>$e->reason];
        })]);
    }
    public function calendar(Request $request)
    {
        $data=$request->validate(['term_assignment_id'=>['required','integer','exists:tb_gep_term_assignment,id'],'campus_id'=>['required','integer'],
            'version'=>['required','integer','min:0'],'calendar_versions'=>['sometimes','array'],'calendar_versions.*'=>['required','integer','min:0'],'weekdays'=>['required','array','min:1','max:7'],'weekdays.*'=>['required','integer','between:0,6','distinct'],
            'holidays'=>['present','array','max:366'],'holidays.*.date'=>['required','date_format:Y-m-d','distinct'],'holidays.*.name'=>['required','string','max:200']]);
        $all=(int)$data['campus_id']===0;
        $targets=$all?Access::campuses($request->user(),'settings')->pluck('id')->sort()->values():collect([(int)$data['campus_id']]);
        abort_unless($targets->isNotEmpty(),403);
        foreach($targets as $id)abort_unless(Access::allows($request->user(),'settings',(int)$id),403);
        if($all){
            $submitted=array_map('intval',array_keys($data['calendar_versions']??[]));sort($submitted);
            abort_if($submitted!==$targets->all(),409,'The permitted campus list changed. Reload Attendance Setting before applying to all campuses.');
        }
        DB::transaction(function()use($data,$request,$targets,$all){
            DB::table('tb_school_info')->whereIn('id',$targets)->orderBy('id')->lockForUpdate()->get();
            foreach($targets as $campusId){
            $scope=['term_assignment_id'=>$data['term_assignment_id'],'campus_id'=>$campusId];
            $before=DB::table('tb_gep_attendance_calendar')->where($scope)->lockForUpdate()->first();
            $version=$all?(int)$data['calendar_versions'][$campusId]:(int)$data['version'];
            abort_if((int)($before->version??0)!==$version,409,'A campus calendar changed. Reload before saving. No calendars were updated.');
            $days=array_map('intval',$data['weekdays']);sort($days);$holidays=[];foreach($data['holidays'] as $holiday)$holidays[$holiday['date']]=$holiday['name'];ksort($holidays);
            $values=['weekdays'=>json_encode($days),'holidays'=>json_encode((object)$holidays),'version'=>$version+1,'updated_by'=>$request->user()->id,'updated_at'=>now()];
            if($before)DB::table('tb_gep_attendance_calendar')->where('id',$before->id)->update($values);
            else DB::table('tb_gep_attendance_calendar')->insert($scope+$values+['created_at'=>now()]);
            DB::table('tb_gep_attendance_events')->insert(['campus_id'=>$campusId,'action'=>'calendar_updated','before_values'=>$before?json_encode($before):null,
                'after_values'=>json_encode($scope+$values),'user_id'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            }
        });
        return response()->json(['message'=>$all?'GEP school calendar applied to all '.$targets->count().' permitted campuses successfully.':'GEP school calendar saved successfully.']);
    }
    public function export(Request $request)
    {
        abort_unless(Access::allows($request->user(),'export'),403);$f=$this->filters($request);
        $f['from']=$f['from']??now('Asia/Phnom_Penh')->startOfMonth()->toDateString();$f['to']=$f['to']??now('Asia/Phnom_Penh')->toDateString();
        $campuses=Access::campuses($request->user(),'export')->pluck('id');
        if(!empty($f['campus_id']))abort_unless($campuses->contains((int)$f['campus_id']),403);
        $query=$this->records($f,$campuses)->select('a.*','s.student_identifier','s.profile')->orderBy('a.id');
        return response()->streamDownload(function()use($query){
            $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
            fputcsv($out,['student_id','student_name','attendance_date','attendance','missed_sessions','reason','term_assignment_id','campus_id','level_id','class_id','class_type_id','group_id'],',','"','');
            foreach($query->cursor() as $r){$name=json_decode($r->profile,true)['full_name_en']??'';$values=[$r->student_identifier,$name,$r->attendance_date,$r->status,$r->missed_sessions,$r->remarks,$r->term_assignment_id,$r->campus_id,$r->level_id,$r->class_id,$r->class_type_id,$r->group_id];
                fputcsv($out,array_map(fn($v)=>is_string($v)&&preg_match('/^[=+@\-\t\r\n]/u',$v)?"'".$v:$v,$values),',','"','');}fclose($out);
        },'gep-attendance-'.now()->format('Ymd-His').'.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }
}
