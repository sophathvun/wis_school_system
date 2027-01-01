<?php

require_once __DIR__.'/../Fixtures/G9ExamLanguage.php';

use App\Http\Controllers\G12ExamLanguageController;
use App\Models\{G12ExamLanguageSelection,StudentEnrollment};
use App\Services\G12ExamLanguageChoices;
use App\Support\G12NationalExamPermissions;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

function g12PassingG9Scores(): array
{
    return ['exam_language'=>'english','eoy_average'=>30]+array_fill_keys(array_keys(\App\Support\G9ExamFields::GROUPS['National Examination Scores']),30);
}

beforeEach(function(){
    createG9ExamLanguageSchema($this);
    \Illuminate\Support\Facades\Schema::table('tb_student_enrollment',fn($table)=>$table->unsignedBigInteger('academic_track_id')->nullable());
    \Illuminate\Support\Facades\Schema::create('tb_academic_track',function($table){$table->id();$table->string('name_en')->nullable();$table->string('name_kh')->nullable();$table->string('stream_type')->nullable();$table->string('language')->nullable();$table->softDeletes();});
    (require database_path('migrations/2026_12_02_000001_create_g12_exam_language_selections.php'))->up();
    (require database_path('migrations/2026_12_02_000006_add_phone_to_g12_exam_language_selection.php'))->up();
    (require database_path('migrations/2026_11_04_000002_create_g9_exam_candidates.php'))->up();
    (require database_path('migrations/2026_12_02_000002_create_student_g9_exam_histories.php'))->up();
    \Illuminate\Support\Facades\Schema::create('tb_province',function($table){$table->id();$table->string('province_name_en');$table->string('province_name_kh')->nullable();$table->boolean('status')->default(true);});
    (require database_path('migrations/2026_12_10_000001_add_province_to_student_g9_exam_histories.php'))->up();
    (require database_path('migrations/2026_12_18_000006_add_g9_history_source_override.php'))->up();
    (require database_path('migrations/2026_12_10_000002_create_g12_exam_date_settings.php'))->up();
    DB::table('tb_grade')->where('id',1)->update(['grade'=>'Grade 12','grade_short_name'=>'G12']);
    $this->controller=new G12ExamLanguageController;$this->forms=new G12ExamLanguageChoices;
    $this->withoutVite();$this->actingAs($this->admin);
    $this->withoutMiddleware(\App\Http\Middleware\TrackUserPresence::class);
    app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/help-views'));
});

it('places the submenu before exam records and lists only Grade 12 enrollments',function(){
    DB::table('tb_academic_track')->insert(['id'=>1,'name_en'=>'Science - English']);
    DB::table('tb_student_enrollment')->where('id',1)->update(['academic_track_id'=>1]);
    expect(array_keys(G12NationalExamPermissions::submenus())[0])->toBe('exam-language');
    $view=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1]),$this->forms);
    expect($view->getData()['records']->pluck('student_id')->sort()->values()->all())->toBe([1,2]);
    expect($view->render())->toContain('Grade 12 Exam Language Choices','Exam Stream','data-stream=','Science - English');
    $this->get('/g12-national-exams/exam-language')->assertOk();
});

it('renders protected cloud photo links on the G12 language page without local photos',function(){
    config(['student_photos.cloud_serve'=>true,'student_photos.cloud_copy'=>false]);
    \Illuminate\Support\Facades\Storage::fake('public');
    DB::table('tb_student')->where('id',1)->update(['photo_path'=>'student_photos/cloud-only.webp']);
    $html=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1]),$this->forms)->render();
    expect(preg_match('~src="([^"]*/student-photos/1/image[^\"]*)"~',$html,$matches))->toBe(1);
    $url=html_entity_decode($matches[1],ENT_QUOTES|ENT_HTML5);
    expect(\Illuminate\Support\Facades\URL::hasValidSignature(\Illuminate\Http\Request::create($url)))->toBeTrue()
        ->and($html)->not->toContain('/storage/student_photos/cloud-only.webp');
    \Illuminate\Support\Facades\Storage::disk('public')->assertMissing('student_photos/cloud-only.webp');
});

it('requires a valid stream when examining and a reason when not examining',function(){
    $save=fn($data)=>$this->controller->save(g12Request($this->admin,$data),StudentEnrollment::find(1),$this->forms);
    expect(fn()=>$save(['exam_language'=>'english','version'=>0]))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(fn()=>$save(['exam_language'=>'not_exam','version'=>0]))->toThrow(\Illuminate\Validation\ValidationException::class);
    $response=$save(['exam_language'=>'english','exam_stream'=>'science','version'=>0]);
    expect($response->getData()->selection->exam_stream)->toBe('science');
    $save(['exam_language'=>'not_exam','exam_stream'=>'science','reason'=>'Studying abroad','version'=>1]);
    expect(G12ExamLanguageSelection::first()->exam_stream)->toBeNull()->and(G12ExamLanguageSelection::first()->reason)->toBe('Studying abroad');
    expect(fn()=>$save(['exam_language'=>'khmer','exam_stream'=>'social_science','version'=>1]))->toThrow(HttpException::class);
    $save(['exam_language'=>'khmer','exam_stream'=>'social_science','version'=>2]);
    expect(G12ExamLanguageSelection::first()->reason)->toBeNull()->and(G12ExamLanguageSelection::first()->exam_stream)->toBe('social_science');
    expect(DB::table('tb_g12_exam_record')->count())->toBe(0);
});

it('allows cross-campus viewing but restricts editing to permitted campuses',function(){
    $user=g12ExamUser(['view','exam-language','exam-language-edit']);
    expect($this->forms->rows(g12Request($user,['academic_year_id'=>1]))->count())->toBe(2);
    expect(fn()=>$this->controller->save(g12Request($user,['exam_language'=>'khmer','exam_stream'=>'science','version'=>0]),StudentEnrollment::find(2),$this->forms))->toThrow(HttpException::class);
    $this->controller->save(g12Request($user,['exam_language'=>'khmer','exam_stream'=>'science','version'=>0]),StudentEnrollment::find(1),$this->forms);
    expect(G12ExamLanguageSelection::count())->toBe(1);
});

it('filters saved streams and languages and keeps choices separate by year',function(){
    foreach([[1,1,'science','english'],[2,1,'social_science','khmer'],[4,2,'social_science','khmer']] as [$enrollment,$year,$stream,$language]){
        $this->controller->save(g12Request($this->admin,['exam_language'=>$language,'exam_stream'=>$stream,'version'=>0]),StudentEnrollment::find($enrollment),$this->forms);
    }
    $view=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1,'exam_stream'=>'science']),$this->forms);
    expect($view->getData()['records']->pluck('student_id')->all())->toBe([1])->and($view->getData()['languageSummary']['english']['total'])->toBe(1);
    expect($this->forms->rows(g12Request($this->admin,['academic_year_id'=>1,'exam_language'=>'khmer']))->pluck('student_id')->all())->toBe([2]);
    expect(G12ExamLanguageSelection::count())->toBe(3);
    expect(fn()=>$this->controller->save(g12Request($this->admin,['exam_language'=>'english','exam_stream'=>'science','version'=>0]),StudentEnrollment::find(3),$this->forms))->toThrow(HttpException::class);
});

it('breaks down language cards by stream with percentages of the filtered language total',function(){
    foreach([1=>'science',2=>'social_science'] as $student=>$stream)G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$student,'exam_language'=>'english','exam_stream'=>$stream,'updated_by'=>1]);
    $view=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1]),$this->forms);
    expect($view->getData()['languageSummary']['english'])->toMatchArray(['total'=>2,'science'=>1,'social_science'=>1]);
    expect($view->render())->toContain('(50.0%)','(0.0%)');
    $filtered=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1,'exam_stream'=>'science']),$this->forms);
    expect($filtered->getData()['languageSummary']['english'])->toMatchArray(['total'=>1,'science'=>1,'social_science'=>0]);
    expect($filtered->render())->toContain('(100.0%)');
});

it('sets G12 exam dates independently by academic year and uses them in verification exports',function(){
    foreach([1,2] as $student)G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$student,'exam_language'=>'english','exam_stream'=>'science','version'=>1,'updated_by'=>$this->admin->id]);
    $settings=new \App\Http\Controllers\G12ExamDateSettingsController;
    $save=fn($year,$date,$version=0,$user=null)=>$settings->save(g12Request($user??$this->admin,['academic_year_id'=>$year,'exam_date'=>$date,'version'=>$version]));
    $save(1,'2027-08-10');$save(2,'2026-08-12');
    expect(DB::table('g12_exam_date_settings')->where('academic_year_id',1)->value('exam_date'))->toBe('2027-08-10')
        ->and(DB::table('g12_exam_date_settings')->where('academic_year_id',2)->value('exam_date'))->toBe('2026-08-12');
    expect($settings->edit(g12Request($this->admin,['academic_year_id'=>1]))->render())->toContain('G12 Exam Date Settings','2027-08-10');
    $rows=$this->forms->rows(g12Request($this->admin,['academic_year_id'=>1,'campus_id'=>1]));
    $report=app(\App\Services\G12G9CertificateVerification::class);$pages=$report->pages($rows,'2026-2027');
    $date=\App\Support\G9CandidateReport::khmerDate('2027-08-10');
    expect($pages[0]['heading'][5])->toContain($date)->not->toContain(\App\Support\G9CandidateReport::khmerDate('2026-08-12'));
    $allPages=$report->pages($this->forms->rows(g12Request($this->admin,['academic_year_id'=>1])),'2026-2027');
    foreach($allPages as $page)expect($page['heading'][5])->toContain($date);
    $pdf=app(\App\Services\G12ExamLanguageMoeysReport::class)->pdf($pages);
    expect($pdf)->toStartWith('%PDF-');
    file_put_contents(storage_path('app/private/g12-exam-date-session-qa.pdf'),$pdf);
    $print=$this->controller->report(g12Request($this->admin,['academic_year_id'=>1,'campus_id'=>1]),'g9-verification','print',$this->forms,new \App\Services\G12ExamLanguageReports);
    expect($print->getContent())->toContain($date);
    $path=tempnam(sys_get_temp_dir(),'exam-date');file_put_contents($path,$report->excel($pages));$zip=new \ZipArchive;$zip->open($path);
    try{expect($zip->getFromName('xl/worksheets/sheet1.xml'))->toContain($date);}finally{$zip->close();unlink($path);}
    expect(fn()=>$save(1,'2027-09-01',0))->toThrow(HttpException::class);
    expect(fn()=>$save(1,'bad-date',1))->toThrow(\Illuminate\Validation\ValidationException::class);
    $save(1,'',1);
    expect($report->pages($rows,'2026-2027')[0]['heading'][5])->toContain('សម័យប្រឡង៖ ..........');
    $editor=g12ExamUser(['view','exam-language','exam-language-edit']);
    expect(fn()=>$settings->edit(g12Request($editor,['academic_year_id'=>1])))->toThrow(HttpException::class);
    expect(fn()=>$save(1,'2027-08-10',2,$editor))->toThrow(HttpException::class);
});

it('loads and saves exam date settings through the popup without redirecting the list',function(){
    $controller=new \App\Http\Controllers\G12ExamDateSettingsController;
    $modal=$controller->edit(g12Request($this->admin,['academic_year_id'=>1,'modal'=>1]))->render();
    expect($modal)->toContain('modal-header','data-g12-exam-date-settings','data-exam-date-year-form','Save Exam Date','Cancel','data-bs-dismiss="modal"')->not->toContain('<!doctype','<html');
    $request=g12Request($this->admin,['academic_year_id'=>1]);$request->headers->set('Accept','application/json');
    expect($controller->edit($request)->getData(true))->toMatchArray(['academic_year_id'=>1,'academic_year'=>'2026-2027','exam_date'=>'','version'=>0]);
    $request=g12Request($this->admin,['academic_year_id'=>1,'exam_date'=>'2027-08-10','version'=>0]);$request->headers->set('Accept','application/json');
    $saved=$controller->save($request);
    expect($saved->status())->toBe(200)->and($saved->getData(true))->toMatchArray(['version'=>1,'message'=>'G12 exam date saved for this academic year.']);
    expect($controller->edit($request)->getData(true))->toMatchArray(['exam_date'=>'2027-08-10','version'=>1]);
    expect(fn()=>$controller->save($request))->toThrow(HttpException::class);
    $otherYear=g12Request($this->admin,['academic_year_id'=>2]);$otherYear->headers->set('Accept','application/json');
    expect($controller->edit($otherYear)->getData(true))->toMatchArray(['academic_year_id'=>2,'exam_date'=>'','version'=>0]);
    $editor=g12ExamUser(['view','exam-language','exam-language-edit']);
    $denied=g12Request($editor,['academic_year_id'=>1,'modal'=>1]);$denied->headers->set('Accept','application/json');
    expect(fn()=>$controller->edit($denied))->toThrow(HttpException::class);
    expect(fn()=>$controller->save($denied))->toThrow(HttpException::class);
    $view=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1]),$this->forms)->render();
    expect($view)->toContain('data-exam-date-open');
});

