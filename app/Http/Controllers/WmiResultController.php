<?php

namespace App\Http\Controllers;

use App\Models\{WmiRegistration,WmiYear,WmiExamCenter};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WmiResultController
{
    public const COLUMNS=['number'=>'No.','student_name'=>'Student Name','room_no'=>'Room','seat_no'=>'Seat','award'=>'Award','school_name'=>'School Name'];

    public function export(Request $request, string $format)
    {
        abort_unless(in_array($format,['print','excel','pdf'],true),404);
        $request->validate(['report'=>['required',Rule::in(array_keys(\App\Support\WmiResultReport::TYPES))]]);
        if($format==='print'&&$request->input('report')==='grade'){
            $request->validate([
                'wmi_year_id'=>['required','integer','exists:wmi_years,id'],
                'grade_contest'=>['required',Rule::in([...WmiRegistrationController::GRADES,'all'])],
            ],[
                'wmi_year_id.required'=>'Select a WMI Year before printing the Result List by Grade.',
                'grade_contest.required'=>'Select a Grade Contest before printing the Result List by Grade.',
            ]);
        }
        $request->query->set('sort','award');
        $request->query->set('direction','desc');
        $statistics=$request->input('report')==='medal-statistics';
        $records=$this->pageData($request,true,$statistics)['resultRecords']->getCollection();
        $records->load('year');
        $report=app($statistics?\App\Support\WmiMedalStatistics::class:\App\Support\WmiResultReport::class);
        $data=$report->data($records,$request->input('report'));
        if($format==='print')return response()->view($statistics?'wmi.medal-statistics-print':'wmi.result-report-print',$data)->header('Cache-Control','private, no-store');
        $bytes=$format==='pdf'?$report->pdf($data):$report->xlsx($data);
        return response($bytes,200,[
            'Content-Type'=>$format==='pdf'?'application/pdf':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition'=>'attachment; filename="WMI-Results-'.$data['type'].'.'.($format==='pdf'?'pdf':'xlsx').'"',
            'Cache-Control'=>'private, no-store',
        ]);
    }

    public function pageData(Request $request, bool $export=false, bool $allCandidates=false): array
    {
        $request->validate(['wmi_year_id'=>'nullable|integer|exists:wmi_years,id','wmi_exam_center_id'=>'nullable|integer|exists:wmi_exam_centers,id',
            'grade_contest'=>['nullable',Rule::in([...WmiRegistrationController::GRADES,'all'])],'campus_study'=>'nullable|string|max:255',
            'room_no'=>'nullable|integer|min:1','seat_no'=>'nullable|integer|min:1','candidate_id'=>'nullable|integer|exists:wmi_registrations,id',
            'per_page'=>'nullable|in:all,25,50,75,100','sort'=>['nullable',Rule::in(array_keys(self::COLUMNS))],'direction'=>'nullable|in:asc,desc']);
        $resultYears=WmiYear::orderByDesc('year')->get();
        if(!$request->filled('wmi_year_id')&&$resultYears->isNotEmpty())$request->query->set('wmi_year_id',(string)$resultYears->first()->id);
        $scope=WmiRegistration::where('wmi_year_id',$request->integer('wmi_year_id'));
        if(!$allCandidates)$scope->whereExists(fn($q)=>$q->selectRaw('1')->from('wmi_scores')->whereColumn('wmi_scores.registration_id','wmi_registrations.id'));
        $resultCenters=WmiExamCenter::where('wmi_year_id',$request->integer('wmi_year_id'))->orderBy('name')->get();
        if($request->filled('wmi_exam_center_id'))$scope->where('wmi_exam_center_id',$request->integer('wmi_exam_center_id'));
        $resultGrades=(clone $scope)->distinct()->pluck('grade_contest')->sortBy(fn($g)=>$g==='K'?0:(int)$g)->values();
        if($request->filled('grade_contest')&&$request->input('grade_contest')!=='all')$scope->where('grade_contest',$request->input('grade_contest'));
        $resultCampuses=(clone $scope)->distinct()->orderBy('campus_study')->pluck('campus_study')->filter();
        if($request->filled('campus_study'))$scope->where('campus_study',$request->input('campus_study'));
        $resultRooms=(clone $scope)->whereNotNull('room_no')->distinct()->orderBy('room_no')->pluck('room_no');
        if($request->filled('room_no'))$scope->where('room_no',$request->integer('room_no'));
        $resultSeats=(clone $scope)->whereNotNull('seat_no')->distinct()->orderBy('seat_no')->pluck('seat_no');
        if($request->filled('seat_no'))$scope->where('seat_no',$request->integer('seat_no'));
        $resultStudents=(clone $scope)->orderBy('student_name')->orderBy('id')->get(['id','student_name','student_code']);
        if($request->filled('candidate_id'))$scope->where('wmi_registrations.id',$request->integer('candidate_id'));
        $join=$allCandidates?'leftJoin':'join';
        $scope->$join('wmi_scores','wmi_scores.registration_id','=','wmi_registrations.id')->leftJoin('wmi_schools','wmi_schools.id','=','wmi_registrations.wmi_school_id')
            ->select('wmi_registrations.*','wmi_scores.award','wmi_scores.top_scorer','wmi_scores.attendance','wmi_scores.score_a','wmi_scores.score_b')
            ->selectRaw("CASE WHEN student_source = 'western' THEN 'WESTERN INTERNATIONAL SCHOOL' ELSE wmi_schools.name_en END AS school_name");
        $resultSummary=['total'=>0,'absent'=>0,'merit'=>0,'participation'=>0,'awards'=>[]];
        foreach(['gold','silver','bronze'] as $medal)$resultSummary['awards'][$medal]=['total'=>0,'grades'=>array_fill_keys(WmiRegistrationController::GRADES,0)];
        $groups=(clone $scope)->reorder()->select('grade_contest','wmi_scores.award','wmi_scores.attendance')->selectRaw('COUNT(*) AS candidate_count')
            ->groupBy('grade_contest','wmi_scores.award','wmi_scores.attendance')->get();
        foreach($groups as $group){
            $count=(int)$group->candidate_count;$resultSummary['total']+=$count;
            if($group->attendance==='absent'){$resultSummary['absent']+=$count;continue;}
            if(preg_match('/\bmerit\b/i',(string)$group->award))$resultSummary['merit']+=$count;
            if(preg_match('/\bpa(?:rt|t)icipation\b/i',(string)$group->award))$resultSummary['participation']+=$count;
            foreach(['gold','silver','bronze'] as $medal)if(preg_match('/\b'.$medal.'\b/i',(string)$group->award)){
                $resultSummary['awards'][$medal]['total']+=$count;
                if(array_key_exists($group->grade_contest,$resultSummary['awards'][$medal]['grades']))$resultSummary['awards'][$medal]['grades'][$group->grade_contest]+=$count;
                break;
            }
        }
        $sort=$request->input('sort','award');$direction=$request->input('direction','desc');
        $scope->orderByDesc('wmi_scores.top_scorer');
        $column=match($sort){'number'=>'wmi_registrations.id','award'=>'wmi_scores.award','school_name'=>'school_name',default=>'wmi_registrations.'.$sort};
        if(in_array($sort,['room_no','seat_no']))$scope->orderByRaw("{$column} IS NULL");
        if($sort==='award'){
            $rank="CASE WHEN wmi_scores.attendance = 'absent' THEN 0";
            foreach(['gold'=>6,'silver'=>5,'bronze'=>4,'merit'=>3,'participation'=>2,'paticipation'=>2] as $name=>$value){
                $rank.=" WHEN LOWER(TRIM(wmi_scores.award)) = '{$name}' OR LOWER(wmi_scores.award) LIKE '{$name} %' OR LOWER(wmi_scores.award) LIKE '% {$name}' OR LOWER(wmi_scores.award) LIKE '% {$name} %' THEN {$value}";
            }
            $rank.=' ELSE 1 END';
            $scope->orderByRaw($rank.' '.$direction)
                ->orderByRaw("CASE WHEN wmi_registrations.grade_contest = 'K' THEN 0 ELSE CAST(wmi_registrations.grade_contest AS SIGNED) END ASC")
                ->orderByRaw("CASE WHEN wmi_scores.attendance = 'absent' THEN 0 ELSE wmi_scores.score_a + wmi_scores.score_b END DESC");
        }else $scope->orderBy($column,$direction);
        $scope->orderBy('wmi_registrations.room_no')->orderBy('wmi_registrations.seat_no')->orderBy('wmi_registrations.id');
        if($export)abort_if((clone $scope)->count()>5000,422,'Narrow the filters to export up to 5,000 results.');
        $size=$export?'all':(string)$request->input('per_page','25');
        $resultRecords=$scope->paginate($size==='all'?max(1,(clone $scope)->count()):(int)$size,['*'],'page',$size==='all'?1:null)->withQueryString();
        return compact('resultSummary','resultYears','resultCenters','resultGrades','resultCampuses','resultRooms','resultSeats','resultStudents','resultRecords','sort','direction');
    }
}
