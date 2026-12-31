<?php
namespace App\Http\Controllers;

use App\Models\{User,SchoolInfo,StudentEnrollment,GepEnrollment,StudentSupportCase,StudentSupportAppointment,StudentSupportAction,StudentSupportNote,StudentSupportDocument};
use App\Services\StudentSupport;
use App\Support\StudentSupportPermissions as Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Validation\Rule;
use Carbon\Carbon;

class StudentSupportController
{
    public function __construct(private StudentSupport $support){}
    private function context(Request $r,bool $allCampuses=false): array
    {
        $program=$this->support->program($r);$ids=Access::campuses($r->user());abort_unless($ids,403);
        $default=in_array((int)$r->user()->active_campus_id,$ids,true)?$r->user()->active_campus_id:$ids[0];
        $campus=(int)($allCampuses?$ids[0]:($r->input('campus_id')?:$default));abort_unless(in_array($campus,$ids,true),403);
        return [$program,$campus,$ids];
    }
    public function index(Request $r)
    {
        $section=$r->input('section','dashboard');abort_unless(isset(Access::SECTIONS[$section]),404);
        $canFilterAllCampuses=$section==='reports'||(in_array($section,['dashboard','discipline'],true)&&(app(\App\Services\StudentDiscipline::class)->central($r->user())||Access::canViewAllDiscipline($r->user())));
        if($section==='dashboard'&&$r->missing('campus_id')&&$canFilterAllCampuses){$r->merge(['campus_id'=>'all']);$r->query->set('campus_id','all');}
        $allCampuses=$r->input('campus_id')==='all';abort_if($allCampuses&&!$canFilterAllCampuses,403);
        [$program,$campus,$ids]=$this->context($r,$allCampuses);
        $academicYears=$this->support->academicYears($program);
        if(in_array($section,['dashboard','discipline','reports'],true)&&$r->missing('academic_year_id')){
            $yearModel=$program==='wis'?new \App\Models\AcademicYear:new \App\Models\GepAcademicYear;
            if(\Illuminate\Support\Facades\Schema::hasColumn($yearModel->getTable(),'lifecycle_status')){
                $activeYear=$yearModel->newQuery()->when($program==='wis',fn($q)=>$q->regular())->where('lifecycle_status','started')->orderByDesc('academic_year')->value('id');
                if($activeYear){$r->merge(['academic_year_id'=>$activeYear]);$r->query->set('academic_year_id',$activeYear);}
            }
            if($section==='reports'&&$r->missing('academic_year_id')&&$academicYears->isNotEmpty()){
                $r->merge(['academic_year_id'=>$academicYears->first()->id]);$r->query->set('academic_year_id',$academicYears->first()->id);
            }
        }
        $campusQuery=SchoolInfo::whereIn('id',$ids);
        if(in_array($section,['dashboard','discipline','reports'],true)&&$r->filled('academic_year_id')){
            $availabilityYear=$r->integer('academic_year_id');
            // School Information uses the WIS calendar; map GEP years by label, never by ID.
            if($program==='gep'){
                $yearLabel=\App\Models\GepAcademicYear::whereKey($availabilityYear)->value('academic_year');
                $availabilityYear=$yearLabel?\App\Models\AcademicYear::regular()->where('academic_year',$yearLabel)->value('id'):null;
            }
            $campusQuery->operatingInYear($availabilityYear?(int)$availabilityYear:null);
        }
        $campuses=$campusQuery->orderBy('campus_name_en')->get();
        if($section==='reports'){
            $campuses=$campuses->filter(fn($item)=>Access::allows($r->user(),'reports',$item->id))->values();
            if($campuses->isNotEmpty()&&!$campuses->contains('id',$campus))$campus=(int)$campuses->first()->id;
        }
        $operatingIds=$campuses->modelKeys();
        if(in_array($section,['dashboard','discipline'],true)){
            if(!$allCampuses&&$r->filled('campus_id')&&!in_array($campus,$operatingIds,true)){
                throw \Illuminate\Validation\ValidationException::withMessages(['campus_id'=>'This campus is closed for the selected academic year. Choose an operating campus.']);
            }
            if(!$allCampuses&&!in_array($campus,$operatingIds,true)&&$operatingIds)$campus=(int)$operatingIds[0];
        }
        $caseCampuses=$allCampuses?array_values(array_intersect($operatingIds,$section==='dashboard'?$ids:Access::campuses($r->user(),$section==='reports'?'reports':'discipline'))):(in_array($campus,$operatingIds,true)?[$campus]:[]);

        $permissions=collect(Access::ACTIONS)->mapWithKeys(fn($label,$action)=>[$action=>Access::allows($r->user(),$action,$campus)])->all();
        $referralCampuses=Access::campuses($r->user(),'refer');
        $referralCampus=in_array($campus,$referralCampuses,true)?$campus:($referralCampuses[0]??null);
        $permissions['refer']=count($referralCampuses)>0;
        if($permission=Access::SECTIONS[$section][2])abort_unless($allCampuses&&$section!=='reports'?count($caseCampuses)>0:$permissions[$permission],403);
        $settings=$this->support->settings($program,$campus);
        $cases=$this->support->cases($r->user(),$program)->whereIn('campus_id',$caseCampuses);
        $referrals=StudentSupportCase::where('program',$program)->where('campus_id',$campus)->where('status','referred');
        if(!$permissions['assign'])$referrals->where(fn($q)=>$q->where('created_by',$r->user()->id)->orWhere('assigned_to',$r->user()->id));
        $this->support->filterAcademicYear($cases,$r,$program);
        $this->support->filterAcademicYear($referrals,$r,$program);
        $monthStart=$monthEnd=null;
        if(in_array($section,['dashboard','discipline'],true)){
            $r->validate(['month_from'=>'nullable|required_with:month_to|date_format:Y-m','month_to'=>'nullable|required_with:month_from|date_format:Y-m|after_or_equal:month_from']);
            if($r->filled('month_from')){
                $monthStart=Carbon::createFromFormat('!Y-m',$r->input('month_from'),StudentSupport::TIMEZONE)->startOfMonth();
                $monthEnd=Carbon::createFromFormat('!Y-m',$r->input('month_to'),StudentSupport::TIMEZONE)->endOfMonth();
                $cases->whereDate('occurred_on','>=',$monthStart->toDateString())->whereDate('occurred_on','<=',$monthEnd->toDateString());
            }
        }
        if($section==='discipline'){
            $r->validate(['case_filter'=>'nullable|integer|min:1','student_filter'=>'nullable|integer|min:1','case_date'=>'nullable|date_format:Y-m-d']);
            if($r->filled('case_date'))$cases->whereDate('occurred_on',$r->input('case_date'));
            $choiceQuery=(clone $cases)->where('kind','discipline');
            $caseChoices=(clone $choiceQuery)->latest('id')->get(['id','title','student_name','student_name_kh','student_code']);
            if($r->filled('case_filter'))$choiceQuery->whereKey($r->integer('case_filter'));
            $studentChoices=$choiceQuery->orderBy('student_name')->get(['student_key','student_code','student_name','student_name_kh'])->unique('student_key')->values();
            if($r->filled('case_filter'))$cases->whereKey($r->integer('case_filter'));
            if($r->filled('student_filter'))$cases->where('student_key',$r->integer('student_filter'));
        }
        $date=Carbon::now(StudentSupport::TIMEZONE)->toDateString();
        $meetings=$this->support->appointments($r->user(),$program)->whereIn('campus_id',$section==='dashboard'?$caseCampuses:[$campus]);
        $this->support->filterAcademicYear($meetings,$r,$program);
        if($monthStart)$meetings->whereBetween('starts_at',[$monthStart->copy()->utc(),$monthEnd->copy()->utc()]);
        $stats=['open'=>(clone $cases)->where('status','!=','closed')->count(),'students'=>(clone $cases)->where('status','!=','closed')->distinct()->count('student_key'),
            'today'=>(clone $meetings)->whereBetween('starts_at',[Carbon::parse($date,StudentSupport::TIMEZONE)->utc(),Carbon::parse($date,StudentSupport::TIMEZONE)->endOfDay()->utc()])->count(),
            'overdue'=>(clone $cases)->where('status','!=','closed')->whereDate('review_on','<',$date)->count()];
        if($section==='dashboard'){
            $openCounts=(clone $cases)->where('kind','discipline')->where('status','!=','closed')->select('campus_id')->selectRaw('COUNT(*) as total')->groupBy('campus_id')->pluck('total','campus_id');
            $stats['open']=(int)$openCounts->sum();
            $todayCounts=(clone $cases)->where('kind','discipline')->whereDate('occurred_on',$date)->select('campus_id')->selectRaw('COUNT(*) as total')->groupBy('campus_id')->pluck('total','campus_id');
            $stats['today_cases']=(int)$todayCounts->sum();
            $campusBreakdown=function($counts,$total,$filters)use($campuses,$caseCampuses,$r,$program){
                return $campuses->whereIn('id',$caseCampuses)->map(function($item)use($counts,$total,$filters,$r,$program){
                    $count=(int)($counts[$item->id]??0);
                    return ['id'=>(int)$item->id,'name'=>$item->campus_name_en,'total'=>$count,'percentage'=>$total?round($count/$total*100,1):0,
                        'url'=>Access::allows($r->user(),'discipline',$item->id)?route('student-discipline.index',array_filter(array_merge(['section'=>'discipline','program'=>$program,'campus_id'=>$item->id,'academic_year_id'=>$r->input('academic_year_id',''),'month_from'=>$r->input('month_from'),'month_to'=>$r->input('month_to')],$filters),fn($value)=>$value!==null)):null];
                })->values();
            };
            $openCaseCampuses=$campusBreakdown($openCounts,$stats['open'],['status'=>'active']);
            $openDisciplineSummary=app(\App\Services\StudentDisciplineOverview::class)->build($cases,$openCaseCampuses,$program);
            $openCaseCampuses=$openDisciplineSummary['campuses'];
            $todayCaseCampuses=$campusBreakdown($todayCounts,$stats['today_cases'],['case_date'=>$date]);
            $todayDisciplineSummary=app(\App\Services\StudentDisciplineOverview::class)->build((clone $cases)->whereDate('occurred_on',$date),$todayCaseCampuses,$program,false);
            $todayCaseCampuses=$todayDisciplineSummary['campuses'];
        }
        if($section==='reports'){
            $r->validate(['report_tab'=>'nullable|in:statistics,student,discipline','from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d|after_or_equal:from']);
            $reportTab=$r->input('report_tab')?:'statistics';
            $from=$r->input('from')?:substr($date,0,7).'-01';$to=$r->input('to')?:$date;
            if($from>$to)throw \Illuminate\Validation\ValidationException::withMessages(['to'=>'The end date must be on or after the start date.']);
            $reportCases=StudentSupportCase::where('program',$program)->whereIn('campus_id',$caseCampuses)->whereDate('occurred_on','>=',$from)->whereDate('occurred_on','<=',$to);
            $reportCases->whereIn('campus_id',$operatingIds);
            $this->support->filterAcademicYear($reportCases,$r,$program);
            if($reportTab==='student'){
                $studentReportFilters=app(\App\Services\StudentSupportStudentReport::class)->filters($r,$program,$caseCampuses);
                $studentCaseRows=(clone $cases)->whereIn('student_key',(clone $studentReportFilters['scope'])->select($studentReportFilters['student_key_column']))
                    ->with('assignee')->reorder()->orderByDesc('id')->paginate(20)->withQueryString();
            }
            if($reportTab==='discipline'){
                $studentReportQuery=(clone $cases)->whereDate('occurred_on','>=',$from)->whereDate('occurred_on','<=',$to);
                if($reportTab==='discipline')$studentReportQuery->where('kind','discipline');
                $studentReportRows=$studentReportQuery->reorder()->select('student_key')
                    ->selectRaw("COUNT(*) as case_count, SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) as resolved_count, MAX(id) as latest_id")
                    ->groupBy('student_key')->orderByDesc('latest_id')->paginate(20)->withQueryString();
                $studentReportCases=$this->support->cases($r->user(),$program)->whereIn('id',$studentReportRows->pluck('latest_id'))->with('assignee')->get()->keyBy('id');
            }
            $breakdown=(clone $reportCases)->select('kind','status',DB::raw('COUNT(*) as total'))->groupBy('kind','status')->get();
            $reportStudents=(clone $reportCases)->distinct()->count('student_key');
            $reportMeetings=$this->support->filterAcademicYear(StudentSupportAppointment::query(),$r,$program)->where('program',$program)->where('campus_id',$campus)->whereBetween('starts_at',[Carbon::parse($from,StudentSupport::TIMEZONE)->utc(),Carbon::parse($to,StudentSupport::TIMEZONE)->endOfDay()->utc()])->select('status',DB::raw('COUNT(*) as total'))->groupBy('status')->get();
            if($allCampuses)$reportMeetings=$this->support->filterAcademicYear(StudentSupportAppointment::query(),$r,$program)->where('program',$program)->whereIn('campus_id',$caseCampuses)->whereBetween('starts_at',[Carbon::parse($from,StudentSupport::TIMEZONE)->utc(),Carbon::parse($to,StudentSupport::TIMEZONE)->endOfDay()->utc()])->select('status',DB::raw('COUNT(*) as total'))->groupBy('status')->get();
            elseif(!in_array($campus,$operatingIds,true))$reportMeetings=collect();
        }
        if($r->filled('q')){ $r->validate(['q'=>'string|max:100']);$term='%'.$r->input('q').'%';$cases->where(fn($q)=>$q->where('student_code','like',$term)->orWhere('student_name','like',$term)->orWhere('title','like',$term));$referrals->where(fn($q)=>$q->where('student_code','like',$term)->orWhere('student_name','like',$term));}
        if(in_array($section,['discipline','counselling']))$cases->where('kind',$section);
        if($r->filled('status')){
            if($section==='discipline'&&in_array($r->input('status'),['active','in_progress'],true))$cases->where('status','!=','closed');
            else $cases->where('status',$r->input('status'));
        }
        if($section==='discipline'){
            // Collapse the fully filtered list before pagination; history remains accessible.
            $latestPerStudent=(clone $cases)->reorder()->selectRaw('MAX(student_support_cases.id)')->groupBy('student_key');
            $cases->whereIn('student_support_cases.id',$latestPerStudent);
        }
        $records=$section==='referrals'?$referrals->with('assignee')->latest()->orderByDesc('id')->paginate(20)->withQueryString():$cases->with('assignee')->latest()->orderByDesc('id')->paginate(20)->withQueryString();
        if($section==='discipline'){
            $caseHistories=$this->support->cases($r->user(),$program)->where('kind','discipline')
                ->whereIn('student_key',$records->pluck('student_key')->filter()->unique())->with('assignee')
                ->orderByDesc('occurred_on')->orderByDesc('id')->get()->groupBy('student_key');
            $historyRecords=$caseHistories->flatten(1);
            $historyCampusNames=SchoolInfo::whereIn('id',$historyRecords->pluck('campus_id')->unique())->pluck('campus_name_en','id');
            $enrollmentIds=$records->pluck('enrollment_id')->merge($historyRecords->pluck('enrollment_id'))->filter()->unique()->all();
            $casePlacements=$program==='wis'
                ?StudentEnrollment::with(['student','session','schoolGroup'])->whereIn('id',$enrollmentIds)->whereIn('campus_id',$ids)->get()->keyBy('id')
                :GepEnrollment::withTrashed()->with(['gepStudent.student','group','termAssignment'])->whereIn('id',$enrollmentIds)->whereIn('campus_id',$ids)->get()->keyBy('id');
        }
        $meetingDate=$section==='dashboard'?$date:$r->input('date',$date);$r->validate(['date'=>'nullable|date_format:Y-m-d']);
        if($section==='dashboard'){
            $directory=$this->support->directory();
            $staffTotals=['total'=>$directory->count(),'male'=>$directory->filter(fn($person)=>in_array(strtolower(trim($person->gender??'')),['m','male'],true))->count(),'female'=>$directory->filter(fn($person)=>in_array(strtolower(trim($person->gender??'')),['f','female'],true))->count()];
            $staffByCampus=$directory->groupBy('directory_campus')->map(fn($people)=>['total'=>$people->count(),'male'=>$people->filter(fn($person)=>in_array(strtolower(trim($person->gender??'')),['m','male'],true))->count(),'female'=>$people->filter(fn($person)=>in_array(strtolower(trim($person->gender??'')),['f','female'],true))->count()]);
            $upcomingQuery=(clone $meetings)->whereIn('status',StudentSupport::ACTIVE)->where('starts_at','>=',now());
            $upcomingTotal=(clone $upcomingQuery)->count();
            $upcomingAppointments=$upcomingQuery->with('host')->orderBy('starts_at')->orderBy('id')->limit(6)->get();
        }
        $appointments=$meetings->with('host')->whereBetween('starts_at',[Carbon::parse($meetingDate,StudentSupport::TIMEZONE)->startOfDay()->utc(),Carbon::parse($meetingDate,StudentSupport::TIMEZONE)->endOfDay()->utc()])->orderBy('starts_at')->paginate(25)->withQueryString();
        $actions=StudentSupportAction::with(['owner','supportCase'])->whereIn('case_id',$this->support->filterAcademicYear($this->support->cases($r->user(),$program),$r,$program)->where('campus_id',$campus)->select('id'))->orderBy('due_on')->paginate(25)->withQueryString();
        $staff=$this->support->staff($campus,program:$program);$assignees=$this->support->candidates()->filter(fn($u)=>Access::allows($u,'discipline-manage',$campus)||Access::allows($u,'counselling-manage',$campus));
        $availability=json_decode(DB::table('student_support_availability')->where('user_id',$r->user()->id)->value('data')??'null',true)??['days'=>[1,2,3,4,5,6],'opens'=>'07:00','closes'=>'17:30','unavailable_dates'=>[]];
        $reminders=DB::table('student_support_reminders')->join('student_support_appointments','student_support_appointments.id','=','student_support_reminders.appointment_id')->where('student_support_reminders.user_id',$r->user()->id)
            ->whereIn('student_support_appointments.id',$this->support->appointments($r->user(),$program)->select('id'))->where('student_support_appointments.program',$program)->where('student_support_appointments.campus_id',$campus)->whereIn('student_support_appointments.status',StudentSupport::ACTIVE)
            ->whereColumn('student_support_reminders.starts_at','student_support_appointments.starts_at')->where('student_support_appointments.ends_at','>=',now())->select('student_support_appointments.id','student_support_appointments.starts_at')->orderBy('student_support_appointments.starts_at')->limit(5)->get();
        $support=$this->support;
        $discipline=app(\App\Services\StudentDiscipline::class);$disciplineOptions=$discipline->options($program);
        $canConfigurePolicy=$discipline->central($r->user())&&$permissions['policy'];
        if($section==='reports'&&$reportTab==='statistics')$disciplineReport=app(\App\Services\StudentDisciplineReport::class)->build($r,$caseCampuses);
        return view('student-support.index',get_defined_vars());
    }
    public function students(Request $r)
    {
        if($r->boolean('referral_lookup'))return response()->json(app(\App\Services\StudentReferralLookup::class)->load($r)['students'])->header('Cache-Control','private, no-store');
        [$program,$campus]=$this->context($r);$r->validate(['q'=>'required|string|min:2|max:100']);
        abort_unless(Access::allows($r->user(),'refer',$campus)||Access::allows($r->user(),'appointments-manage',$campus)||Access::allows($r->user(),'appointments-campus',$campus),403);
        $term='%'.$r->input('q').'%';
        if($program==='wis')$query=StudentEnrollment::with(['student','academicYear','schoolClass','grade','campus','session','schoolGroup'])->where('status',1)->whereIn('enrollment_status',['active','completed'])->where('campus_id',$campus)->whereHas('student',fn($q)=>$q->where('student_id','like',$term)->orWhere('full_name_en','like',$term)->orWhere('full_name_kh','like',$term));
        else $query=GepEnrollment::with(['gepStudent.student','termAssignment.academicYear','termAssignment.term','schoolClass','level','campus','group'])->where('campus_id',$campus)->whereIn('enrollment_status',['active','completed'])->whereHas('gepStudent',fn($q)=>$q->where('student_identifier','like',$term)->orWhere('profile->full_name_en','like',$term)->orWhere('profile->full_name_kh','like',$term)->orWhereHas('student',fn($s)=>$s->where('student_id','like',$term)->orWhere('full_name_en','like',$term)->orWhere('full_name_kh','like',$term)));
        $rows=$query->latest('id')->limit(20)->get()->map(function($e)use($program){
            $wis=$program==='wis';$g=$wis?null:$e->gepStudent;$student=$wis?$e->student:$g?->student;$profile=$g?->profile??[];
            $photo=$wis?$student?->photo_path:($g?->photo_path?:$student?->photo_path);
            $info=['student_code'=>$wis?$student?->student_id:($g?->student_identifier?:$student?->student_id?:$g?->gep_code),
                'student_name'=>$wis?$student?->full_name_en:($profile['full_name_en']??$profile['name_en']??$student?->full_name_en??$g?->gep_code),
                'student_name_kh'=>$wis?$student?->full_name_kh:($profile['full_name_kh']??$student?->full_name_kh),
                'academic_label'=>$wis?$e->academicYear?->academic_year:trim(($e->termAssignment?->academicYear?->academic_year??'').' / '.($e->termAssignment?->term?->term_name??'')),
                'campus'=>$e->campus?->campus_name_en,'class_label'=>trim(($wis?$e->grade?->grade_short_name:$e->level?->level_name).' '.($e->schoolClass?->class_name??'')),
                'group'=>$wis?($e->session?->session_short_name?:$e->schoolGroup?->group_name):($e->group?->group_code?:$e->group?->session_name),
                'photo_url'=>$wis?$student?->photo_url:($photo?asset('storage/'.$photo):null)];
            return ['id'=>$e->id,'photo_url'=>$info['photo_url'],'student'=>$info,'label'=>implode(' | ',array_filter([$info['student_code'],$info['student_name'],$info['student_name_kh'],$info['academic_label'],$info['class_label']]))];
        });
        return response()->json($rows)->header('Cache-Control','private, no-store');
    }
    public function reportStudents(Request $r)
    {
        $program=$this->support->program($r);$r->validate(['academic_year_id'=>'nullable|integer|min:1','campus_id'=>['nullable',Rule::in(['all',...Access::campuses($r->user(),'reports')])]]);
        $ids=Access::campuses($r->user(),'reports');abort_unless($ids,403);
        if($r->filled('academic_year_id'))abort_unless($this->support->academicYears($program)->contains('id',$r->integer('academic_year_id')),422,'Select an academic year.');
        $query=SchoolInfo::whereIn('id',$ids);
        if($r->filled('campus_id')&&$r->input('campus_id')!=='all')$query->whereKey($r->integer('campus_id'));
        $year=$r->integer('academic_year_id');
        if($year&&$program==='gep'){$label=\App\Models\GepAcademicYear::whereKey($year)->value('academic_year');$year=$label?\App\Models\AcademicYear::regular()->where('academic_year',$label)->value('id'):null;}
        $ids=$query->operatingInYear($year?(int)$year:null)->pluck('id')->map(fn($id)=>(int)$id)->all();
        $data=app(\App\Services\StudentSupportStudentReport::class)->filters($r,$program,$ids);
        return response()->json(['students'=>$data['students']])->header('Cache-Control','private, no-store');
    }
    public function referralFilters(Request $r)
    {
        return response()->json(app(\App\Services\StudentReferralLookup::class)->load($r))->header('Cache-Control','private, no-store');
    }
    public function referralStudent(Request $r)
    {
        return response()->json(app(\App\Services\StudentReferralLookup::class)->detail($r))->header('Cache-Control','private, no-store');
    }
    public function referralImage(Request $r,StudentSupportDocument $document)
    {
        $case=$document->supportCase;$this->support->caseAccess($r,$case);
        abort_unless(Access::allows($r->user(),'documents',(int)$case->campus_id)&&$document->mime==='image/webp',403);
        return response()->file(Storage::disk('local')->path($document->path),['Content-Type'=>'image/webp','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
    public function appointmentCases(Request $r)
    {
        [$program,$campus]=$this->context($r);
        abort_unless(Access::allows($r->user(),'appointments-manage',$campus)||Access::allows($r->user(),'appointments-campus',$campus),403);
        $r->validate(['enrollment_id'=>'required|integer']);$student=$this->support->enrollment($program,$r->integer('enrollment_id'),$campus);
        $cases=$this->support->cases($r->user(),$program)->where('campus_id',$campus)->where('student_key',$student['student_key'])->where('status','!=','closed')->latest('id')->get(['id','kind','status']);
        return response()->json($cases->map(fn($case)=>['id'=>$case->id,'number'=>'#'.$case->id,'kind'=>$case->kind,'status'=>$case->status,
            'label'=>'#'.$case->id.' ? '.ucfirst($case->kind).' ? '.ucfirst(str_replace('_',' ',$case->status))]))->header('Cache-Control','private, no-store');
    }

    public function contacts(Request $r)
    {
        [$program,$campus]=$this->context($r);abort_unless(Access::allows($r->user(),'appointments-manage',$campus)||Access::allows($r->user(),'appointments-campus',$campus),403);
        $r->validate(['enrollment_id'=>'required|integer']);$this->support->enrollment($program,$r->integer('enrollment_id'),$campus);$contacts=[];
        if($program==='wis'){
            $student=StudentEnrollment::findOrFail($r->integer('enrollment_id'))->student;
            $contacts=$student->familyMembers()->get()->map(fn($f)=>['name'=>$f->full_name_en?:$f->full_name_kh,'relationship'=>$f->pivot->relationship_type?:$f->relationship_type,'phone'=>$f->phone??''])->all();
        }else{
            $family=GepEnrollment::with('gepStudent')->findOrFail($r->integer('enrollment_id'))->gepStudent->familyInformation();
            foreach($family as $relationship=>$person)if(is_array($person)&&filled($person['name_en']??$person['name']??null))$contacts[]=['name'=>$person['name_en']??$person['name'],'relationship'=>$relationship,'phone'=>$person['phone']??''];
        }
        return response()->json($contacts)->header('Cache-Control','private, no-store');
    }
    public function createCase(Request $r)
    {
        [$program,$campus]=$this->context($r);abort_unless(Access::allows($r->user(),'refer',$campus),403);
        if($r->boolean('structured_referral')){
            try{$case=app(\App\Services\StudentReferralIntake::class)->create($r,$program,$campus);}
            catch(\Symfony\Component\HttpKernel\Exception\HttpException $error){if(!in_array($error->getStatusCode(),[409,422],true))throw $error;throw \Illuminate\Validation\ValidationException::withMessages(['referral'=>$error->getMessage()?:'Review the selected issue options.']);}
            $message='Referral saved. Proposed consequences require review in Meetings & Decisions.';
            if($case->referral_data['pdf_unchanged']??[])$message.=' Some PDFs were already optimized, signed, or could not be reduced by this server; their originals were retained.';
            return redirect()->route('student-discipline.index',['section'=>$case->kind,'campus_id'=>$campus,'academic_year_id'=>$r->integer('academic_year_id')])->with('success',$message);
        }
        $d=$r->validate(['enrollment_id'=>'required|integer','kind'=>'required|in:discipline,counselling','category'=>'required|string|max:100','title'=>'required|string|max:180','description'=>'required|string|max:8000','priority'=>'required|in:normal,high,urgent','occurred_on'=>'required|date_format:Y-m-d|before_or_equal:today']);
        $this->support->require(in_array($d['category'],$this->support->settings($program,$campus)['categories'],true),'category','Select a configured category.');
        $student=$this->support->enrollment($program,$d['enrollment_id'],$campus);
        if($r->filled('academic_year_id')){
            $r->validate(['academic_year_id'=>'integer|min:1']);
            $placement=$program==='wis'?StudentEnrollment::whereKey($d['enrollment_id'])->where('academic_year_id',$r->integer('academic_year_id')):GepEnrollment::whereKey($d['enrollment_id'])->whereHas('termAssignment',fn($q)=>$q->where('academic_year_id',$r->integer('academic_year_id')));
            $this->support->require($placement->exists(),'enrollment_id','Select a student in the chosen academic year.');
        }
        $case=DB::transaction(function()use($r,$d,$program,$campus,$student){$case=StudentSupportCase::create([...$d,...$student,'program'=>$program,'campus_id'=>$campus,'created_by'=>$r->user()->id,'status'=>'referred']);$this->support->audit($r,'referral.created',$case);return $case;});
        return redirect()->route('student-discipline.index',['section'=>'referrals','campus_id'=>$campus])->with('success','Referral submitted.');
    }
    private function caseIdentity(StudentSupportCase $case): array
    {
        $casePlacement=$case->program==='wis'
            ?StudentEnrollment::with(['student','session','schoolGroup'])->where('campus_id',$case->campus_id)->where('student_id',$case->student_key)->find($case->enrollment_id)
            :GepEnrollment::withTrashed()->with(['gepStudent.student','group'])->where('campus_id',$case->campus_id)->where('gep_student_id',$case->student_key)->find($case->enrollment_id);
        return [$casePlacement,SchoolInfo::withTrashed()->find($case->campus_id)];
    }
    public function show(Request $r,StudentSupportCase $case)
    {
        $this->support->caseAccess($r,$case);$program=$case->program;$campus=(int)$case->campus_id;$case->load(['assignee','creator','actions.owner','documents']);
        $involvedPeople=app(\App\Services\StudentReferralStaff::class)->overview($case);
        if($case->kind==='discipline'){
            [$casePlacement,$caseCampus]=$this->caseIdentity($case);
        }
        $permissions=collect(Access::ACTIONS)->mapWithKeys(fn($label,$a)=>[$a=>Access::allows($r->user(),$a,$campus)])->all();
        $notes=$case->notes()->with('author')->when(!$permissions['notes'],fn($q)=>$q->where('type','!=','confidential'))->latest()->get();
        $events=$permissions['audit']?DB::table('student_support_events')->join('users','users.id','=','student_support_events.user_id')->where('case_id',$case->id)->select('student_support_events.*','users.name')->latest('student_support_events.id')->limit(100)->get():collect();
        $assignees=$this->support->candidates()->filter(fn($u)=>Access::allows($u,$case->kind.'-manage',$campus));
        $discipline=app(\App\Services\StudentDiscipline::class);$disciplineOptions=$discipline->options($program);$caseStaff=$discipline->staff($campus);
        $encounters=\App\Models\StudentSupportEncounter::where('case_id',$case->id)->with(['creator','reviewer'])->orderByDesc('met_on')->orderByDesc('id')->get();
        return view('student-support.case',get_defined_vars())->with('settings',$this->support->settings($program,$campus));
    }
    public function updateCase(Request $r,StudentSupportCase $case)
    {
        $this->support->caseAccess($r,$case,true);$d=$r->validate(['version'=>'required|integer','status'=>'required|in:open,in_progress,monitoring,closed','review_on'=>'nullable|date_format:Y-m-d','closure_summary'=>'nullable|string|max:4000','reason'=>'required|string|max:2000']);
        if($d['status']==='closed')$r->validate(['closure_summary'=>'required|string|max:4000']);
        DB::transaction(function()use($r,$case,$d){$case=StudentSupportCase::whereKey($case->id)->lockForUpdate()->firstOrFail();$this->support->version($case,$d['version']);
            abort_unless($case->status!=='referred',422,'Assign this referral before managing the case.');
            if($d['status']==='closed')abort_if($case->actions()->where('status','!=','completed')->exists(),422,'Complete all follow-up actions before closing this case.');
            if($d['status']==='closed')abort_if(\App\Models\StudentSupportEncounter::where('case_id',$case->id)->whereIn('status',['pending','approved'])->exists(),422,'Resolve pending or unapplied consequences before closing the case.');
            $before=$case->status;$case->fill(collect($d)->except(['version','reason'])->all()+['closed_at'=>$d['status']==='closed'?now():null,'version'=>$case->version+1])->save();$this->support->audit($r,'case.updated',$case,metadata:['from'=>$before,'to'=>$case->status,'reason'=>$d['reason']]);});
        return back()->with('success','Case updated.');
    }
    public function assign(Request $r,StudentSupportCase $case)
    {
        abort_unless($case->program===$this->support->program($r)&&Access::allows($r->user(),'assign',(int)$case->campus_id),403);
        $d=$r->validate(['assigned_to'=>'required|integer|exists:users,id','version'=>'required|integer','reason'=>'required|string|max:1000']);
        $user=User::findOrFail($d['assigned_to']);abort_unless($user->status&&isset(\App\Support\ProgramWorkspace::available($user)[$case->program])&&Access::allows($user,$case->kind.'-manage',(int)$case->campus_id)&&Access::allows($user,$case->kind,(int)$case->campus_id),422,'Assignee needs view and manage permissions for this case type and campus.');
        DB::transaction(function()use($r,$case,$d){$case=StudentSupportCase::whereKey($case->id)->lockForUpdate()->firstOrFail();$this->support->version($case,$d['version']);$before=$case->assigned_to;$case->update(['assigned_to'=>$d['assigned_to'],'status'=>$case->status==='referred'?'open':$case->status,'version'=>$case->version+1]);$this->support->audit($r,'case.assigned',$case,metadata:['from'=>$before,'to'=>$d['assigned_to'],'reason'=>$d['reason']]);});
        return back()->with('success','Case assigned.');
    }
    public function note(Request $r,StudentSupportCase $case)
    {
        $this->support->caseAccess($r,$case,true);abort_if($case->status==='closed',422,'Reopen this case before adding notes.');
        $d=$r->validate(['type'=>'required|in:session,meeting,investigation,confidential','body'=>'required|string|max:12000']);
        if($d['type']==='confidential')abort_unless($case->kind==='counselling'&&Access::allows($r->user(),'notes',(int)$case->campus_id),403);
        DB::transaction(function()use($r,$case,$d){$case=$this->support->lockedCase($r,$case->id);$note=$case->notes()->create($d+['created_by'=>$r->user()->id]);$this->support->audit($r,'note.added',$case,metadata:['note_id'=>$note->id,'type'=>$d['type']]);});
        return back()->with('success','Note recorded.');
    }
    public function action(Request $r,StudentSupportCase $case)
    {
        $this->support->caseAccess($r,$case,true);abort_unless(Access::allows($r->user(),'plans',(int)$case->campus_id),403);abort_if($case->status==='closed',422);
        $d=$r->validate(['title'=>'required|string|max:180','goal'=>'required|string|max:4000','owner_id'=>'required|integer|exists:users,id','due_on'=>'required|date_format:Y-m-d','type'=>'required|in:support,disciplinary']);
        abort_unless($this->support->canRead(User::findOrFail($d['owner_id']),$case),422,'Action owner needs access to this case.');
        abort_if($d['type']==='disciplinary'&&$case->kind!=='discipline',422);
        DB::transaction(function()use($r,$case,$d){$case=$this->support->lockedCase($r,$case->id);$a=$case->actions()->create($d+['created_by'=>$r->user()->id,'status'=>$d['type']==='disciplinary'?'pending_approval':'pending']);$this->support->audit($r,'action.created',$case,metadata:['action_id'=>$a->id]);});
        return back()->with('success','Follow-up action created.');
    }
    public function updateAction(Request $r,StudentSupportAction $action)
    {
        $case=$action->supportCase;$this->support->caseAccess($r,$case);abort_if($case->status==='closed',422);
        if($r->input('status')==='approved')abort_unless(Access::allows($r->user(),'approve',(int)$case->campus_id),403);
        else { $this->support->caseAccess($r,$case,true);abort_unless(Access::allows($r->user(),'plans',(int)$case->campus_id),403); }
        $d=$r->validate(['version'=>'required|integer','status'=>'required|in:approved,in_progress,completed','progress'=>'required|string|max:4000']);
        DB::transaction(function()use($r,$action,$case,$d){$current=StudentSupportCase::whereKey($case->id)->lockForUpdate()->firstOrFail();abort_if($current->status==='closed',422);$a=StudentSupportAction::whereKey($action->id)->lockForUpdate()->firstOrFail();$this->support->version($a,$d['version']);
            if($d['status']==='approved')abort_unless($a->type==='disciplinary'&&$a->status==='pending_approval'&&Access::allows($r->user(),'approve',(int)$case->campus_id),403);
            else abort_if($a->status==='pending_approval',422,'Approval is required before this disciplinary action can start.');
            $a->fill(['status'=>$d['status'],'progress'=>$d['progress'],'version'=>$a->version+1]+($d['status']==='approved'?['approved_by'=>$r->user()->id,'approved_at'=>now()]:[]))->save();$this->support->audit($r,'action.updated',$case,metadata:['action_id'=>$a->id,'status'=>$a->status]);});
        return back()->with('success','Action updated.');
    }
    public function upload(Request $r,StudentSupportCase $case)
    {
        $this->support->caseAccess($r,$case,true);abort_unless(Access::allows($r->user(),'documents',(int)$case->campus_id),403);
        $r->validate(['file'=>'nullable|required_without:files|file|mimes:pdf,jpg,jpeg,png,webp|max:10240','files'=>'nullable|required_without:file|array|min:1|max:10','files.*'=>'required|file|mimes:pdf,jpg,jpeg,png,webp|max:10240']);
        $files=$r->hasFile('files')?$r->file('files'):[$r->file('file')];$paths=[];
        try{DB::transaction(function()use($r,$case,$files,&$paths){
            $case=$this->support->lockedCase($r,$case->id);
            foreach($files as $file){
                $path=$file->store('private/student-support/'.$case->id,'local');if(!$path)throw new \RuntimeException('Unable to store document.');$paths[]=$path;
                $doc=$case->documents()->create(['created_by'=>$r->user()->id,'name'=>mb_substr(basename($file->getClientOriginalName()),0,240),'path'=>$path,'mime'=>$file->getMimeType(),'size'=>$file->getSize()]);
                $this->support->audit($r,'document.uploaded',$case,metadata:['document_id'=>$doc->id]);
            }
        });}catch(\Throwable $e){Storage::disk('local')->delete($paths);throw $e;}
        return back()->with('success',count($files)===1?'Private document uploaded.':count($files).' private documents uploaded.');
    }
    public function viewDocument(Request $r,StudentSupportDocument $document)
    {
        $case=$document->supportCase;$this->support->caseAccess($r,$case);abort_unless(Access::allows($r->user(),'documents',(int)$case->campus_id),403);
        abort_unless(in_array($document->mime,['application/pdf','image/jpeg','image/png','image/webp'],true),415);
        abort_unless(Storage::disk('local')->exists($document->path),404);
        $this->support->audit($r,'document.viewed',$case,metadata:['document_id'=>$document->id]);
        return response()->file(Storage::disk('local')->path($document->path),['Content-Type'=>$document->mime,'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'])->setPrivate()->setContentDisposition('inline',$document->name);
    }
    public function download(Request $r,StudentSupportDocument $document)
    {
        $case=$document->supportCase;$this->support->caseAccess($r,$case);abort_unless(Access::allows($r->user(),'documents',(int)$case->campus_id),403);
        $this->support->audit($r,'document.downloaded',$case,metadata:['document_id'=>$document->id]);
        return Storage::disk('local')->download($document->path,$document->name,['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
    private function bookingValidation(Request $r,bool $update=false): array
    {
        return $r->validate(['campus_id'=>'required|integer','enrollment_id'=>$update?'nullable|integer':'required|integer','case_id'=>'nullable|integer','host_id'=>'required|integer','cohosts'=>'nullable|array|max:5','cohosts.*'=>'integer|distinct',
            'type'=>['required',Rule::in(array_keys(StudentSupport::TYPES))],'title'=>'required|string|max:180','starts_at'=>'required|date_format:Y-m-d\TH:i','ends_at'=>'required|date_format:Y-m-d\TH:i',
            'room'=>'required|string|max:100','invitation'=>'nullable|string|max:2000','attendees'=>'nullable|array|max:10','attendees.*'=>'array:name,relationship,phone','attendees.*.name'=>'required|string|max:120',
            'attendees.*.relationship'=>'required|string|max:60','attendees.*.phone'=>'nullable|string|max:40','repeat_count'=>'nullable|integer|min:1|max:12','reminder_minutes'=>'required|integer|min:0|max:10080',
            'version'=>$update?'required|integer':'nullable|integer','change_reason'=>$update?'required|string|max:2000':'nullable|string|max:2000']);
    }
    public function createAppointment(Request $r)
    {
        $this->context($r);$data=$this->bookingValidation($r);$meetings=$this->support->book($r,$data);
        $url=route('student-discipline.index',['section'=>'appointments','campus_id'=>$data['campus_id'],'date'=>substr($data['starts_at'],0,10)]);
        if($r->expectsJson())return response()->json(['message'=>count($meetings)>1?count($meetings).' appointments booked.':'Appointment booked.','redirect'=>$url])->header('Cache-Control','private, no-store');
        return redirect()->to($url)->with('success','Appointment booked.');
    }
    public function meeting(Request $r,StudentSupportAppointment $appointment)
    {
        $this->support->meetingAccess($r,$appointment);$program=$appointment->program;$campus=(int)$appointment->campus_id;$appointment->load('host');
        $editable=Access::allows($r->user(),'appointments-manage',$campus)||Access::allows($r->user(),'appointments-campus',$campus);
        $settings=$this->support->settings($program,$campus);$staff=$this->support->staff($campus,program:$program);
        $case=$appointment->case_id?StudentSupportCase::find($appointment->case_id):null;
        if($case&&!$this->support->canRead($r->user(),$case))$case=null;
        $events=Access::allows($r->user(),'audit',$campus)?DB::table('student_support_events')->join('users','users.id','=','student_support_events.user_id')->where('appointment_id',$appointment->id)->select('student_support_events.*','users.name')->latest('student_support_events.id')->get():collect();
        return view('student-support.meeting',get_defined_vars());
    }
    public function reschedule(Request $r,StudentSupportAppointment $appointment)
    {
        $this->support->meetingAccess($r,$appointment,true);$d=$this->bookingValidation($r,true);$d['case_id']=$appointment->case_id;$this->support->book($r,$d,$appointment);
        return back()->with('success','Appointment rescheduled.');
    }
    public function meetingStatus(Request $r,StudentSupportAppointment $appointment)
    {
        $this->support->meetingAccess($r,$appointment,true);$d=$r->validate(['version'=>'required|integer','status'=>'required|in:confirmed,checked_in,completed,cancelled,no_show','outcome'=>'nullable|string|max:4000','change_reason'=>'nullable|string|max:2000','attendance'=>'nullable|array|max:20','attendance.*'=>'nullable|string|max:120']);
        if(in_array($d['status'],['completed','cancelled','no_show']))$r->validate([$d['status']==='completed'?'outcome':'change_reason'=>'required|string|max:4000']);
        DB::transaction(function()use($r,$appointment,$d){$a=StudentSupportAppointment::whereKey($appointment->id)->lockForUpdate()->firstOrFail();$this->support->version($a,$d['version']);
            $allowed=['scheduled'=>['confirmed','checked_in','cancelled','no_show'],'confirmed'=>['checked_in','cancelled','no_show'],'checked_in'=>['completed','cancelled']];
            abort_unless(in_array($d['status'],$allowed[$a->status]??[],true),422,'Invalid appointment status transition.');
            if(in_array($d['status'],['checked_in','completed','no_show']))abort_if($a->starts_at->isFuture(),422,'The appointment has not started yet.');
            $before=$a->status;$a->fill(collect($d)->except('version')->all()+['version'=>$a->version+1])->save();$this->support->audit($r,'appointment.status',meeting:$a,metadata:['from'=>$before,'to'=>$a->status,'reason'=>$d['change_reason']??null]);});
        return back()->with('success','Appointment updated.');
    }
    public function calendar(Request $r)
    {
        [$program,$campus]=$this->context($r);abort_unless(Access::allows($r->user(),'calendar',$campus),403);
        $d=$r->validate(['from'=>'required|date_format:Y-m-d','to'=>'required|date_format:Y-m-d|after_or_equal:from','staff_id'=>'nullable|integer','type'=>['nullable',Rule::in(array_keys(StudentSupport::TYPES))],'status'=>['nullable',Rule::in(StudentSupport::STATUSES)]]);
        abort_if(Carbon::parse($d['from'])->diffInDays(Carbon::parse($d['to']))>62,422);
        $rows=$this->support->filterAcademicYear($this->support->appointments($r->user(),$program,true),$r,$program)->where('campus_id',$campus)->where('starts_at','<',Carbon::parse($d['to'],StudentSupport::TIMEZONE)->addDay()->utc())->where('ends_at','>',Carbon::parse($d['from'],StudentSupport::TIMEZONE)->utc())
            ->when($r->filled('staff_id'),fn($q)=>$q->whereJsonContains('staff_ids',$r->integer('staff_id')))->when($r->filled('type'),fn($q)=>$q->where('type',$d['type']))->when($r->filled('status'),fn($q)=>$q->where('status',$d['status']))->orderBy('starts_at')->get()->map(function($a)use($r){
                $visible=$this->support->canSeeMeeting($r->user(),$a);
                return ['id'=>$visible?$a->id:null,'title'=>$visible?$a->title:'Student meeting','student'=>$visible?$a->student_name:null,'room'=>$a->room,'type'=>$visible?$a->type:null,'status'=>$a->status,'starts_at'=>$a->starts_at->timezone(StudentSupport::TIMEZONE)->format('Y-m-d\TH:i'),'ends_at'=>$a->ends_at->timezone(StudentSupport::TIMEZONE)->format('Y-m-d\TH:i'),'url'=>$visible?route('student-discipline.meeting',$a):null];
            });return response()->json($rows)->header('Cache-Control','private, no-store');
    }
    public function settings(Request $r)
    {
        [$program,$campus]=$this->context($r);abort_unless(Access::allows($r->user(),'settings',$campus),403);
        $d=$r->validate(['rooms'=>'required|array|min:1|max:30','rooms.*'=>'required|string|max:100|distinct','categories'=>'required|array|min:1|max:30','categories.*'=>'required|string|max:100|distinct',
            'days'=>'required|array|min:1|max:7','days.*'=>'integer|min:1|max:7|distinct','opens'=>'required|date_format:H:i','closes'=>'required|date_format:H:i|after:opens','buffer'=>'required|integer|min:0|max:60','invitation_template'=>'required|string|max:2000']);
        DB::table('student_support_settings')->updateOrInsert(['program'=>$program,'campus_id'=>$campus],['data'=>json_encode($d),'created_at'=>now(),'updated_at'=>now()]);
        if($r->expectsJson())return response()->json(['message'=>'Campus settings saved.']);
        return back()->with('success','Campus settings saved.');
    }
    public function availability(Request $r)
    {
        $this->context($r);$d=$r->validate(['days'=>'required|array|min:1|max:7','days.*'=>'integer|min:1|max:7|distinct','opens'=>'required|date_format:H:i','closes'=>'required|date_format:H:i|after:opens','unavailable_dates'=>'nullable|array|max:100','unavailable_dates.*'=>'required|date_format:Y-m-d|distinct']);
        $d['days']=array_map('intval',$d['days']);
        DB::table('student_support_availability')->updateOrInsert(['user_id'=>$r->user()->id],['data'=>json_encode($d),'created_at'=>now(),'updated_at'=>now()]);
        if($r->expectsJson())return response()->json(['message'=>'Your availability saved.']);
        return back()->with('success','Your availability saved.');
    }
    public function printRecord(Request $r,string $type,int $id)
    {
        $program=$this->support->program($r);abort_unless(in_array($type,['case','invitation','meeting'],true),404);
        if($type==='case'){$record=StudentSupportCase::findOrFail($id);$this->support->caseAccess($r,$record);}
        else{$record=StudentSupportAppointment::findOrFail($id);$this->support->meetingAccess($r,$record);}
        abort_unless(Access::allows($r->user(),'print',(int)$record->campus_id),403);
        $r->validate(['format'=>'nullable|in:print,pdf']);
        $this->support->audit($r,'record.printed',$type==='case'?$record:null,$type==='case'?null:$record,['type'=>$type]);
        if($type==='case'&&$record->kind==='discipline'){
            [$casePlacement,$caseCampus]=$this->caseIdentity($record);
            $branding=\App\Models\BrandingSetting::query()->first();
            $record->load(['creator','assignee']);
            if($r->input('format')==='pdf'){
                $bytes=app(\App\Support\StudentSupportCasePdf::class)->render(get_defined_vars());
                return response($bytes,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="Case-Summary-'.$record->id.'.pdf"','Cache-Control'=>'private, no-store']);
            }
            return response()->view('student-support.case-summary-print',get_defined_vars())->header('Cache-Control','private, no-store');
        }
        return response()->view('student-support.print',get_defined_vars())->header('Cache-Control','private, no-store');
    }
    public function export(Request $r)
    {
        [$program,$campus]=$this->context($r,$r->input('campus_id')==='all');
        $campusIds=app(\App\Services\StudentDisciplineReport::class)->build($r)['campus_ids'];
        foreach($campusIds as $id)abort_unless(Access::allows($r->user(),'reports',$id)&&Access::allows($r->user(),'export',$id),403);
        $d=$r->validate(['from'=>'required|date_format:Y-m-d','to'=>'required|date_format:Y-m-d|after_or_equal:from','format'=>'required|in:excel,pdf']);
        $rows=$this->support->filterAcademicYear($this->support->cases($r->user(),$program),$r,$program)->whereIn('campus_id',$campusIds)->whereBetween('occurred_on',[$d['from'],$d['to']])->with('assignee')->orderBy('occurred_on')->get();
        if($d['format']==='pdf')return \Barryvdh\DomPDF\Facade\Pdf::loadView('student-support.report-print',get_defined_vars())->setPaper('a4','landscape')->download('Student-Support-Report.pdf');
        return response(app(\App\Services\StudentSupportWorkbook::class)->create($rows),200,['Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','Content-Disposition'=>'attachment; filename="Student-Support-Report.xlsx"','Cache-Control'=>'private, no-store']);
    }
}
