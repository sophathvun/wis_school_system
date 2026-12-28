<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class WmiManagementController
{
    public const SECTIONS = [
        'preliminary-round'=>['label'=>'Preliminary Round','icon'=>'ti-flag','tabs'=>[
            'pre-registration'=>['Pre Registration','ti-user-plus','Prepare student registrations for the preliminary round.'],
            'online-applications'=>['Online Applications','ti-world','Review online registrations, verify payment and confirm candidates.'],
            'candidates'=>['List of Candidates','ti-users','Review the candidates registered for the preliminary round.'],
            'exam-committees'=>['Exam Committees','ti-users-group','Prepare and issue an exam committee declaration for each exam center.'],
            'scoring'=>['Scoring','ti-pencil-check','Manage preliminary examination scores.'],
            'answer-sheets'=>['Answer Sheets','ti-file-check','Configure, print and review grade-specific Set A and Set B answer sheets.'],
            'result'=>['Result','ti-chart-bar','Review preliminary round results.'],
            'certificates'=>['Certificates','ti-certificate','Prepare certificates for the preliminary round.'],
        ]],
        'final-round'=>['label'=>'Final Round','icon'=>'ti-trophy','tabs'=>[]],
        'settings'=>['label'=>'Settings','icon'=>'ti-settings','tabs'=>[
            'academic-year'=>['WMI Year','ti-calendar','Manage the years used for WMI examinations.'],
            'exam-centers'=>['Assign Exam Center','ti-building','Organize examination centers for WMI candidates.'],
            'schools'=>['Assign Schools','ti-school','Organize schools participating in the WMI examination.'],
            'room-seats'=>['Assign Rooms & Seats','ti-armchair','Allocate rooms and seats to registered candidates.'],
            'invigilators'=>['Assign Invigilators','ti-user-shield','Assign two invigilators and attendance substitutes to each examination room.'],
            'date-time'=>['Assign Date/Time','ti-clock','Plan examination dates and times.'],
            'schedule-policies'=>['Schedule & Policies','ti-file-description','Prepare center schedules, candidate rules and staff duties.'],
            'online-registration'=>['Online Registration','ti-qrcode','Publish the public registration link and QR code.'],
            'assign-award'=>['Assign Award','ti-medal','Manage award names, discounts and availability.'],
            'certificate-templates'=>['Certificate Templates','ti-certificate','Upload certificate backgrounds by award and WMI year.'],
            'awarding-ceremony'=>['Awarding Ceremony','ti-award','Plan the WMI awarding ceremony.'],
        ]],
        'import-export'=>['label'=>'Import/Export Data','icon'=>'ti-file-import','tabs'=>[]],
    ];

    public function index()
    {
        foreach(self::SECTIONS as $section=>$config)if(\App\Support\WmiPermissions::current($section))return redirect()->route('wmi-management.section',$section);
        abort(403);
    }

    public function section(Request $request, string $section)
    {
        abort_unless(isset(self::SECTIONS[$section]),404);
        $config=self::SECTIONS[$section];
        $requested=$request->query('tab');
        abort_if($requested!==null && (!is_string($requested) || !isset($config['tabs'][$requested])),404);
        abort_unless(\App\Support\WmiPermissions::current($section),403);
        $hadTabs=(bool)$config['tabs'];
        $config['tabs']=array_filter($config['tabs'],fn($key)=>\App\Support\WmiPermissions::current($section.'.'.$key),ARRAY_FILTER_USE_KEY);
        $tab=$requested??array_key_first($config['tabs']);
        abort_if(($hadTabs&&$tab===null)||($tab!==null&&!isset($config['tabs'][$tab])),403);
        $scoringData=$section==='preliminary-round'&&$tab==='scoring'?app(WmiScoringController::class)->pageData($request):[];
        if($section==='preliminary-round'&&$tab==='result')$scoringData=app(WmiResultController::class)->pageData($request);
        if($section==='preliminary-round'&&$tab==='certificates')$scoringData=app(WmiCertificateController::class)->pageData($request);
        if($section==='preliminary-round'&&$tab==='answer-sheets')$scoringData=app(WmiAnswerSheetController::class)->pageData($request);
        if($section==='preliminary-round'&&$tab==='exam-committees')$scoringData=app(WmiExamCommitteeController::class)->pageData($request);
        if($section==='settings'&&$tab==='schedule-policies')$scoringData=app(WmiPolicyDocumentController::class)->pageData($request);
        $awards=null;
        if($section==='settings'&&$tab==='assign-award'){
            $request->validate(['per_page'=>'nullable|in:all,15,50,75,100']);
            $size=(string)$request->input('per_page','15');$query=\App\Models\WmiAward::orderBy('sort_order')->orderBy('name')->orderBy('id');
            $awards=$query->paginate($size==='all'?max(1,(clone $query)->count()):(int)$size)->withQueryString();
        }
        $years=null; $linkedYearIds=[];
        if ($section==='settings' && $tab==='academic-year') {
            $years=\App\Models\WmiYear::orderByDesc('year')->paginate(25)->withQueryString();
            $linkedYearIds=\App\Models\WmiYear::linkedYearIds($years->modelKeys());
        }
        $examCenters=null; $centerYears=collect(); $linkedCenterIds=[];
        if ($section==='settings' && $tab==='exam-centers') {
            $request->validate(['wmi_year_id'=>['nullable','integer','exists:wmi_years,id'],'per_page'=>['nullable','in:all,15,50,75,100']]);
            $pageSize=(string)($request->query('per_page')??'15');
            $centerYears=\App\Models\WmiYear::orderByDesc('year')->get();
            $centerQuery=\App\Models\WmiExamCenter::with('wmiYear')
                ->when($request->filled('wmi_year_id'),fn($q)=>$q->where('wmi_year_id',$request->integer('wmi_year_id')))
                ->orderByDesc(\App\Models\WmiYear::select('year')->whereColumn('wmi_years.id','wmi_exam_centers.wmi_year_id'))
                ->orderBy('name')->orderBy('id');
            $examCenters=$centerQuery->paginate($pageSize==='all'?max(1,(clone $centerQuery)->count()):(int)$pageSize,['*'],'page',$pageSize==='all'?1:null)->withQueryString();
            $linkedCenterIds=\App\Models\WmiExamCenter::linkedIds($examCenters->modelKeys());
        }
        $schools=null; $schoolProvinces=collect(); $assignedSchoolProvinces=collect(); $linkedSchoolIds=[];
        if ($section==='settings' && $tab==='schools') {
            $request->validate(['province_id'=>['nullable','integer','exists:tb_province,id'],'per_page'=>['nullable','in:all,15,50,75,100'],'q'=>['nullable','string','max:100']]);
            $pageSize=(string)($request->query('per_page')??'15');
            $schoolProvinces=\App\Models\Province::orderBy('province_name_en')->get();
            $assignedSchoolProvinces=\App\Models\Province::whereIn('id',\App\Models\WmiSchool::select('province_id')->whereNotNull('province_id'))->orderBy('province_name_en')->get();
            $query=\App\Models\WmiSchool::with('province')->when($request->filled('province_id'),fn($q)=>$q->where('province_id',$request->integer('province_id')))
                ->when($request->filled('q'),fn($q)=>$q->where(fn($q)=>$q->where('name_en','like','%'.trim($request->query('q')).'%')->orWhere('name_kh','like','%'.trim($request->query('q')).'%')))
                ->orderBy('name_en')->orderBy('id');
            $schools=$query->paginate($pageSize==='all'?max(1,(clone $query)->count()):(int)$pageSize,['*'],'page',$pageSize==='all'?1:null)->withQueryString();
            $linkedSchoolIds=\App\Models\WmiSchool::linkedIds($schools->modelKeys());
        }
        if($section==='preliminary-round' && $tab==='pre-registration' && !$request->query->has('wmi_year_id')){
            $latestYearId=\App\Models\WmiYear::orderByDesc('year')->value('id');
            if($latestYearId)$request->query->set('wmi_year_id',(string)$latestYearId);
        }
        $registrationData=$section==='preliminary-round' && in_array($tab,['pre-registration','candidates'],true)?app(WmiRegistrationController::class)->pageData($request):[];
        if(($section==='settings'&&$tab==='online-registration')||($section==='preliminary-round'&&$tab==='online-applications'))
            $registrationData=app(WmiOnlineController::class)->pageData($request,$tab);
        if($section==='settings'&&$tab==='certificate-templates')$registrationData=app(WmiCertificateTemplateController::class)->pageData($request);
        if($section==='settings'&&$tab==='invigilators')$registrationData=app(WmiInvigilatorController::class)->pageData($request);
        if($section==='settings' && $tab==='date-time'){
            $request->validate(['wmi_year_id'=>['nullable','integer','exists:wmi_years,id']]);
            $scheduleYears=\App\Models\WmiYear::orderByDesc('year')->get();
            $registrationData=['scheduleYears'=>$scheduleYears,'scheduleYear'=>$request->filled('wmi_year_id')?$scheduleYears->firstWhere('id',$request->integer('wmi_year_id')):$scheduleYears->first()];
        }
        if($section==='import-export'||($section==='settings'&&$tab==='room-seats')){
            $registrationData=['registrationYears'=>\App\Models\WmiYear::orderByDesc('year')->get(),'registrationCenters'=>\App\Models\WmiExamCenter::orderBy('name')->get()];
        }
        return view('wmi-management',array_merge($registrationData,$scoringData,[
            'awards'=>$awards,
            'schools'=>$schools,'schoolProvinces'=>$schoolProvinces,'assignedSchoolProvinces'=>$assignedSchoolProvinces,'linkedSchoolIds'=>$linkedSchoolIds,
            'examCenters'=>$examCenters,'centerYears'=>$centerYears,'linkedCenterIds'=>$linkedCenterIds,
            'years'=>$years,'linkedYearIds'=>$linkedYearIds,
            'section'=>$section,'config'=>$config,'tab'=>$tab,
            'current'=>$tab!==null?$config['tabs'][$tab]:['Final Round','ti-trophy','The final-round workspace is ready for its registration, examination and results workflow to be defined.'],
        ]));
    }
}
