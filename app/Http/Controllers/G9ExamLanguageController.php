<?php

namespace App\Http\Controllers;

use App\Models\{AcademicYear,G9ExamLanguageSelection,StudentEnrollment};
use App\Services\G9ExamLanguageForms;
use App\Support\G9NationalExamPermissions as Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class G9ExamLanguageController
{
    public function blankContract(Request $request,string $language)
    {
        abort_unless(in_array($language,['khmer','english'],true),404);
        $request->validate(['format'=>'nullable|in:print,pdf']);$format=$request->input('format','print');
        abort_unless(Access::allows($request->user(),'exam-language-reports-'.$format),403);
        $path=resource_path('templates/g9-exam-language-contract-'.$language.'.jpg');
        if($format==='pdf'){
            $folder=storage_path('app/private/mpdf');if(!is_dir($folder))mkdir($folder,0775,true);
            $pdf=new \Mpdf\Mpdf(['format'=>'A4','tempDir'=>$folder,'margin_left'=>10,'margin_right'=>10,'margin_top'=>10,'margin_bottom'=>10]);
            [$width,$height]=getimagesize($path);$scale=min(190/$width,277/$height);
            $pdf->AddPage();$pdf->Image($path,10,10,$width*$scale,$height*$scale,'jpg');
            return response($pdf->Output('',\Mpdf\Output\Destination::STRING_RETURN))->header('Content-Type','application/pdf')
                ->header('Content-Disposition','attachment; filename="g9-exam-language-contract-'.$language.'.pdf"')
                ->header('Cache-Control','private, no-store')->header('X-Robots-Tag','noindex, nofollow');
        }
        return response()->view('g9-national-exams.exam-language-contract-print',[
            'title'=>$language==='khmer'?'កិច្ចសន្យាប្រឡងភាសាខ្មែរ':'កិច្ចសន្យាប្រឡងភាសាអង់គ្លេស',
            'image'=>'data:image/jpeg;base64,'.base64_encode(file_get_contents($path)),
        ])->header('Cache-Control','private, no-store')->header('X-Robots-Tag','noindex, nofollow');
    }
    public function report(Request $request,string $type,string $format,G9ExamLanguageForms $forms,\App\Services\G9ExamLanguageReports $reports)
    {
        abort_unless((in_array($type,['list','campus','all'],true)&&in_array($format,['print','excel','pdf'],true))||($type==='moeys'&&$format==='excel')||(in_array($type,['moeys-list','moeys-statistics'],true)&&in_array($format,['print','pdf'],true)),404);
        abort_unless(Access::allows($request->user(),'exam-language-reports-'.$format),403);
        $this->validateFilters($request);abort_unless($request->filled('academic_year_id'),422,'Select an academic year.');
        if(in_array($type,['moeys','moeys-list','moeys-statistics'],true))$request->validate(['campus_id'=>'required|integer','exam_language'=>'required|in:english,khmer']);
        $year=AcademicYear::regular()->findOrFail($request->integer('academic_year_id'));
        $rows=$forms->rows($request);abort_if($rows->isEmpty(),422,'No Grade 9 students match the selected filters.');
        if(in_array($type,['moeys-list','moeys-statistics'],true)){
            $report=app(\App\Services\G9ExamLanguageMoeysReport::class);$statistics=$type==='moeys-statistics';
            $pages=$statistics?$report->statistics($rows,$year->academic_year,$request->input('exam_language')):$report->pages($rows,$year->academic_year,$request->input('exam_language'));
            if($format==='print')return response()->view('g12-national-exams.moeys-list-print',compact('pages','statistics'))->header('Cache-Control','private, no-store');
            return response($report->pdf($pages,$statistics))->header('Content-Type','application/pdf')->header('Content-Disposition','attachment; filename="g9-'.($statistics?'student-statistics':'student-list').'-moeys.pdf"')->header('Cache-Control','private, no-store');
        }
        if($type==='moeys')return response(app(\App\Services\G9ExamLanguageMoeysWorkbook::class)->generate($rows,$year->academic_year,'',$request->input('exam_language')))->header('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->header('Content-Disposition','attachment; filename="g9-student-list-statistics-moeys.xlsx"')->header('Cache-Control','private, no-store');
        if($type==='list'&&$format==='excel')return response(app(\App\Services\G9ExamLanguageListWorkbook::class)->generate($rows,$year->academic_year))->header('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->header('Content-Disposition','attachment; filename="g9-exam-language-students.xlsx"')->header('Cache-Control','private, no-store');
        $pages=$reports->pages($rows,$year->academic_year,$type);
        if($format==='print')return response()->view('g9-national-exams.exam-language-report',['pages'=>$pages,'logo'=>$forms->logo()])->header('Cache-Control','private, no-store');
        $content=$format==='pdf'?$reports->pdf($pages,$forms->logo()):$reports->excel($pages,$forms->logo());
        $mime=$format==='pdf'?'application/pdf':'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        return response($content)->header('Content-Type',$mime)->header('Content-Disposition','attachment; filename="g9-exam-language-'.$type.'.'.($format==='pdf'?'pdf':'xlsx').'"')->header('Cache-Control','private, no-store');
    }
    private function validateFilters(Request $request): void
    {
        $request->validate(['academic_year_id'=>'nullable|integer|exists:tb_academic_year,id',
            'campus_id'=>'nullable|integer','class_id'=>'nullable|integer','group_id'=>['nullable','regex:/^(?:(?:session|group):)?[0-9]+$/'],'student_id'=>'nullable|integer',
            'search'=>'nullable|string|max:255','page'=>'nullable|integer|min:1','per_page'=>'nullable|in:25,50,75,100,all']);
        $request->validate(['exam_language'=>['nullable',Rule::in(['english','khmer','not_exam','unselected'])]]);
    }

    public function index(Request $request,G9ExamLanguageForms $forms)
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
        $selections=G9ExamLanguageSelection::where('academic_year_id',$request->integer('academic_year_id'))->whereIn('student_id',$records->pluck('student_id'))->get()->keyBy('student_id');
        $languageSummary=array_fill_keys(['khmer','english','not_exam','unselected'],['total'=>0,'male'=>0,'female'=>0]);
        foreach($records as $record){
            $language=$selections->get($record->student_id)?->exam_language??'unselected';
            $languageSummary[$language]['total']++;
            $gender=match(mb_strtolower(trim((string)$record->student->gender))){'male','m','ប្រុស'=>'male','female','f','ស្រី'=>'female',default=>null};
            if($gender)$languageSummary[$language][$gender]++;
        }
        $printCampuses=Access::reportCampuses($request->user(),'exam-language');
        $printCount=$records->whereIn('campus_id',$printCampuses)->count();
        $size=$request->input('per_page','25');$perPage=$size==='all'?max(1,$total):(int)$size;
        $page=max(1,min($request->integer('page',1),(int)ceil(max(1,$total)/$perPage)));
        $records=new \Illuminate\Pagination\LengthAwarePaginator($records->forPage($page,$perPage)->values(),$total,$perPage,$page,['path'=>$request->url(),'query'=>$request->query()]);
        $records->getCollection()->loadMissing(['student.familyMembers.occupationRecord','student.addressVillage','student.addressCommune','student.addressDistrict','student.addressProvince','student.birthProvince']);
        \App\Services\ExamLanguageFamilyMembers::load($records->getCollection());
        $editCampuses=Access::campusIds($request->user(),'exam-language-edit');
        return view('g9-national-exams.exam-language',compact('years','campuses','classes','groups','students','records','printCount','printCampuses','editCampuses','selections','languageSummary'));
    }

    public function save(Request $request,StudentEnrollment $enrollment,G9ExamLanguageForms $forms)
    {
        abort_unless(Access::allows($request->user(),'exam-language-edit',(int)$enrollment->campus_id),403);
        abort_unless($forms->base($request,'exam-language-edit')->whereKey($enrollment->id)->exists(),422,'Only eligible Grade 9 enrollments can be updated.');
        \App\Support\CampusAcademicYear::assertOperating((int)$enrollment->campus_id,(int)$enrollment->academic_year_id);
        $request->merge(['reason'=>trim((string)$request->input('reason'))]);
        if($request->has('phone_number'))$request->merge(['phone_number'=>\App\Support\PhoneNumber::formatCambodian($request->input('phone_number'))]);
        $data=$request->validate(['exam_language'=>['required',Rule::in(['english','khmer','not_exam'])],
            'phone_number'=>['nullable','string','regex:/^0[1-9][0-9] [0-9]{3} [0-9]{3,4}$/'],
            'reason'=>['nullable','required_if:exam_language,not_exam','string','max:2000'],'version'=>'required|integer|min:0']);
        $selection=DB::transaction(function()use($enrollment,$request,$data){
            // Serialize choices across duplicate placements for the same student/year.
            DB::table('tb_student')->where('id',$enrollment->student_id)->lockForUpdate()->first();
            $selection=G9ExamLanguageSelection::where('academic_year_id',$enrollment->academic_year_id)->where('student_id',$enrollment->student_id)->lockForUpdate()->first();
            abort_unless((int)($selection?->version??0)===(int)$data['version'],409,'This selection changed since you opened it. Refresh the page before editing again.');
            $selection??=new G9ExamLanguageSelection(['academic_year_id'=>$enrollment->academic_year_id,'student_id'=>$enrollment->student_id]);
            if(array_key_exists('phone_number',$data))$selection->phone_number=$data['phone_number'];
            $selection->fill(['exam_language'=>$data['exam_language'],'reason'=>$data['exam_language']==='not_exam'?$data['reason']:null,
                'version'=>($selection->exists?$selection->version:0)+1,'updated_by'=>$request->user()->id])->save();
            return $selection;
        });
        return response()->json(['message'=>'Exam language selection saved.','selection'=>$selection->only(['exam_language','reason','phone_number','version'])])->header('Cache-Control','private, no-store');
    }

    public function print(Request $request,G9ExamLanguageForms $forms)
    {
        $this->validateFilters($request);abort_unless($request->filled('academic_year_id'),422,'Select an academic year.');
        $year=AcademicYear::regular()->findOrFail($request->integer('academic_year_id'));
        $request->validate(['blank'=>'nullable|boolean']);
        // Viewing this workspace includes blank, individual, and batch printing.
        abort_unless(Access::allows($request->user(),'exam-language'),403);
        $rows=$forms->rows($request);
        if($request->boolean('blank'))$pages=[[]];
        else{
            abort_if($rows->isEmpty(),422,'No Grade 9 students match these filters in your permitted campuses.');
            $rows->loadMissing(['student.nationalityCountry','student.familyMembers.occupationRecord','student.addressVillage','student.addressCommune','student.addressDistrict','student.addressProvince','student.birthVillage','student.birthCommune','student.birthDistrict','student.birthProvince']);
            \App\Services\ExamLanguageFamilyMembers::load($rows);
            $pages=$rows->map(fn($e)=>$forms->form($e))->all();
        }
        return response()->view('g9-national-exams.exam-language-print',['pages'=>$pages,'year'=>$year->academic_year,'logo'=>$forms->logo()])
            ->header('Cache-Control','private, no-store')->header('X-Robots-Tag','noindex, nofollow');
    }
}