it('exports G9 certificate verification in all formats with template columns and repeated headers',function(){
    foreach([1,2] as $student)G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$student,'exam_language'=>'english','exam_stream'=>'science','version'=>1,'updated_by'=>$this->admin->id]);
    DB::table('tb_student')->where('id',1)->update(['date_of_birth'=>'2008-09-12']);
    \App\Models\StudentG9ExamHistory::create(['student_id'=>1,'exam_center'=>'VERIFICATION CENTER','exam_date'=>'2023-08-04','room_number'=>'007','seat_number'=>'0009','version'=>1,'updated_by'=>$this->admin->id]);
    $filters=['academic_year_id'=>1,'campus_id'=>1];
    $report=fn($format,$user=null)=>$this->controller->report(g12Request($user??$this->admin,$filters),'g9-verification',$format,$this->forms,new \App\Services\G12ExamLanguageReports);
    $print=$report('print')->getContent();
    expect($print)->toContain(\App\Services\G12G9CertificateVerification::TITLE,'VERIFICATION CENTER','007','0009','12/09/2008','04/08/2023','<thead>','table-header-group');
    $pages=app(\App\Services\G12G9CertificateVerification::class)->pages($this->forms->rows(g12Request($this->admin,$filters)),'2026-2027');
    expect($pages[0]['rows'])->toHaveCount(1)->and($pages[0]['rows'][0][6])->toBe('007')->and($pages[0]['rows'][0][7])->toBe('0009');
    $excel=$report('excel');$file=tempnam(sys_get_temp_dir(),'verify-xlsx');file_put_contents($file,$excel->getContent());$zip=new \ZipArchive;
    try{
        expect($zip->open($file))->toBeTrue();
        $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
        expect($sheet)->toContain('VERIFICATION CENTER','007','0009','12/09/2008','04/08/2023')->not->toContain('45145','COUNTA(');
        expect($zip->getFromName('xl/workbook.xml'))->toContain('!$6:$6');
        expect($zip->getFromName('xl/sharedStrings.xml'))->toContain('uniqueCount="0"');
        expect($zip->locateName('xl/calcChain.xml'))->toBeFalse();
        expect($zip->getFromName('xl/_rels/workbook.xml.rels'))->not->toContain('/calcChain');
        expect($zip->getFromName('[Content_Types].xml'))->not->toContain('/xl/calcChain.xml');
        expect($sheet)->not->toContain('<sortState');
    }finally{$zip->close();unlink($file);}
    $pdf=$report('pdf');expect($pdf->getContent())->toStartWith('%PDF-');
    $printOnly=g12ExamUser(['view','exam-language','exam-language-reports-print']);
    expect($report('print',$printOnly)->status())->toBe(200);
    expect(fn()=>$report('excel',$printOnly))->toThrow(HttpException::class);
    expect(fn()=>$this->controller->report(g12Request($this->admin,['academic_year_id'=>1]),'g9-verification','print',$this->forms,new \App\Services\G12ExamLanguageReports))->toThrow(\Illuminate\Validation\ValidationException::class);
    $view=$this->controller->index(g12Request($this->admin,$filters),$this->forms)->render();
    expect(substr_count($view,'type=g9-verification')+substr_count($view,'g9-verification/'))->toBeGreaterThanOrEqual(3);
});

it('excludes Not Exam and unselected students from every certificate verification format',function(){
    foreach([1=>'INCLUDED STUDENT',2=>'EXCLUDED STUDENT'] as $student=>$name)DB::table('tb_student')->where('id',$student)->update(['full_name_kh'=>$name]);
    DB::table('tb_student_enrollment')->where('id',2)->update(['campus_id'=>1]);
    foreach([1=>'english',2=>'khmer'] as $student=>$language)G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$student,'exam_language'=>$language,'exam_stream'=>'science','version'=>1,'updated_by'=>$this->admin->id]);
    $filters=['academic_year_id'=>1,'campus_id'=>1];
    $rows=$this->forms->rows(g12Request($this->admin,$filters));
    $service=app(\App\Services\G12G9CertificateVerification::class);
    expect($service->pages($rows,'2026-2027')[0]['rows'])->toHaveCount(2);
    foreach(['not_exam',null] as $language){
        G12ExamLanguageSelection::where('student_id',2)->delete();
        if($language)G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>2,'exam_language'=>$language,'version'=>1,'updated_by'=>$this->admin->id]);
        else G12ExamLanguageSelection::create(['academic_year_id'=>2,'student_id'=>2,'exam_language'=>'english','exam_stream'=>'science','version'=>1,'updated_by'=>$this->admin->id]);
        $pages=$service->pages($rows,'2026-2027');
        expect($pages[0]['rows'])->toHaveCount(1)->and($pages[0]['rows'][0][1])->toBe($rows->firstWhere('student_id',1)->student->full_name_kh);
        foreach(['print','excel','pdf'] as $format){
            $response=$this->controller->report(g12Request($this->admin,$filters),'g9-verification',$format,$this->forms,new \App\Services\G12ExamLanguageReports);
            expect($response->status())->toBe(200);
            if($format==='print')expect($response->getContent())->not->toContain($rows->firstWhere('student_id',2)->student->full_name_kh);
        }
    }
    G12ExamLanguageSelection::where('academic_year_id',1)->delete();
    foreach(['print','excel','pdf'] as $format)expect(fn()=>$this->controller->report(g12Request($this->admin,$filters),'g9-verification',$format,$this->forms,new \App\Services\G12ExamLanguageReports))->toThrow(HttpException::class);
});

it('exports provincial G9 verification using the ten-column template and excludes ineligible students',function(){
    DB::table('tb_province')->insert([
        ['id'=>1,'province_name_en'=>'Phnom Penh','province_name_kh'=>'រាជធានីភ្នំពេញ'],
        ['id'=>2,'province_name_en'=>'Kandal','province_name_kh'=>'កណ្ដាល'],
        ['id'=>3,'province_name_en'=>'Takeo','province_name_kh'=>'តាកែវ'],
    ]);
    foreach(range(1,8) as $student){
        if($student>4){
            DB::table('tb_student')->insert(['id'=>$student,'student_id'=>'S'.$student,'full_name_en'=>'Student '.$student]);
            DB::table('tb_student_enrollment')->insert(['id'=>$student,'student_id'=>$student,'class_id'=>1]);
        }
        DB::table('tb_student')->where('id',$student)->update(['full_name_kh'=>'REPORT STUDENT '.$student,'date_of_birth'=>'2008-09-12','gender'=>$student===3?'Female':'Male']);
        DB::table('tb_student_enrollment')->where('id',$student)->update(['campus_id'=>1,'grade_id'=>1,'academic_year_id'=>1]);
        if($student!==6)G12ExamLanguageSelection::create(['academic_year_id'=>$student===8?2:1,'student_id'=>$student,'exam_language'=>$student===5?'not_exam':($student===3?'khmer':'english'),'updated_by'=>$this->admin->id]);
        \App\Models\StudentG9ExamHistory::create(['student_id'=>$student,'province_id'=>match($student){1=>1,3=>3,4=>null,default=>2},'exam_center'=>'CENTER '.$student,'exam_date'=>'2023-08-04','room_number'=>'007','seat_number'=>'0009','updated_by'=>$this->admin->id]);
    }
    \App\Models\G9ExamCandidate::create(['academic_year_id'=>2,'campus_id'=>1,'student_code'=>'S7','name_en'=>'Automatic Western','data'=>g12PassingG9Scores()+['exam_center'=>'WESTERN CENTER']]);
    DB::table('g12_exam_date_settings')->insert(['academic_year_id'=>1,'exam_date'=>'2027-08-10','version'=>1,'updated_by'=>$this->admin->id]);
    $filters=['academic_year_id'=>1,'campus_id'=>1];
    $service=app(\App\Services\G12G9CertificateVerification::class);
    $rows=$this->forms->rows(g12Request($this->admin,$filters));
    $pages=$service->pages($rows,'2026-2027',true);
    expect($pages[0]['headers'])->toHaveCount(10)->and($pages[0]['headers'][5])->toBe('ខេត្ត');
    expect($pages[0]['rows'])->toHaveCount(2)->and(array_column($pages[0]['rows'],1))->toBe(['REPORT STUDENT 2','REPORT STUDENT 3']);
    expect($pages[0]['rows'][0])->toBe([1,'REPORT STUDENT 2','ប','12/09/2008','04/08/2023','កណ្ដាល','CENTER 2','007','0009','12A']);
    expect($pages[0]['heading'][5])->toContain('(សិស្សតាមខេត្ត)',\App\Support\G9CandidateReport::khmerDate('2027-08-10'));
    $report=fn($format,$user=null)=>$this->controller->report(g12Request($user??$this->admin,$filters),'g9-verification-provinces',$format,$this->forms,new \App\Services\G12ExamLanguageReports);
    $print=$report('print')->getContent();
    expect($print)->toContain(\App\Services\G12G9CertificateVerification::PROVINCIAL_TITLE,'moeys-provincial','កណ្ដាល','តាកែវ','CENTER 2','CENTER 3','REPORT STUDENT 2','REPORT STUDENT 3');
    foreach([1,4,5,6,7,8] as $student)expect($print)->not->toContain('REPORT STUDENT '.$student);
    $this->get(route('g12-national-exams.exam-language.report',['type'=>'g9-verification-provinces','format'=>'print',...$filters]))->assertOk();
    $view=$this->controller->index(g12Request($this->admin,$filters),$this->forms)->render();
    expect(substr_count($view,'g9-verification-provinces/'))->toBe(3);
    $path=tempnam(sys_get_temp_dir(),'provincial-xlsx');file_put_contents($path,$report('excel')->getContent());$zip=new \ZipArchive;
    try{
        expect($zip->open($path))->toBeTrue();
        $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
        expect($sheet)->toContain('ខេត្ត','កណ្ដាល','តាកែវ','CENTER 2','CENTER 3','007','0009','04/08/2023','A1:J12')->not->toContain('COUNTA(');
        foreach([1,4,5,6,7,8] as $student)expect($sheet)->not->toContain('REPORT STUDENT '.$student);
        expect($zip->getFromName('xl/workbook.xml'))->toContain('!$6:$6','!$A$1:$J$12');
        expect($zip->locateName('xl/calcChain.xml'))->toBeFalse();
        file_put_contents(storage_path('app/private/g12-provincial-verification-qa.xlsx'),file_get_contents($path));
    }finally{$zip->close();unlink($path);}
    $pdf=$report('pdf');expect($pdf->getContent())->toStartWith('%PDF-');
    file_put_contents(storage_path('app/private/g12-provincial-verification-qa.pdf'),$pdf->getContent());
    $long=$pages;$long[0]['rows']=[];
    for($i=1;$i<=70;$i++){$row=$pages[0]['rows'][0];$row[0]=$i;$row[1]='សុខ ដារ៉ា';$row[6]='វិទ្យាល័យ ហ៊ុន សែន តាខ្មៅ';$long[0]['rows'][]=$row;}
    file_put_contents(storage_path('app/private/g12-provincial-verification-long-qa.pdf'),app(\App\Services\G12ExamLanguageMoeysReport::class)->pdf($long));
    $printOnly=g12ExamUser(['view','exam-language','exam-language-reports-print']);
    expect($report('print',$printOnly)->status())->toBe(200);
    foreach(['excel','pdf'] as $format)expect(fn()=>$report($format,$printOnly))->toThrow(HttpException::class);
    foreach(['khmer','unselected','not_exam'] as $language){
        $filtered=g12Request($this->admin,[...$filters,'exam_language'=>$language]);
        if($language==='khmer')expect($service->pages($this->forms->rows($filtered),'2026-2027',true)[0]['rows'])->toHaveCount(1);
        else expect(fn()=>$service->pages($this->forms->rows($filtered),'2026-2027',true))->toThrow(HttpException::class);
    }
    \App\Models\StudentG9ExamHistory::whereIn('student_id',[2,3])->update(['province_id'=>1]);
    foreach(['print','excel','pdf'] as $format)expect(fn()=>$report($format))->toThrow(HttpException::class);
});

it('uses the selected School Information branch in certificate verification headings',function(){
    foreach([1,2] as $student)G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$student,'exam_language'=>'english','exam_stream'=>'science','version'=>1,'updated_by'=>$this->admin->id]);
    foreach(['school_name_kh','campus_name_kh'] as $column)if(!\Illuminate\Support\Facades\Schema::hasColumn('tb_school_info',$column))\Illuminate\Support\Facades\Schema::table('tb_school_info',fn($t)=>$t->string($column)->nullable());
    DB::table('tb_school_info')->where('id',1)->update(['school_name_kh'=>'សាលាវេស្ទើនអន្តរជាតិ សាខាបឹងត្របែក','campus_name_kh'=>'សាខាទួលស្វាយព្រៃ']);
    DB::table('tb_school_info')->where('id',2)->update(['school_name_kh'=>'សាលាវេស្ទើនអន្តរជាតិ','campus_name_kh'=>'សាខាបឹងត្របែក']);
    $service=app(\App\Services\G12G9CertificateVerification::class);
    foreach([1=>'ទួលស្វាយព្រៃ',2=>'បឹងត្របែក'] as $campus=>$branch){
        $rows=$this->forms->rows(g12Request($this->admin,['academic_year_id'=>1,'campus_id'=>$campus]));
        $pages=$service->pages($rows,'2026-2027');
        $expected='វិទ្យាល័យ៖ សាលាវេស្ទើនអន្តរជាតិ សាខា'.$branch;
        expect($pages[0]['heading'][4])->toBe($expected);
        expect(view('g12-national-exams.moeys-list-print',['pages'=>$pages,'statistics'=>false])->render())->toContain($expected)->not->toContain('សាខាសាខា');
        $path=tempnam(sys_get_temp_dir(),'branch-xlsx');file_put_contents($path,$service->excel($pages));$zip=new \ZipArchive;$zip->open($path);
        try{expect($zip->getFromName('xl/worksheets/sheet1.xml'))->toContain($expected)->not->toContain('សាខាសាខា');}finally{$zip->close();unlink($path);}
    }
});

