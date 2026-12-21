<?php
namespace App\Services;

use App\Models\{User,StudentEnrollment,GepEnrollment,StudentSupportCase,StudentSupportAppointment};
use App\Support\{StudentSupportPermissions as Access,ProgramWorkspace};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Carbon\Carbon;

class StudentSupport
{
    public const TIMEZONE='Asia/Phnom_Penh';
    public const TYPES=['counselling'=>'Counselling','discipline'=>'Discipline review','parent_meeting'=>'Parent / guardian meeting','mediation'=>'Mediation','follow_up'=>'Follow-up'];
    public const ACTIVE=['scheduled','confirmed','checked_in'];
    public const STATUSES=['scheduled','confirmed','checked_in','completed','cancelled','no_show'];
    public function program(Request $r): string
    {
        $program=ProgramWorkspace::selected($r->user());
        abort_unless(in_array($program,['wis','gep'],true),403,'Select an authorized workspace.');
        abort_if($r->filled('program')&&$r->input('program')!==$program,409,'The workspace changed. Refresh this page before saving.');
        return $program;
    }
    public function academicYears(string $program)
    {
        $model=$program==='wis'?new \App\Models\AcademicYear:new \App\Models\GepAcademicYear;
        return $model->newQuery()->orderByDesc('academic_year')->get(['id','academic_year']);
    }
    public function filterAcademicYear($query,Request $request,string $program)
    {
        $request->validate(['academic_year_id'=>'nullable|integer|min:1']);
        if(!$request->filled('academic_year_id'))return $query;
        $year=$request->integer('academic_year_id');
        $model=$program==='wis'?new \App\Models\AcademicYear:new \App\Models\GepAcademicYear;
        abort_unless($model->newQuery()->whereKey($year)->exists(),422,'Select a valid academic year.');
        // Keep historical records linked to enrollments that have since been withdrawn or deleted.
        $enrollments=$program==='wis'
            ?DB::table('tb_student_enrollment')->select('id')->where('academic_year_id',$year)
            :DB::table('tb_gep_enrollment')->select('id')->whereIn('term_assignment_id',DB::table('tb_gep_term_assignment')->select('id')->where('academic_year_id',$year));
        return $query->whereIn('enrollment_id',$enrollments);
    }
    public function cases(User $user,string $program)
    {
        return StudentSupportCase::where('program',$program)->whereIn('campus_id',Access::campuses($user))->where(function($q)use($user){
            $q->where(function($d)use($user){$d->where('kind','discipline')->whereIn('campus_id',Access::campuses($user,'discipline'));})
              ->orWhere(function($c)use($user){$c->where('kind','counselling')->whereIn('campus_id',Access::campuses($user,'counselling'))->where(function($assigned)use($user){$assigned->where('assigned_to',$user->id)->orWhereIn('campus_id',Access::campuses($user,'counselling-all'));});});
        });
    }
    public function canRead(User $user,StudentSupportCase $case): bool
    {
        return $this->cases($user,$case->program)->whereKey($case->id)->exists();
    }
    public function caseAccess(Request $r,StudentSupportCase $case,bool $edit=false): void
    {
        abort_unless($case->program===$this->program($r)&&$this->canRead($r->user(),$case),403);
        if($edit)abort_unless(Access::allows($r->user(),$case->kind.'-manage',(int)$case->campus_id),403);
    }
    public function appointments(User $user,string $program,bool $calendar=false)
    {
        return StudentSupportAppointment::where('program',$program)->whereIn('campus_id',Access::campuses($user))->where(function($q)use($user,$calendar){
            $q->whereIn('campus_id',Access::campuses($user,'appointments-campus'));
            if($calendar)$q->orWhereIn('campus_id',Access::campuses($user,'calendar'));
            $q->orWhere(function($own)use($user){$own->whereIn('campus_id',Access::campuses($user,'appointments'))->where(function($staff)use($user){$staff->where('created_by',$user->id)->orWhere('host_id',$user->id)->orWhereJsonContains('staff_ids',$user->id);});});
        });
    }
    public function canSeeMeeting(User $user,StudentSupportAppointment $a): bool
    {
        return Access::allows($user,'appointments-campus',(int)$a->campus_id)||
            (Access::allows($user,'appointments',(int)$a->campus_id)&&((int)$a->created_by===(int)$user->id||in_array((int)$user->id,$a->staff_ids,true)));
    }
    public function meetingAccess(Request $r,StudentSupportAppointment $a,bool $edit=false): void
    {
        abort_unless($a->program===$this->program($r)&&$this->canSeeMeeting($r->user(),$a),403);
        if($edit)abort_unless(Access::allows($r->user(),'appointments-campus',(int)$a->campus_id)||Access::allows($r->user(),'appointments-manage',(int)$a->campus_id),403);
    }
    public function enrollment(string $program,int $id,int $campus): array
    {
        if($program==='wis'){
            $e=StudentEnrollment::with(['student','academicYear','grade','schoolClass'])->where('status',1)->whereIn('enrollment_status',['active','completed'])->where('campus_id',$campus)->findOrFail($id);
            return ['student_key'=>$e->student_id,'enrollment_id'=>$e->id,'student_code'=>$e->student->student_id,'student_name'=>$e->student->full_name_en,
                'academic_label'=>$e->academicYear?->academic_year??'','class_label'=>trim(($e->grade?->grade_short_name??'').' '.($e->schoolClass?->class_name??'')),
                'student_gender'=>$e->student->gender,'student_name_kh'=>$e->student->full_name_kh,'student_photo'=>$e->student->photo_path];
        }
        $e=GepEnrollment::with(['gepStudent.student','termAssignment.academicYear','termAssignment.term','level','schoolClass'])->whereIn('enrollment_status',['active','completed'])->where('campus_id',$campus)->findOrFail($id);
        $g=$e->gepStudent;$profile=$g->profile??[];
        return ['student_key'=>$g->id,'enrollment_id'=>$e->id,'student_code'=>$g->student_identifier?:$g->student?->student_id?:$g->gep_code,
            'student_name'=>$profile['full_name_en']??$profile['name_en']??$g->student?->full_name_en??$g->gep_code,
            'academic_label'=>($e->termAssignment?->academicYear?->year??$e->termAssignment?->academicYear?->academic_year??'').' / '.($e->termAssignment?->term?->term_name??''),
            'class_label'=>trim(($e->level?->level_name??'').' '.($e->schoolClass?->class_name??'')),
            'student_gender'=>$profile['gender']??$g->student?->gender,'student_name_kh'=>$profile['full_name_kh']??$g->student?->full_name_kh,'student_photo'=>$g->photo_path?:$g->student?->photo_path];
    }
    public function candidates()
    {
        $key=self::class.'.staff-candidates';
        if(request()->attributes->has($key))return request()->attributes->get($key);
        $users=User::where('status',1)->where(function($q){
            $q->whereHas('roles',fn($roles)=>$roles->where('access_roles.status',1)->where(fn($grants)=>$grants->where('code','super-admin')->orWhereHas('permissions',fn($p)=>$p->where('module',Access::MODULE))))
                ->orWhereHas('permissionOverrides',fn($p)=>$p->where('module',Access::MODULE)->where('access_user_permission_overrides.allowed',true))
                ->orWhereHas('department.permissions',fn($p)=>$p->where('module',Access::MODULE));
        })->orderBy('name')->get();
        $users->each(fn($u)=>$u->beginAccessRequest());request()->attributes->set($key,$users);return $users;
    }
    public function staff(int $campus,string $action='appointments-manage',?string $program=null)
    {
        return $this->candidates()->filter(fn($u)=>(Access::allows($u,$action,$campus)||($action==='appointments-manage'&&Access::allows($u,'appointments-campus',$campus)))&&Access::allows($u,'appointments',$campus)&&(!$program||isset(ProgramWorkspace::available($u)[$program])))->values();
    }
    public function directory()
    {
        return \App\Models\Staff::query()->select(['id','staff_code','name_en','name_kh','gender','photo_path','phone','work_email','email','position_id','department_id','primary_campus_id'])
            ->where('status',true)->where('employment_status','active')
            ->whereHas('department',fn($department)=>$department->whereIn(DB::raw('LOWER(TRIM(name))'),['school counselling','school counselling department']))
            ->with(['position:id,name','department:id,name','primaryCampus:id,campus_name_en','campuses'=>fn($assigned)=>$assigned->where('hrm_staff_campuses.status',true)->orderBy('campus_name_en')])
            ->get()->each(function($person){
                $person->directory_campus=$person->primaryCampus?->campus_name_en?:($person->campuses->first()?->campus_name_en?:'Campus not assigned');
            })->sort(function($left,$right){
                foreach(['directory_campus', 'position', 'name'] as $key){
                    $a=match($key){'position'=>$left->position?->name??'','name'=>$left->name_en?:$left->name_kh,default=>$left->directory_campus};
                    $b=match($key){'position'=>$right->position?->name??'','name'=>$right->name_en?:$right->name_kh,default=>$right->directory_campus};
                    if($order=strnatcasecmp(trim($a??''),trim($b??'')))return $order;
                }
                return $left->id<=>$right->id;
            })->values();
    }
    public function settings(string $program,int $campus): array
    {
        $row=DB::table('student_support_settings')->where(compact('program'))->where('campus_id',$campus)->first();
        return array_replace(['rooms'=>['Student Affairs Office','Counselling Room'],'categories'=>['Attendance','Behaviour','Peer relationships','Academic support','Family support','Wellbeing','Other'],
            'days'=>[1,2,3,4,5,6],'opens'=>'07:00','closes'=>'17:30','buffer'=>10,'invitation_template'=>'You are invited to a school meeting. Please contact the school if you need to reschedule.'], $row?json_decode($row->data,true):[]);
    }
    public function audit(Request $r,string $action,?StudentSupportCase $case=null,?StudentSupportAppointment $meeting=null,array $metadata=[]): void
    {
        DB::table('student_support_events')->insert(['program'=>$case?->program??$meeting->program,'campus_id'=>$case?->campus_id??$meeting->campus_id,
            'case_id'=>$case?->id??$meeting?->case_id,'appointment_id'=>$meeting?->id,'user_id'=>$r->user()->id,'action'=>$action,'metadata'=>json_encode($metadata,JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
    }
    public function lockedCase(Request $r,int $id): StudentSupportCase
    {
        $case=StudentSupportCase::whereKey($id)->lockForUpdate()->firstOrFail();
        $this->caseAccess($r,$case,true);
        abort_if($case->status==='closed',422,'Reopen this case before adding or changing records.');
        return $case;
    }
    public function version($model,int $version): void
    {
        abort_unless((int)$model->version===$version,409,'This record changed. Refresh before saving again.');
    }
    public function bookedTime(string $value): Carbon
    {
        return Carbon::createFromFormat('!Y-m-d\TH:i',$value,self::TIMEZONE)->utc();
    }
    /** All writers lock the student, sorted staff rows and campus before checking overlaps. */
    public function book(Request $r,array $data,?StudentSupportAppointment $existing=null): array
    {
        $program=$this->program($r);if($existing)$this->meetingAccess($r,$existing,true);$campus=(int)($existing?->campus_id??$data['campus_id']);
        abort_unless(Access::allows($r->user(),'appointments-manage',$campus)||Access::allows($r->user(),'appointments-campus',$campus),403);
        $student=$existing?$existing->only(['student_key','enrollment_id','student_code','student_name']):$this->enrollment($program,(int)$data['enrollment_id'],$campus);
        $start=$this->bookedTime($data['starts_at']);$end=$this->bookedTime($data['ends_at']);
        $this->require($end->greaterThan($start)&&$start->diffInMinutes($end)<=240,'ends_at','Meetings must last between 1 minute and 4 hours.');
        $settings=$this->settings($program,$campus);
        $this->require(in_array($data['room'],$settings['rooms'],true),'room','Select a configured meeting room.');
        $staffIds=array_values(array_unique(array_map('intval',[(int)$data['host_id'],...($data['cohosts']??[])])));sort($staffIds);
        $eligibleStaff=$this->staff($campus,program:$program);
        foreach($staffIds as $id)$this->require($eligibleStaff->contains('id',$id),'host_id','Selected staff are not authorized for this campus.');
        if(!Access::allows($r->user(),'appointments-campus',$campus))$this->require(in_array($r->user()->id,$staffIds,true),'host_id','You must be a host or co-host of appointments you create.');
        $case=null;
        if(!empty($data['case_id'])){
            $case=StudentSupportCase::findOrFail($data['case_id']);
            if(!$existing||$existing->case_id!=$case->id)$this->caseAccess($r,$case);
            $this->require($case->program===$program&&$case->campus_id==$campus&&$case->student_key==$student['student_key'],'case_id','The case must belong to this student and campus.');
            $this->require($case->status!=='closed','case_id','Reopen the case before adding an appointment.');
        }
        $repeat=$existing?1:($data['repeat_count']??1);$created=[];$series=$repeat>1?(string)\Illuminate\Support\Str::uuid():null;
        return DB::transaction(function()use($r,$program,$campus,$student,$start,$end,$settings,$staffIds,$data,$existing,$repeat,$series,&$created){
            $personKey=$program==='wis'?(int)$student['student_key']:(int)DB::table('tb_gep_student')->where('id',$student['student_key'])->value('student_id');
            if($personKey)DB::table('tb_student')->where('id',$personKey)->lockForUpdate()->first();
            if($program==='gep')DB::table('tb_gep_student')->where('id',$student['student_key'])->lockForUpdate()->first();
            $lockedStaff=User::whereIn('id',$staffIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            DB::table('tb_school_info')->where('id',$campus)->lockForUpdate()->first();
            if($existing){$existing=StudentSupportAppointment::whereKey($existing->id)->lockForUpdate()->firstOrFail();$this->version($existing,(int)$data['version']);$this->require(in_array($existing->status,['scheduled','confirmed'],true),'status','Only scheduled or confirmed appointments can be rescheduled.');}
            for($i=0;$i<$repeat;$i++){
                $from=$start->copy()->addWeeks($i);$to=$end->copy()->addWeeks($i);
                $this->require($from->isFuture(),'starts_at','Appointments must start in the future.');
                $local=$from->copy()->timezone(self::TIMEZONE);$localEnd=$to->copy()->timezone(self::TIMEZONE);
                $this->require(($local->toDateString()===$localEnd->toDateString())&&in_array($local->dayOfWeekIso,array_map('intval',$settings['days']),true)&&$local->format('H:i')>=$settings['opens']&&$localEnd->format('H:i')<=$settings['closes'],'starts_at','This appointment is outside campus opening hours.');
                foreach($staffIds as $id){
                    $available=DB::table('student_support_availability')->where('user_id',$id)->value('data');
                    if($available){
                        $a=json_decode($available,true);$name=$lockedStaff->get($id)?->name??'Selected staff member';$date=$local->format('D, d M Y');
                        $this->require(!in_array($local->toDateString(),$a['unavailable_dates']??[],true),'starts_at',"$name has marked $date as unavailable. Choose another date.");
                        $this->require(in_array($local->dayOfWeekIso,array_map('intval',$a['days']),true),'starts_at',"$name is not available on $date according to their weekly schedule. Choose another day.");
                        $this->require($local->format('H:i')>=$a['opens']&&$localEnd->format('H:i')<=$a['closes'],'starts_at',"$name is available from {$a['opens']} to {$a['closes']} on $date (Cambodia time). Choose a time within these hours.");
                    }
                }
                $buffer=(int)$settings['buffer'];
                // Candidate scan includes both appointments' buffers, including appointments in another workspace.
                $busy=StudentSupportAppointment::whereIn('status',self::ACTIVE)->where('starts_at','<',$to->copy()->addMinutes(120))->where('ends_at','>',$from->copy()->subMinutes(120))->when($existing,fn($q)=>$q->where('id','!=',$existing->id))->get();
                foreach($busy as $other){
                    if($from->copy()->subMinutes($buffer)->gte($other->ends_at->copy()->addMinutes($other->buffer_minutes))||$to->copy()->addMinutes($buffer)->lte($other->starts_at->copy()->subMinutes($other->buffer_minutes)))continue;
                    $sameStudent=$other->program===$program&&$other->student_key==$student['student_key'];
                    if(!$sameStudent&&$personKey){$otherPerson=$other->program==='wis'?(int)$other->student_key:(int)DB::table('tb_gep_student')->where('id',$other->student_key)->value('student_id');$sameStudent=$otherPerson===$personKey;}
                    $collision=array_intersect($staffIds,$other->staff_ids)||$sameStudent||($other->campus_id==$campus&&mb_strtolower($other->room)===mb_strtolower($data['room']));
                    $this->require(!$collision,'starts_at','A selected staff member, student, or room already has a meeting at this time (including preparation time).');
                }
                $before=$existing?->only(['starts_at','ends_at','status','room','host_id']);
                $values=[...$student,'program'=>$program,'campus_id'=>$campus,'host_id'=>(int)$data['host_id'],'staff_ids'=>$staffIds,'case_id'=>$data['case_id']??null,'type'=>$data['type'],'title'=>$data['title'],
                    'starts_at'=>$from,'ends_at'=>$to,'room'=>$data['room'],'buffer_minutes'=>$buffer,'attendees'=>$data['attendees']??[],'invitation'=>$data['invitation']??null,
                    'status'=>'scheduled','reminder_minutes'=>(int)$data['reminder_minutes'],'reminder_at'=>$from->copy()->subMinutes((int)$data['reminder_minutes']),'reminded_at'=>null];
                unset($values['academic_label'],$values['class_label'],$values['student_gender'],$values['student_name_kh'],$values['student_photo']);
                if($existing){$existing->fill($values+['change_reason'=>$data['change_reason'],'version'=>$existing->version+1])->save();$meeting=$existing;}
                else $meeting=StudentSupportAppointment::create($values+['created_by'=>$r->user()->id,'series_id'=>$series]);
                $this->audit($r,$existing?'appointment.rescheduled':'appointment.created',meeting:$meeting,metadata:['before'=>$before,'starts_at'=>$from->toIso8601String(),'ends_at'=>$to->toIso8601String(),'reason'=>$data['change_reason']??null]);$created[]=$meeting;
            }
            return $created;
        });
    }
    public function require(bool $valid,string $field,string $message): void
    {
        if(!$valid)throw ValidationException::withMessages([$field=>$message]);
    }
}
