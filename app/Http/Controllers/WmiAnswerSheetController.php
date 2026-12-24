<?php
namespace App\Http\Controllers;

use App\Models\{WmiYear,WmiExamCenter,WmiRegistration,WmiAnswerPaper,WmiAnswerScan,WmiAnswerSheet};
use App\Services\WmiAnswerSheets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Storage,DB};

class WmiAnswerSheetController
{
    public function pageData(Request $request): array
    {
        $data=$request->validate(['wmi_year_id'=>'nullable|integer|exists:wmi_years,id','grade'=>'nullable|in:K,1,2,3,4,5,6,7,8,9,10,11,12','paper_id'=>'nullable|integer|exists:wmi_answer_papers,id','wmi_exam_center_id'=>'nullable|integer|exists:wmi_exam_centers,id','room_no'=>'nullable|integer|min:1','per_page'=>'nullable|in:all,25,50,75,100']);
        $answerYears=WmiYear::orderByDesc('year')->get();$answerYear=$request->filled('wmi_year_id')?$answerYears->firstWhere('id',$request->integer('wmi_year_id')):$answerYears->first();
        $answerPapers=WmiAnswerPaper::with('latestKey')->withCount('sheets')->withExists('scans')->where('wmi_year_id',$answerYear?->id??0)->when($request->filled('grade'),fn($q)=>$q->where('grade',$data['grade']))->orderByRaw("CASE WHEN grade = 'K' THEN 0 ELSE CAST(grade AS SIGNED) END")->orderBy('set')->get();
        $recorded=[];
        foreach(['A'=>'score_a','B'=>'score_b'] as $set=>$field)$recorded[$set]=DB::table('wmi_scores')->join('wmi_registrations','wmi_registrations.id','=','wmi_scores.registration_id')->where('wmi_year_id',$answerYear?->id??0)->where(fn($q)=>$q->whereNotNull($field)->orWhere('attendance','absent'))->distinct()->pluck('grade_contest')->map(fn($grade)=>(string)$grade)->all();
        foreach($answerPapers as $paper)$paper->setAttribute('recorded_scores',in_array($paper->grade,$recorded[$paper->set],true));
        $answerPaper=$request->filled('paper_id')?$answerPapers->firstWhere('id',$request->integer('paper_id')):null;
        if($request->filled('paper_id'))abort_unless($answerPaper,404);
        $answerCenters=WmiExamCenter::where('wmi_year_id',$answerYear?->id??0)->orderBy('name')->get();
        $answerPrintPapers=WmiAnswerPaper::with('latestKey')->where('wmi_year_id',$answerYear?->id??0)->orderByRaw("CASE WHEN grade = 'K' THEN 0 ELSE CAST(grade AS SIGNED) END")->orderBy('set')->get();
        $scope=WmiRegistration::where('wmi_year_id',$answerYear?->id??0)->when($answerPaper,fn($q)=>$q->where('grade_contest',$answerPaper->grade));
        if($request->filled('wmi_exam_center_id'))$scope->where('wmi_exam_center_id',$data['wmi_exam_center_id']);
        $answerRooms=(clone $scope)->whereNotNull('room_no')->distinct()->orderBy('room_no')->pluck('room_no');
        if($request->filled('room_no'))$scope->where('room_no',$data['room_no']);
        $answerPrintRooms=(clone $scope)->select('wmi_exam_center_id','room_no','grade_contest')->selectRaw('COUNT(*) as candidate_count')->groupBy('wmi_exam_center_id','room_no','grade_contest')->orderBy('wmi_exam_center_id')->orderBy('room_no')->orderByRaw("CASE WHEN grade_contest = 'K' THEN 0 ELSE CAST(grade_contest AS SIGNED) END")->get();
        $size=$request->input('per_page','25');
        $answerCandidates=$scope->with('center')->orderBy('wmi_exam_center_id')->orderBy('room_no')->orderBy('seat_no')->orderBy('student_name')->paginate($size==='all'?max(1,(clone $scope)->count()):(int)$size)->withQueryString();
        $scanQuery=WmiAnswerScan::with(['sheet.registration','sheet.paper','key'])->whereHas('sheet',fn($q)=>$q->whereIn('paper_id',$answerPaper?[$answerPaper->id]:$answerPapers->modelKeys())->whereHas('registration',fn($q)=>$q
            ->when($request->filled('wmi_exam_center_id'),fn($q)=>$q->where('wmi_exam_center_id',$data['wmi_exam_center_id']))->when($request->filled('room_no'),fn($q)=>$q->where('room_no',$data['room_no']))));
        $answerScans=$scanQuery->latest('id')->paginate(25,['*'],'scan_page')->withQueryString();
        $answerKeyEditable=\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.key')||\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.approve');
        return compact('answerYears','answerYear','answerPapers','answerPaper','answerCenters','answerRooms','answerCandidates','answerScans','answerKeyEditable','answerPrintRooms','answerPrintPapers');
    }
    private function multiplePrintInput(Request $request,WmiAnswerPaper $paper): array
    {
        $d=$request->validate(['paper_ids'=>'required|array|min:1|max:26','paper_ids.*'=>'required|integer|distinct','paper_versions'=>'required|array|max:26','paper_versions.*'=>'required|integer|min:1','wmi_exam_center_id'=>'nullable|integer|exists:wmi_exam_centers,id','room_no'=>'nullable|integer|min:1']);
        $papers=WmiAnswerPaper::with('latestKey')->where('wmi_year_id',$paper->wmi_year_id)->whereIn('id',$d['paper_ids'])->orderBy('grade')->orderBy('set')->get();
        abort_unless($papers->count()===count($d['paper_ids']),422,'Select papers from the same WMI year.');
        $scope=WmiRegistration::where('wmi_year_id',$paper->wmi_year_id)->whereIn('grade_contest',$papers->pluck('grade')->unique())
            ->when($d['wmi_exam_center_id']??null,fn($q,$center)=>$q->where('wmi_exam_center_id',$center))->when($d['room_no']??null,fn($q,$room)=>$q->where('room_no',$room));
        return [$d,$papers,$scope];
    }
    public function printSummary(Request $request,WmiAnswerPaper $paper)
    {
        [$d,$papers,$scope]=$this->multiplePrintInput($request,$paper);
        $centers=WmiExamCenter::where('wmi_year_id',$paper->wmi_year_id)->pluck('name','id');
        $rooms=(clone $scope)->select('wmi_exam_center_id','room_no','grade_contest')->selectRaw('COUNT(*) as candidate_count')->groupBy('wmi_exam_center_id','room_no','grade_contest')->orderBy('wmi_exam_center_id')->orderBy('room_no')->orderByRaw("CASE WHEN grade_contest = 'K' THEN 0 ELSE CAST(grade_contest AS SIGNED) END")->get();
        return response()->json(['total'=>$rooms->sum('candidate_count'),'rooms'=>$rooms->map(fn($r)=>['center'=>$centers[$r->wmi_exam_center_id]??'Unknown center','room'=>$r->room_no?'Room '.$r->room_no:'Unassigned','grade'=>'Grade '.$r->grade_contest,'count'=>(int)$r->candidate_count])])->header('Cache-Control','private, no-store');
    }
    public function preview(WmiAnswerPaper $paper,WmiAnswerSheets $service)
    {
        $snapshot=['layout_version'=>\App\Support\WmiAnswerSheetLayout::VERSION,'school'=>'SCHOOL NAME','exam_title'=>'WMI PRELIMINARY ROUND','qr_prefix'=>'WMI-PREVIEW:','year'=>(string)$paper->year->year,'date'=>$paper->year->contest_date?->format('F j, Y')??'',
            'name'=>'STUDENT NAME','student_code'=>'','student_details'=>'Grade '.$paper->grade,'code'=>'PREVIEW','grade'=>$paper->grade,'class_label'=>$paper->grade,'campus'=>'','center'=>'EXAM CENTER','room'=>'—','seat'=>'—','subject'=>'Set '.$paper->set,'paper_version'=>$paper->set,'question_count'=>$paper->question_count,'choices'=>$paper->choices,'max_score'=>100];
        return response()->json(['title'=>'Grade '.$paper->grade.' · Set '.$paper->set,'svg'=>$service->svg(new WmiAnswerSheet(['snapshot'=>$snapshot,'token'=>str_repeat('0',24)]))])->header('Cache-Control','private, no-store');
    }
    public function link(Request $request,WmiAnswerPaper $paper,WmiAnswerSheets $service)
    {$d=$request->validate(['version'=>'required|integer|min:1']);$count=$service->link($paper,$d['version'],$request->user()->id);return response()->json(['message'=>$count.' students linked. You can now print their sheets.']);}
    public function unlink(Request $request,WmiAnswerPaper $paper,WmiAnswerSheets $service)
    {abort_unless(\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.setup'),403);$d=$request->validate(['version'=>'required|integer|min:1']);$count=$service->unlink($paper,$d['version'],$request->user()->id);return response()->json(['message'=>$count.' sheets unlinked. Previous printouts are now invalid.']);}
    public function remove(Request $request,WmiAnswerPaper $paper,WmiAnswerSheets $service)
    {$d=$request->validate(['version'=>'required|integer|min:1']);$year=$paper->wmi_year_id;$service->remove($paper,$d['version'],$request->user()->id);return response()->json(['message'=>'Unlinked paper deleted.','url'=>route('wmi-management.section',['section'=>'preliminary-round','tab'=>'answer-sheets','wmi_year_id'=>$year])]);}
    public function paper(Request $request,WmiAnswerSheets $service)
    {$paper=$service->paper($request->all(),$request->user()->id);return response()->json(['message'=>'Paper setup saved. Enter and approve its answer key.','paper_id'=>$paper->id]);}
    public function key(Request $request,WmiAnswerPaper $paper,WmiAnswerSheets $service)
    {$d=$request->validate(['answers'=>'required|array','points'=>'required|array','version'=>'required|integer|min:1']);$service->key($paper,$d['answers'],$d['points'],$d['version'],$request->user()->id);return response()->json(['message'=>'Draft answer key saved. Approval is required before printing.']);}
    public function approve(Request $request,WmiAnswerPaper $paper,WmiAnswerSheets $service)
    {$d=$request->validate(['version'=>'required|integer|min:1']);$service->approve($paper,$d['version'],$request->user()->id);return response()->json(['message'=>'Answer key approved.']);}
    public function issue(Request $request,WmiAnswerPaper $paper,WmiAnswerSheets $service)
    {
        $d=$request->validate(['scope'=>'nullable|in:selected,all','sets'=>'nullable|in:selected,both,multiple','candidate_ids'=>'required_unless:scope,all|array|min:1|max:500','candidate_ids.*'=>'required|integer|distinct','wmi_exam_center_id'=>'nullable|integer|exists:wmi_exam_centers,id','room_no'=>'nullable|integer|min:1','version'=>'required|integer|min:1']);
        $both=($d['sets']??'selected')==='both';
        $sheets=DB::transaction(function()use($d,$paper,$service,$request,&$both){
            WmiYear::whereKey($paper->wmi_year_id)->lockForUpdate()->firstOrFail();
            if(($d['sets']??'selected')==='multiple'){
                abort_unless(($d['scope']??'selected')==='all',422,'Multiple papers print all students matching the exam center and room filters.');
                [$input,$papers,$scope]=$this->multiplePrintInput($request,$paper);
                $batch=$service->multiplePrintBatch($papers,$scope->pluck('id')->all(),$input['paper_versions'],$request->user()->id);$both=$batch['duplex'];return $batch['sheets'];
            }
            $ids=($d['scope']??'selected')==='all'?WmiRegistration::where('wmi_year_id',$paper->wmi_year_id)->where('grade_contest',$paper->grade)
                ->when($d['wmi_exam_center_id']??null,fn($q,$center)=>$q->where('wmi_exam_center_id',$center))->when($d['room_no']??null,fn($q,$room)=>$q->where('room_no',$room))->pluck('id')->all():$d['candidate_ids'];
            return $service->printBatch($paper,$ids,$d['version'],$both,$request->user()->id);
        });$token=\Illuminate\Support\Str::random(40);
        $request->session()->put('wmi-answer-print.'.$token,['ids'=>collect($sheets)->pluck('id')->all(),'duplex'=>$both,'expires'=>now()->addMinutes(30)->timestamp]);
        return response()->json(['message'=>count($sheets).' sheets ready.','url'=>route('wmi-management.answer-sheets.print',$token)]);
    }
    public function print(Request $request,string $token,WmiAnswerSheets $service)
    {
        $batch=$request->session()->get('wmi-answer-print.'.$token);abort_unless($batch&&$batch['expires']>now()->timestamp,404,'Print session expired. Select candidates and print again.');
        $sheets=WmiAnswerSheet::with(['registration.year','registration.center','paper'])->whereIn('id',$batch['ids'])->get()->keyBy('id');$pages=[];
        foreach($batch['ids'] as $id){$sheet=$sheets->get($id);abort_unless($sheet&&$service->current($sheet),422,'A sheet is outdated. Issue current sheets again.');$pages[]=$service->svg($sheet);}
        return response()->view('western-scholarship.answer-sheet-report',['pages'=>$pages,'reportTitle'=>'WMI Answer Sheets','duplex'=>$batch['duplex']??false])->header('Cache-Control','private, no-store');
    }
    public function upload(Request $request,WmiAnswerPaper $paper,WmiAnswerSheets $service)
    {
        $request->validate(['image'=>'required|image|mimes:png,jpg,jpeg,webp|max:10240|dimensions:max_width=2400,max_height=3400']);
        $scan=$service->upload($paper,$request->file('image')->getContent(),$request->user()->id);return response()->json(['message'=>'Scan uploaded. Review responses before accepting the score.','scan_id'=>$scan->id]);
    }
    public function detail(WmiAnswerScan $scan)
    {
        $paper=$scan->sheet->paper;$candidate=$scan->sheet->registration;
        return response()->json(['id'=>$scan->id,'status'=>$scan->status,'name'=>$candidate->student_name,'set'=>$paper->set,'grade'=>$paper->grade,'choices'=>$paper->choices,'responses'=>$scan->responses??$scan->detected,'flags'=>$scan->flags,
            'absence'=>$scan->absence,'attendance'=>$scan->attendance,'reason'=>$scan->reason,'score_version'=>$scan->score_version,'image'=>route('wmi-management.answer-sheets.image',$scan),
            'stale'=>($paper->latestKey?->id!==$scan->key_id||(int)(DB::table('wmi_scores')->where('registration_id',$candidate->id)->value('version')??0)!==$scan->score_version),
            'url'=>route('wmi-management.answer-sheets.accept',$scan),'recheck_url'=>route('wmi-management.answer-sheets.recheck',$scan)])->header('Cache-Control','private, no-store');
    }
    public function image(WmiAnswerScan $scan)
    {abort_unless(Storage::disk('local')->exists($scan->image_path),404);return response()->file(Storage::disk('local')->path($scan->image_path),['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff'])->setPrivate();}
    public function accept(Request $request,WmiAnswerScan $scan,WmiAnswerSheets $service)
    {
        abort_unless(\App\Support\WmiPermissions::current('preliminary-round.scoring.update'),403);
        $d=$request->validate(['responses'=>'required|array|max:100','version'=>'required|integer|min:0','replace'=>'nullable|boolean','reason'=>'nullable|string|max:2000','attendance'=>'required|in:present,absent','reviewed'=>'accepted']);
        if($request->boolean('replace'))abort_unless(\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.replace'),403);
        $service->accept($scan,$d['responses'],$d['version'],$request->boolean('replace'),$d['reason']??'',$d['attendance'],$request->user()->id);
        return response()->json(['message'=>'Scan accepted. Score '.$scan->sheet->paper->set.' updated in WMI Scoring.']);
    }
    public function recheck(Request $request,WmiAnswerScan $scan,WmiAnswerSheets $service)
    {$service->recheck($scan,$request->user()->id);return response()->json(['message'=>'Scan rechecked against the current answer key and score version. Review it again.']);}
}