it('includes only Phnom Penh and blank G9 provinces in certificate verification exports',function(){
    foreach([1,2] as $student)G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$student,'exam_language'=>'english','exam_stream'=>'science','version'=>1,'updated_by'=>$this->admin->id]);
    DB::table('tb_province')->insert([
        ['id'=>1,'province_name_en'=>'Phnom Penh','province_name_kh'=>'រាជធានីភ្នំពេញ'],
        ['id'=>2,'province_name_en'=>'Kandal','province_name_kh'=>'កណ្ដាល'],
    ]);
    DB::table('tb_student_enrollment')->where('id',2)->update(['campus_id'=>1]);
    foreach([1=>null,2=>2] as $student=>$province)\App\Models\StudentG9ExamHistory::create(['student_id'=>$student,'province_id'=>$province,'exam_center'=>'CENTER '.$student,'updated_by'=>$this->admin->id]);
    $service=app(\App\Services\G12G9CertificateVerification::class);
    $rows=$this->forms->rows(g12Request($this->admin,['academic_year_id'=>1,'campus_id'=>1]));
    $pages=$service->pages($rows,'2026-2027');
    expect($pages[0]['rows'])->toHaveCount(1)->and($pages[0]['rows'][0][5])->toBe('CENTER 1');
    \App\Models\StudentG9ExamHistory::where('student_id',1)->update(['province_id'=>1]);
    expect($service->pages($rows,'2026-2027')[0]['rows'])->toHaveCount(1);
    \App\Models\StudentG9ExamHistory::where('student_id',1)->update(['province_id'=>2]);
    foreach(['print','excel','pdf'] as $format)expect(fn()=>$this->controller->report(g12Request($this->admin,['academic_year_id'=>1,'campus_id'=>1]),'g9-verification',$format,$this->forms,new \App\Services\G12ExamLanguageReports))->toThrow(HttpException::class);
});

it('keeps blank G9 details blank and repeats verification headers on a long report',function(){
    foreach([1,2] as $student)G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$student,'exam_language'=>'english','exam_stream'=>'science','version'=>1,'updated_by'=>$this->admin->id]);
    $service=app(\App\Services\G12G9CertificateVerification::class);
    $pages=$service->pages($this->forms->rows(g12Request($this->admin,['academic_year_id'=>1,'campus_id'=>1])),'2026-2027');
    expect(array_slice($pages[0]['rows'][0],4,4))->toBe(['','','','']);
    $row=$pages[0]['rows'][0];$pages[0]['rows']=[];
    $row[1]='សុខ ដារ៉ា';$row[3]='12/09/2008';$row[4]='04/08/2023';
    $row[5]='វិទ្យាល័យ វេស្ទើនអន្តរជាតិ';$row[6]='007';$row[7]='0009';
    for($i=1;$i<=80;$i++){$row[0]=$i;$pages[0]['rows'][]=$row;}
    $pdf=app(\App\Services\G12ExamLanguageMoeysReport::class)->pdf($pages);
    expect($pdf)->toStartWith('%PDF-');
    file_put_contents(storage_path('app/private/g12-g9-verification-qa.pdf'),$pdf);
    file_put_contents(storage_path('app/private/g12-g9-verification-qa.xlsx'),$service->excel($pages));
    file_put_contents(storage_path('app/private/g12-g9-verification-qa.html'),view('g12-national-exams.moeys-list-print',['pages'=>$pages,'statistics'=>false])->render());
});

it('links Western G9 details by exact student code using the latest applicable year',function(){
    DB::table('tb_province')->insert(['id'=>1,'province_name_en'=>'Phnom Penh','province_name_kh'=>'រាជធានីភ្នំពេញ','status'=>true]);
    $make=fn($year,$code,$center)=>\App\Models\G9ExamCandidate::create(['academic_year_id'=>$year,'campus_id'=>2,'student_code'=>$code,'name_en'=>'G9 student','data'=>g12PassingG9Scores()+['exam_center'=>$center,'exam_date'=>'2025-08-04','room_number'=>'01','seat_number'=>'005']]);
    $make(2,'00123','Previous G9 center');$latest=$make(1,'00123','Western G9 center');
    DB::table('tb_academic_year')->insert(['id'=>3,'academic_year'=>'2027-2028']);$make(3,'00123','Future record');
    $make(1,'123','Different code');
    $view=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1]),$this->forms);
    expect($view->getData()['g9Histories'][1])->toMatchArray(['automatic'=>true,'exam_center'=>'Western G9 center','room_number'=>'01','seat_number'=>'005','province_id'=>1,'province_kh'=>'រាជធានីភ្នំពេញ']);
    expect($view->render())->toContain('G9 National Exams','Western G9 center','Western G9');
    expect(fn()=>$this->controller->saveG9History(g12Request($this->admin,['exam_center'=>'Override','version'=>0]),StudentEnrollment::find(1),$this->forms,new \App\Services\G12G9ExamHistory))->toThrow(HttpException::class);
    expect($latest->fresh()->data['exam_center'])->toBe('Western G9 center');
});

it('records external G9 details independently of exam language and protects campus access and versions',function(){
    $history=new \App\Services\G12G9ExamHistory;
    $user=g12ExamUser(['view','exam-language','exam-language-g9-edit']);
    $data=['exam_center'=>'Previous School Center','exam_date'=>'2023-08-04','room_number'=>'007','seat_number'=>'0009','version'=>0];
    $save=fn($student,$payload)=>$this->controller->saveG9History(g12Request($user,$payload),StudentEnrollment::find($student),$this->forms,$history);
    expect(fn()=>$save(2,$data))->toThrow(HttpException::class);
    $save(1,$data);
    expect(G12ExamLanguageSelection::count())->toBe(0);
    $saved=\App\Models\StudentG9ExamHistory::first();
    expect($saved->room_number)->toBe('007')->and($saved->seat_number)->toBe('0009');
    expect(fn()=>$save(1,$data))->toThrow(HttpException::class);
    expect(fn()=>$save(1,array_replace($data,['exam_date'=>'bad date','version'=>1])))->toThrow(\Illuminate\Validation\ValidationException::class);
    DB::table('tb_student_enrollment')->where('id',4)->update(['student_id'=>1]);
    $view=$this->controller->index(g12Request($this->admin,['academic_year_id'=>2]),$this->forms);
    expect($view->getData()['g9Histories'][4])->toMatchArray(['automatic'=>false,'exam_center'=>'Previous School Center']);
    expect($view->render())->toContain('Previous School Center','Edit G9 Details');
});

it('uses an explicit other-school G9 record for G12 and can restore Western without altering the original candidate',function(){
    DB::table('tb_province')->insert([['id'=>1,'province_name_en'=>'Phnom Penh'],['id'=>2,'province_name_en'=>'Kandal']]);
    $candidate=\App\Models\G9ExamCandidate::create(['academic_year_id'=>1,'campus_id'=>2,'student_code'=>'00123','name_en'=>'G9 student',
        'data'=>g12PassingG9Scores()+['exam_center'=>'Western passing exam center','exam_date'=>'2025-08-04','room_number'=>'01','seat_number'=>'005']]);
    $original=$candidate->fresh()->getAttributes();$history=new \App\Services\G12G9ExamHistory;
    $payload=['source'=>'other_school','school_name'=>'Other High School','change_reason'=>'Use the passing record from another school.',
        'exam_center'=>'External passing center','exam_date'=>'2025-09-01','province_id'=>2,'room_number'=>'007','seat_number'=>'0009','version'=>0];
    $save=fn($data)=>$this->controller->saveG9History(g12Request($this->admin,$data),StudentEnrollment::find(1),$this->forms,$history);
    expect(fn()=>$save([...$payload,'school_name'=>'']))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(fn()=>$save([...$payload,'change_reason'=>'']))->toThrow(\Illuminate\Validation\ValidationException::class);
    $save($payload);
    $details=$history->forEnrollments(collect([StudentEnrollment::with(['student','academicYear'])->find(1)]))[1];
    expect($details)->toMatchArray(['automatic'=>false,'has_western'=>true,'source'=>'other_school','exam_center'=>'External passing center','province_id'=>2,'school_name'=>'Other High School','version'=>1]);
    expect($candidate->fresh()->getAttributes())->toBe($original)
        ->and(DB::table('student_g9_exam_history_changes')->where('student_id',1)->count())->toBe(1);
    $audit=DB::table('student_g9_exam_history_changes')->where('student_id',1)->first();
    expect(json_decode($audit->before_values,true)['automatic'])->toBeTrue()
        ->and(json_decode($audit->after_values,true)['school_name'])->toBe('Other High School')
        ->and((int)$audit->changed_by)->toBe((int)$this->admin->id);
    expect(fn()=>$save($payload))->toThrow(HttpException::class);
    $save(['source'=>'western','version'=>1]);
    $restored=$history->forEnrollments(collect([StudentEnrollment::with(['student','academicYear'])->find(1)]))[1];
    expect($restored)->toMatchArray(['automatic'=>true,'exam_center'=>'Western passing exam center','version'=>2]);
    expect(DB::table('student_g9_exam_history_changes')->where('student_id',1)->count())->toBe(2);
});

it('saves G9 Province City from location settings and displays it below the exam center',function(){
    DB::table('tb_province')->insert(['id'=>1,'province_name_en'=>'Phnom Penh','province_name_kh'=>'រាជធានីភ្នំពេញ','status'=>true]);
    $history=new \App\Services\G12G9ExamHistory;
    $save=fn($data)=>$this->controller->saveG9History(g12Request($this->admin,$data),StudentEnrollment::find(1),$this->forms,$history);
    $save(['exam_center'=>'Test G9 Center','province_id'=>1,'version'=>0]);
    expect(\App\Models\StudentG9ExamHistory::first()->province_id)->toBe(1);
    $view=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1]),$this->forms);
    expect($view->getData()['g9Histories'][1])->toMatchArray(['province_id'=>1,'province_en'=>'Phnom Penh','province_kh'=>'រាជធានីភ្នំពេញ']);
    expect($view->render())->toContain('g12G9Province','នៅខេត្ត/ក្រុង','data-kh="រាជធានីភ្នំពេញ"');
    expect(fn()=>$save(['province_id'=>999,'version'=>1]))->toThrow(\Illuminate\Validation\ValidationException::class);
    $save(['exam_center'=>'Test G9 Center','province_id'=>'','version'=>1]);
    expect(\App\Models\StudentG9ExamHistory::first()->province_id)->toBeNull();
});

function g12SurveyEnrollments($test): void
{
    DB::table('tb_session')->insert([['id'=>1,'session_short_name'=>'M'],['id'=>2,'session_short_name'=>'III'],['id'=>3,'session_short_name'=>'A']]);
    DB::table('tb_academic_track')->insert([
        ['id'=>1,'name_en'=>'Science-English','stream_type'=>'science','language'=>'english'],
        ['id'=>2,'name_en'=>'Science-Khmer','stream_type'=>'science','language'=>'khmer'],
        ['id'=>3,'name_en'=>'Social Science-Khmer','stream_type'=>'social_science','language'=>'khmer'],
    ]);
    DB::table('tb_student_enrollment')->where('id',1)->update(['session_id'=>1,'academic_track_id'=>1]);
    DB::table('tb_student_enrollment')->where('id',2)->update(['session_id'=>2,'academic_track_id'=>2]);
    DB::table('tb_student')->where('id',1)->update(['full_name_kh'=>'ចាន់ ស្រីសុភា','full_name_en'=>'CHAN SREYSOPHEA','gender'=>'female','date_of_birth'=>'2008-01-11','birth_province_kh'=>'រាជធានីភ្នំពេញ']);
    DB::table('tb_student')->where('id',2)->update(['full_name_kh'=>'សុខ វិសាល','full_name_en'=>'SOK VISAL','gender'=>'male','date_of_birth'=>'2008-05-25']);
    DB::table('tb_student')->insert(['id'=>5,'student_id'=>'S5','full_name_kh'=>'ហេង សុវណ្ណារ៉ា','full_name_en'=>'HENG SOVANNARA','gender'=>'male','date_of_birth'=>'2008-08-02']);
    DB::table('tb_student_enrollment')->insert(['id'=>5,'student_id'=>5,'campus_id'=>1,'grade_id'=>1,'class_id'=>1,'academic_year_id'=>1,'academic_track_id'=>3,'session_id'=>2]);
    \App\Models\StudentG9ExamHistory::create(['student_id'=>1,'exam_center'=>'វិទ្យាល័យព្រះស៊ីសុវត្ថិ','exam_date'=>'2023-08-28','room_number'=>'01','seat_number'=>'005','updated_by'=>1]);
}

