<?php

namespace App\Http\Controllers;

use App\Models\{AcademicYear,G12ExamLanguageSelection,StudentEnrollment};
use App\Services\G12ExamLanguageChoices;
use App\Support\G12NationalExamPermissions as Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class G12ExamLanguageController
{
    public function blankContract(Request $request,string $language)
    {
        abort_unless(in_array($language,['khmer','english'],true),404);
        $request->validate(['format'=>'nullable|in:print,excel,pdf']);$format=$request->input('format','print');
        abort_unless(Access::allows($request->user(),'exam-language-reports-'.$format),403);
        $request->validate(['academic_year_id'=>'required|integer|exists:tb_academic_year,id']);
        $year=AcademicYear::regular()->findOrFail($request->integer('academic_year_id'));
        $contract=app(\App\Services\G12ExamLanguageContract::class);
        $image=$contract->image($language,$year->academic_year);
        if($format==='excel')return response($contract->excel($image,$year->academic_year))
            ->header('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->header('Content-Disposition','attachment; filename="g12-exam-language-contract-'.$language.'.xlsx"')
            ->header('Cache-Control','private, no-store')->header('X-Robots-Tag','noindex, nofollow');
        if($format==='pdf'){
            $folder=storage_path('app/private/mpdf');if(!is_dir($folder))mkdir($folder,0775,true);
            $pdf=new \Mpdf\Mpdf(['format'=>'A4','tempDir'=>$folder,'margin_left'=>10,'margin_right'=>10,'margin_top'=>10,'margin_bottom'=>10]);
            [$width,$height]=getimagesizefromstring($image);$scale=min(190/$width,277/$height);
            $pdf->imageVars['contract']=$image;
            $pdf->AddPage();$pdf->Image('var:contract',10,10,$width*$scale,$height*$scale,'png');
            return response($pdf->Output('',\Mpdf\Output\Destination::STRING_RETURN))->header('Content-Type','application/pdf')
                ->header('Content-Disposition','attachment; filename="g12-exam-language-contract-'.$language.'.pdf"')
                ->header('Cache-Control','private, no-store')->header('X-Robots-Tag','noindex, nofollow');
        }
        return response()->view('g9-national-exams.exam-language-contract-print',[
            'title'=>$language==='khmer'?'កិច្ចសន្យាប្រឡងភាសាខ្មែរ':'កិច្ចសន្យាប្រឡងភាសាអង់គ្លេស',
            'image'=>'data:image/png;base64,'.base64_encode($image),
        ])->header('Cache-Control','private, no-store')->header('X-Robots-Tag','noindex, nofollow');
    }
    public function report(Request $request,string $type,string $format,G12ExamLanguageChoices $forms,\App\Services\G12ExamLanguageReports $reports)
    {
        abort_unless((in_array($type,['g9-verification','g9-verification-provinces'],true)&&in_array($format,['print','excel','pdf'],true))||($type==='moeys-repeater-list'&&in_array($format,['print','excel'],true))||(in_array($type,['moeys-list','moeys-statistics','moeys-repeaters'],true)&&in_array($format,['print','pdf'],true))||(in_array($type,['campus','all'],true)&&in_array($format,['print','excel','pdf'],true))||(in_array($type,['list','moeys','moeys-combined'],true)&&$format==='excel'),404);
        abort_unless(Access::allows($request->user(),'exam-language-reports-'.$format),403);
        $this->validateFilters($request);abort_unless($request->filled('academic_year_id'),422,'Select an academic year.');
        if(in_array($type,['g9-verification','g9-verification-provinces'],true))$request->validate(['campus_id'=>'required|integer']);
        if($type==='moeys')$request->validate(['campus_id'=>'required|integer','exam_language'=>'required|in:english,khmer','exam_stream'=>'required|in:science,social_science']);
        if(in_array($type,['moeys-combined','moeys-list','moeys-statistics','moeys-repeaters','moeys-repeater-list'],true)){
            $request->validate(['campus_id'=>'required|integer','exam_language'=>'required|in:english,khmer']);
            $request=clone $request;$request->merge(['exam_stream'=>null]);
        }
        $year=AcademicYear::regular()->findOrFail($request->integer('academic_year_id'));
        $rows=$forms->rows($request);
        if($type==='moeys-repeater-list'&&$format==='print'){
            $history=app(\App\Services\G12ExamRepeaters::class)->forEnrollments($rows);
            if($rows->isEmpty()||!$rows->contains(fn($row)=>isset($history[$row->id])))return redirect()->route('g12-national-exams.exam-language',$request->only(['academic_year_id','campus_id','class_id','group_id','student_id','exam_language','search']))->header('Cache-Control','private, no-store');
        }
        abort_if($rows->isEmpty(),422,'No Grade 12 students match the selected filters.');
        if(in_array($type,['g9-verification','g9-verification-provinces'],true)){
            $report=app(\App\Services\G12G9CertificateVerification::class);
            $pages=$report->pages($rows,$year->academic_year,$type==='g9-verification-provinces');
            if($format==='print')return response()->view('g12-national-exams.moeys-list-print',['pages'=>$pages,'statistics'=>false])->header('Cache-Control','private, no-store');
            $bytes=$format==='excel'?$report->excel($pages):app(\App\Services\G12ExamLanguageMoeysReport::class)->pdf($pages);
            return response($bytes)->header('Content-Type',$format==='pdf'?'application/pdf':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
                ->header('Content-Disposition','attachment; filename="g12-g9-certificate-verification'.($type==='g9-verification-provinces'?'-provinces':'').'-moeys.'.($format==='pdf'?'pdf':'xlsx').'"')->header('Cache-Control','private, no-store');
        }
        if($type==='moeys-repeater-list'){
            if($format==='excel')return response(app(\App\Services\G12ExamRepeaterMoeysWorkbook::class)->export($rows,$year->academic_year,$request->input('exam_language')))
                ->header('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
                ->header('Content-Disposition','attachment; filename="g12-repeater-list-statistics-moeys.xlsx"')->header('Cache-Control','private, no-store');
            $pages=app(\App\Services\G12ExamRepeaterMoeysReport::class)->pages($rows,$year->academic_year,$request->input('exam_language'));
            return response()->view('g12-national-exams.moeys-list-print',['pages'=>$pages,'statistics'=>false])->header('Cache-Control','private, no-store');
        }
        if(in_array($type,['moeys-list','moeys-statistics','moeys-repeaters'],true)){
            $report=app(\App\Services\G12ExamLanguageMoeysReport::class);
            $statistics=in_array($type,['moeys-statistics','moeys-repeaters'],true);
            $pages=$statistics?$report->statistics($rows,$year->academic_year,$request->input('exam_language'),$type==='moeys-repeaters'):$report->pages($rows,$year->academic_year,$request->input('exam_language'));
            if($format==='print')return response()->view('g12-national-exams.moeys-list-print',compact('pages','statistics'))->header('Cache-Control','private, no-store');
            return response($report->pdf($pages,$statistics))->header('Content-Type','application/pdf')->header('Content-Disposition','attachment; filename="g12-'.($type==='moeys-repeaters'?'repeater-statistics':($statistics?'student-statistics':'student-list')).'-moeys.pdf"')->header('Cache-Control','private, no-store');
        }
        if($type==='moeys-combined')return response(app(\App\Services\G12ExamLanguageMoeysCombinedWorkbook::class)->combined($rows,$year->academic_year,$request->input('exam_language')))->header('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->header('Content-Disposition','attachment; filename="g12-student-list-statistics-moeys.xlsx"')->header('Cache-Control','private, no-store');
        if($type==='moeys')return response(app(\App\Services\G12ExamLanguageMoeysWorkbook::class)->generate($rows,$year->academic_year,$request->input('exam_stream'),$request->input('exam_language')))->header('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->header('Content-Disposition','attachment; filename="g12-student-list-moeys.xlsx"')->header('Cache-Control','private, no-store');
        if($type==='list')return response(app(\App\Services\G12ExamLanguageListWorkbook::class)->generate($rows,$year->academic_year))->header('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->header('Content-Disposition','attachment; filename="g12-exam-language-students.xlsx"')->header('Cache-Control','private, no-store');
        $pages=$reports->pages($rows,$year->academic_year,$type);$logo=app(\App\Services\G9ExamLanguageForms::class)->logo();
        if($format==='print')return response()->view('g9-national-exams.exam-language-report',compact('pages','logo'))->header('Cache-Control','private, no-store');
        return response($reports->{$format}($pages,$logo))->header('Content-Type',$format==='pdf'?'application/pdf':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->header('Content-Disposition','attachment; filename="g12-exam-language-'.$type.'.'.($format==='pdf'?'pdf':'xlsx').'"')->header('Cache-Control','private, no-store');
    }
    private function validateFilters(Request $request): void
    {
        $request->validate(['academic_year_id'=>'nullable|integer|exists:tb_academic_year,id',
            'campus_id'=>'nullable|integer','class_id'=>'nullable|integer','group_id'=>['nullable','regex:/^(?:(?:session|group):)?[0-9]+$/'],'student_id'=>'nullable|integer',
            'exam_stream'=>'nullable|in:science,social_science','search'=>'nullable|string|max:255','page'=>'nullable|integer|min:1','per_page'=>'nullable|in:25,50,75,100,all']);
        $request->validate(['exam_language'=>['nullable',Rule::in(['english','khmer','not_exam','unselected'])]]);
    }

    public function index(Request $request,G12ExamLanguageChoices $forms)
    {
        $this->validateFilters($request);
        $base=$forms->base($request);
        $years=AcademicYear::whereIn('id',(clone $base)->select('academic_year_id'))->orderByDesc('academic_year')->get();
        if(!$request->filled('academic_year_id')&&$years->isNotEmpty())$request->merge(['academic_year_id'=>$years->firstWhere('lifecycle_status','started')?->id??$years->first()->id]);
        $optionsQuery=(clone $base)->where('academic_year_id',$request->integer('academic_year_id'));
        \App\Support\CampusAcademicYear::apply($optionsQuery,$request->integer('academic_year_id'),'tb_student_enrollment.campus_id');
        $options=$optionsQuery->with(['campus','schoolClass','schoolGroup','session','student'])->get();
        $campuses=$options->pluck('campus')->filter()->unique('id')->sortBy('campus_name_en');
        if($request->filled('campus_id'))$options=$options->where('campus_id',$request->integer('campus_id'));
        $classes=$options->pluck('schoolClass')->filter()->unique('id')->sortBy('class_name',SORT_NATURAL);
        if($request->filled('class_id'))$options=$options->where('class_id',$request->integer('class_id'));
        $groups=$options->filter(fn($e)=>$forms::groupLabel($e)!=='')->map(fn($e)=>(object)['id'=>$forms::groupKey($e),'group_name'=>$forms::groupLabel($e)])->unique('id')->sortBy('group_name');
        if($request->filled('group_id'))$options=$options->filter(fn($e)=>$forms::matchesGroup($e,(string)$request->input('group_id')));
        $students=$options->pluck('student')->filter()->unique('id')->sortBy('full_name_en');
        $records=$forms->rows($request);$total=$records->count();
        $records->loadMissing('academicTrack');
        $surveyForms=app(\App\Services\G12ExamSurveyForms::class);
        $surveyTypes=$records->mapWithKeys(fn($e)=>[$e->id=>$surveyForms->type($e)]);
        $surveyCount=$surveyTypes->filter()->count();$surveyUnsupported=$total-$surveyCount;
        $surveyUnsupportedStudents=$records->filter(fn($enrollment)=>!$surveyTypes->get($enrollment->id))->values();
        $selections=G12ExamLanguageSelection::where('academic_year_id',$request->integer('academic_year_id'))->whereIn('student_id',$records->pluck('student_id'))->get()->keyBy('student_id');
        $examRepeaters=app(\App\Services\G12ExamRepeaters::class)->forEnrollments($records);
        $hasRepeaterReportRows=!empty($examRepeaters);
        if($request->filled('exam_stream')){
            $repeaterRequest=clone $request;$repeaterRequest->merge(['exam_stream'=>null]);
            $hasRepeaterReportRows=!empty(app(\App\Services\G12ExamRepeaters::class)->forEnrollments($forms->rows($repeaterRequest)));
        }
        $languageSummary=array_fill_keys(['khmer','english','not_exam','unselected','repeaters'],['total'=>0,'male'=>0,'female'=>0,'science'=>0,'social_science'=>0]);
        foreach($records as $record){
            $language=$selections->get($record->student_id)?->exam_language??'unselected';
            $languageSummary[$language]['total']++;
            $stream=$selections->get($record->student_id)?->exam_stream;
            if(in_array($language,['khmer','english'],true)&&in_array($stream,['science','social_science'],true))$languageSummary[$language][$stream]++;
            $gender=match(mb_strtolower(trim((string)$record->student->gender))){'male','m','ប្រុស'=>'male','female','f','ស្រី'=>'female',default=>null};
            if($gender)$languageSummary[$language][$gender]++;
            if(isset($examRepeaters[$record->id])){
                $languageSummary['repeaters']['total']++;
                if($gender)$languageSummary['repeaters'][$gender]++;
            }
        }
        $size=$request->input('per_page','25');$perPage=$size==='all'?max(1,$total):(int)$size;
        $page=max(1,min($request->integer('page',1),(int)ceil(max(1,$total)/$perPage)));
        $records=new \Illuminate\Pagination\LengthAwarePaginator($records->forPage($page,$perPage)->values(),$total,$perPage,$page,['path'=>$request->url(),'query'=>$request->query()]);
        $records->getCollection()->loadMissing(['academicTrack','student.familyMembers.occupationRecord','student.addressVillage','student.addressCommune','student.addressDistrict','student.addressProvince','student.birthProvince']);
        \App\Services\ExamLanguageFamilyMembers::load($records->getCollection());
        $g9EditCampuses=Access::campusIds($request->user(),'exam-language-g9-edit');
        $editCampuses=Access::campusIds($request->user(),'exam-language-edit');
        $g9Histories=app(\App\Services\G12G9ExamHistory::class)->forEnrollments($records->getCollection());
        $g9Provinces=\App\Models\Province::where('status',true)->orWhereIn('id',collect($g9Histories)->pluck('province_id')->filter())->orderBy('province_name_kh')->orderBy('id')->get();
        return view('g12-national-exams.exam-language',compact('years','campuses','classes','groups','students','records','g9EditCampuses','editCampuses','selections','languageSummary','g9Histories','g9Provinces','examRepeaters','hasRepeaterReportRows','surveyTypes','surveyCount','surveyUnsupported','surveyUnsupportedStudents'));
    }

    public function printSurvey(Request $request,G12ExamLanguageChoices $forms,\App\Services\G12ExamSurveyForms $surveys)
    {
        $this->validateFilters($request);
        abort_unless(Access::allows($request->user(),'exam-language'),403);
        abort_unless($request->filled('academic_year_id'),422,'Select an academic year.');
        $year=AcademicYear::regular()->findOrFail($request->integer('academic_year_id'));
        $request->validate(['blank_type'=>['nullable',Rule::in(array_keys($surveys::TYPES))]]);
        if($request->filled('blank_type'))$data=['pages'=>[$surveys->blank($request->string('blank_type')->toString())],'unsupported'=>[]];
        else{
            $rows=$forms->rows($request);
            abort_if($rows->isEmpty(),422,'No Grade 12 students match the selected filters.');
            $data=$surveys->pages($rows);
        }
        return response()->view('g12-national-exams.exam-language-survey-print',$data+['year'=>$year->academic_year,'logo'=>app(\App\Services\G9ExamLanguageForms::class)->logo()])
            ->header('Cache-Control','private, no-store')->header('X-Robots-Tag','noindex, nofollow');
    }

    public function saveG9History(Request $request,StudentEnrollment $enrollment,G12ExamLanguageChoices $forms,\App\Services\G12G9ExamHistory $history)
    {
        abort_unless(Access::allows($request->user(),'exam-language-g9-edit',(int)$enrollment->campus_id),403);
        abort_unless($forms->base($request,'exam-language-g9-edit')->whereKey($enrollment->id)->exists(),422,'Only eligible Grade 12 enrollments can be updated.');
        \App\Support\CampusAcademicYear::assertOperating((int)$enrollment->campus_id,(int)$enrollment->academic_year_id);
        foreach(['exam_center','exam_date','room_number','seat_number','school_name','change_reason'] as $field){$value=trim((string)$request->input($field));$request->merge([$field=>$value!==''?$value:null]);}
        if($request->has('province_id') && blank($request->input('province_id')))$request->merge(['province_id'=>null]);
        $data=$request->validate(['exam_center'=>'nullable|string|max:255','province_id'=>'nullable|integer|exists:tb_province,id','exam_date'=>'nullable|date_format:Y-m-d|before_or_equal:today','room_number'=>'nullable|string|max:80','seat_number'=>'nullable|string|max:80','version'=>'required|integer|min:0',
            'source'=>'nullable|in:western,other_school','school_name'=>'nullable|string|max:255','change_reason'=>'nullable|string|max:2000']);
        DB::transaction(function()use($request,$enrollment,$history,$data){
            $student=\App\Models\Student::whereKey($enrollment->student_id)->lockForUpdate()->firstOrFail();
            $enrollment->setRelation('student',$student);$enrollment->loadMissing('academicYear');
            $before=$history->forEnrollments(collect([$enrollment]))[$enrollment->id];
            abort_if($before['has_western'] && empty($data['source']),409,'Select a G9 information source explicitly. Use Other School for a passing record from another school.');
            if (($data['source']??null)==='western') {
                abort_unless($before['western_passed'],422,'No passed Western G9 exam record is available for this student.');
            } elseif (($data['source']??null)==='other_school' || ($before['has_western'] && !$before['automatic'])) {
                $request->validate(['school_name'=>'required|string|max:255','change_reason'=>'required|string|max:2000',
                    'exam_center'=>'required|string|max:255','province_id'=>'required|integer|exists:tb_province,id',
                    'exam_date'=>'required|date_format:Y-m-d|before_or_equal:today']);
            }
            $saved=\App\Models\StudentG9ExamHistory::where('student_id',$student->id)->lockForUpdate()->first();
            abort_unless((int)($saved?->version??0)===(int)$data['version'],409,'G9 exam details changed since you opened the form. Refresh before editing again.');
            $saved??=new \App\Models\StudentG9ExamHistory(['student_id'=>$student->id]);
            $saved->fill(collect($data)->except('version')->all()+['version'=>($saved->version??0)+1,'updated_by'=>$request->user()->id])->save();
            DB::table('student_g9_exam_history_changes')->insert(['student_id'=>$student->id,
                'before_values'=>json_encode($before,JSON_THROW_ON_ERROR),
                'after_values'=>json_encode($history->forEnrollments(collect([$enrollment]))[$enrollment->id],JSON_THROW_ON_ERROR),
                'changed_by'=>$request->user()->id,'created_at'=>now()]);
        });
        return response()->json(['message'=>'G9 exam details saved.'])->header('Cache-Control','private, no-store');
    }

    public function save(Request $request,StudentEnrollment $enrollment,G12ExamLanguageChoices $forms)
    {
        abort_unless(Access::allows($request->user(),'exam-language-edit',(int)$enrollment->campus_id),403);
        abort_unless($forms->base($request,'exam-language-edit')->whereKey($enrollment->id)->exists(),422,'Only eligible Grade 12 enrollments can be updated.');
        \App\Support\CampusAcademicYear::assertOperating((int)$enrollment->campus_id,(int)$enrollment->academic_year_id);
        $request->merge(['reason'=>trim((string)$request->input('reason'))]);
        if($request->has('phone_number'))$request->merge(['phone_number'=>\App\Support\PhoneNumber::formatCambodian($request->input('phone_number'))]);
        $data=$request->validate(['exam_language'=>['required',Rule::in(['english','khmer','not_exam'])],
            'phone_number'=>['nullable','string','regex:/^0[1-9][0-9] [0-9]{3} [0-9]{3,4}$/'],
            'exam_stream'=>['nullable','required_unless:exam_language,not_exam',Rule::in(['science','social_science'])],
            'reason'=>['nullable','required_if:exam_language,not_exam','string','max:2000'],'version'=>'required|integer|min:0']);
        $selection=DB::transaction(function()use($enrollment,$request,$data){
            // Serialize choices across duplicate placements for the same student/year.
            DB::table('tb_student')->where('id',$enrollment->student_id)->lockForUpdate()->first();
            $selection=G12ExamLanguageSelection::where('academic_year_id',$enrollment->academic_year_id)->where('student_id',$enrollment->student_id)->lockForUpdate()->first();
            abort_unless((int)($selection?->version??0)===(int)$data['version'],409,'This selection changed since you opened it. Refresh the page before editing again.');
            $selection??=new G12ExamLanguageSelection(['academic_year_id'=>$enrollment->academic_year_id,'student_id'=>$enrollment->student_id]);
            if(array_key_exists('phone_number',$data))$selection->phone_number=$data['phone_number'];
            $selection->fill(['exam_stream'=>$data['exam_language']==='not_exam'?null:$data['exam_stream'],'exam_language'=>$data['exam_language'],'reason'=>$data['exam_language']==='not_exam'?$data['reason']:null,
                'version'=>($selection->exists?$selection->version:0)+1,'updated_by'=>$request->user()->id])->save();
            return $selection;
        });
        return response()->json(['message'=>'Exam language selection saved.','selection'=>$selection->only(['exam_language','exam_stream','reason','phone_number','version'])])->header('Cache-Control','private, no-store');
    }

}
