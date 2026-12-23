<?php
namespace App\Http\Controllers;

use App\Models\{WmiRegistration,WmiYear,WmiExamCenter,WmiAward};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WmiScoringController
{
    public const COLUMNS=['number'=>'No.','room_no'=>'Room Number','seat_no'=>'Seat Number','student_name'=>'Student Name','gender'=>'Gender','grade_contest'=>'Grade Contest','attendance'=>'Attendance','score_a'=>'Score SEC. A','score_b'=>'Score SEC. B','total_score'=>'Total Score','award'=>'Award','school_name'=>'School Name','action'=>'Action'];
    public function template()
    {
        return response()->streamDownload(function(){
            $out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");
            foreach([[...\App\Services\WmiScoreCsv::HEADERS,'attendance'],['REPLACE-WITH-REFERENCE-1','SAMPLE STUDENT ONE',95,98,'Gold','Yes','Present'],['REPLACE-WITH-REFERENCE-2','SAMPLE STUDENT TWO','A','A','','No','Absent']] as $row)fputcsv($out,$row,',','"','');
            fclose($out);
        },'WMI-Scores-Results-Sample.csv',['Content-Type'=>'text/csv; charset=UTF-8']);
    }

    public function import(Request $request,\App\Services\WmiScoreCsv $csv)
    {
        $data=$request->validate(['wmi_year_id'=>'required|integer|exists:wmi_years,id','file'=>'required|file|mimes:csv,txt|max:5120','confirm'=>'accepted']);
        $count=$csv->import($request->file('file')->getRealPath(),(int)$data['wmi_year_id'],$request->user()->id,\App\Support\WmiPermissions::current('preliminary-round.scoring.top-scorers'));
        return response()->json(['message'=>"Imported {$count} scores and results successfully."]);
    }
    public function pageData(Request $r): array
    {
        $r->validate(['wmi_year_id'=>'nullable|integer|exists:wmi_years,id','wmi_exam_center_id'=>'nullable|integer|exists:wmi_exam_centers,id','room_no'=>'nullable|integer|min:1','seat_no'=>'nullable|integer|min:1','candidate_id'=>'nullable|integer|exists:wmi_registrations,id','per_page'=>['nullable',Rule::in(['all',15,50,75,100])],'sort'=>['nullable',Rule::in(array_keys(self::COLUMNS))],'direction'=>'nullable|in:asc,desc']);
        $scoringAwards=WmiAward::where('status',true)->orderBy('sort_order')->orderBy('name')->get();
        $scoringYears=WmiYear::orderByDesc('year')->get();
        if($r->missing('wmi_year_id')&&$scoringYears->isNotEmpty())$r->query->set('wmi_year_id',(string)$scoringYears->first()->id);
        $scope=WmiRegistration::query()->where('wmi_year_id',$r->integer('wmi_year_id'));
        $scoringCenters=WmiExamCenter::where('wmi_year_id',$r->integer('wmi_year_id'))->orderBy('name')->get();
        if($r->filled('wmi_exam_center_id'))$scope->where('wmi_exam_center_id',$r->integer('wmi_exam_center_id'));
        $scoringRooms=(clone $scope)->whereNotNull('room_no')->distinct()->orderBy('room_no')->pluck('room_no');
        if($r->filled('room_no'))$scope->where('room_no',$r->integer('room_no'));
        $scoringSeats=(clone $scope)->whereNotNull('seat_no')->distinct()->orderBy('seat_no')->pluck('seat_no');
        if($r->filled('seat_no'))$scope->where('seat_no',$r->integer('seat_no'));
        $scoringStudents=(clone $scope)->orderBy('student_name')->get(['id','student_name','student_code']);
        if($r->filled('candidate_id'))$scope->where('wmi_registrations.id',$r->integer('candidate_id'));
        $scope->leftJoin('wmi_scores','wmi_scores.registration_id','=','wmi_registrations.id')->leftJoin('wmi_schools','wmi_schools.id','=','wmi_registrations.wmi_school_id')
            ->select('wmi_registrations.*','wmi_scores.score_a','wmi_scores.score_b','wmi_scores.award','wmi_scores.award_id','wmi_scores.top_scorer','wmi_scores.attendance','wmi_scores.version as score_version')
            ->selectRaw("CASE WHEN attendance = 'absent' THEN 0 WHEN score_a IS NULL OR score_b IS NULL THEN NULL ELSE score_a + score_b END AS total_score")
            ->selectRaw("CASE WHEN student_source = 'western' THEN 'WESTERN INTERNATIONAL SCHOOL' ELSE wmi_schools.name_en END AS school_name");
        $sort=$r->input('sort','room_no');$direction=$r->input('direction','asc');
        $sortColumn=match($sort){'number','action'=>'wmi_registrations.id','score_a','score_b','award','attendance'=>'wmi_scores.'.$sort,'total_score','school_name'=>$sort,'grade_contest'=>null,default=>'wmi_registrations.'.$sort};
        if($sort==='grade_contest')$scope->orderByRaw("CASE WHEN grade_contest = 'K' THEN 0 ELSE CAST(grade_contest AS UNSIGNED) END ".$direction);
        else $scope->orderBy($sortColumn,$direction);
        $scope->orderBy('wmi_registrations.room_no')->orderBy('wmi_registrations.seat_no')->orderBy('wmi_registrations.id');
        $size=(string)$r->input('per_page','15');
        $scoringRecords=$scope->paginate($size==='all'?max(1,(clone $scope)->count()):(int)$size)->withQueryString();
        $topScorerCandidates=DB::table('wmi_scores')->join('wmi_registrations','wmi_registrations.id','=','wmi_scores.registration_id')->where('wmi_year_id',$r->integer('wmi_year_id'))->where('attendance','present')->whereNotNull('award')->where('award','<>','')->whereNotNull('score_a')->whereNotNull('score_b')->select('wmi_registrations.id','student_name','grade_contest','award','score_a','score_b','top_scorer')->selectRaw('score_a + score_b AS total_score')->orderByDesc('total_score')->orderBy('student_name')->get();
        $topScorerIds=$topScorerCandidates->where('top_scorer',true)->pluck('id');
        return compact('topScorerCandidates','topScorerIds','scoringAwards','scoringYears','scoringCenters','scoringRooms','scoringSeats','scoringStudents','scoringRecords','sort','direction');
    }
    public function update(Request $r,WmiRegistration $registration)
    {
        if($r->input('attendance')==='absent')$r->merge(['score_a'=>null,'score_b'=>null,'award_id'=>null]);
        $d=$r->validate(['attendance'=>'sometimes|required|in:present,absent','score_a'=>'nullable|numeric|min:0|max:100|decimal:0,2','score_b'=>'nullable|numeric|min:0|max:100|decimal:0,2','award'=>'prohibited','award_id'=>'sometimes|nullable|integer','version'=>'required|integer|min:0']);
        DB::transaction(function()use($r,$registration,$d){
            WmiYear::whereKey($registration->wmi_year_id)->lockForUpdate()->firstOrFail();
            WmiRegistration::whereKey($registration->id)->lockForUpdate()->firstOrFail();
            $score=DB::table('wmi_scores')->where('registration_id',$registration->id)->first();
            abort_unless(($score?->version??0)===(int)$d['version'],409,'Scores changed. Reload the list before updating.');
            $attendance=$d['attendance']??$score?->attendance??'present';
            if($attendance==='absent')$d=array_replace($d,['score_a'=>null,'score_b'=>null,'award_id'=>null]);
            $awardValues=[];
            if(array_key_exists('award_id',$d)){
                $award=isset($d['award_id'])?WmiAward::whereKey($d['award_id'])->sharedLock()->first():null;
                if(isset($d['award_id'])&&(!$award||(!$award->status&&(int)($score?->award_id??0)!==$award->id)))throw \Illuminate\Validation\ValidationException::withMessages(['award_id'=>'Select an active award from Assign Award settings.']);
                $awardValues=['award_id'=>$award?->id,'award'=>$award?->name];
            }
            $values=$awardValues+['attendance'=>$attendance,'score_a'=>$d['score_a']??null,'score_b'=>$d['score_b']??null,'version'=>($score?->version??0)+1,'updated_by'=>$r->user()->id,'updated_at'=>now()];
            if(($values['score_a']===null||$values['score_b']===null)||array_key_exists('award',$values)&&$values['award']===null)$values['top_scorer']=false;
            if($score?->top_scorer&&($values['score_a']!=$score->score_a||$values['score_b']!=$score->score_b))$values['top_scorer']=false;
            if($score)DB::table('wmi_scores')->where('id',$score->id)->update($values);
            else DB::table('wmi_scores')->insert($values+['registration_id'=>$registration->id,'created_at'=>now()]);
        });
        return response()->json(['message'=>'Scores saved successfully.']);
    }
    public function topScorers(Request $r,WmiYear $year)
    {
        $d=$r->validate(['students'=>'present|array','students.*'=>'required|integer|distinct']);
        DB::transaction(function()use($d,$year){
            WmiYear::whereKey($year->id)->lockForUpdate()->firstOrFail();
            $registrations=WmiRegistration::where('wmi_year_id',$year->id)->pluck('id');
            $eligible=DB::table('wmi_scores')->whereIn('registration_id',$registrations)->whereIn('registration_id',$d['students'])->where('attendance','present')->whereNotNull('award')->where('award','<>','')->whereNotNull('score_a')->whereNotNull('score_b')->lockForUpdate()->get();
            if($eligible->count()!==count($d['students']))throw \Illuminate\Validation\ValidationException::withMessages(['students'=>'Select awarded students with complete scores from this WMI Year.']);
            if($eligible->map(fn($score)=>round((float)$score->score_a+(float)$score->score_b,2))->unique()->count()>1)throw \Illuminate\Validation\ValidationException::withMessages(['students'=>'Joint Top Scorers must have the same total score.']);
            DB::table('wmi_scores')->whereIn('registration_id',$registrations)->update(['top_scorer'=>false]);
            DB::table('wmi_scores')->whereIn('registration_id',$d['students'])->update(['top_scorer'=>true]);
        });
        return response()->json(['message'=>'Top Scorer selection saved successfully.']);
    }

}