it('prints each blank survey without student information or matching enrollments',function(){
    $surveys=new \App\Services\G12ExamSurveyForms;$user=g12ExamUser(['view','exam-language']);
    foreach(array_keys($surveys::TYPES) as $type){
        $response=$this->controller->printSurvey(g12Request($user,['academic_year_id'=>1,'campus_id'=>999,'blank_type'=>$type]),$this->forms,$surveys);
        $html=$response->getContent();
        expect($html)->toContain('data-survey-type="'.$type.'"')->not->toContain('Existing school name','00123',' is-ticked"')
            ->and(substr_count($html,'data-survey-type='))->toBe(1);
    }
    expect(fn()=>$this->controller->printSurvey(g12Request($user,['academic_year_id'=>1,'blank_type'=>'unknown']),$this->forms,$surveys))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(fn()=>$this->controller->printSurvey(g12Request(new \App\Models\User(['id'=>999]),['academic_year_id'=>1,'blank_type'=>'pt_science']),$this->forms,$surveys))->toThrow(HttpException::class);
});

it('exports campus and overall language statistics with reconciled counts and format permissions',function(){
    g12SurveyEnrollments($this);
    foreach([1=>['english','science'],2=>['khmer','science'],5=>['not_exam',null]] as $id=>[$language,$stream])G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$id,'exam_language'=>$language,'exam_stream'=>$stream,'updated_by'=>1]);
    $reports=new \App\Services\G12ExamLanguageReports;$rows=$this->forms->rows(g12Request($this->admin,['academic_year_id'=>1]));
    $pages=$reports->pages($rows,'2026-2027','all');
    $totals=$pages[0]['tables'][0]['rows'][2]['cells'];
    expect(array_column(array_slice($totals,2),'value'))->toBe([3,1,0,0,0,0,1,0,1,1,1,0,1]);
    $campus=$reports->pages($rows,'2026-2027','campus');
    expect($campus)->toHaveCount(2)->and(count($campus[0]['tables'][0]['headers'][1]))->toBe(9);
    foreach(['campus','all'] as $type){
        foreach(['print','excel','pdf'] as $format){
            $response=$this->controller->report(g12Request($this->admin,['academic_year_id'=>1,'page'=>99]),$type,$format,$this->forms,$reports);
            expect($response->getStatusCode())->toBe(200)->and($response->headers->get('Cache-Control'))->toContain('no-store');
            if($format==='print')expect($response->getContent())->toContain('Full-day students',$reports::TITLES[$type]);
            if($format==='pdf')expect($response->getContent())->toStartWith('%PDF');
            if($format==='excel'){
                expect($response->getContent())->toStartWith('PK');
    if(getenv('G12_MOEYS_QA'))file_put_contents(storage_path('app/private/g12-moeys-qa.xlsx'),$response->getContent());$file=tempnam(sys_get_temp_dir(),'g12-report');file_put_contents($file,$response->getContent());$zip=new \ZipArchive;$zip->open($file);
                for($i=0;$i<$zip->numFiles;$i++)if(str_ends_with($zip->getNameIndex($i),'.xml'))expect(simplexml_load_string($zip->getFromIndex($i)))->not->toBeFalse();
                expect($zip->getFromName('xl/worksheets/sheet1.xml'))->toContain('orientation="landscape"');$zip->close();unlink($file);
            }
            if(getenv('G12_REPORT_QA'))file_put_contents(storage_path('app/private/g12-language-'.$type.'.'.($format==='print'?'html':($format==='excel'?'xlsx':'pdf'))),$response->getContent());
        }
    }
    $user=g12ExamUser(['view','exam-language']);
    foreach(['print','excel','pdf'] as $format)expect(fn()=>$this->controller->report(g12Request($user,['academic_year_id'=>1]),'all',$format,$this->forms,$reports))->toThrow(HttpException::class);
    foreach(['print','excel','pdf'] as $format){$permission=DB::table('access_permissions')->where('code','g12-national-exams.exam-language-reports-'.$format)->value('id');DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>$permission,'allowed'=>true]);expect($this->controller->report(g12Request($user,['academic_year_id'=>1,'campus_id'=>2]),'campus',$format,$this->forms,$reports)->getStatusCode())->toBe(200);}
});

it('keeps unselected and unknown groups separate from Not Exam and handles empty percentages',function(){
    g12SurveyEnrollments($this);$reports=new \App\Services\G12ExamLanguageReports;
    DB::table('tb_student_enrollment')->where('id',1)->update(['session_id'=>null]);
    $rows=$this->forms->rows(g12Request($this->admin,['academic_year_id'=>1]));
    $all=$reports->pages($rows,'2026-2027','all');$table=$all[0]['tables'][0];
    expect(array_column(array_slice($table['rows'][2]['cells'],3),'value'))->toBe(array_fill(0,12,0));
    expect(array_column(array_slice($table['rows'][3]['cells'],3,4),'value'))->toBe([null,null,null,null]);
    $campus=$reports->pages($rows,'2026-2027','campus');
    expect($campus[0]['tables'][0]['rows'][4]['cells'][8]['value'])->toBe(0);
    expect($campus[0]['tables'][0]['rows'][3]['cells'][8]['value'])->toBe(0);
});

it('exports the five-sheet student list template with choices and preserved identifiers',function(){
    g12SurveyEnrollments($this);
    foreach([1=>['english','science'],2=>['khmer','science'],5=>['not_exam',null]] as $id=>[$language,$stream])G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$id,'exam_language'=>$language,'exam_stream'=>$stream,'reason'=>$id===5?'Abroad':null,'updated_by'=>1]);
    G12ExamLanguageSelection::where('student_id',1)->update(['phone_number'=>'097 898 8987']);
    $response=$this->controller->report(g12Request($this->admin,['academic_year_id'=>1]),'list','excel',$this->forms,new \App\Services\G12ExamLanguageReports);
    $file=tempnam(sys_get_temp_dir(),'g12-list');file_put_contents($file,$response->getContent());$zip=new \ZipArchive;$zip->open($file);
    expect(substr_count($zip->getFromName('xl/workbook.xml'),'<sheet '))->toBe(5);
    expect($zip->getFromName('xl/workbook.xml'))->not->toContain('revisionPtr','absPath');
    expect($zip->getFromName('xl/worksheets/sheet1.xml'))->not->toContain('horizontalDpi="0"','verticalDpi="0"');
    expect($zip->getFromName('xl/worksheets/_rels/sheet1.xml.rels'))->not->toContain('printerSettings');
    expect($zip->getFromName('xl/worksheets/sheet3.xml'))->toContain('CHAN SREYSOPHEA','00123','005','inlineStr','097 898 8987');
    expect($zip->getFromName('xl/worksheets/sheet1.xml'))->toContain('SOK VISAL')->not->toContain('CHAN SREYSOPHEA');
    $phoneDoc=new \DOMDocument;$phoneDoc->loadXML($zip->getFromName('xl/worksheets/sheet1.xml'));$phoneXp=new \DOMXPath($phoneDoc);$phoneXp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    expect($phoneXp->evaluate('string(//s:c[@r="L6"]/s:is/s:t)'))->toBe('');

    expect($zip->getFromName('xl/worksheets/sheet4.xml'))->toContain('Abroad','HENG SOVANNARA');
    for($i=0;$i<$zip->numFiles;$i++)if(str_ends_with($zip->getNameIndex($i),'.xml'))expect(simplexml_load_string($zip->getFromIndex($i)))->not->toBeFalse();
    foreach(range(1,5) as $sheet){
        $doc=new \DOMDocument;$doc->loadXML($zip->getFromName('xl/worksheets/sheet'.$sheet.'.xml'));$xp=new \DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        foreach($xp->query('//s:sheetData/s:row') as $row){$previous=0;foreach($xp->query('s:c',$row) as $cell){$column=0;foreach(str_split(preg_replace('/\d+$/','',$cell->getAttribute('r'))) as $letter)$column=$column*26+ord($letter)-64;expect($column)->toBeGreaterThan($previous);$previous=$column;}}
    }
    $zip->close();unlink($file);
    if(getenv('G12_REPORT_QA'))file_put_contents(storage_path('app/private/g12-language-student-list.xlsx'),$response->getContent());
});

it('saves campus-year signatories with campus authorization and displays them in statistics and template Excel',function(){
    \Illuminate\Support\Facades\Schema::create('access_positions',function($t){$t->id();$t->string('name');});
    \Illuminate\Support\Facades\Schema::create('hrm_staff',function($t){$t->id();$t->string('name_kh')->nullable();$t->string('name_en');$t->string('staff_code')->nullable();$t->integer('primary_campus_id');$t->integer('position_id')->nullable();$t->boolean('status')->default(true);$t->softDeletes();});
    \Illuminate\Support\Facades\Schema::create('hrm_staff_campuses',function($t){$t->integer('staff_id');$t->integer('campus_id');$t->boolean('status')->default(true);});
    \Illuminate\Support\Facades\DB::table('access_positions')->insert(['id'=>1,'name'=>'HRM Position']);
    \Illuminate\Support\Facades\DB::table('hrm_staff')->insert([
        ['id'=>1,'name_en'=>'Own Campus Person','primary_campus_id'=>1,'position_id'=>1],
        ['id'=>2,'name_en'=>'Other Campus Person','primary_campus_id'=>2,'position_id'=>1],
        ['id'=>3,'name_en'=>'Assigned Campus Person','primary_campus_id'=>2,'position_id'=>1],
    ]);
    \Illuminate\Support\Facades\DB::table('hrm_staff_campuses')->insert(['staff_id'=>3,'campus_id'=>1,'status'=>true]);
    g12SurveyEnrollments($this);$controller=new \App\Http\Controllers\ExamLanguageSignoffController;$service=new \App\Services\ExamLanguageSignoffs;$user=g12ExamUser(['view','exam-language','exam-language-edit']);
    $data=['academic_year_id'=>1,'campus_id'=>1,'prepared_name'=>'Prepared Person','prepared_date'=>'2026-12-01','prepared_position'=>'Academic Officer','approved_name'=>'Approved Person','approved_date'=>'2026-12-02','approved_position'=>'Campus Director'];
    $controller->save(g12Request($user,$data),'g12');
    expect($service->get('g12',1,1)['prepared_name'])->toBe('Prepared Person')->and($service->get('g12',2,1))->toBe([])->and($service->get('g9',1,1))->toBe([]);
    expect(fn()=>$controller->save(g12Request($user,array_replace($data,['campus_id'=>2])),'g12'))->toThrow(HttpException::class);
    expect(fn()=>$controller->edit(g12Request($user,['academic_year_id'=>1,'campus_id'=>2]),'g12',$service))->toThrow(HttpException::class);
    $view=$controller->edit(g12Request($user,['academic_year_id'=>1,'campus_id'=>1]),'g12',$service);expect($view->with('errors',new \Illuminate\Support\ViewErrorBag)->render())->toContain('Prepared Person','Campus Director');
    $report=$this->controller->report(g12Request($this->admin,['academic_year_id'=>1,'campus_id'=>1]),'campus','print',$this->forms,new \App\Services\G12ExamLanguageReports);
    expect($report->getContent())->toContain('Prepared Person','Approved Person','Academic Officer','Campus Director');
    $response=$this->controller->report(g12Request($this->admin,['academic_year_id'=>1,'campus_id'=>1]),'list','excel',$this->forms,new \App\Services\G12ExamLanguageReports);
    $path=tempnam(sys_get_temp_dir(),'signoff');file_put_contents($path,$response->getContent());$zip=new \ZipArchive;$zip->open($path);expect($zip->getFromName('xl/worksheets/sheet5.xml'))->toContain('Prepared Person','Campus Director');$zip->close();unlink($path);
    $modal=$controller->edit(g12Request($user,['academic_year_id'=>1,'campus_id'=>1,'modal'=>1]),'g12',$service);
    expect($modal->name())->toBe('shared.exam-language-signoff-content');
    expect($modal->with('errors',new \Illuminate\Support\ViewErrorBag)->render())->not->toContain('Back to students','>Load</button>')->toContain('data-signoff-save','data-bs-dismiss="modal"');
    $jsonRequest=g12Request($user,['academic_year_id'=>1,'campus_id'=>1]);$jsonRequest->headers->set('Accept','application/json');
    $options=$controller->edit($jsonRequest,'g12',$service)->getData(true);
    expect(array_column($options['staff'],'id'))->toBe([3,1])->and($options['settings']['prepared_name'])->toBe('Prepared Person');
    $saveRequest=g12Request($user,$data);$saveRequest->headers->set('Accept','application/json');
    expect($controller->save($saveRequest,'g12')->getData(true)['message'])->toBe('Statistics signature settings saved.');
    $html=$view->render();expect($html)->toContain('Own Campus Person','Assigned Campus Person','data-premium-date-today')->not->toContain('Other Campus Person');
    expect(fn()=>$controller->save(g12Request($user,$data+['prepared_staff_id'=>2]),'g12'))->toThrow(\Illuminate\Validation\ValidationException::class);
    $controller->save(g12Request($user,$data+['prepared_staff_id'=>1]),'g12');
    expect($service->get('g12',1,1)['prepared_name'])->toBe('Own Campus Person')->and($service->get('g12',1,1)['prepared_position'])->toBe('HRM Position');
});

it('chooses the three survey templates from enrollment group and track instead of the recorded exam choice',function(){
    g12SurveyEnrollments($this);$surveys=new \App\Services\G12ExamSurveyForms;
    $rows=$this->forms->rows(g12Request($this->admin,['academic_year_id'=>1]));$rows->loadMissing('academicTrack');
    expect($rows->mapWithKeys(fn($e)=>[$e->id=>$surveys->type($e)])->all())->toMatchArray([1=>'pt_science',2=>'ft_science',5=>'ft_social_science']);
    $e=$rows->firstWhere('id',1);$e->setRelation('session',new \App\Models\Session(['session_short_name'=>'A']));
    expect($surveys->type($e))->toBe('pt_science');
    $e->setRelation('session',new \App\Models\Session(['session_short_name'=>'III']));
    expect($surveys->type($e))->toBeNull();
    $e->setRelation('session',new \App\Models\Session(['session_short_name'=>'Unknown']));
    expect($surveys->type($e))->toBeNull();
    G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>1,'exam_language'=>'khmer','exam_stream'=>'social_science','updated_by'=>1]);
    $view=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1]),$this->forms);
    expect($view->getData()['surveyTypes'][1])->toBe('pt_science')->and($view->getData()['surveyCount'])->toBe(3);
});

it('prints filtered cross-campus surveys without pagination or saving choices and reports unsupported enrollments',function(){
    g12SurveyEnrollments($this);$surveys=new \App\Services\G12ExamSurveyForms;
    $user=g12ExamUser(['view','exam-language']);
    $response=$this->controller->printSurvey(g12Request($user,['academic_year_id'=>1,'page'=>99,'per_page'=>25]),$this->forms,$surveys);
    $html=$response->getContent();
    expect($html)->toContain('data-survey-type="pt_science"','data-survey-type="ft_science"','data-survey-type="ft_social_science"','វិទ្យាល័យព្រះស៊ីសុវត្ថិ','CHAN SREYSOPHEA','005')
        ->and(substr_count($html,'class="language-letterhead"'))->toBe(3)
        ->and(substr_count($html,'class="language-checkbox"'))->toBe(13)
        ->and(G12ExamLanguageSelection::count())->toBe(0)
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
    $single=$this->controller->printSurvey(g12Request($user,['academic_year_id'=>1,'student_id'=>2]),$this->forms,$surveys)->getContent();
    expect(substr_count($single,'data-survey-type='))->toBe(1)->and($single)->toContain('ft_science')->not->toContain('CHAN SREYSOPHEA');
    DB::table('tb_student_enrollment')->where('id',2)->update(['academic_track_id'=>null]);
    $warning=$this->controller->printSurvey(g12Request($user,['academic_year_id'=>1]),$this->forms,$surveys)->getContent();
    expect($warning)->toContain('1 student(s) not included','SOK VISAL')->and(substr_count($warning,'data-survey-type='))->toBe(2);
    expect(fn()=>$this->controller->printSurvey(g12Request(new \App\Models\User(['id'=>999]),['academic_year_id'=>1]),$this->forms,$surveys))->toThrow(HttpException::class);
    if(getenv('G12_SURVEY_QA'))file_put_contents(storage_path('app/private/g12-survey-qa.html'),$html);
});

it('identifies every unsupported survey enrollment in the warning across list pages and respects campus filters',function(){
    g12SurveyEnrollments($this);
    DB::table('tb_student_enrollment')->whereIn('id',[1,2])->update(['academic_track_id'=>null]);
    foreach(range(6,28) as $id){
        DB::table('tb_student')->insert(['id'=>$id,'student_id'=>'S'.$id,'full_name_en'=>'Eligible Student '.$id]);
        DB::table('tb_student_enrollment')->insert(['id'=>$id,'student_id'=>$id,'campus_id'=>1,'grade_id'=>1,'class_id'=>1,'academic_year_id'=>1,'academic_track_id'=>1,'session_id'=>1]);
    }
    $request=g12Request($this->admin,['academic_year_id'=>1,'per_page'=>25,'page'=>2]);
    $view=$this->controller->index($request,$this->forms);
    expect($view->getData()['records']->count())->toBe(1)
        ->and($view->getData()['surveyUnsupportedStudents']->pluck('student_id')->sort()->values()->all())->toBe([1,2]);
    $document=new \DOMDocument;@$document->loadHTML('<?xml encoding="UTF-8">'.$view->render());
    $warning=(new \DOMXPath($document))->query('//ul[@data-survey-unsupported-students]')->item(0)->textContent;
    foreach([1,2] as $id){
        $enrollment=StudentEnrollment::with(['student','campus'])->find($id);
        expect($warning)->toContain($enrollment->student->student_id,$enrollment->student->full_name_en,$enrollment->student->full_name_kh,$enrollment->campus->campus_name_en);
    }
    expect($warning)->not->toContain('HENG SOVANNARA');
    $filtered=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1,'campus_id'=>2]),$this->forms);
    expect($filtered->getData()['surveyUnsupportedStudents']->pluck('student_id')->all())->toBe([2]);
    DB::table('tb_student_enrollment')->where('id',1)->update(['academic_track_id'=>1]);
    DB::table('tb_student_enrollment')->where('id',2)->update(['academic_track_id'=>2]);
    expect($this->controller->index($request,$this->forms)->render())->not->toContain('data-survey-unsupported-students');
});

it('saves formatted G12 contact numbers and preserves them when an older request omits the field',function(){
    $save=fn($phone,$version)=>$this->controller->save(g12Request($this->admin,['exam_language'=>'english','exam_stream'=>'science','version'=>$version]+$phone),StudentEnrollment::find(1),$this->forms);
    expect(fn()=>$save(['phone_number'=>'invalid'],0))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect($save(['phone_number'=>'0978988987'],0)->getData(true)['selection']['phone_number'])->toBe('097 898 8987');
    $save([],1);expect(G12ExamLanguageSelection::sole()->phone_number)->toBe('097 898 8987');
    $save(['phone_number'=>'011989898'],2);expect(G12ExamLanguageSelection::sole()->phone_number)->toBe('011 989 898');
});

it('prints and downloads both Grade 12 blank contracts with separate format permissions',function(){
    foreach(['khmer','english'] as $language){
        $print=$this->controller->blankContract(g12Request($this->admin,['academic_year_id'=>1]),$language);
        $template='data:image/png;base64,'.base64_encode(app(\App\Services\G12ExamLanguageContract::class)->image($language,'2026-2027'));
        expect($print->getContent())->toContain($template,'size:A4 portrait','Blank form')->not->toContain('CHAN SREYSOPHEA','00123');
        $pdf=$this->controller->blankContract(g12Request($this->admin,['format'=>'pdf','academic_year_id'=>1]),$language);
        expect($pdf->getContent())->toStartWith('%PDF')->and($pdf->headers->get('Content-Type'))->toBe('application/pdf');
        expect($pdf->headers->get('Content-Disposition'))->toContain('g12-exam-language-contract-'.$language.'.pdf');
        if(getenv('G12_CONTRACT_QA'))file_put_contents(storage_path('app/private/g12-contract-'.$language.'.pdf'),$pdf->getContent());
        $excel=$this->controller->blankContract(g12Request($this->admin,['format'=>'excel','academic_year_id'=>1]),$language);
        expect($excel->headers->get('Content-Type'))->toBe('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $path=tempnam(sys_get_temp_dir(),'g12-contract-test-');file_put_contents($path,$excel->getContent());
        try{
            $zip=new ZipArchive;$zip->open($path);
            expect('data:image/png;base64,'.base64_encode($zip->getFromName('xl/media/contract.png')))->toBe($template);
            expect($zip->getFromName('xl/drawings/contract.xml'))->toContain('2026-2027');
            $zip->close();
        }finally{unlink($path);}
        if(getenv('G12_CONTRACT_QA'))file_put_contents(storage_path('app/private/g12-contract-'.$language.'.xlsx'),$excel->getContent());
        $previous=$this->controller->blankContract(g12Request($this->admin,['academic_year_id'=>2]),$language);
        expect($previous->getContent())->not->toContain($template)
            ->toContain('data:image/png;base64,'.base64_encode(app(\App\Services\G12ExamLanguageContract::class)->image($language,'2025-2026')));
    }
    $printOnly=g12ExamUser(['view','exam-language','exam-language-reports-print']);
    expect($this->controller->blankContract(g12Request($printOnly,['academic_year_id'=>1]),'khmer')->status())->toBe(200);
    expect(fn()=>$this->controller->blankContract(g12Request($printOnly,['format'=>'pdf','academic_year_id'=>1]),'khmer'))->toThrow(HttpException::class);
    DB::table('access_user_permission_overrides')->where('user_id',2)->delete();
    $pdfOnly=g12ExamUser(['view','exam-language','exam-language-reports-pdf']);
    expect($this->controller->blankContract(g12Request($pdfOnly,['format'=>'pdf','academic_year_id'=>1]),'english')->status())->toBe(200);
    expect(fn()=>$this->controller->blankContract(g12Request($pdfOnly,['academic_year_id'=>1]),'english'))->toThrow(HttpException::class);
    expect(fn()=>$this->controller->blankContract(g12Request($pdfOnly,['format'=>'excel','academic_year_id'=>1]),'english'))->toThrow(HttpException::class);
    expect(fn()=>$this->controller->blankContract(g12Request($this->admin,[]),'khmer'))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(fn()=>$this->controller->blankContract(g12Request($this->admin,['academic_year_id'=>999]),'english'))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(fn()=>$this->controller->blankContract(g12Request($this->admin,['academic_year_id'=>1]),'invalid'))->toThrow(HttpException::class);
});

it('exports the MoEYS template only with campus language and stream selected',function(){
    g12SurveyEnrollments($this);
    foreach([1,2] as $id)G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$id,'exam_language'=>'english','exam_stream'=>'science','updated_by'=>1]);
    $filters=['academic_year_id'=>1,'campus_id'=>1,'exam_language'=>'english','exam_stream'=>'science'];
    $report=fn($f,$user=null)=>$this->controller->report(g12Request($user??$this->admin,$f),'moeys','excel',$this->forms,new \App\Services\G12ExamLanguageReports);
    foreach(['campus_id','exam_language','exam_stream'] as $key)expect(fn()=>$report(array_diff_key($filters,[$key=>true])))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(fn()=>$report(array_replace($filters,['exam_language'=>'not_exam'])))->toThrow(\Illuminate\Validation\ValidationException::class);
    $response=$report($filters+['page'=>99,'per_page'=>25]);
    if(getenv('G12_MOEYS_QA'))file_put_contents(storage_path('app/private/g12-moeys-qa.xlsx'),$response->getContent());
    expect($response->getContent())->toStartWith('PK');
    $file=tempnam(sys_get_temp_dir(),'moeys');file_put_contents($file,$response->getContent());$zip=new \ZipArchive;$zip->open($file);
    $doc=new \DOMDocument;$doc->loadXML($zip->getFromName('xl/worksheets/sheet1.xml'));$xp=new \DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $value=fn($ref)=>$xp->evaluate('string(//s:c[@r="'.$ref.'"]/s:is/s:t)');
    expect($value('B8'))->toBe(\App\Models\Student::find(1)->full_name_kh)->and($value('B9'))->toBe('');
    expect($value('A5'))->toBe('ថ្នាក់វិទ្យាសាស្ត្រ')->and($value('A4'))->toContain('BCH');
    expect($zip->getFromName('xl/worksheets/_rels/sheet1.xml.rels'))->not->toContain('printerSettings');
    expect($zip->getFromName('xl/workbook.xml'))->not->toContain('revisionPtr','absPath');
    $source=new \ZipArchive;$source->open(resource_path('templates/g12-exam-language-moeys.xlsx'));
    $styles=new \DOMDocument;$styles->loadXML($zip->getFromName('xl/styles.xml'));$styleXp=new \DOMXPath($styles);$styleXp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    foreach(['B8','C8'] as $ref){$styleId=$xp->evaluate('string(//s:c[@r="'.$ref.'"]/@s)');$fontId=$styleXp->evaluate('string(//s:cellXfs/s:xf['.((int)$styleId+1).']/@fontId)');expect($styleXp->evaluate('string(//s:fonts/s:font['.((int)$fontId+1).']/s:name/@val)'))->toBe('Khmer OS Siemreap');}
    foreach(['A8','C8','D8','E8'] as $ref){$styleId=$xp->evaluate('string(//s:c[@r="'.$ref.'"]/@s)');expect($styleXp->evaluate('string(//s:cellXfs/s:xf['.((int)$styleId+1).']/s:alignment/@horizontal)'))->toBe('center');}
    expect($value('E8'))->toBe('A');
    expect($value('C30'))->toContain('..........')->and($value('C31'))->toContain('..........');
    expect($value('A4'))->toContain(' (អង់គ្លេស)');
    $source->close();
    foreach(range(0,$zip->numFiles-1) as $i)if(str_ends_with($zip->getNameIndex($i),'.xml'))expect(simplexml_load_string($zip->getFromIndex($i)))->not->toBeFalse();
    $zip->close();unlink($file);
    $user=g12ExamUser(['view','exam-language']);expect(fn()=>$report($filters,$user))->toThrow(HttpException::class);
    $rows=$this->forms->rows(g12Request($this->admin,$filters));$expanded=new \Illuminate\Database\Eloquent\Collection(array_fill(0,24,$rows->first()));
    $expanded->first()->campus->school_name_kh='វិទ្យាល័យ វេស្ទើនអន្តរជាតិ សាខាបឹងត្របែក៣';
    $expanded->first()->campus->campus_name_kh='សាខាបឹងត្របែក៣';
    $expanded->first()->campus->setRelation('addressDistrict',new \App\Models\District(['district_name_kh'=>'ចំការមន']));
    $expanded->first()->student->date_of_birth='2020-01-15';
    DB::table('exam_language_signoffs')->insert(['module'=>'g12','academic_year_id'=>1,'campus_id'=>1,'approved_date'=>'2026-12-02','prepared_date'=>'2026-11-01','updated_by'=>1]);
    $expectedDates=app(\App\Http\Controllers\ReportsController::class)->moeysKhmerDateLines('2026-12-02',$expanded->first()->campus);
    $bytes=app(\App\Services\G12ExamLanguageMoeysWorkbook::class)->generate($expanded,'2026-2027','social_science');
    file_put_contents($file,$bytes);$zip=new \ZipArchive;$zip->open($file);$xml=$zip->getFromName('xl/worksheets/sheet1.xml');
    expect($xml)->toContain('15/01/2020');
    $datedDoc=new \DOMDocument;$datedDoc->loadXML($xml);$datedXp=new \DOMXPath($datedDoc);$datedXp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    expect($datedXp->evaluate('string(//s:c[@r="C33"]/s:is/s:t)'))->toBe($expectedDates[0]);
    expect($datedXp->evaluate('string(//s:c[@r="C34"]/s:is/s:t)'))->toBe($expectedDates[1]);
    expect($xml)->not->toContain(' (អង់គ្លេស)');
    expect($xml)->toContain('ខណ្ឌចំការមន','វិទ្យាល័យ វេស្ទើនអន្តរជាតិ សាខាបឹងត្របែក')->not->toContain('សាខាសាខា','បឹងត្របែក៣');
    expect($xml)->toContain('A1:F35','C33:F33','r="A31"','ថ្នាក់វិទ្យាសាស្ត្រសង្គម');$zip->close();unlink($file);
});

it('exports language-specific combined MoEYS lists and reconciled statistics',function(){
    g12SurveyEnrollments($this);
    DB::table('tb_student_enrollment')->whereIn('student_id',[1,2,5])->update(['campus_id'=>1]);
    foreach([1=>'science',2=>'social_science',5=>'science'] as $student=>$stream)G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$student,'exam_language'=>'khmer','exam_stream'=>$stream,'updated_by'=>1]);
    $filters=['academic_year_id'=>1,'campus_id'=>1,'exam_language'=>'khmer','exam_stream'=>'science'];
    $report=fn($f)=>$this->controller->report(g12Request($this->admin,$f),'moeys-combined','excel',$this->forms,new \App\Services\G12ExamLanguageReports);
    foreach(['campus_id','exam_language'] as $key)expect(fn()=>$report(array_diff_key($filters,[$key=>true])))->toThrow(\Illuminate\Validation\ValidationException::class);
    foreach(['khmer'=>4,'english'=>3] as $language=>$sheetCount){
        G12ExamLanguageSelection::query()->update(['exam_language'=>$language]);
        $bytes=$report(array_replace($filters,['exam_language'=>$language]))->getContent();
        $path=tempnam(sys_get_temp_dir(),'combined-test');file_put_contents($path,$bytes);$zip=new \ZipArchive;$zip->open($path);
        $workbook=new \DOMDocument;$workbook->loadXML($zip->getFromName('xl/workbook.xml'));
        expect($workbook->getElementsByTagName('sheet')->length)->toBe($sheetCount);
        $workbookXp=new \DOMXPath($workbook);$workbookXp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        foreach(range(0,$sheetCount-3) as $sheetIndex){
            $sheetName=$workbook->getElementsByTagName('sheet')->item($sheetIndex)->getAttribute('name');
            expect($workbookXp->evaluate('string(//s:definedName[@name="_xlnm.Print_Titles"][@localSheetId="'.$sheetIndex.'"])'))->toBe("'".$sheetName."'!\$7:\$7");
        }
        $stats=new \DOMDocument;$stats->loadXML($zip->getFromName('xl/worksheets/sheet'.($sheetCount-1).'.xml'));
        $xp=new \DOMXPath($stats);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $number=fn($cell)=>(int)$xp->evaluate('string(//s:c[@r="'.$cell.'"]/s:v)');
        expect($number('I12'))->toBe(2)->and($number('S12'))->toBe($language==='khmer'?1:0)->and($number('U12'))->toBe($language==='khmer'?3:2);
        expect($number('A12'))->toBe($number('I12'))->and($number('B12'))->toBe($number('J12'));
        expect($number('K12'))->toBe($number('S12'))->and($number('L12'))->toBe($number('T12'));
        foreach(['C','D','E','F','G','H','M','N','O','P','Q','R'] as $column)expect($number($column.'12'))->toBe(0);
        $list=new \DOMDocument;$list->loadXML($zip->getFromName('xl/worksheets/sheet1.xml'));
        $listXp=new \DOMXPath($list);$listXp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        expect($listXp->query('//s:sheetData/s:row[number(@r)>=8 and number(@r)<10]')->length)->toBe(2);
        expect($listXp->query('//s:sheetData/s:row[@r="10"]')->length)->toBe(0);
        expect($zip->getFromName('xl/worksheets/sheet1.xml'))->toContain(\App\Models\Student::find(1)->full_name_kh)->not->toContain(\App\Models\Student::find(2)->full_name_kh);
        if($language==='khmer')expect($zip->getFromName('xl/worksheets/sheet2.xml'))->toContain(\App\Models\Student::find(2)->full_name_kh);
        $source=new \ZipArchive;$source->open(resource_path('templates/g12-exam-language-moeys-combined-'.$language.'.xlsx'));
        $templateStats=new \DOMDocument;$templateStats->loadXML($source->getFromName('xl/worksheets/sheet'.($sheetCount-1).'.xml'));
        $templateXp=new \DOMXPath($templateStats);$templateXp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        foreach(['cols','mergeCells','pageMargins'] as $element)expect($stats->saveXML($xp->query('//s:'.$element)->item(0)))->toBe($templateStats->saveXML($templateXp->query('//s:'.$element)->item(0)));
        foreach($templateXp->query('//s:sheetData/s:row') as $row)expect($xp->evaluate('string(//s:row[@r="'.$row->getAttribute('r').'"]/@ht)'))->toBe($row->getAttribute('ht'));
        expect($xp->evaluate('string(//s:c[@r="A7"]/s:is/s:t)'))->toBe('សម្រាប់ឆ្នាំសិក្សា៖ ២០២៦-២០២៧');
        foreach([$source,$zip] as $archive){$doc=new \DOMDocument;$doc->loadXML($archive->getFromName('xl/worksheets/sheet'.$sheetCount.'.xml'));$cells=[];foreach($doc->getElementsByTagName('c') as $cell)if(!in_array($cell->getAttribute('r'),['A5','A6','O15','O16'],true))$cells[$cell->getAttribute('r')]=$doc->saveXML($cell);$snapshots[]=$cells;}
        expect(array_pop($snapshots))->toBe(array_pop($snapshots));
        $repeaterXp=new \DOMXPath($doc);$repeaterXp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        // The copied template title intentionally receives the configured 11pt font.
        $styleDoc=new \DOMDocument;$styleDoc->loadXML($zip->getFromName('xl/styles.xml'));
        $styleXp=new \DOMXPath($styleDoc);$styleXp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $titleStyle=(int)$repeaterXp->evaluate('string(//s:c[@r="A6"]/@s)')+1;
        $titleFont=(int)$styleXp->evaluate('string(//s:cellXfs/s:xf['.$titleStyle.']/@fontId)')+1;
        expect($styleXp->evaluate('string(//s:fonts/s:font['.$titleFont.']/s:name/@val)'))->toBe('Khmer OS Muol Light');
        expect((float)$styleXp->evaluate('string(//s:fonts/s:font['.$titleFont.']/s:sz/@val)'))->toBe(11.0);
        foreach(['O14'=>'O15','O15'=>'O16'] as $statsCell=>$repeaterCell)expect($repeaterXp->evaluate('string(//s:c[@r="'.$repeaterCell.'"]/s:is/s:t)'))->toBe($xp->evaluate('string(//s:c[@r="'.$statsCell.'"]/s:is/s:t)'));
        for($i=0;$i<$zip->numFiles;$i++)if(str_ends_with($zip->getNameIndex($i),'.xml'))expect(simplexml_load_string($zip->getFromIndex($i)))->not->toBeFalse();
        $source->close();$zip->close();unlink($path);
    }
});

it('keeps empty combined lists and uses the campus province and approved date',function(){
    g12SurveyEnrollments($this);
    G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>1,'exam_language'=>'khmer','exam_stream'=>'social_science','updated_by'=>1]);
    $rows=$this->forms->rows(g12Request($this->admin,['academic_year_id'=>1,'campus_id'=>1,'exam_language'=>'khmer']));
    $campus=$rows->first()->campus;
    $campus->school_name_kh='សាលាវេស្ទើនអន្តរជាតិ';
    $campus->campus_name_kh='សាខាបឹងត្របែក៣';
    $campus->setRelation('addressProvince',new \App\Models\Province(['province_name_kh'=>'ព្រះសីហនុ']));
    DB::table('exam_language_signoffs')->insert(['module'=>'g12','academic_year_id'=>1,'campus_id'=>1,'approved_date'=>'2026-12-02','updated_by'=>1]);
    $dates=app(\App\Http\Controllers\ReportsController::class)->moeysKhmerDateLines('2026-12-02',$campus);
    $path=tempnam(sys_get_temp_dir(),'combined-empty');
    file_put_contents($path,app(\App\Services\G12ExamLanguageMoeysCombinedWorkbook::class)->combined($rows,'2026-2027','khmer'));
    $zip=new \ZipArchive;$zip->open($path);
    expect($zip->getFromName('xl/worksheets/sheet1.xml'))->not->toContain($rows->first()->student->full_name_kh);
    expect($zip->getFromName('xl/worksheets/sheet2.xml'))->toContain($rows->first()->student->full_name_kh);
    expect($zip->getFromName('xl/worksheets/sheet3.xml'))->toContain('មន្ទីរអប់រំ យុវជន និងកីឡា ខេត្តព្រះសីហនុ',htmlspecialchars($dates[0],ENT_XML1),htmlspecialchars($dates[1],ENT_XML1));
    expect($zip->getFromName('xl/worksheets/sheet4.xml'))->toContain(htmlspecialchars($dates[0],ENT_XML1),htmlspecialchars($dates[1],ENT_XML1));
    foreach([1=> 'A4',2=>'A4',3=>'A5',4=>'A5'] as $sheet=>$cell){
        $doc=new \DOMDocument;$doc->loadXML($zip->getFromName('xl/worksheets/sheet'.$sheet.'.xml'));
        $xp=new \DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        expect($xp->evaluate('string(//s:c[@r="'.$cell.'"]/s:is/s:t)'))->toBe('វិទ្យាល័យ វេស្ទើនអន្តរជាតិ សាខាបឹងត្របែក');
    }
    $zip->close();unlink($path);
});

it('prints and downloads MoEYS lists matching Excel with separate report permissions',function(){
    g12SurveyEnrollments($this);
    DB::table('tb_student_enrollment')->whereIn('student_id',[1,2,5])->update(['campus_id'=>1]);
    foreach([1=>'science',2=>'social_science',5=>'science'] as $student=>$stream)G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$student,'exam_language'=>'khmer','exam_stream'=>$stream,'updated_by'=>1]);
    $filters=['academic_year_id'=>1,'campus_id'=>1,'exam_language'=>'khmer','exam_stream'=>'science'];
    $report=fn($f,$format='print',$user=null)=>$this->controller->report(g12Request($user??$this->admin,$f),'moeys-list',$format,$this->forms,new \App\Services\G12ExamLanguageReports);
    foreach(['campus_id','exam_language'] as $key)expect(fn()=>$report(array_diff_key($filters,[$key=>true])))->toThrow(\Illuminate\Validation\ValidationException::class);
    $print=$report($filters)->getContent();
    expect($print)->toContain('moeys-list','A4 portrait',\App\Models\Student::find(1)->full_name_kh,\App\Models\Student::find(2)->full_name_kh);
    $rows=$this->forms->rows(g12Request($this->admin,array_diff_key($filters,['exam_stream'=>true])));
    $service=new \App\Services\G12ExamLanguageMoeysReport;
    $pages=$service->pages($rows,'2026-2027','khmer');
    expect(count($pages))->toBe(2)->and(count($pages[0]['rows']))->toBe(2)->and(count($pages[1]['rows']))->toBe(1);
    $expanded=new \Illuminate\Database\Eloquent\Collection([...array_fill(0,52,$rows->firstWhere('student_id',1)),$rows->firstWhere('student_id',2)]);
    $pages=$service->pages($expanded,'2026-2027','khmer');
    expect(array_map(fn($page)=>count($page['rows']),$pages))->toBe([52,1]);
    expect($pages[0]['rows'][51][0])->toBe('52');
    expect($pages[0]['footer'])->not->toBeEmpty();
    $pdf=$report($filters,'pdf');expect($pdf->getContent())->toStartWith('%PDF-')->and($pdf->headers->get('Content-Type'))->toBe('application/pdf');
    if(getenv('G12_MOEYS_PRINT_QA')){
        file_put_contents(storage_path('app/private/g12-moeys-list-qa.pdf'),$service->pdf($pages));
        file_put_contents(storage_path('app/private/g12-moeys-list-qa.html'),view('g12-national-exams.moeys-list-print',compact('pages'))->render());
    }
    $printOnly=g12ExamUser(['view','exam-language','exam-language-reports-print']);
    expect($report($filters,'print',$printOnly)->status())->toBe(200);
    expect(fn()=>$report($filters,'pdf',$printOnly))->toThrow(HttpException::class);
    DB::table('access_user_permission_overrides')->where('user_id',2)->delete();
    $pdfOnly=g12ExamUser(['view','exam-language','exam-language-reports-pdf']);
    expect($report($filters,'pdf',$pdfOnly)->status())->toBe(200);
    expect(fn()=>$report($filters,'print',$pdfOnly))->toThrow(HttpException::class);
    G12ExamLanguageSelection::query()->update(['exam_language'=>'english']);
    $english=$service->pages($rows,'2026-2027','english');expect(count($english))->toBe(1)->and(count($english[0]['rows']))->toBe(2);
});

it('prints and downloads MoEYS statistics directly from the Excel statistics sheet',function(){
    g12SurveyEnrollments($this);
    DB::table('tb_student_enrollment')->whereIn('student_id',[1,2,5])->update(['campus_id'=>1]);
    foreach([1=>'science',2=>'social_science',5=>'science'] as $student=>$stream)G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$student,'exam_language'=>'khmer','exam_stream'=>$stream,'updated_by'=>1]);
    DB::table('exam_language_signoffs')->insert(['module'=>'g12','academic_year_id'=>1,'campus_id'=>1,'approved_date'=>'2026-12-02','updated_by'=>1]);
    $filters=['academic_year_id'=>1,'campus_id'=>1,'exam_language'=>'khmer','exam_stream'=>'science'];
    $report=fn($f,$format='print',$user=null)=>$this->controller->report(g12Request($user??$this->admin,$f),'moeys-statistics',$format,$this->forms,new \App\Services\G12ExamLanguageReports);
    foreach(['campus_id','exam_language'] as $key)expect(fn()=>$report(array_diff_key($filters,[$key=>true])))->toThrow(\Illuminate\Validation\ValidationException::class);
    $service=new \App\Services\G12ExamLanguageMoeysReport;
    foreach(['khmer','english'] as $language){
        G12ExamLanguageSelection::query()->update(['exam_language'=>$language]);
        $scoped=array_replace($filters,['exam_language'=>$language]);
        $rows=$this->forms->rows(g12Request($this->admin,array_diff_key($scoped,['exam_stream'=>true])));
        $pages=$service->statistics($rows,'2026-2027',$language);
        expect(count($pages))->toBe(1)->and(count($pages[0]['counts']))->toBe(22)->and(count($pages[0]['headers']))->toBe(4);
        expect($pages[0]['counts'][0])->toBe('2')->and($pages[0]['counts'][8])->toBe('2');
        expect($pages[0]['counts'][10])->toBe($language==='khmer'?'1':'0')->and($pages[0]['counts'][20])->toBe($language==='khmer'?'3':'2');
        expect($pages[0]['headers'][0][1])->toMatchArray(['colspan'=>2,'rowspan'=>3]);
        $print=$report($scoped)->getContent();expect($print)->toContain('A4 landscape','moeys-statistics-table','ស្ថិតិសិស្សប្រឡងថ្នាក់ទី១២ (MoEYS)',$pages[0]['heading'][6],$pages[0]['footer'][1]);
        $pdf=$report($scoped,'pdf');expect($pdf->getContent())->toStartWith('%PDF-');
        if(getenv('G12_MOEYS_STATISTICS_QA')){
            file_put_contents(storage_path('app/private/g12-moeys-statistics-'.$language.'.pdf'),$pdf->getContent());
            file_put_contents(storage_path('app/private/g12-moeys-statistics-'.$language.'.html'),$print);
        }
    }
    $printOnly=g12ExamUser(['view','exam-language','exam-language-reports-print']);
    $filters['exam_language']='english';expect($report($filters,'print',$printOnly)->status())->toBe(200);
    expect(fn()=>$report($filters,'pdf',$printOnly))->toThrow(HttpException::class);
    DB::table('access_user_permission_overrides')->where('user_id',2)->delete();
    $pdfOnly=g12ExamUser(['view','exam-language','exam-language-reports-pdf']);
    expect($report($filters,'pdf',$pdfOnly)->status())->toBe(200);
    expect(fn()=>$report($filters,'print',$pdfOnly))->toThrow(HttpException::class);
});

it('prints zero MoEYS repeater counts when no earlier exam failure is recorded',function(){
    g12SurveyEnrollments($this);
    G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>1,'exam_language'=>'khmer','exam_stream'=>'science','updated_by'=>1]);
    DB::table('exam_language_signoffs')->insert(['module'=>'g12','academic_year_id'=>1,'campus_id'=>1,'approved_date'=>'2026-12-02','updated_by'=>1]);
    $filters=['academic_year_id'=>1,'campus_id'=>1,'exam_language'=>'khmer'];
    $report=fn($f,$format='print',$user=null)=>$this->controller->report(g12Request($user??$this->admin,$f),'moeys-repeaters',$format,$this->forms,new \App\Services\G12ExamLanguageReports);
    foreach(['campus_id','exam_language'] as $key)expect(fn()=>$report(array_diff_key($filters,[$key=>true])))->toThrow(\Illuminate\Validation\ValidationException::class);
    $service=new \App\Services\G12ExamLanguageMoeysReport;
    foreach(['khmer','english'] as $language){
        G12ExamLanguageSelection::query()->update(['exam_language'=>$language]);$filters['exam_language']=$language;
        $rows=$this->forms->rows(g12Request($this->admin,$filters));
        $pages=$service->statistics($rows,'2026-2027',$language,true);
        $main=$service->statistics($rows,'2026-2027',$language);
        expect($pages[0]['footer'])->toBe($main[0]['footer']);
        expect(count($pages[0]['counts']))->toBe(22)->and(count($pages[0]['headers']))->toBe(4);
        foreach($pages[0]['counts'] as $count)expect(in_array($count,['','0'],true))->toBeTrue();
        expect($pages[0]['heading'][5])->toContain('ប្រឡងធ្លាក់')->and($pages[0]['heading'][6])->toContain('សម័យប្រឡង');
        $print=$report($filters)->getContent();expect($print)->toContain('A4 landscape','ស្ថិតិសិស្សត្រួតថ្នាក់ទី១២ (MoEYS)',$pages[0]['heading'][6]);
        $pdf=$report($filters,'pdf');expect($pdf->getContent())->toStartWith('%PDF-')->and($pdf->headers->get('Content-Disposition'))->toContain('repeater-statistics');
        if(getenv('G12_MOEYS_REPEATER_QA')){
            file_put_contents(storage_path('app/private/g12-moeys-repeaters-'.$language.'.pdf'),$pdf->getContent());
            file_put_contents(storage_path('app/private/g12-moeys-repeaters-'.$language.'.html'),$print);
        }
    }
    $printOnly=g12ExamUser(['view','exam-language','exam-language-reports-print']);
    expect($report($filters,'print',$printOnly)->status())->toBe(200);
    expect(fn()=>$report($filters,'pdf',$printOnly))->toThrow(HttpException::class);
    DB::table('access_user_permission_overrides')->where('user_id',2)->delete();
    $pdfOnly=g12ExamUser(['view','exam-language','exam-language-reports-pdf']);
    expect($report($filters,'pdf',$pdfOnly)->status())->toBe(200);
    expect(fn()=>$report($filters,'print',$pdfOnly))->toThrow(HttpException::class);
});

it('commits pending ZIP entries before compatibility cleanup reads them',function(){
    $file=tempnam(sys_get_temp_dir(),'excel-zip');copy(resource_path('templates/g12-exam-language-moeys.xlsx'),$file);
    $zip=new class extends \ZipArchive {
        public bool $pending=true;
        public function close(): bool {$result=parent::close();$this->pending=false;return $result;}
        public function getFromName(string $name,int $len=0,int $flags=0): string|false {return $this->pending?false:parent::getFromName($name,$len,$flags);}
    };
    try{
        $zip->open($file);
        $zip->addFromString('xl/worksheets/sheet1.xml',file_get_contents('zip://'.resource_path('templates/g12-exam-language-moeys.xlsx').'#xl/worksheets/sheet1.xml'));
        expect($zip->getFromName('xl/worksheets/sheet1.xml'))->toBeFalse();
        \App\Support\ExcelTemplateCompatibility::clean($zip);
        expect($zip->getFromName('xl/worksheets/sheet1.xml'))->toContain('<worksheet');
        $zip->close();
    }finally{unlink($file);}
});

it('reconciles campus statistics totals to the displayed choices while keeping unselected in a note',function(){
    g12SurveyEnrollments($this);
    foreach([1=>['english','science'],2=>['khmer','science']] as $student=>[$language,$stream])G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$student,'exam_language'=>$language,'exam_stream'=>$stream,'updated_by'=>1]);
    $rows=$this->forms->rows(g12Request($this->admin,['academic_year_id'=>1]));
    $pages=app(\App\Services\G12ExamLanguageReports::class)->pages($rows,'2026-2027','campus');
    foreach($pages as $page){$table=$page['tables'][0];expect($table['rows'])->toHaveCount(5);foreach(range(2,10) as $column){$sum=array_sum(array_map(fn($row)=>$row['cells'][$column]['value'],array_slice($table['rows'],0,4)));expect($table['rows'][4]['cells'][$column]['value'])->toBe($sum);}}
    $response=$this->controller->report(g12Request($this->admin,['academic_year_id'=>1]),'list','excel',$this->forms,new \App\Services\G12ExamLanguageReports);
    $file=tempnam(sys_get_temp_dir(),'selected-total');file_put_contents($file,$response->getContent());$zip=new \ZipArchive;$zip->open($file);
    $doc=new \DOMDocument;$doc->loadXML($zip->getFromName('xl/worksheets/sheet5.xml'));$xp=new \DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    foreach(range('D','L') as $column){$sum=0;foreach(range(14,17) as $row)$sum+=(int)$xp->evaluate('string(//s:c[@r="'.$column.$row.'"]/s:v)');expect((int)$xp->evaluate('string(//s:c[@r="'.$column.'18"]/s:v)'))->toBe($sum);}
    expect((int)$xp->evaluate('string(//s:c[@r="J18"]/s:v)'))->toBe(2);
    $zip->close();unlink($file);
});


it('tracks repeaters from the latest earlier recorded national exam without inferring from enrollment',function(){
    $rows=$this->forms->rows(g12Request($this->admin,['academic_year_id'=>1]));
    $record=fn($student,$year,$result,$grade,$extra=[])=>\App\Models\G12ExamRecord::create(array_replace([
        'student_id'=>$student,'student_code'=>\App\Models\Student::find($student)->student_id,
        'academic_year'=>$year,'result_status'=>$result,'overall_grade'=>$grade,'campus_id'=>2,
        'name_en'=>'Different imported spelling','document_folder'=>'test','data'=>[],
    ],$extra));
    $service=new \App\Services\G12ExamRepeaters;
    $enrollment=$rows->firstWhere('student_id',1);
    $record(1,'2025-2026','failed','F',['student_code'=>'OLD-CODE']);
    expect($service->forEnrollments($rows)[$enrollment->id]['academic_year'])->toBe('2025-2026');
    // A current or future failure does not replace the prior-year decision.
    $record(1,'2026-2027','failed','F');$record(1,'2027-2028','failed','F');
    expect($service->forEnrollments($rows))->toHaveCount(1);
    \App\Models\G12ExamRecord::where('academic_year','2025-2026')->update(['result_status'=>'passed','overall_grade'=>'E']);
    $record(1,'2024-2025','failed','F');
    expect($service->forEnrollments($rows))->toBe([]);
    \App\Models\G12ExamRecord::where('academic_year','2025-2026')->update(['result_status'=>'pending','overall_grade'=>null]);
    expect($service->forEnrollments($rows))->toBe([]);
    \App\Models\G12ExamRecord::where('academic_year','2025-2026')->update(['result_status'=>'absent','overall_grade'=>'F']);
    expect($service->forEnrollments($rows))->toBe([]);
    // Exact-code matching is allowed only when the historical record has no linked identity.
    $record(2,'2025-2026','failed','F',['student_id'=>null]);
    expect($service->forEnrollments($rows))->toHaveCount(1);
    \App\Models\G12ExamRecord::where('student_code','S2')->update(['student_id'=>999]);
    expect($service->forEnrollments($rows))->toBe([]);
});

it('populates repeater Excel and print statistics from recorded failures by stream and gender',function(){
    g12SurveyEnrollments($this);
    DB::table('tb_student_enrollment')->whereIn('student_id',[1,2,5])->update(['campus_id'=>1]);
    DB::table('tb_student')->whereIn('id',[1,2])->update(['gender'=>'female']);
    foreach([1=>'science',2=>'social_science',5=>'science'] as $student=>$stream){
        G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$student,'exam_language'=>'khmer','exam_stream'=>$stream,'updated_by'=>1]);
        \App\Models\G12ExamRecord::create(['student_id'=>$student,'student_code'=>\App\Models\Student::find($student)->student_id,
            'academic_year'=>'2025-2026','result_status'=>$student===5?'passed':'failed','overall_grade'=>$student===5?'A':'F',
            'campus_id'=>2,'name_en'=>'Recorded student','document_folder'=>'test','data'=>[]]);
    }
    foreach(['khmer','english'] as $language){
        G12ExamLanguageSelection::query()->update(['exam_language'=>$language]);
        $rows=$this->forms->rows(g12Request($this->admin,['academic_year_id'=>1,'campus_id'=>1,'exam_language'=>$language]));
        $bytes=app(\App\Services\G12ExamLanguageMoeysCombinedWorkbook::class)->combined($rows,'2026-2027',$language);
        $file=tempnam(sys_get_temp_dir(),'repeat-stats');file_put_contents($file,$bytes);$zip=new \ZipArchive;$zip->open($file);
        $doc=new \DOMDocument;$doc->loadXML($zip->getFromName('xl/worksheets/sheet'.($language==='khmer'?4:3).'.xml'));
        $xp=new \DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $number=fn($ref)=>(int)$xp->evaluate('string(//s:c[@r="'.$ref.'"]/s:v)');
        expect($number('A13'))->toBe(1)->and($number('B13'))->toBe(1)->and($number('I13'))->toBe(1)
            ->and($number('K13'))->toBe($language==='khmer'?1:0)->and($number('U13'))->toBe($language==='khmer'?2:1)
            ->and($number('V13'))->toBe($language==='khmer'?2:1);
        foreach(['C','D','E','F','G','H','M','N','O','P','Q','R'] as $column)expect($number($column.'13'))->toBe(0);
        $pages=app(\App\Services\G12ExamLanguageMoeysReport::class)->statistics($rows,'2026-2027',$language,true);
        expect($pages[0]['counts'][20])->toBe((string)($language==='khmer'?2:1));
        $zip->close();unlink($file);
    }
    $view=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1]),$this->forms);
    expect($view->getData()['examRepeaters'])->toHaveCount(2);
    expect($view->getData()['languageSummary']['repeaters'])->toMatchArray(['total'=>2,'male'=>0,'female'=>2]);
    $filtered=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1,'exam_stream'=>'science']),$this->forms);
    expect($filtered->getData()['languageSummary']['repeaters'])->toMatchArray(['total'=>1,'male'=>0,'female'=>1]);

    expect($view->render())->toContain('ត្រួតថ្នាក់ជាតិទី ១២','Failed G12 National Exam: 2025-2026');
});


it('exports the two-sheet repeater template and prints only recorded failures with the prior exam session',function(){
    g12SurveyEnrollments($this);
    DB::table('tb_student_enrollment')->whereIn('student_id',[1,2,5])->update(['campus_id'=>1]);
    DB::table('tb_student')->whereIn('id',[1,2])->update(['gender'=>'female']);
    foreach([1=>'science',2=>'social_science',5=>'science'] as $student=>$stream){
        G12ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$student,'exam_language'=>'khmer','exam_stream'=>$stream,'updated_by'=>1]);
        \App\Models\G12ExamRecord::create(['student_id'=>$student,'student_code'=>\App\Models\Student::find($student)->student_id,
            'academic_year'=>'2025-2026','result_status'=>$student===5?'passed':'failed','overall_grade'=>$student===5?'A':'F',
            'campus_id'=>2,'name_en'=>'Prior student','document_folder'=>'test','data'=>['g12_exam_date'=>'2026-08-10']]);
    }
    DB::table('exam_language_signoffs')->insert(['module'=>'g12','academic_year_id'=>1,'campus_id'=>1,'approved_date'=>'2026-12-02','updated_by'=>1]);
    $filters=['academic_year_id'=>1,'campus_id'=>1,'exam_language'=>'khmer','exam_stream'=>'science'];
    $report=fn($format,$f=null,$user=null)=>$this->controller->report(g12Request($user??$this->admin,$f??$filters),'moeys-repeater-list',$format,$this->forms,new \App\Services\G12ExamLanguageReports);
    foreach(['campus_id','exam_language'] as $key)expect(fn()=>$report('excel',array_diff_key($filters,[$key=>true])))->toThrow(\Illuminate\Validation\ValidationException::class);
    $response=$report('excel');expect($response->headers->get('Content-Type'))->toContain('spreadsheetml');
    $file=tempnam(sys_get_temp_dir(),'repeater-template');file_put_contents($file,$response->getContent());$zip=new \ZipArchive;$zip->open($file);
    $source=new \ZipArchive;$source->open(resource_path('templates/g12-exam-language-moeys-repeaters.xlsx'));
    $book=new \DOMDocument;$book->loadXML($zip->getFromName('xl/workbook.xml'));
    $sheetNames=[];foreach($book->getElementsByTagName('sheet') as $sheet)$sheetNames[]=$sheet->getAttribute('name');
    expect($sheetNames)->toHaveCount(2);
    $doc=new \DOMDocument;$doc->loadXML($zip->getFromName('xl/worksheets/sheet1.xml'));
    $xp=new \DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $text=fn($ref)=>$xp->evaluate('string(//s:c[@r="'.$ref.'"]/s:is/s:t)');
    expect($text('A7'))->toContain(\App\Support\G9CandidateReport::khmerDate('2026-08-10'),\App\Support\G9CandidateReport::digits('2026-2027'));
    expect($xp->query('//s:sheetData/s:row[number(@r)>=9 and number(@r)<=10]')->length)->toBe(2);
    expect($xp->query('//s:row[@r="11"]')->length)->toBe(0);
    expect($zip->getFromName('xl/worksheets/sheet1.xml'))->not->toContain(\App\Models\Student::find(5)->full_name_kh);
    expect($text('D9'))->toMatch('/^\d{2}\/\d{2}\/\d{4}$/');
    $bookXp=new \DOMXPath($book);$bookXp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    expect($bookXp->evaluate('string(//s:definedName[@name="_xlnm.Print_Titles"][@localSheetId="0"])'))->toEndWith('!$8:$8');
    foreach([1,2] as $i){
        $out=new \DOMDocument;$out->loadXML($zip->getFromName('xl/worksheets/sheet'.$i.'.xml'));$outXp=new \DOMXPath($out);$outXp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $template=new \DOMDocument;$template->loadXML($source->getFromName('xl/worksheets/sheet'.$i.'.xml'));$templateXp=new \DOMXPath($template);$templateXp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        foreach(['cols','pageMargins'] as $element)expect($out->saveXML($outXp->query('//s:'.$element)->item(0)))->toBe($template->saveXML($templateXp->query('//s:'.$element)->item(0)));
        if($i===2){
            expect($outXp->evaluate('string(//s:c[@r="U13"]/s:v)'))->toBe('2');
            expect($outXp->evaluate('string(//s:c[@r="V13"]/s:v)'))->toBe('2');
            expect($outXp->evaluate('string(//s:c[@r="A7"]/s:is/s:t)'))->toBe($text('A7'));
            expect($outXp->evaluate('string(//s:c[@r="O15"]/s:is/s:t)'))->toBe($text('C12'));
        }
    }
    for($i=0;$i<$zip->numFiles;$i++)if(str_ends_with($zip->getNameIndex($i),'.xml'))expect(simplexml_load_string($zip->getFromIndex($i)))->not->toBeFalse();
    $print=$report('print')->getContent();expect($print)->toContain('A4 portrait','moeys-list-subtitle',\App\Support\G9CandidateReport::khmerDate('2026-08-10'));
    $rows=$this->forms->rows(g12Request($this->admin,array_diff_key($filters,['exam_stream'=>true])));
    $pages=app(\App\Services\G12ExamRepeaterMoeysReport::class)->pages($rows,'2026-2027','khmer');
    expect($pages)->toHaveCount(1)->and($pages[0]['rows'])->toHaveCount(2);
    $this->get('/g12-national-exams/exam-language/reports/moeys-repeater-list/print?'.http_build_query($filters))->assertOk();
    $printOnly=g12ExamUser(['view','exam-language','exam-language-reports-print']);
    expect($report('print',null,$printOnly)->status())->toBe(200);
    expect(fn()=>$report('excel',null,$printOnly))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn()=>$report('pdf'))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    if(getenv('G12_REPEATER_LIST_QA')){
        file_put_contents(storage_path('app/private/g12-repeater-list-qa.html'),$print);
        file_put_contents(storage_path('app/private/g12-repeater-list-qa.xlsx'),$response->getContent());
    }
    $source->close();$zip->close();unlink($file);
    \App\Models\G12ExamRecord::query()->update(['result_status'=>'passed','overall_grade'=>'A']);
    $empty=$report('print');expect($empty->status())->toBe(302);
    expect($empty->headers->get('Location'))->toContain('/g12-national-exams/exam-language?','campus_id=1');
    expect($empty->headers->get('Cache-Control'))->toContain('no-store');
    expect($report('print',[...$filters,'student_id'=>999999])->status())->toBe(302);
    expect($this->controller->index(g12Request($this->admin,$filters),$this->forms)->getData()['hasRepeaterReportRows'])->toBeFalse();
    expect(fn()=>$report('excel'))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});


it('does not use failed pending or absent Western G9 exam details and permits an audited external pass',function(){
    DB::table('tb_province')->insert(['id'=>1,'province_name_en'=>'Kandal']);
    $history=new \App\Services\G12G9ExamHistory;
    $candidate=\App\Models\G9ExamCandidate::create(['academic_year_id'=>1,'campus_id'=>1,'student_code'=>'00123','name_en'=>'Test',
        'data'=>array_replace(g12PassingG9Scores(),array_fill_keys(array_keys(\App\Support\G9ExamFields::GROUPS['National Examination Scores']),0))+['exam_center'=>'Failed center']]);
    $details=fn()=>$history->forEnrollments(collect([StudentEnrollment::with(['student','academicYear'])->find(1)]))[1];
    expect($details())->toMatchArray(['automatic'=>false,'western_passed'=>false,'western_outcome'=>'failed','exam_center'=>'','province_id'=>null]);
    $view=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1]),$this->forms)->render();
    expect($view)->toContain('Failed the G9 National Exams')->not->toContain('Failed center');
    $save=fn($payload)=>$this->controller->saveG9History(g12Request($this->admin,$payload),StudentEnrollment::find(1),$this->forms,$history);
    expect(fn()=>$save(['source'=>'western','version'=>0]))->toThrow(HttpException::class);
    $save(['source'=>'other_school','school_name'=>'Passing High School','change_reason'=>'Passed at another school',
        'exam_center'=>'Passing center','province_id'=>1,'exam_date'=>'2025-09-01','version'=>0]);
    expect($details())->toMatchArray(['automatic'=>false,'external_override'=>true,'exam_center'=>'Passing center','school_name'=>'Passing High School']);
    expect($candidate->fresh()->data['exam_center'])->toBe('Failed center');
    expect(fn()=>$save(['source'=>'western','version'=>1]))->toThrow(HttpException::class);
    expect(DB::table('student_g9_exam_history_changes')->count())->toBe(1);
    \App\Models\StudentG9ExamHistory::where('student_id',1)->delete();
    $candidate->update(['data'=>['exam_center'=>'Pending center']]);
    expect($details())->toMatchArray(['automatic'=>false,'western_outcome'=>'pending','exam_center'=>'']);
    \Illuminate\Support\Facades\Schema::table('tb_g9_exam_candidate',fn($table)=>$table->string('attendance_status')->nullable());
    $candidate->update(['data'=>g12PassingG9Scores()+['exam_center'=>'Absent center']]);
    DB::table('tb_g9_exam_candidate')->where('id',$candidate->id)->update(['attendance_status'=>'absent']);
    expect($candidate->fresh()->attendance_status)->toBe('absent');
    expect($details())->toMatchArray(['automatic'=>false,'western_outcome'=>'absent','exam_center'=>'']);
});

it('requires the separate G9 edit permission and registers it without granting it',function(){
    $migration=require database_path('migrations/2026_12_18_000007_add_g12_g9_information_edit_permission.php');
    $migration->up();$migration->up();
    expect(DB::table('access_permissions')->where('code','g12-national-exams.exam-language-g9-edit')->count())->toBe(1);
    expect(G12NationalExamPermissions::PARENTS['exam-language-g9-edit'])->toBe('exam-language');
    expect(G12NationalExamPermissions::submenus()['exam-language'][1])->toContain('exam-language-g9-edit');
    $editor=g12ExamUser(['view','exam-language','exam-language-edit']);
    expect(G12NationalExamPermissions::allows($editor,'exam-language-g9-edit',1))->toBeFalse();
    expect(fn()=>$this->controller->saveG9History(g12Request($editor,['version'=>0]),StudentEnrollment::find(1),$this->forms,new \App\Services\G12G9ExamHistory))->toThrow(HttpException::class);
    $view=$this->controller->index(g12Request($editor,['academic_year_id'=>1]),$this->forms);
    expect($view->getData()['g9EditCampuses'])->toBe([]);
    DB::table('access_user_permission_overrides')->where('user_id',2)->delete();
    $g9Editor=g12ExamUser(['view','exam-language','exam-language-g9-edit']);
    expect(G12NationalExamPermissions::allows($g9Editor,'exam-language-edit',1))->toBeFalse();
    $this->controller->saveG9History(g12Request($g9Editor,['exam_center'=>'External','version'=>0]),StudentEnrollment::find(1),$this->forms,new \App\Services\G12G9ExamHistory);
    expect(\App\Models\StudentG9ExamHistory::first()->exam_center)->toBe('External');
});
