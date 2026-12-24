<?php

use App\Models\{User,WmiYear,WmiExamCenter,WmiSchool,WmiRegistration,AcademicYear,SchoolInfo,Student,StudentEnrollment,Grade,SchoolClass};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

require __DIR__.'/WmiInvigilatorCoverage.php';
require __DIR__.'/WmiAnswerSheetCoverage.php';

it('exports registration statistics with accurate grade location school and campus totals',function(){
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->with(2)->andReturn(null);
    $shv=\App\Models\WmiExamCenter::create(['wmi_year_id'=>$this->year->id,'name'=>'SHV Center','name_key'=>'shv center','location'=>'Sihanouk Ville']);
    $public=\App\Models\WmiSchool::create(['name_en'=>'Public School','name_key'=>'public school','school_type'=>'Public']);
    foreach([
        ['western','BCH','K',$this->center->id,null],['western','BCH','1',$this->center->id,null],
        ['western','STD','12',$shv->id,null],['other','Other','K',$shv->id,$this->school->id],
        ['other','Other','5',$this->center->id,$public->id],
    ] as $i=>[$source,$campus,$grade,$center,$school])WmiRegistration::create(['reference'=>'STATS-'.$i,'wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$center,
        'student_source'=>$source,'wmi_school_id'=>$school,'student_name'=>'STUDENT '.$i,'gender'=>'F','current_grade'=>'5','grade_contest'=>$grade,'campus_study'=>$campus,'campus_registered'=>'Online']);
    foreach(['statistics-centers','statistics-detail','statistics-summary'] as $type){
        $response=$this->get(route('wmi-management.registration-reports',['format'=>'print','report'=>$type,'wmi_year_id'=>$this->year->id]))->assertOk()->assertSee('Candidates')->assertSee('Registration')->assertSee('Schools')->assertSee('Grand Total');
        $data=$response->original->getData();$rows=collect($data['pages'])->flatMap(fn($page)=>$page['rows']);
        $grand=$rows->firstWhere('kind','grand');expect($grand['total'])->toBe(5)->and($grand['counts'])->toBe([2,1,0,0,0,1,0,0,0,0,0,0,1]);
        expect($data['pages'][0]['summary'])->toMatchArray(['total'=>5,'male'=>0,'female'=>5,'online'=>5,'onlinePercent'=>100,'onsite'=>0,'schools'=>3,'private'=>2,'public'=>1]);
        expect($rows->where('kind','data')->sum('total'))->toBe(5);
        if($type==='statistics-centers')expect($rows->where('kind','group')->pluck('label')->all())->toBe(['Phnom Penh','Sihanouk Ville']);
        if($type==='statistics-detail')expect($rows->where('kind','data')->pluck('label')->all())->toBe(['BCH','STD','Other School','Public School']);
        if($type==='statistics-summary')expect($rows->where('kind','data')->pluck('label')->all())->toBe(['BCH','STD','Other']);
        $excel=$this->get(route('wmi-management.registration-reports',['format'=>'excel','report'=>$type,'wmi_year_id'=>$this->year->id]))->assertOk();
        $file=tempnam(sys_get_temp_dir(),'wmi-stats-test-');
        try{
            file_put_contents($file,$excel->getContent());$zip=new \ZipArchive;$zip->open($file);$xml=$zip->getFromName('xl/worksheets/sheet1.xml');$dom=new \DOMDocument;
            expect($dom->loadXML($xml))->toBeTrue()->and($xml)->toContain('Grand Total','G12',"Registrar&apos;s Office")
                ->and($zip->getFromName('xl/workbook.xml'))->toContain('WMI Statistics');$zip->close();
        }finally{unlink($file);}
        $pdf=$this->get(route('wmi-management.registration-reports',['format'=>'pdf','report'=>$type,'wmi_year_id'=>$this->year->id]))->assertOk();
        preg_match_all('~/Type\s*/Page\b~',$pdf->getContent(),$matches);expect($matches[0])->toHaveCount(count($data['pages']));
        if(getenv('WMI_STATISTICS_QA')){
            file_put_contents(storage_path('app/private/wmi-'.$type.'.html'),$response->getContent());
            file_put_contents(storage_path('app/private/wmi-'.$type.'.pdf'),$pdf->getContent());
            file_put_contents(storage_path('app/private/wmi-'.$type.'.xlsx'),$excel->getContent());
        }
    }
    $filtered=$this->get(route('wmi-management.registration-reports',['format'=>'print','report'=>'statistics-summary','wmi_exam_center_id'=>$shv->id]))->assertOk();
    expect($filtered->viewData('pages')[0]['total'])->toBe(2);
});

it('paginates large detailed statistics without losing schools or duplicating totals',function(){
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->with(2)->andReturn(null);
    for($i=1;$i<=55;$i++){
        $school=WmiSchool::create(['name_en'=>sprintf('SCHOOL %02d',$i),'name_key'=>'school '.$i,'school_type'=>'Private']);
        WmiRegistration::create(['reference'=>'MANY-STATS-'.$i,'wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,
            'student_source'=>'other','wmi_school_id'=>$school->id,'student_name'=>'STUDENT '.$i,'gender'=>'M','current_grade'=>'5','grade_contest'=>'5','campus_study'=>'Other','campus_registered'=>'Online']);
    }
    $response=$this->get(route('wmi-management.registration-reports',['format'=>'print','report'=>'statistics-detail']))->assertOk();
    $data=$response->original->getData();$rows=collect($data['pages'])->flatMap(fn($page)=>$page['rows']);
    expect(count($data['pages']))->toBeGreaterThan(1)->and($rows->where('kind','data')->count())->toBe(55)
        ->and($rows->where('kind','data')->sum('total'))->toBe(55)->and($rows->where('kind','grand')->count())->toBe(1)
        ->and($rows->where('kind','subtotal')->count())->toBe(1)->and($data['pages'][array_key_last($data['pages'])]['last'])->toBeTrue();
    expect(collect($data['pages'][1]['rows'])->where('kind','data')->count())
        ->toBeGreaterThan(collect($data['pages'][0]['rows'])->where('kind','data')->count());
    $dom=new \DOMDocument;@$dom->loadHTML($response->getContent());$xpath=new \DOMXPath($dom);
    expect($xpath->query('//table[@class="statistics-heading"]'))->toHaveCount(1)
        ->and($xpath->query('//table[@class="statistics-table"]/thead'))->toHaveCount(count($data['pages']));
    $pdf=$this->get(route('wmi-management.registration-reports',['format'=>'pdf','report'=>'statistics-detail']))->assertOk();
    preg_match_all('~/Type\s*/Page\b~',$pdf->getContent(),$matches);expect($matches[0])->toHaveCount(count($data['pages']));
    $excel=$this->get(route('wmi-management.registration-reports',['format'=>'excel','report'=>'statistics-detail']))->assertOk();
    $file=tempnam(sys_get_temp_dir(),'wmi-stats-breaks-');
    try{
        file_put_contents($file,$excel->getContent());$zip=new \ZipArchive;$zip->open($file);
        $xml=$zip->getFromName('xl/worksheets/sheet1.xml');$zip->close();
        expect($xml)->toContain('<rowBreaks','<drawing');
        expect(strpos($xml,'<rowBreaks'))->toBeLessThan(strpos($xml,'<drawing'));
        expect(substr_count($xml,'Preliminary Round - Cambodia'))->toBe(1)
            ->and(substr_count($xml,'School Name / Campus'))->toBe(count($data['pages']))
            ->and($xml)->toContain('paperSize="9" orientation="landscape"','left="0.1969"');
    }finally{unlink($file);}
    if(getenv('WMI_STATISTICS_QA')){
        file_put_contents(storage_path('app/private/wmi-statistics-many.pdf'),$pdf->getContent());
        file_put_contents(storage_path('app/private/wmi-statistics-many.html'),$response->getContent());
    }
});

it('reserves footer space for wrapped registration rows on continuation pages',function(){
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->with(2)->andReturn(null);
    $this->school->update(['name_en'=>'CAMBODIA INTERNATIONAL ACADEMY OF SCIENCE AND LANGUAGE EDUCATION PHNOM PENH CAMPUS']);
    for($i=1;$i<=30;$i++)WmiRegistration::create(['reference'=>'WRAPPED-'.$i,'wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,
        'student_source'=>'other','wmi_school_id'=>$this->school->id,'student_name'=>sprintf('STUDENT %02d CHANTHA BOROMEA REACH KETSYA SOVANNARITH',$i),'gender'=>'F','current_grade'=>'1A','grade_contest'=>'1',
        'campus_study'=>'Other','campus_registered'=>'Online','email_address'=>'long.student.email.address@example.edu.kh']);
    $url=fn($format)=>route('wmi-management.registration-reports',['format'=>$format,'report'=>'all']);
    $response=$this->get($url('print'))->assertOk();$pages=$response->viewData('pages');
    expect(collect($pages)->sum(fn($page)=>$page['students']->count()))->toBe(30)
        ->and($pages[1]['students']->count())->toBeLessThan(8);
    $pdf=$this->get($url('pdf'))->assertOk();preg_match_all('~/Type\s*/Page\b~',$pdf->getContent(),$matches);expect($matches[0])->toHaveCount(count($pages));
    if(getenv('WMI_REG_REPORT_QA')){
        file_put_contents(storage_path('app/private/wmi-registration-wrapped.html'),$response->getContent());
        file_put_contents(storage_path('app/private/wmi-registration-wrapped.pdf'),$pdf->getContent());
    }
});

it('fills registration continuation pages with eight candidates below column headers',function(){
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->with(2)->andReturn(null);
    for($i=1;$i<=14;$i++)WmiRegistration::create(['reference'=>'FULL-PAGE-'.$i,'wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,
        'student_source'=>'western','student_name'=>sprintf('STUDENT %02d',$i),'gender'=>'F','current_grade'=>'5A','grade_contest'=>'5','campus_study'=>'STD','campus_registered'=>'STD']);
    $url=fn($format)=>route('wmi-management.registration-reports',['format'=>$format,'report'=>'all']);
    $response=$this->get($url('print'))->assertOk();$pages=$response->viewData('pages');
    expect($pages)->toHaveCount(2)->and($pages[0]['students'])->toHaveCount(6)->and($pages[1]['students'])->toHaveCount(8);
    $pdf=$this->get($url('pdf'))->assertOk();preg_match_all('~/Type\s*/Page\b~',$pdf->getContent(),$matches);expect($matches[0])->toHaveCount(2);
    if(getenv('WMI_REG_REPORT_QA')){
        file_put_contents(storage_path('app/private/wmi-registration-full.html'),$response->getContent());
        file_put_contents(storage_path('app/private/wmi-registration-full.pdf'),$pdf->getContent());
    }
});

it('exports filtered registration reports grouped by grade or registrar and date',function(){
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->with(2)->andReturn(null);
    for($i=1;$i<=8;$i++)WmiRegistration::create(['reference'=>'REG-REPORT-'.$i,'wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,
        'student_source'=>'other','wmi_school_id'=>$this->school->id,'student_name'=>sprintf('STUDENT %02d',9-$i),'gender'=>'M','current_grade'=>'K3',
        'grade_contest'=>'K','campus_study'=>'Other','campus_registered'=>'Online','registration_channel'=>'online','created_at'=>'2026-01-19 10:00:00',
        'phone_number'=>'001234567','email_address'=>'=literal@example.com']);
    $url=fn($format,$type)=>route('wmi-management.registration-reports',['format'=>$format,'report'=>$type,'wmi_year_id'=>$this->year->id,'per_page'=>15]);
    $response=$this->get($url('print','all'))->assertOk()->assertSeeInOrder(['STUDENT 01','STUDENT 08'])->assertSee('Candidates')->assertSee('Page 2 of 2');
    expect($response->viewData('pages'))->toHaveCount(2)->and($response->viewData('pages')[0]['students'])->toHaveCount(6);
    $dom=new \DOMDocument;@$dom->loadHTML($response->getContent());$xpath=new \DOMXPath($dom);
    expect($xpath->query('//table[@class="report-heading"]'))->toHaveCount(1)
        ->and($xpath->query('//table[@class="registration-report-table"]/thead'))->toHaveCount(2);
    $by=$this->get($url('print','by-register'))->assertOk()->assertSee('19-Jan-2026')->assertSee('Registered by: Online Applicant');
    expect($by->viewData('pages')[0]['students'])->toHaveCount(5);
    $byDom=new \DOMDocument;@$byDom->loadHTML($by->getContent());$byXpath=new \DOMXPath($byDom);
    expect($byXpath->query('//table[@class="report-heading"]'))->toHaveCount(1)
        ->and($byXpath->query('//table[@class="registration-report-table"]/thead'))->toHaveCount(count($by->viewData('pages')));
    $excel=$this->get($url('excel','all'))->assertOk();
    $path=tempnam(sys_get_temp_dir(),'wmi-reg-test-');
    try{
        file_put_contents($path,$excel->getContent());$zip=new \ZipArchive;$zip->open($path);
        $xml=$zip->getFromName('xl/worksheets/sheet1.xml');$doc=new \DOMDocument;
        expect($doc->loadXML($xml))->toBeTrue()->and($xml)->toContain('001234567','=literal@example.com','rowBreaks','STUDENT 08')
            ->and($xml)->not->toContain('<f>')->and($zip->getFromName('xl/workbook.xml'))->toContain('Registration List');
        expect(strpos($xml,'<rowBreaks'))->toBeLessThan(strpos($xml,'<drawing'));
        expect($xml)->toContain('paperSize="9" orientation="landscape"','left="0.2362"');
        expect($zip->getFromName('xl/styles.xml'))->toContain('FF111111','FFDCE5F2','sz val="9"');
        $zip->close();
    }finally{unlink($path);}
    $pdf=$this->get($url('pdf','all'))->assertOk();expect($pdf->getContent())->toStartWith('%PDF-');
    preg_match_all('~/Type\s*/Page\b~',$pdf->getContent(),$pdfPages);expect($pdfPages[0])->toHaveCount(2);
    if(getenv('WMI_REG_REPORT_QA')){
        file_put_contents(storage_path('app/private/wmi-registration-qa.html'),$response->getContent());
        file_put_contents(storage_path('app/private/wmi-registration-qa.pdf'),$pdf->getContent());
        file_put_contents(storage_path('app/private/wmi-registration-qa.xlsx'),$excel->getContent());
    }
    $this->get(route('wmi-management.registration-reports',['format'=>'print','report'=>'invalid']))->assertSessionHasErrors('report');
    $this->get(route('wmi-management.registration-reports',['format'=>'print','report'=>'all','q'=>'NOT FOUND']))->assertOk()->assertSee('No registrations match');
});

it('prints every filtered candidate in alphabetical room pages rather than the table pagination', function () {
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->andReturn(null);
    for ($i=1;$i<=26;$i++) WmiRegistration::create(['reference'=>'REPORT-'.$i,'wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,
        'student_source'=>'other','wmi_school_id'=>$this->school->id,'student_name'=>sprintf('CANDIDATE %02d',27-$i),'gender'=>'F','current_grade'=>'5',
        'grade_contest'=>'5','campus_study'=>'Other','campus_registered'=>'Online','room_no'=>1,'seat_no'=>$i]);
    WmiRegistration::create(['reference'=>'EXCLUDED','wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,'student_source'=>'other',
        'student_name'=>'OTHER ROOM','gender'=>'M','current_grade'=>'6','grade_contest'=>'6','campus_study'=>'Other','campus_registered'=>'Online','room_no'=>2,'seat_no'=>1]);
    $response=$this->get(route('wmi-management.candidate-reports',['format'=>'print','report'=>'candidates','room_no'=>1,'per_page'=>15,'contest_date'=>'2026-02-07']));
    $response->assertOk()->assertSeeInOrder(['CANDIDATE 01','CANDIDATE 25','CANDIDATE 26'])->assertDontSee('OTHER ROOM')->assertSee('February 07, 2026');
    expect($response->viewData('pages'))->toHaveCount(2);
    expect($response->viewData('pages')[1]['offset'])->toBe(25);
});

it('keeps room reports separate across centers and years and marks unassigned candidates', function () {
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->andReturn(null);
    $second=\App\Models\WmiExamCenter::create(['wmi_year_id'=>$this->year->id,'name'=>'Province','name_key'=>'province','location'=>'Province']);
    foreach ([$this->center,$second] as $i=>$center) WmiRegistration::create(['reference'=>'CENTER-'.$i,'wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$center->id,
        'student_source'=>'other','student_name'=>'CANDIDATE '.$i,'gender'=>'M','current_grade'=>'K','grade_contest'=>'K','campus_study'=>'Other','campus_registered'=>'Online','room_no'=>1,'seat_no'=>1]);
    $this->postJson(route('wmi-management.registrations.store'),$this->data)->assertCreated();
    $response=$this->get(route('wmi-management.candidate-reports',['format'=>'print','report'=>'room-label']));
    $response->assertOk()->assertSee('Room / seat allocation pending');
    expect($response->viewData('pages'))->toHaveCount(3);
    $this->get(route('wmi-management.candidate-reports',['format'=>'print','report'=>'attendance-cover','wmi_exam_center_id'=>$second->id]))
        ->assertOk()->assertSee('Province')->assertDontSee('Stadium');
});

it('exports native candidate workbooks with count formulas safe names and print areas', function () {
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->andReturn(null);
    $this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['student_name'=>'=HYPERLINK("bad")','room_no'=>1,'seat_no'=>1]))->assertCreated();
    $response=$this->get(route('wmi-management.candidate-reports',['format'=>'excel','report'=>'candidates']));
    $response->assertOk()->assertHeader('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $path=tempnam(sys_get_temp_dir(),'wmi-test-');file_put_contents($path,$response->getContent());$zip=new ZipArchive;
    try {
        expect($zip->open($path))->toBeTrue();
        for($i=0;$i<$zip->numFiles;$i++) { $name=$zip->getNameIndex($i); if(str_ends_with($name,'.xml')||str_ends_with($name,'.rels')) expect((new DOMDocument)->loadXML($zip->getFromIndex($i)))->toBeTrue(); }
        $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
        expect($sheet)->toContain('<f>COUNT(A8:A8)&amp;&quot; students in room&quot;</f>')->toContain('t="inlineStr"')->toContain('=HYPERLINK(&quot;bad&quot;)');
        expect($sheet)->toContain('ref="C2:G2"')->toContain('ref="F7:G7"')->toContain('ref="G9:H9"')->toContain('ref="G10:H10"')
            ->toContain('WMI Organizing Committee')->toContain('Date: January 21, 2026')->not->toContain('Candidates on this page')->not->toContain('|     WMI Organizing Committee');
        $doc=new DOMDocument;$doc->loadXML($sheet);$xp=new DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        expect($xp->evaluate('string(//s:c[@r="A6"]/s:is/s:t)'))->toBe('Room: 1')
            ->and($xp->evaluate('string(//s:pageSetup/@paperSize)'))->toBe('9')
            ->and($xp->evaluate('string(//s:pageSetup/@fitToHeight)'))->toBe('1');
        foreach([7,8] as $row){
            expect($xp->query('//s:c[@r="G'.$row.'"]')->length)->toBe(1)
                ->and($xp->evaluate('string(//s:c[@r="G'.$row.'"]/@s)'))->toBe($xp->evaluate('string(//s:c[@r="F'.$row.'"]/@s)'));
        }
        expect($zip->getFromName('xl/workbook.xml'))->toContain('_xlnm.Print_Area');
        expect($zip->getFromName('xl/workbook.xml'))->toContain('<sheet name="ROOM 1"')->toContain('&apos;ROOM 1&apos;!$A$1:$H$10');
        expect($zip->getFromName('xl/media/wmi.png'))->not->toBeFalse();
    } finally { $zip->close();unlink($path); }
});

it('renders all report types as downloadable PDFs', function (string $type) {
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->andReturn(null);
    $this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['room_no'=>1,'seat_no'=>1]))->assertCreated();
    $first=WmiRegistration::first();
    for($i=2;$i<=25;$i++) { $copy=$first->replicate();$copy->reference='PDF-'.$i;$copy->seat_no=$i;$copy->student_name=($i%5===0?'A VERY LONG STUDENT NAME FOR WRAPPING ':'CANDIDATE ').$i;$copy->save(); }
    $response=$this->get(route('wmi-management.candidate-reports',['format'=>'pdf','report'=>$type]));
    $response->assertOk()->assertHeader('Content-Type','application/pdf');
    expect($response->getContent())->toStartWith('%PDF-');
    if($type==='attendance'){
        $data=app(\App\Support\WmiCandidateReport::class)->data(WmiRegistration::with(['year','center','school'])->get(),'attendance');
        $html=view('wmi.candidate-report-print',$data)->render();
        expect(substr_count($html,'class="attendance-signature-row"'))->toBe(4)
            ->and($html)->toContain('NUMBER OF ABSENT STUDENTS','INVIGILATOR’S SIGNATURE (1)','INVIGILATOR’S SIGNATURE (2)','CONTROLLER’S SIGNATURE');
    }
    expect(preg_match_all('~/Type\s*/Page\b~',$response->getContent()))->toBe(match($type){'exam-card'=>7,'seat-labels'=>2,default=>1});
})->with(array_keys(\App\Support\WmiCandidateReport::TYPES));

it('exports four exam cards per A4 page with valid image workbooks and an empty state',function(){
    for($i=1;$i<=5;$i++){
        $this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['student_name'=>'CARD '.$i,'room_no'=>1,'seat_no'=>$i]))->assertCreated();
    }
    $print=$this->get(route('wmi-management.candidate-reports',['format'=>'print','report'=>'exam-card']));
    $print->assertOk()->assertSee('CARD 1')->assertSee('CARD 5');
    expect(array_map(fn($page)=>$page['students']->count(),$print->viewData('pages')))->toBe([4,1]);
    $pages=$print->viewData('pages');
    expect($pages[0]['contestDate'])->toBe('February 07, 2026');
    $bytes=app(\App\Support\WmiExamCards::class)->pageBytes($pages[0]);
    expect(getimagesizefromstring($bytes)[0])->toBe(2800)->and(getimagesizefromstring($bytes)[1])->toBe(1933);
    $response=$this->get(route('wmi-management.candidate-reports',['format'=>'excel','report'=>'exam-card']))->assertOk();
    $path=tempnam(sys_get_temp_dir(),'card-test-');file_put_contents($path,$response->getContent());$zip=new ZipArchive;
    try{
        expect($zip->open($path))->toBeTrue();
        for($i=0;$i<$zip->numFiles;$i++){ $name=$zip->getNameIndex($i);if(str_ends_with($name,'.xml')||str_ends_with($name,'.rels'))expect((new DOMDocument)->loadXML($zip->getFromIndex($i)))->toBeTrue(); }
        expect($zip->getFromName('xl/workbook.xml'))->toContain('EXAM CARDS 1','EXAM CARDS 2')->not->toContain('EXAM CARDS 3');
        expect($zip->getFromName('xl/worksheets/sheet1.xml'))->toContain('paperSize="9"','orientation="landscape"','fitToHeight="1"');
        expect($zip->getFromName('xl/media/cards2.png'))->not->toBeFalse();
    }finally{$zip->close();unlink($path);}
    $this->get(route('wmi-management.candidate-reports',['format'=>'print','report'=>'exam-card','q'=>'NO MATCH']))->assertOk()->assertSee('No candidates found');
});

it('requires format permissions and rejects invalid report types',function(){
    $this->getJson(route('wmi-management.candidate-reports',['format'=>'print','report'=>'unknown']))->assertUnprocessable();
    $this->mock(\App\Support\WmiPermissions::class)->shouldReceive('check')->withArgs(fn($u,$code)=>$code==='wmi-management.preliminary-round.candidates.pdf')->andReturn(false);
    $this->get(route('wmi-management.candidate-reports',['format'=>'pdf','report'=>'candidates']))->assertForbidden();
});

it('matches the portrait attendance and envelope samples using saved year settings',function(){
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->andReturn(null);
    $this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['room_no'=>1,'seat_no'=>1]))->assertCreated();
    $attendance=$this->get(route('wmi-management.candidate-reports',['format'=>'print','report'=>'attendance']));
    $attendance->assertOk()->assertSee('SIGNATURE')->assertDontSee('>School</th>',false)->assertDontSee('>Campus</th>',false)->assertDontSee('>Remark</th>',false)
        ->assertDontSee('WMI ORGANIZING COMMITTEE')->assertDontSee('class="report-footer"',false);
    expect($attendance->viewData('orientation'))->toBe('portrait');
    $envelope=$this->get(route('wmi-management.candidate-reports',['format'=>'print','report'=>'envelope','exam_start'=>'09:00','exam_end'=>'10:20']));
    $envelope->assertOk()->assertSee('09:00 AM - 10:20 AM')->assertSee('For central exam committee')->assertSee('Number of exam papers received:')->assertSee('Contact Number');
    expect($envelope->viewData('orientation'))->toBe('portrait');
    $response=$this->get(route('wmi-management.candidate-reports',['format'=>'excel','report'=>'attendance']));
    $path=tempnam(sys_get_temp_dir(),'wmi-attendance-');file_put_contents($path,$response->getContent());$zip=new ZipArchive;
    try{$zip->open($path);$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');expect($sheet)->toContain('orientation="portrait"')->toContain('SIGNATURE')->not->toContain('>SCHOOL<')->not->toContain('>CAMPUS<')->not->toContain('>REMARK<');}
    finally{$zip->close();unlink($path);}
});

it('stores five certificate templates per WMI year and prints the matching templates only for present candidates',function(){
    \Illuminate\Support\Facades\Storage::fake('local');
    $values=[...collect($this->data)->except('reference_documents')->all(),'campus_registered'=>'Online','campus_study'=>'BCH'];
    $layout=\App\Support\WmiCertificates::defaults();
    foreach(\App\Models\WmiCertificateTemplate::TYPES as $type=>$label){
        $source=new \Mpdf\Mpdf(['format'=>'A4','tempDir'=>storage_path('app/private/wmi-result-pdf')]);
        $source->WriteHTML('<h1>'.strtoupper($type).' TEMPLATE WMI 2026</h1>');
        $file=UploadedFile::fake()->createWithContent($type.'.pdf',$source->Output('',\Mpdf\Output\Destination::STRING_RETURN));
        $this->postJson(route('wmi-management.certificate-templates.save',[$this->year,$type]),['template'=>$file,'version'=>0,'layout'=>$layout])->assertOk();
        $template=\App\Models\WmiCertificateTemplate::where('award_type',$type)->sole();
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($template->path);
        $this->get(route('wmi-management.certificate-templates.preview',[$this->year,$type]))->assertOk()->assertHeader('Cache-Control','no-store, private');
        $r=WmiRegistration::create([...$values,'reference'=>'CERT-'.$type,'student_name'=>'CERTIFICATE '.$label,'grade_contest'=>'K']);
        DB::table('wmi_scores')->insert(['registration_id'=>$r->id,'award'=>$label,'attendance'=>'present','score_a'=>80,'score_b'=>90,'version'=>1,'updated_by'=>1,'created_at'=>now(),'updated_at'=>now()]);
    }
    $absent=WmiRegistration::create([...$values,'reference'=>'CERT-ABSENT','student_name'=>'ABSENT CERTIFICATE']);
    DB::table('wmi_scores')->insert(['registration_id'=>$absent->id,'attendance'=>'absent','award'=>'Gold','version'=>1,'updated_by'=>1,'created_at'=>now(),'updated_at'=>now()]);
    $gold=WmiRegistration::where('reference','CERT-gold')->sole();
    foreach(['preview','print','pdf'] as $format){
        $individual=$this->get(route('wmi-management.certificates.candidate',[$gold,$format]))->assertOk()->assertHeader('Cache-Control','no-store, private');
        expect(preg_match_all('~/Type\s*/Page\b~',$individual->getContent()))->toBe(1);
    }
    $this->getJson(route('wmi-management.certificates.candidate',[$absent,'preview']))->assertUnprocessable()->assertJsonValidationErrors('certificate');
    $this->getJson(route('wmi-management.certificates.candidate',[999999,'preview']))->assertNotFound();
    $settings=$this->get(route('wmi-management.section',['section'=>'settings','tab'=>'certificate-templates','wmi_year_id'=>$this->year->id]))->assertOk()->assertSee('Gold Certificate')->assertSee('Sample Preview');
    $list=$this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'certificates','wmi_year_id'=>$this->year->id]))->assertOk()->assertSee('CERTIFICATE Gold')->assertDontSee('ABSENT CERTIFICATE');
    expect($list->viewData('certificateRows')->total())->toBe(5);
    $this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'certificates','wmi_year_id'=>$this->year->id,'award_type'=>'silver']))->assertOk()->assertViewHas('certificateRows',fn($rows)=>$rows->total()===1&&$rows->first()->award==='Silver');
    $pdf=$this->get(route('wmi-management.certificates.export',['format'=>'pdf','wmi_year_id'=>$this->year->id]))->assertOk();
    expect(preg_match_all('~/Type\s*/Page\b~',$pdf->getContent()))->toBe(5);
    $sample=$this->get(route('wmi-management.certificate-templates.preview',['year'=>$this->year,'type'=>'gold','sample'=>1]))->assertOk();
    expect(preg_match_all('~/Type\s*/Page\b~',$sample->getContent()))->toBe(1);
    $other=WmiYear::create(['year'=>2028]);
    $this->get(route('wmi-management.section',['section'=>'settings','tab'=>'certificate-templates','wmi_year_id'=>$other->id]))->assertOk()->assertViewHas('certificateTemplates',fn($rows)=>$rows->isEmpty());
    $url=route('wmi-management.certificate-templates.save',[$this->year,'gold']);
    $layout['student']['x']=62;
    $this->postJson($url,['version'=>1,'layout'=>$layout])->assertOk();
    expect(\App\Models\WmiCertificateTemplate::where('award_type','gold')->sole()->layout['student']['x'])->toBe(62);
    $this->postJson($url,['version'=>1,'layout'=>$layout])->assertUnprocessable()->assertJsonValidationErrors('version');
    $this->postJson(route('wmi-management.certificate-templates.save',[$other,'gold']),['version'=>0,'layout'=>$layout])->assertUnprocessable()->assertJsonValidationErrors('template');
    $this->postJson($url,['version'=>2,'layout'=>$layout,'template'=>UploadedFile::fake()->createWithContent('bad.pdf','not a PDF')])->assertUnprocessable();
    $missing=WmiRegistration::create([...$values,'reference'=>'CERT-NO-AWARD','student_name'=>'AWAITING AWARD']);
    $this->getJson(route('wmi-management.certificates.candidate',[$missing,'preview']))->assertUnprocessable()->assertJsonValidationErrors('certificate');
    $this->getJson(route('wmi-management.certificates.export',['format'=>'pdf','wmi_year_id'=>$this->year->id]))->assertUnprocessable()->assertJsonValidationErrors('certificate');
    $this->getJson(route('wmi-management.certificates.export',['format'=>'pdf','wmi_year_id'=>$this->year->id,'award_type'=>'gold']))->assertOk();
    if(getenv('WMI_CERTIFICATES_QA')){
        $dir=storage_path('app/private/wmi-seat-check');
        file_put_contents($dir.'/wmi-certificates-five.pdf',$pdf->getContent());file_put_contents($dir.'/wmi-certificate-settings.html',$settings->getContent());file_put_contents($dir.'/wmi-certificates-list.html',$list->getContent());
        foreach(\App\Models\WmiCertificateTemplate::TYPES as $type=>$label){
            $source=storage_path('app/imports/WMI CERTIFICATES/WMI 2026/WMI_2026_'.$label.'_Certificate1.jpg');
            if(is_file($source)){
                $template=\App\Models\WmiCertificateTemplate::where('award_type',$type)->sole();
                $path='certificate-qa/'.$type.'.jpg';\Illuminate\Support\Facades\Storage::disk('local')->put($path,file_get_contents($source));
                $template->update(['path'=>$path,'mime'=>'image/jpeg','width_mm'=>210,'height_mm'=>297,'layout'=>\App\Support\WmiCertificates::defaults()]);
            }
        }
        $real=$this->get(route('wmi-management.certificates.export',['format'=>'pdf','wmi_year_id'=>$this->year->id,'q'=>'CERTIFICATE']))->assertOk();
        file_put_contents($dir.'/wmi-certificates-2026-samples.pdf',$real->getContent());
    }
});

it('exports medal statistics by contest grade with attendance totals percentages and active filters',function(){
    $values=[...collect($this->data)->except('reference_documents')->all(),'campus_registered'=>'Online','campus_study'=>'BCH','room_no'=>1];
    foreach([
        ['K','Gold','present','BCH'],['K','Silver','present','BCH'],['K','Gold','absent','BCH'],
        ['1','Bronze','present','BCH'],['1','Merit','present','BCH'],['1',null,null,'BCH'],
        ['12','Gold Medal','present','BCH'],['12','Silver','present','STD'],
    ] as $i=>[$grade,$award,$attendance,$campus]){
        $r=WmiRegistration::create([...$values,'reference'=>'MEDAL-STATS-'.$i,'student_name'=>'MEDAL STUDENT '.$i,'grade_contest'=>$grade,'campus_study'=>$campus,'seat_no'=>$i+1]);
        if($attendance!==null)DB::table('wmi_scores')->insert(['registration_id'=>$r->id,'award'=>$award,'attendance'=>$attendance,'score_a'=>80,'score_b'=>90,'version'=>1,'updated_by'=>1,'created_at'=>now(),'updated_at'=>now()]);
    }
    $base=['report'=>'medal-statistics','wmi_year_id'=>$this->year->id,'grade_contest'=>'all'];
    $print=$this->get(route('wmi-management.result-reports',['format'=>'print',...$base]))->assertOk();
    $print->assertSee('WMI 2026 (Medals)')->assertSee('Total Medals')->assertSee('71%')->assertSee('Number of Students');
    $page=$print->viewData('pages')[0];
    expect($page)->toMatchArray(['candidates'=>8,'present'=>7,'absent'=>1,'totalMedals'=>5,'percentage'=>71]);
    expect(array_column($page['medals'],'total'))->toBe([2,2,1])->and($page['totalGrades'])->toBe([2,1,0,0,0,0,0,0,0,0,0,0,2])
        ->and($page['percentages'])->toBe([100,33,0,0,0,0,0,0,0,0,0,0,100]);
    $filtered=$this->get(route('wmi-management.result-reports',['format'=>'print',...$base,'campus_study'=>'BCH']))->assertOk();
    expect($filtered->viewData('pages')[0])->toMatchArray(['candidates'=>7,'present'=>6,'absent'=>1,'totalMedals'=>4,'percentage'=>67]);
    $this->get(route('wmi-management.result-reports',['format'=>'print',...$base,'grade_contest'=>'K']))->assertOk()->assertViewHas('pages',fn($pages)=>$pages[0]['candidates']===3&&$pages[0]['totalMedals']===2);
    $absentId=WmiRegistration::where('reference','MEDAL-STATS-2')->value('id');
    $this->get(route('wmi-management.result-reports',['format'=>'print',...$base,'candidate_id'=>$absentId]))->assertOk()
        ->assertViewHas('pages',fn($pages)=>$pages[0]['present']===0&&$pages[0]['absent']===1&&$pages[0]['totalMedals']===0&&$pages[0]['percentage']===0);
    $excel=$this->get(route('wmi-management.result-reports',['format'=>'excel',...$base]))->assertOk();
    $path=tempnam(sys_get_temp_dir(),'wmi-stat-');file_put_contents($path,$excel->getContent());$zip=new ZipArchive;
    try{
        $zip->open($path);$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
        expect($sheet)->toContain('WMI 2026 (Medals)','Total Candidates','71%','orientation="landscape"');
        foreach(['xl/styles.xml','xl/workbook.xml','xl/worksheets/sheet1.xml'] as $part){$doc=new \DOMDocument;expect($doc->loadXML($zip->getFromName($part)))->toBeTrue();}
    }finally{$zip->close();unlink($path);}
    $pdf=$this->get(route('wmi-management.result-reports',['format'=>'pdf',...$base]))->assertOk();
    expect($pdf->getContent())->toStartWith('%PDF-')->and(preg_match_all('~/Type\s*/Page\b~',$pdf->getContent()))->toBe(1);
    $this->get(route('wmi-management.result-reports',['format'=>'print',...$base,'campus_study'=>'UNKNOWN']))->assertOk()->assertSee('No candidates match the selected filters.');
    $screen=$this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'result','wmi_year_id'=>$this->year->id,'grade_contest'=>'all']))->assertOk()->assertSee('Medal Statistics');
    $dom=new \DOMDocument;@$dom->loadHTML($screen->getContent());$xp=new \DOMXPath($dom);
    foreach(['print','excel','pdf'] as $format)expect($xp->query('//div[@aria-labelledby="wmiResultExport-'.$format.'"]/a')->length)->toBe(3);
    if(getenv('WMI_MEDAL_STATS_QA')){
        $dir=storage_path('app/private/wmi-seat-check');file_put_contents($dir.'/medal-statistics.html',$print->getContent());
        file_put_contents($dir.'/medal-statistics.pdf',$pdf->getContent());file_put_contents($dir.'/medal-statistics.xlsx',$excel->getContent());
    }
});

it('paginates large room assignment matrices without dropping rooms or duplicating totals',function(){
    $records=collect();
    for($i=1;$i<=110;$i++){
        $records->push((new WmiRegistration)->forceFill(['wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,'room_no'=>$i,'grade_contest'=>$i%2?'K':'12'])
            ->setRelation('year',$this->year)->setRelation('center',$this->center));
    }
    $report=app(\App\Support\WmiRoomAssignmentReport::class);$data=$report->data($records);
    $rows=collect($data['pages'])->flatMap(fn($page)=>$page['rows']);
    expect($data['pages'])->toHaveCount(2)->and($rows->where('kind','room')->pluck('label')->all())->toBe(range(1,110))
        ->and($rows->where('kind','total'))->toHaveCount(1)->and($rows->where('kind','grand')->sole()['total'])->toBe(110);
    $pdf=$report->pdf($data);
    expect(preg_match_all('~/Type\s*/Page\b~',$pdf))->toBe(count($data['pages']));
    if(getenv('WMI_ROOM_ASSIGNMENT_QA')){
        $dir=storage_path('app/private/wmi-seat-check');
        file_put_contents($dir.'/room-assignment-large.pdf',$pdf);
        file_put_contents($dir.'/room-assignment-large.html',view('wmi.room-assignment-print',$data)->render());
        file_put_contents($dir.'/room-assignment-large.xlsx',$report->xlsx($data));
    }
});

it('exports room assignment grade counts with center subtotals grand totals and matching portrait templates',function(){
    $second=WmiExamCenter::create(['wmi_year_id'=>$this->year->id,'name'=>'Second Center','name_key'=>'second center','location'=>'Province']);
    $values=[...collect($this->data)->except('reference_documents')->all(),'campus_registered'=>'Online','campus_study'=>'BCH'];
    foreach([[$this->center->id,2,'1'],[$this->center->id,1,'K'],[$this->center->id,1,'1'],[$this->center->id,1,'1'],[$second->id,1,'12'],[$second->id,null,'2']] as $i=>[$center,$room,$grade]){
        WmiRegistration::create([...$values,'reference'=>'ROOM-ASSIGN-'.$i,'student_name'=>'ASSIGN '.$i,'wmi_exam_center_id'=>$center,'room_no'=>$room,'grade_contest'=>$grade]);
    }
    $query=['report'=>'room-assignment','wmi_year_id'=>$this->year->id];
    $print=$this->get(route('wmi-management.candidate-reports',['format'=>'print',...$query]))->assertOk();
    $print->assertSee('Rooms Assignment for WMI 2026 Contest')->assertSee('Second Center')->assertSee('Unassigned')->assertSee('G.Total')->assertSee("Registrar's Office",false);
    $data=$print->original->getData();$rows=collect($data['pages'])->flatMap(fn($p)=>$p['rows']);
    expect($rows->where('kind','grand')->sole()['total'])->toBe(6)
        ->and($rows->where('kind','total')->pluck('total')->all())->toBe([2,4]);
    $room=$rows->where('kind','room')->firstWhere('total',3);
    expect($room['label'])->toBe(1)->and($room['total'])->toBe(3)->and($room['counts'])->toBe([1,2,0,0,0,0,0,0,0,0,0,0,0]);
    $filtered=$this->get(route('wmi-management.candidate-reports',['format'=>'print',...$query,'wmi_exam_center_id'=>$second->id]))->assertOk();
    $filteredRows=collect($filtered->original->getData()['pages'])->flatMap(fn($p)=>$p['rows']);
    expect($filteredRows->where('kind','grand')->sole()['total'])->toBe(2);
    $excel=$this->get(route('wmi-management.candidate-reports',['format'=>'excel',...$query]))->assertOk();
    $path=tempnam(sys_get_temp_dir(),'wmi-room-');file_put_contents($path,$excel->getContent());$zip=new ZipArchive;
    try{
        $zip->open($path);$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
        expect($sheet)->toContain('orientation="portrait"','Room #','Second Center','G.Total','Unassigned');
        foreach(['xl/styles.xml','xl/workbook.xml','xl/worksheets/sheet1.xml'] as $part){$xml=new \DOMDocument;expect($xml->loadXML($zip->getFromName($part)))->toBeTrue();}
    }finally{$zip->close();unlink($path);}
    $pdf=$this->get(route('wmi-management.candidate-reports',['format'=>'pdf',...$query]))->assertOk();
    expect($pdf->getContent())->toStartWith('%PDF-')->and(preg_match_all('~/Type\s*/Page\b~',$pdf->getContent()))->toBe(count($data['pages']));
    $this->get(route('wmi-management.candidate-reports',['format'=>'print',...$query,'q'=>'NOT-A-CANDIDATE']))->assertOk()->assertSee('No candidates match the selected filters.');
    if(getenv('WMI_ROOM_ASSIGNMENT_QA')){
        $dir=storage_path('app/private/wmi-seat-check');
        file_put_contents($dir.'/room-assignment.html',$print->getContent());
        file_put_contents($dir.'/room-assignment.pdf',$pdf->getContent());
        file_put_contents($dir.'/room-assignment.xlsx',$excel->getContent());
    }
});

it('uses the freed title space on grade continuation pages while reserving the final signature',function(){
    $values=[...collect($this->data)->except('reference_documents')->all(),'campus_registered'=>'Online','campus_study'=>'BCH','room_no'=>1,'grade_contest'=>'3'];
    for($i=1;$i<=96;$i++){
        $r=WmiRegistration::create([...$values,'reference'=>'PACKED-RESULT-'.$i,'student_name'=>sprintf('CANDIDATE %03d',$i),'seat_no'=>$i]);
        DB::table('wmi_scores')->insert(['registration_id'=>$r->id,'score_a'=>90,'score_b'=>90,'award'=>'Bronze','attendance'=>'present','version'=>1,'updated_by'=>1,'created_at'=>now(),'updated_at'=>now()]);
    }
    $query=['wmi_year_id'=>$this->year->id,'grade_contest'=>'3','report'=>'grade'];
    $print=$this->get(route('wmi-management.result-reports',['format'=>'print',...$query]))->assertOk();
    $pages=$print->viewData('pages');
    expect(array_map(fn($page)=>$page['students']->count(),$pages))->toBe([28,34,34]);
    expect(array_column($pages,'showHeading'))->toBe([true,false,false]);
    $print->assertSee('96 students')->assertSee('CANDIDATE 096');
    $pdfHtml=view('wmi.result-report-print',array_replace($print->original->getData(),['pdfExport'=>true]))->render();
    expect(strlen($pdfHtml))->toBeGreaterThan(100000);
    $previousLimit=ini_get('pcre.backtrack_limit');
    try{
        ini_set('pcre.backtrack_limit','100000');
        $pdf=$this->get(route('wmi-management.result-reports',['format'=>'pdf',...$query]))->assertOk();
        expect(ini_get('pcre.backtrack_limit'))->toBe('100000');
    }finally{ini_set('pcre.backtrack_limit',$previousLimit);}
    expect(preg_match_all('~/Type\s*/Page\b~',$pdf->getContent()))->toBe(3);
    if(getenv('WMI_RESULT_REPORT_QA')){
        $dir=storage_path('app/private/wmi-seat-check');
        file_put_contents($dir.'/result-packed-grade.html',$print->getContent());
        file_put_contents($dir.'/result-packed-grade.pdf',$pdf->getContent());
    }
});

it('prints only medal recipients ordered by medal then descending total without top scorer or grade overriding score order',function(){
    $values=[...collect($this->data)->except('reference_documents')->all(),'campus_registered'=>'Online','campus_study'=>'BCH','room_no'=>1];
    foreach([
        ['GOLD LOW','Gold','1',50,50,false,'present'],
        ['BRONZE CHAMPION','Bronze','1',50,50,true,'present'],
        ['GOLD HIGH','Gold Medal','1',90,90,false,'present'],
        ['GOLD GRADE TWO','Gold','2',100,100,false,'present'],
        ['SILVER HIGH','Silver','1',95,95,false,'present'],
        ['MERIT EXCLUDED','Merit','1',100,100,false,'present'],
        ['PARTICIPATION EXCLUDED','Participation','1',100,100,false,'present'],
        ['ABSENT EXCLUDED','Gold','1',100,100,false,'absent'],
        ['UNAWARDED EXCLUDED',null,'1',100,100,false,'present'],
    ] as $index=>[$name,$award,$grade,$a,$b,$top,$attendance]){
        $r=WmiRegistration::create([...$values,'reference'=>'MEDAL-REPORT-'.$index,'student_name'=>$name,'grade_contest'=>$grade,'current_grade'=>$grade.'A','seat_no'=>$index+1]);
        DB::table('wmi_scores')->insert(['registration_id'=>$r->id,'score_a'=>$a,'score_b'=>$b,'award'=>$award,'top_scorer'=>$top,'attendance'=>$attendance,'version'=>1,'updated_by'=>1,'created_at'=>now(),'updated_at'=>now()]);
    }
    foreach(['grade','campus'] as $type){
        $query=['wmi_year_id'=>$this->year->id,'grade_contest'=>'all','report'=>$type];
        $response=$this->get(route('wmi-management.result-reports',['format'=>'print',...$query]))->assertOk();
        $response->assertDontSee('MERIT EXCLUDED')->assertDontSee('PARTICIPATION EXCLUDED')->assertDontSee('ABSENT EXCLUDED')->assertDontSee('UNAWARDED EXCLUDED');
        $expected=$type==='grade'?['GOLD HIGH','GOLD LOW','SILVER HIGH','BRONZE CHAMPION','GOLD GRADE TWO']
            :['GOLD HIGH','GOLD LOW','GOLD GRADE TWO','SILVER HIGH','BRONZE CHAMPION'];
        $response->assertSeeInOrder($expected);
        $response->assertSee($type==='campus'?'5 students':'4 students');
        $excel=$this->get(route('wmi-management.result-reports',['format'=>'excel',...$query]))->assertOk();
        $path=tempnam(sys_get_temp_dir(),'wmi-medals-');file_put_contents($path,$excel->getContent());$zip=new ZipArchive;
        try{
            $zip->open($path);$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
            expect($sheet)->not->toContain('MERIT EXCLUDED','PARTICIPATION EXCLUDED','ABSENT EXCLUDED','UNAWARDED EXCLUDED');
            $positions=array_map(fn($name)=>strpos($sheet,$name),$expected);$sorted=$positions;sort($sorted);
            expect($positions)->toBe($sorted);
        }finally{$zip->close();unlink($path);}
    }
});

it('sorts campus result reports by school medal then natural study grade with Kindergarten first',function(){
    $records=collect();
    foreach([
        ['ZEBRA GOLD','Zebra School','Gold','K',200],
        ['ALPHA BRONZE','Alpha School','Bronze','K',200],
        ['ALPHA GOLD TEN','Alpha School','Gold','10A',200],
        ['ALPHA GOLD TWO','Alpha School','Gold','2A',190],
        ['ALPHA GOLD ONE B','Alpha School','Gold','1B',180],
        ['ALPHA GOLD ONE A LOW','Alpha School','Gold','1A',100],
        ['ALPHA GOLD K','Alpha School','Gold','K',80],
        ['ALPHA SILVER','Alpha School','Silver','K',200],
        ['ALPHA GOLD K THREE','Alpha School','Gold','K3-A',80],
        ['ALPHA GOLD ONE A HIGH','Alpha School','Gold','1A',150],
    ] as $index=>[$name,$school,$award,$grade,$total]){
        $records->push((new WmiRegistration)->forceFill(['id'=>$index+1,'wmi_year_id'=>$this->year->id,'student_name'=>$name,'school_name'=>$school,
            'award'=>$award,'current_grade'=>$grade,'grade_contest'=>'1','campus_study'=>'BCH','attendance'=>'present','score_a'=>$total/2,'score_b'=>$total/2,'top_scorer'=>false])
            ->setRelation('year',$this->year));
    }
    $data=app(\App\Support\WmiResultReport::class)->data($records,'campus');
    $names=collect($data['pages'])->flatMap(fn($page)=>$page['students'])->map(fn($student)=>$student['values'][1])->all();
    expect($names)->toBe(['ALPHA GOLD K','ALPHA GOLD K THREE','ALPHA GOLD ONE A HIGH','ALPHA GOLD ONE A LOW','ALPHA GOLD ONE B','ALPHA GOLD TWO','ALPHA GOLD TEN','ALPHA SILVER','ALPHA BRONZE','ZEBRA GOLD']);
});

it('exports filtered WMI results by grade and campus with shared print PDF and Excel pages',function(){
    $this->year->update(['issue_exam_result_date'=>'2026-02-18']);
    $values=[...\Illuminate\Support\Arr::except($this->data,['reference_documents']),'campus_registered'=>'Online'];
    for($i=1;$i<=31;$i++){
        $r=WmiRegistration::create([...$values,'reference'=>'REPORT-'.$i,'student_name'=>'RESULT STUDENT '.str_pad((string)$i,2,'0',STR_PAD_LEFT),
            'room_no'=>1,'seat_no'=>$i,'grade_contest'=>'1','campus_study'=>'BCH','current_grade'=>'1A',
            'phone_number'=>'012345678','telegram_number'=>'098765432','registration_channel'=>'online']);
        \Illuminate\Support\Facades\DB::table('wmi_scores')->insert(['registration_id'=>$r->id,'score_a'=>90,'score_b'=>100-$i,
            'award'=>$i<10?'Gold':'Silver','attendance'=>'present','top_scorer'=>$i===1,'version'=>1,'updated_by'=>1,'created_at'=>now(),'updated_at'=>now()]);
    }
    $other=WmiRegistration::create([...$values,'reference'=>'REPORT-OTHER','student_name'=>'OTHER CAMPUS RESULT','grade_contest'=>'2','campus_study'=>'STD']);
    \Illuminate\Support\Facades\DB::table('wmi_scores')->insert(['registration_id'=>$other->id,'score_a'=>null,'score_b'=>null,'attendance'=>'absent','version'=>1,'updated_by'=>1,'created_at'=>now(),'updated_at'=>now()]);
    $base=['wmi_year_id'=>$this->year->id,'campus_study'=>'BCH','per_page'=>25,'page'=>2];
    $screen=$this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'result',...$base]))->assertOk();
    $screen->assertSee('wmiResultExport-print',false)->assertSee('Result List by Campus')->assertSee('Result List by Grade');
    $screen->assertSee('data-result-grade-requirements',false)->assertSee('Select WMI Year and Grade Contest first.');
    $printUrl=route('wmi-management.result-reports',['format'=>'print','report'=>'grade']);
    $this->getJson($printUrl)->assertUnprocessable()->assertJsonValidationErrors(['wmi_year_id','grade_contest']);
    $this->getJson($printUrl.'&wmi_year_id='.$this->year->id)->assertUnprocessable()->assertJsonValidationErrors('grade_contest');
    $this->getJson($printUrl.'&grade_contest=1')->assertUnprocessable()->assertJsonValidationErrors('wmi_year_id');
    $this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'result',...$base,'grade_contest'=>'1']))
        ->assertOk()->assertDontSee('data-result-grade-requirements',false);
    $this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'result','wmi_year_id'=>$this->year->id,'grade_contest'=>'all']))
        ->assertOk()->assertDontSee('data-result-grade-requirements',false)->assertSee('All Contest Grades')->assertViewHas('resultRecords',fn($records)=>$records->total()===32);
    $allGrades=$this->get(route('wmi-management.result-reports',['format'=>'print','report'=>'grade','wmi_year_id'=>$this->year->id,'grade_contest'=>'all']))
        ->assertOk()->assertSee('GRADE CONTEST: GRADE 1')->assertDontSee('GRADE CONTEST: GRADE 2')->assertSee('RESULT STUDENT 01')->assertDontSee('OTHER CAMPUS RESULT');
    expect(substr_count($allGrades->getContent(),'<section class="result-report-page'))->toBe(2);
    foreach(['grade','campus'] as $type){
        $query=[...$base,'report'=>$type,...($type==='grade'?['grade_contest'=>'1']:[])];
        $print=$this->get(route('wmi-management.result-reports',['format'=>'print',...$query]))->assertOk();
        $print->assertSee('RESULT STUDENT 01')->assertSee('RESULT STUDENT 31')->assertDontSee('OTHER CAMPUS RESULT')
            ->assertSee('FEBRUARY 18, 2026')->assertSee('31 students')->assertSee('TOP SCORER')->assertSee('WMI ORGANIZING COMMITTEE');
        expect(substr_count($print->getContent(),'<section class="result-report-page'))->toBe(2);
        expect(substr_count($print->getContent(),'<table class="result-heading">'))->toBe(1);
        expect(substr_count($print->getContent(),'<table class="result-report-grid">'))->toBe(2);
        expect(substr_count($print->getContent(),'<span class="result-top-scorer">TOP SCORER</span>'))->toBe(1);
        $print->assertDontSee('GOLD / TOP SCORER');
        $excel=$this->get(route('wmi-management.result-reports',['format'=>'excel',...$query]))->assertOk();
        $path=tempnam(sys_get_temp_dir(),'wmi-result-test-');file_put_contents($path,$excel->getContent());$zip=new ZipArchive;
        try{
            expect($zip->open($path))->toBeTrue();
            $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
            expect($sheet)->toContain('RESULT STUDENT 01','RESULT STUDENT 31','FEBRUARY 18, 2026','orientation="landscape"','<rowBreaks',$type==='campus'?'012345678':'SEAT NO.')
                ->not->toContain('OTHER CAMPUS RESULT');
            expect(substr_count($sheet,'RESULT OF WMI'))->toBe(1);
            foreach(['xl/styles.xml','xl/workbook.xml','xl/worksheets/sheet1.xml'] as $part){$doc=new \DOMDocument;expect($doc->loadXML($zip->getFromName($part)))->toBeTrue();}
        }finally{$zip->close();unlink($path);}
        $pdf=$this->get(route('wmi-management.result-reports',['format'=>'pdf',...$query]))->assertOk();
        expect($pdf->getContent())->toStartWith('%PDF-');
        expect(preg_match_all('~/Type\s*/Page\b~',$pdf->getContent()))->toBe(2);
        if(getenv('WMI_RESULT_REPORT_QA')){
            $dir=storage_path('app/private/wmi-seat-check');
            file_put_contents($dir.'/result-report-'.$type.'.html',$print->getContent());
            file_put_contents($dir.'/result-report-'.$type.'.pdf',$pdf->getContent());
            file_put_contents($dir.'/result-report-'.$type.'.xlsx',$excel->getContent());
        }
    }
    $this->get(route('wmi-management.result-reports',['format'=>'print','report'=>'campus','wmi_year_id'=>$this->year->id,'campus_study'=>'STD']))
        ->assertOk()->assertSee('No saved results match the selected filters.')->assertDontSee('ABSENT')->assertDontSee('RESULT STUDENT 01');
    $this->getJson(route('wmi-management.result-reports',['format'=>'print','report'=>'invalid']))->assertUnprocessable();
});

it('saves date and time settings by year and uses them in reports instead of URL overrides',function(){
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->andReturn(null);
    $next=WmiYear::create(['year'=>2027]);
    $values=['contest_date'=>'2027-02-06','candidates_list_date'=>'2027-01-20','issue_exam_result_date'=>'2027-03-15','exam_start'=>'13:00','exam_end'=>'14:20'];
    $this->put(route('wmi-management.date-time.update',$next),$values)->assertRedirect(route('wmi-management.section',['section'=>'settings','tab'=>'date-time','wmi_year_id'=>$next->id]))->assertSessionHas('wmi_date_time_saved');
    expect($next->fresh()->contest_date->format('Y-m-d'))->toBe('2027-02-06')->and($this->year->fresh()->contest_date->format('Y-m-d'))->toBe('2026-02-07');
    $this->get(route('wmi-management.section',['section'=>'settings','tab'=>'date-time','wmi_year_id'=>$next->id]))->assertOk()->assertSee('value="2027-02-06"',false)->assertSee('value="13:00"',false);
    expect($next->fresh()->issue_exam_result_date->format('Y-m-d'))->toBe('2027-03-15')->and($this->year->fresh()->issue_exam_result_date)->toBeNull();
    $this->get(route('wmi-management.section',['section'=>'settings','tab'=>'date-time','wmi_year_id'=>$next->id]))->assertOk()->assertSee('Issue Exam Result Date')->assertSee('value="2027-03-15"',false);
    foreach([['exam_end'=>'12:00'],['exam_start'=>'25:00'],['contest_date'=>'31-Feb-2027'],['candidates_list_date'=>''],['issue_exam_result_date'=>'2027-02-30']] as $invalid)
        $this->putJson(route('wmi-management.date-time.update',$next),array_replace($values,$invalid))->assertUnprocessable();
    $this->put(route('wmi-management.date-time.update',$next),array_replace($values,['issue_exam_result_date'=>'']))->assertRedirect();
    expect($next->fresh()->issue_exam_result_date)->toBeNull();
    $this->postJson(route('wmi-management.registrations.store'),$this->data)->assertCreated();
    $center=WmiExamCenter::create(['wmi_year_id'=>$next->id,'name'=>'Next Center','name_key'=>'next center','location'=>'Province']);
    $this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['wmi_year_id'=>$next->id,'wmi_exam_center_id'=>$center->id]))->assertCreated();
    $query=['contest_date'=>'2000-01-01','issue_date'=>'2000-01-02','exam_start'=>'01:00','exam_end'=>'02:00'];
    $print=$this->get(route('wmi-management.candidate-reports',['format'=>'print','report'=>'envelope',...$query]));
    $print->assertOk()->assertSee('February 06, 2027')->assertSee('February 07, 2026')->assertSee('01:00 PM - 02:20 PM')->assertSee('09:00 AM - 10:20 AM')->assertDontSee('January 01, 2000');
    $this->get(route('wmi-management.candidate-reports',['format'=>'print','report'=>'candidates','wmi_year_id'=>$next->id,...$query]))->assertOk()->assertSee('January 20, 2027')->assertDontSee('January 02, 2000');
    $excel=$this->get(route('wmi-management.candidate-reports',['format'=>'excel','report'=>'envelope','wmi_year_id'=>$next->id,...$query]));
    $path=tempnam(sys_get_temp_dir(),'wmi-dates-');file_put_contents($path,$excel->getContent());$zip=new ZipArchive;
    try{$zip->open($path);expect($zip->getFromName('xl/worksheets/sheet1.xml'))->toContain('February 06, 2027')->toContain('01:00 PM - 02:20 PM')->not->toContain('January 01, 2000');}finally{$zip->close();unlink($path);}
});

beforeEach(function () {
    $this->mock(\App\Support\WmiPermissions::class)->shouldReceive('check')->andReturn(true);
    $this->withoutMiddleware(\App\Http\Middleware\TrackUserPresence::class);$this->withoutVite();
    $this->withoutMiddleware(\App\Http\Middleware\ResolveProgramWorkspace::class);
    app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/wmi-views'));
    (require database_path('migrations/2026_07_31_000001_create_location_tables.php'))->up();
    (require base_path('tests/Fixtures/wmi-enrollment-schema.php'))();
    foreach(['000002_create_wmi_years','000003_create_wmi_exam_centers','000004_create_wmi_schools','000005_make_wmi_school_details_optional','000006_create_wmi_registrations'] as $migration)
        (require database_path('migrations/2026_11_18_'.$migration.'.php'))->up();
    (require database_path('migrations/2026_12_06_000002_add_wmi_year_report_dates.php'))->up();
    (require database_path('migrations/2026_12_23_000002_add_issue_exam_result_date_to_wmi_years.php'))->up();
    (require database_path('migrations/2026_12_23_000003_create_wmi_certificate_templates.php'))->up();
    (require database_path('migrations/2026_12_23_000005_create_wmi_invigilator_assignments.php'))->up();
    (require database_path('migrations/2026_12_23_000007_create_wmi_answer_sheets.php'))->up();
    (require database_path('migrations/2026_12_22_000001_create_wmi_scores.php'))->up();
    (require database_path('migrations/2026_12_23_000001_add_attendance_to_wmi_scores.php'))->up();
    (require database_path('migrations/2026_12_22_000002_create_wmi_awards.php'))->up();
    (require database_path('migrations/2026_12_22_000003_add_wmi_award_sort_order.php'))->up();
    (require database_path('migrations/2026_12_22_000004_link_wmi_scoring_awards.php'))->up();
    (require database_path('migrations/2026_12_22_000005_add_wmi_top_scorers.php'))->up();
    (require database_path('migrations/2026_12_16_000001_add_wmi_registration_reference_documents.php'))->up();
    \Illuminate\Support\Facades\Schema::table('wmi_registrations',fn(\Illuminate\Database\Schema\Blueprint $table)=>$table->string('registration_channel',20)->default('staff'));
    $this->actingAs((new User(['name'=>'Registrar']))->forceFill(['id'=>1]));
    $this->year=WmiYear::create(['year'=>2026,'contest_date'=>'2026-02-07','candidates_list_date'=>'2026-01-21','exam_start'=>'09:00','exam_end'=>'10:20']);
    $this->center=WmiExamCenter::create(['wmi_year_id'=>$this->year->id,'name'=>'Stadium','name_key'=>'stadium','location'=>'Phnom Penh']);
    $this->school=WmiSchool::create(['name_en'=>'Other School','name_kh'=>null,'name_key'=>'other school','school_type'=>'Private']);
    $this->campus=SchoolInfo::create(['campus_name_en'=>'STD','status'=>true]);
    $this->otherCampus=SchoolInfo::create(['campus_name_en'=>'BKK','status'=>true]);
    $this->academicYear=AcademicYear::create(['academic_year'=>'2025-2026','period_type'=>'regular']);
    $this->grade=Grade::create(['grade'=>'Grade 5']);$this->class=SchoolClass::create(['class_name'=>'5A']);
    $this->student=Student::create(['student_id'=>'001234','full_name_en'=>'WESTERN STUDENT','date_of_birth'=>'2015-01-02','gender'=>'Female','home_phone'=>'012345678']);
    $this->enrollment=StudentEnrollment::create(['student_id'=>$this->student->id,'academic_year_id'=>$this->academicYear->id,'campus_id'=>$this->campus->id,'grade_id'=>$this->grade->id,'class_id'=>$this->class->id]);
    $this->data=['wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,'student_source'=>'other','wmi_school_id'=>$this->school->id,
        'student_name'=>'OTHER STUDENT','date_of_birth'=>'2015-03-04','gender'=>'M','current_grade'=>'Grade 5','grade_contest'=>'5','registration_channel'=>'online','phone_number'=>'012345678','telegram_number'=>'012345678',
        'reference_documents'=>[UploadedFile::fake()->createWithContent('birth.pdf',"%PDF-1.4\nBirth certificate\n%%EOF")]];
    \Illuminate\Support\Facades\Storage::fake('local');
});

it('registers an unlisted English school and reuses it when entered again',function () {
    $data=array_replace($this->data,['wmi_school_id'=>'__other__','school_type'=>'Public','school_name_other'=>'  New   English School  ']);
    $this->postJson(route('wmi-management.registrations.store'),$data)->assertCreated();
    $school=WmiSchool::where('name_en','NEW ENGLISH SCHOOL')->sole();
    expect($school->school_type)->toBe('Public')->and(WmiRegistration::sole()->wmi_school_id)->toBe($school->id);
    $this->postJson(route('wmi-management.registrations.store'),array_replace($data,['school_name_other'=>'new english school']))->assertCreated();
    expect(WmiSchool::count())->toBe(2)->and(WmiRegistration::where('wmi_school_id',$school->id)->count())->toBe(2);
});

it('validates unlisted schools and rolls back their creation when registration fails',function () {
    $data=array_replace($this->data,['wmi_school_id'=>'__other__','school_type'=>'Public','school_name_other'=>'']);
    $this->postJson(route('wmi-management.registrations.store'),$data)->assertUnprocessable()->assertJsonValidationErrors('school_name_other');
    $this->postJson(route('wmi-management.registrations.store'),array_replace($data,['school_name_other'=>'123']))->assertUnprocessable()->assertJsonValidationErrors('school_name_other');
    $this->postJson(route('wmi-management.registrations.store'),array_replace($data,['school_name_other'=>$this->school->name_en]))->assertUnprocessable()->assertJsonValidationErrors('school_type');
    $this->postJson(route('wmi-management.registrations.store'),array_replace($data,['school_name_other'=>'New School','student_name'=>'   ']))->assertUnprocessable();
    expect(WmiSchool::count())->toBe(1)->and(WmiRegistration::count())->toBe(0);
});

it('registers external students without changing enrollment and preserves the registered campus on edits',function () {
    $this->postJson(route('wmi-management.registrations.store'),$this->data)->assertCreated();$record=WmiRegistration::sole();
    expect($record->campus_study)->toBe('Other')->and($record->campus_registered)->toBe('Online')->and($record->wmi_id_number)->toBeNull()->and($record->enrollment_id)->toBeNull();
    $this->putJson(route('wmi-management.registrations.update',$record),array_replace($this->data,['registration_channel'=>'campus','registrar_campus_id'=>$this->otherCampus->id,'room_no'=>1,'seat_no'=>1]))->assertOk();
    expect($record->fresh()->campus_registered)->toBe('Online')->and($record->fresh()->registrar_campus_id)->toBeNull()->and(StudentEnrollment::count())->toBe(1);
    $this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'pre-registration']))->assertOk()
        ->assertSee('OTHER STUDENT')->assertSee('Register Candidate')->assertSee('Exam At:')->assertSee('Phnom Penh')
        ->assertDontSee('data-bs-target="#wmiIdImportModal"',false)->assertDontSee('data-bs-target="#wmiSeatModal"',false)->assertSee('wmiRegistrationModal');
});

it('summarizes registration gender online registrations and distinct school types within filters',function(){
    $public=WmiSchool::create(['name_en'=>'Public School','name_key'=>'public school','school_type'=>'Public']);
    foreach([
        ['reference'=>'STAFF-M','gender'=>'M','registration_channel'=>'staff','campus_registered'=>'STD','wmi_school_id'=>$this->school->id],
        ['reference'=>'ONLINE-F','gender'=>'F','registration_channel'=>'online','wmi_school_id'=>$this->school->id],
        ['reference'=>'ONLINE-M','gender'=>'Male','registration_channel'=>'online','wmi_school_id'=>$public->id],
    ] as $row)WmiRegistration::create($row+['wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,'student_source'=>'other','student_name'=>$row['reference'],'current_grade'=>'5','grade_contest'=>'5','campus_study'=>'Other','campus_registered'=>'Online']);
    $url=route('wmi-management.section',['section'=>'preliminary-round','tab'=>'pre-registration','wmi_year_id'=>$this->year->id]);
    $response=$this->get($url)->assertOk()->assertSee('Online Registration')->assertSee('Private')->assertSee('Public')->assertSee('(50%)');
    $summary=$response->viewData('registrationSummary');
    expect((int)$summary->total)->toBe(3)->and((int)$summary->male)->toBe(2)->and((int)$summary->female)->toBe(1)
        ->and((int)$summary->online_total)->toBe(2)->and((int)$summary->online_male)->toBe(1)->and((int)$summary->online_female)->toBe(1)
        ->and($response->viewData('registrationSchoolMetrics'))->toBe(['total'=>2,'private'=>1,'public'=>1]);
    $filtered=$this->get($url.'&q=ONLINE-F')->assertOk();
    expect((int)$filtered->viewData('registrationSummary')->total)->toBe(1)
        ->and($filtered->viewData('registrationSchoolMetrics'))->toBe(['total'=>1,'private'=>1,'public'=>0]);
    $this->get($url.'&q=NO-MATCH')->assertOk()->assertSee('(0%)')->assertDontSee('NaN');
});

it('includes historical online campus registrations in the online card without counting them twice',function(){
    foreach([
        ['reference'=>'LEGACY-M','gender'=>'Male','registration_channel'=>'staff','campus_registered'=>'Online'],
        ['reference'=>'LEGACY-F','gender'=>'F','registration_channel'=>'staff','campus_registered'=>' online '],
        ['reference'=>'BOTH-F','gender'=>'Female','registration_channel'=>'online','campus_registered'=>'Online'],
        ['reference'=>'CHANNEL-M','gender'=>'M','registration_channel'=>'online','campus_registered'=>'STD'],
        ['reference'=>'CAMPUS-M','gender'=>'M','registration_channel'=>'staff','campus_registered'=>'STD'],
    ] as $row)WmiRegistration::create($row+['wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,'student_source'=>'other','student_name'=>$row['reference'],'current_grade'=>'5','grade_contest'=>'5','campus_study'=>'Other']);
    $url=route('wmi-management.section',['section'=>'preliminary-round','tab'=>'pre-registration','wmi_year_id'=>$this->year->id]);
    $summary=$this->get($url)->assertOk()->viewData('registrationSummary');
    expect((int)$summary->total)->toBe(5)->and((int)$summary->online_total)->toBe(4)
        ->and((int)$summary->online_male)->toBe(2)->and((int)$summary->online_female)->toBe(2);
    $filtered=$this->get($url.'&q=LEGACY')->assertOk()->viewData('registrationSummary');
    expect((int)$filtered->online_total)->toBe(2)->and((int)$filtered->online_male)->toBe(1)->and((int)$filtered->online_female)->toBe(1);
    $empty=$this->get($url.'&q=NO-MATCH')->assertOk()->viewData('registrationSummary');
    expect((int)$empty->online_total)->toBe(0);
});

it('opens pre-registration on the latest WMI year while respecting an explicit year or all years',function(){
    $latest=WmiYear::create(['year'=>2028]);
    $this->postJson(route('wmi-management.registrations.store'),$this->data)->assertCreated();
    $url=route('wmi-management.section',['section'=>'preliminary-round','tab'=>'pre-registration']);
    $response=$this->get($url)->assertOk()->assertViewHas('registrations',fn($rows)=>$rows->total()===0);
    $dom=new DOMDocument;@$dom->loadHTML($response->getContent());$xpath=new DOMXPath($dom);
    expect($xpath->evaluate('string(//select[@id="wmiRegistrationYearFilter"]/option[@selected]/@value)'))->toBe((string)$latest->id);
    $this->get($url.'&wmi_year_id='.$this->year->id)->assertOk()->assertViewHas('registrations',fn($rows)=>$rows->total()===1);
    $this->get($url.'&wmi_year_id=')->assertOk()->assertViewHas('registrations',fn($rows)=>$rows->total()===1);
    $this->get(route('wmi-management.section','preliminary-round'))->assertOk()->assertViewHas('registrations',fn($rows)=>$rows->total()===0);
});

it('requires phone and Telegram numbers for both student sources',function(){
    foreach(['other','western'] as $source){
        $data=array_replace($this->data,['student_source'=>$source,'enrollment_id'=>$source==='western'?$this->enrollment->id:null,'phone_number'=>'','telegram_number'=>'']);
        $this->postJson(route('wmi-management.registrations.store'),$data)->assertUnprocessable()->assertJsonValidationErrors(['phone_number','telegram_number']);
    }
    expect(WmiRegistration::count())->toBe(0);
});

it('requires a document for Other School registration and accepts saved documents on edit',function(){
    unset($this->data['reference_documents']);
    $this->postJson(route('wmi-management.registrations.store'),$this->data)->assertUnprocessable()->assertJsonValidationErrors('reference_documents');
    $this->postJson(route('wmi-management.registrations.store'),$this->data+['reference_documents'=>[]])->assertUnprocessable()->assertJsonValidationErrors('reference_documents');
    expect(WmiRegistration::count())->toBe(0);
    $this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['student_source'=>'western','enrollment_id'=>$this->enrollment->id]))->assertCreated();
    expect(WmiRegistration::sole()->reference_documents)->toBeNull();
});

it('uploads private Other School reference documents and downloads them with permission',function(){
    unset($this->data['reference_documents']);
    \Illuminate\Support\Facades\Storage::fake('local');
    $pdf="%PDF-1.4\nStudent birth certificate\n%%EOF";
    $this->post(route('wmi-management.registrations.store'),$this->data+['school_type'=>'Private','reference_documents'=>[
        UploadedFile::fake()->image('student-id.jpg',640,480),UploadedFile::fake()->createWithContent('birth.pdf',$pdf),
    ]])->assertCreated();
    $record=WmiRegistration::sole();$documents=$record->reference_documents;
    expect($documents)->toHaveCount(2)->and($record->toArray())->not->toHaveKey('reference_documents');
    $image=\Illuminate\Support\Facades\Storage::disk('local')->get($documents[0]['path']);
    expect(getimagesizefromstring($image)['mime'])->toBe('image/webp')->and(strlen($image))->toBeLessThan(50000)
        ->and(\Illuminate\Support\Facades\Storage::disk('local')->get($documents[1]['path']))->toBe($pdf);
    $url=route('wmi-management.registrations.document',['registration'=>$record,'index'=>1]);
    $this->get($url)->assertOk()->assertDownload('reference-document-2.pdf');
    $this->get(route('wmi-management.registrations.document',['registration'=>$record,'index'=>99]))->assertNotFound();
    $this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'pre-registration']))->assertOk()
        ->assertSee('student-id.webp')->assertSee('Attached Documents')->assertDontSee($documents[0]['path']);
    $this->mock(\App\Support\WmiPermissions::class)->shouldReceive('check')->andReturn(false);
    $this->get($url)->assertForbidden();
});

it('keeps saved documents on edit and accepts replacement files through multipart updates',function(){
    unset($this->data['reference_documents']);
    \Illuminate\Support\Facades\Storage::fake('local');
    $this->post(route('wmi-management.registrations.store'),$this->data+['reference_documents'=>[UploadedFile::fake()->image('old.png')]])->assertCreated();
    $record=WmiRegistration::sole();$saved=$record->reference_documents;
    $this->putJson(route('wmi-management.registrations.update',$record),$this->data+['remark'=>'Keep documents'])->assertOk();
    expect($record->fresh()->reference_documents)->toBe($saved);
    $this->post(route('wmi-management.registrations.update',$record),$this->data+['_method'=>'PUT','reference_documents'=>[UploadedFile::fake()->image('new.png')]])->assertOk();
    expect($record->fresh()->reference_documents[0]['path'])->not->toBe($saved[0]['path']);
});

it('rejects a school type mismatch and invalid reference documents before storing anything',function(){
    unset($this->data['reference_documents']);
    \Illuminate\Support\Facades\Storage::fake('local');
    $this->postJson(route('wmi-management.registrations.store'),$this->data+['school_type'=>'Public','reference_documents'=>[UploadedFile::fake()->createWithContent('birth.pdf',"%PDF-1.4\nBirth certificate\n%%EOF")]])->assertUnprocessable()->assertJsonValidationErrors('wmi_school_id');
    foreach([
        [UploadedFile::fake()->create('bad.txt',1,'text/plain')],
        [UploadedFile::fake()->create('large.pdf',10241,'application/pdf')],
        array_map(fn()=>UploadedFile::fake()->image('id.png'),range(1,6)),
    ] as $files)$this->postJson(route('wmi-management.registrations.store'),$this->data+['reference_documents'=>$files])->assertUnprocessable();
    expect(WmiRegistration::count())->toBe(0)->and(\Illuminate\Support\Facades\Storage::disk('local')->allFiles())->toBe([]);
});

it('removes new uploaded files when saving a registration fails',function(){
    unset($this->data['reference_documents']);
    \Illuminate\Support\Facades\Storage::fake('local');
    DB::statement("CREATE TRIGGER reject_registration BEFORE INSERT ON wmi_registrations BEGIN SELECT RAISE(ABORT, 'test rollback'); END");
    $this->withoutExceptionHandling();
    expect(fn()=>$this->post(route('wmi-management.registrations.store'),$this->data+['reference_documents'=>[UploadedFile::fake()->image('id.png')]]))->toThrow(\Illuminate\Database\QueryException::class);
    expect(WmiRegistration::count())->toBe(0)->and(\Illuminate\Support\Facades\Storage::disk('local')->allFiles())->toBe([]);
});

it('allows grades from the DOB minimum through a higher school grade in staff registration',function(string $birth,string $school,string $contest){
    $this->year->update(['year'=>2027]);
    (require database_path('migrations/2026_12_14_000003_add_wmi_contest_grade_eligibility.php'))->up();
    $this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['date_of_birth'=>$birth,'current_grade'=>$school,'grade_contest'=>$contest]))->assertCreated();
    expect(WmiRegistration::sole()->grade_contest)->toBe($contest);
})->with([
    ['2017-10-15','5A','3'],['2017-10-15','5A','4'],['2017-10-15','5A','5'],
    ['2015-10-15','Grade 3','5'],
    ['2012-10-15','Grade 6','8'],['2012-10-15','Grade 7','8'],
    ['2012-10-15','Grade 10','8'],['2012-10-15','Grade 10','9'],['2012-10-15','Grade 10','10'],
    ['2020-09-01','K3-A','K'],['2021-06-03','K3B','K'],['2021-06-03','K1A','K'],['2021-06-03','K2C','K'],
]);

it('rejects staff contest grades outside the DOB and school-grade range and checks canonical WIS details',function(){
    $this->year->update(['year'=>2027]);
    (require database_path('migrations/2026_12_14_000003_add_wmi_contest_grade_eligibility.php'))->up();
    foreach(['2','6'] as $contest)$this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['date_of_birth'=>'2017-10-15','current_grade'=>'5A','grade_contest'=>$contest]))->assertUnprocessable()->assertJsonValidationErrors('grade_contest');
    foreach(['6','7'] as $contest)$this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['date_of_birth'=>'2012-10-15','current_grade'=>'Grade 6','grade_contest'=>$contest]))->assertUnprocessable()->assertJsonValidationErrors('grade_contest');
    $this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['student_source'=>'western','enrollment_id'=>$this->enrollment->id,'date_of_birth'=>'2017-10-15','current_grade'=>'Grade 3','grade_contest'=>'3']))->assertUnprocessable()->assertJsonValidationErrors('grade_contest');
    expect(WmiRegistration::count())->toBe(0);
});

it('registers a Western kindergarten student with the recommended K grade and compact K3B class',function(){
    $this->year->update(['year'=>2027]);
    (require database_path('migrations/2026_12_14_000003_add_wmi_contest_grade_eligibility.php'))->up();
    $this->student->update(['date_of_birth'=>'2021-06-03']);
    $this->grade->update(['grade'=>'Kindergarten 3']);$this->class->update(['class_name'=>'K3B']);
    $this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,[
        'student_source'=>'western','enrollment_id'=>$this->enrollment->id,'grade_contest'=>'K',
    ]))->assertCreated();
    expect(WmiRegistration::sole()->current_grade)->toBe('K3B')->and(WmiRegistration::sole()->grade_contest)->toBe('K');
});

it('requires other school students to be at least three years old on registration and update',function(){
    $this->travelTo(\Carbon\Carbon::parse('2026-12-07 12:00:00','Asia/Phnom_Penh'));
    $this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['date_of_birth'=>'2023-12-08']))
        ->assertUnprocessable()->assertJsonValidationErrors('date_of_birth')->assertJsonPath('errors.date_of_birth.0','The student must be at least 3 years old.');
    expect(WmiRegistration::count())->toBe(0);
    $this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['date_of_birth'=>'2023-12-07']))->assertCreated();
    $record=WmiRegistration::sole();
    $this->putJson(route('wmi-management.registrations.update',$record),array_replace($this->data,['date_of_birth'=>'2024-01-01']))
        ->assertUnprocessable()->assertJsonValidationErrors('date_of_birth');
    expect($record->fresh()->date_of_birth->format('Y-m-d'))->toBe('2023-12-07');
});

it('loads Western class names by academic year and campus and filters students by the chosen class',function(){
    $two=SchoolClass::create(['class_name'=>'2A']);$ten=SchoolClass::create(['class_name'=>'10A']);
    $otherYear=AcademicYear::create(['academic_year'=>'2026-2027','period_type'=>'regular']);
    foreach([[$two,$this->academicYear,$this->campus],[$ten,$this->academicYear,$this->otherCampus],[$two,$otherYear,$this->otherCampus]] as [$class,$year,$campus]){
        StudentEnrollment::create(['student_id'=>$this->student->id,'academic_year_id'=>$year->id,'campus_id'=>$campus->id,'grade_id'=>$this->grade->id,'class_id'=>$class->id]);
    }
    $scope=['academic_year_id'=>$this->academicYear->id,'options'=>'classes'];
    $this->getJson(route('wmi-management.registrations.enrollments',$scope))->assertOk()->assertJsonCount(3,'classes')
        ->assertJsonPath('classes.0.class_name','2A')->assertJsonPath('classes.1.class_name','5A')->assertJsonPath('classes.2.class_name','10A');
    $this->getJson(route('wmi-management.registrations.enrollments',[...$scope,'campus_id'=>$this->campus->id]))->assertOk()->assertJsonCount(2,'classes');
    $this->getJson(route('wmi-management.registrations.enrollments',[...$scope,'academic_year_id'=>$otherYear->id,'campus_id'=>$this->campus->id]))->assertOk()->assertJsonCount(0,'classes');
    $this->getJson(route('wmi-management.registrations.enrollments',['academic_year_id'=>$this->academicYear->id,'campus_id'=>$this->campus->id,'class_id'=>$this->class->id]))->assertOk()
        ->assertJsonCount(1,'data')->assertJsonPath('data.0.current_grade','5A');
    $this->getJson(route('wmi-management.registrations.enrollments',['academic_year_id'=>$this->academicYear->id,'campus_id'=>$this->campus->id,'class_id'=>$ten->id]))->assertOk()->assertJsonCount(0,'data');
});

it('combines grade with letter only class names and distinguishes shared class letters',function(){
    $class=SchoolClass::create(['class_name'=>'A']);
    $grades=collect(['K3','K2','1','2','3'])->map(fn($label)=>Grade::create(['grade'=>$label]));
    foreach($grades as $grade)StudentEnrollment::create(['student_id'=>$this->student->id,'academic_year_id'=>$this->academicYear->id,'campus_id'=>$this->campus->id,'grade_id'=>$grade->id,'class_id'=>$class->id]);
    $scope=['academic_year_id'=>$this->academicYear->id,'campus_id'=>$this->campus->id];
    $response=$this->getJson(route('wmi-management.registrations.enrollments',[...$scope,'options'=>'classes']))->assertOk();
    expect(collect($response->json('classes'))->pluck('class_name')->all())->toBe(['1A','2A','3A','5A','K2-A','K3-A']);
    $grade=$grades->first();
    $this->getJson(route('wmi-management.registrations.enrollments',[...$scope,'class_id'=>$class->id,'grade_id'=>$grade->id]))
        ->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.current_grade','K3-A');
    expect(collect($response->json('classes'))->firstWhere('class_name','K3-A')['value'])->toBe($grade->id.':'.$class->id);
});

it('sorts Western student choices by name A to Z before limiting search results',function(){
    $names=['SORT ZOE',...array_map(fn($n)=>'SORT MIDDLE '.str_pad($n,2,'0',STR_PAD_LEFT),range(1,25)),'SORT BOB','SORT alice'];
    foreach($names as $i=>$name){
        $student=Student::create(['student_id'=>'SORT'.$i,'full_name_en'=>$name,'gender'=>'M','date_of_birth'=>'2015-01-01']);
        StudentEnrollment::create(['student_id'=>$student->id,'academic_year_id'=>$this->academicYear->id,'campus_id'=>$this->campus->id,'grade_id'=>$this->grade->id,'class_id'=>$this->class->id]);
    }
    $response=$this->getJson(route('wmi-management.registrations.enrollments',['academic_year_id'=>$this->academicYear->id,'campus_id'=>$this->campus->id,'q'=>'SORT']))
        ->assertOk()->assertJsonCount(25,'data')->assertJsonPath('data.0.student_name','SORT alice')->assertJsonPath('data.1.student_name','SORT BOB');
    expect(collect($response->json('data'))->pluck('student_name')->all())->not->toContain('SORT ZOE');
});

it('locks registered campus to the user campus despite submitted campus or Online overrides',function(){
    DB::table('access_user_campuses')->insert([
        ['user_id'=>1,'campus_id'=>$this->campus->id,'is_primary'=>true],
        ['user_id'=>1,'campus_id'=>$this->otherCampus->id,'is_primary'=>false],
    ]);
    $url=route('wmi-management.section',['section'=>'preliminary-round','tab'=>'pre-registration']);
    $this->get($url)->assertOk()->assertViewHas('registrationDefaultCampusId',$this->campus->id);
    auth()->user()->active_campus_id=$this->otherCampus->id;
    $this->get($url)->assertOk()->assertViewHas('registrationDefaultCampusId',$this->campus->id);
    $unassigned=SchoolInfo::create(['campus_name_en'=>'BCH','status'=>true]);
    auth()->user()->active_campus_id=$unassigned->id;
    $this->get($url)->assertOk()->assertViewHas('registrationDefaultCampusId',$this->campus->id);
    $this->postJson(route('wmi-management.registrations.store'),$this->data)->assertCreated();
    $record=WmiRegistration::sole();
    expect($record->campus_registered)->toBe('STD')->and($record->registrar_campus_id)->toBe($this->campus->id);
    $this->putJson(route('wmi-management.registrations.update',$record),[...$this->data,'registration_channel'=>'campus','registrar_campus_id'=>$this->otherCampus->id])->assertOk();
    expect($record->fresh()->campus_registered)->toBe('STD')->and($record->fresh()->registrar_campus_id)->toBe($this->campus->id);
    // A submitted BKK campus cannot override the user's assigned STD campus.
    $this->postJson(route('wmi-management.registrations.store'),[...$this->data,
        'student_source'=>'western','enrollment_id'=>$this->enrollment->id,
        'registration_channel'=>'campus','registrar_campus_id'=>$this->otherCampus->id,
        'campus_study'=>'BKK',
    ])->assertCreated();
    $western=WmiRegistration::where('student_source','western')->sole();
    expect($western->campus_registered)->toBe('STD')->and($western->registrar_campus_id)->toBe($this->campus->id)
        ->and($western->campus_study)->toBe('STD')->and($western->registered_by)->toBe(1);
});

function wmiHistoryCsv(array $rows): UploadedFile
{
    $handle=fopen('php://temp','w+');fwrite($handle,"\xEF\xBB\xBF");
    fputcsv($handle,\App\Support\WmiStudentCsv::HEADERS,',','"','');
    foreach($rows as $row)fputcsv($handle,array_map(fn($key)=>$row[$key]??'',\App\Support\WmiStudentCsv::HEADERS),',','"','');
    rewind($handle);$bytes=stream_get_contents($handle);fclose($handle);
    return UploadedFile::fake()->createWithContent('history.csv',$bytes);
}

function wmiHistoryRow(array $changes=[]): array
{
    return array_replace(['registration_reference'=>'OLD-0001','wmi_year'=>'2026','student_source'=>'western','student_id'=>'001234','student_name'=>'HISTORICAL NAME','gender'=>'F','date_of_birth'=>'2015-01-02','current_grade'=>'3A','grade_contest'=>'3','campus_study'=>'OLD CAMPUS','campus_registered'=>'Online','exam_center'=>'Stadium','wmi_id_number'=>'000001','phone_number'=>'012345678','registered_at'=>'2025-10-03 08:30:00'],$changes);
}

it('downloads two importable sample records and imports history without changing current enrollment',function(){
    $template=$this->get(route('wmi-management.students.template',['wmi_year_id'=>$this->year->id]))->assertOk()->streamedContent();
    $lines=array_map(fn($line)=>str_getcsv($line,',','"',''),explode("\n",trim($template)));
    expect($lines)->toHaveCount(3)->and($lines[1][1])->toBe('2026')->and($lines[1][12])->toBe('WESTERN INTERNATIONAL SCHOOL');
    $headers=$lines[0];$headers[0]=ltrim($headers[0],"\xEF\xBB\xBF");
    foreach(array_slice($lines,1) as $sample){
        $columns=array_combine($headers,$sample);
        expect($columns['registered_by'])->toBe('Registrar')->and($columns['registered_at'])->toMatch('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/');
    }
    $this->postJson(route('wmi-management.students.import'),['wmi_year_id'=>$this->year->id,'file'=>UploadedFile::fake()->createWithContent('sample.csv',$template)])->assertOk()->assertJsonPath('imported',2);
    expect(WmiRegistration::count())->toBe(2)->and(StudentEnrollment::count())->toBe(1);
    WmiRegistration::query()->delete();
    $before=$this->enrollment->getAttributes();
    $this->postJson(route('wmi-management.students.import'),['wmi_year_id'=>$this->year->id,'file'=>wmiHistoryCsv([wmiHistoryRow()])])->assertOk()->assertJsonPath('imported',1);
    $record=WmiRegistration::sole();
    expect($record->student_name)->toBe('HISTORICAL NAME')->and($record->current_grade)->toBe('3A')
        ->and($record->enrollment_id)->toBeNull()->and($record->student_code)->toBe('001234')
        ->and($record->wmi_id_number)->toBe('000001')->and($record->phone_number)->toBe('012345678')
        ->and($record->created_at->format('Y-m-d H:i:s'))->toBe('2025-10-03 08:30:00')
        ->and($this->enrollment->fresh()->getAttributes())->toEqual($before)->and($this->student->fresh()->full_name_en)->toBe('WESTERN STUDENT');
    $this->postJson(route('wmi-management.students.import'),['wmi_year_id'=>$this->year->id,'file'=>wmiHistoryCsv([wmiHistoryRow()])])->assertOk()->assertJsonPath('skipped',1)->assertJsonPath('imported',0);
    $export=$this->get(route('wmi-management.students.export',['wmi_year_id'=>$this->year->id]))->assertOk()->streamedContent();
    $this->postJson(route('wmi-management.students.import'),['wmi_year_id'=>$this->year->id,'file'=>UploadedFile::fake()->createWithContent('export.csv',$export)])->assertOk()->assertJsonPath('skipped',1);
    expect(WmiRegistration::count())->toBe(1);
});

it('validates all historical CSV rows before saving',function($changes){
    $row=wmiHistoryRow(['registration_reference'=>'OLD-0002','student_id'=>'002222','wmi_id_number'=>'000002']);
    $this->postJson(route('wmi-management.students.import'),['wmi_year_id'=>$this->year->id,'file'=>wmiHistoryCsv([wmiHistoryRow(),array_replace($row,$changes)])])->assertUnprocessable()->assertJsonValidationErrors('file');
    expect(WmiRegistration::count())->toBe(0);
})->with([
    'wrong year'=>[['wmi_year'=>'2025']],
    'unknown center'=>[['exam_center'=>'Missing Center']],
    'unknown school'=>[['student_source'=>'other','school_name'=>'Missing School']],
    'unknown campus'=>[['campus_registered'=>'Missing Campus']],
    'invalid grade'=>[['grade_contest'=>'13']],
    'invalid date'=>[['date_of_birth'=>'2015-02-30']],
    'duplicate reference'=>[['registration_reference'=>'OLD-0001']],
    'duplicate student'=>[['student_id'=>'001234']],
    'duplicate committee ID'=>[['wmi_id_number'=>'000001']],
    'partial seat'=>[['room_no'=>'1']],
]);

it('protects existing registrations and occupied seats during history import',function(){
    $row=wmiHistoryRow(['room_no'=>'1','seat_no'=>'1']);
    $this->postJson(route('wmi-management.students.import'),['wmi_year_id'=>$this->year->id,'file'=>wmiHistoryCsv([$row])])->assertOk();
    foreach([
        array_replace($row,['student_name'=>'Changed Name']),
        array_replace($row,['registration_reference'=>'OLD-2','student_id'=>'002222','wmi_id_number'=>'000002']),
    ] as $conflict)$this->postJson(route('wmi-management.students.import'),['wmi_year_id'=>$this->year->id,'file'=>wmiHistoryCsv([$conflict])])->assertUnprocessable();
    expect(WmiRegistration::count())->toBe(1)->and(WmiRegistration::sole()->student_name)->toBe('HISTORICAL NAME');
});

it('exports safe CSV text and applies student export filters',function(){
    DB::table('users')->insert(['id'=>1,'name'=>'WMI Registrar']);
    $this->postJson(route('wmi-management.students.import'),['wmi_year_id'=>$this->year->id,'file'=>wmiHistoryCsv([wmiHistoryRow(['student_name'=>'=unsafe','phone_number'=>'+85512345678'])])])->assertOk();
    $csv=$this->get(route('wmi-management.students.export',['wmi_year_id'=>$this->year->id]))->assertOk()->streamedContent();
    expect($csv)->toContain("'=unsafe","'+85512345678");
    $lines=array_map(fn($line)=>str_getcsv($line,',','"',''),explode("\n",trim($csv)));
    $lines[0][0]=ltrim($lines[0][0],"\xEF\xBB\xBF");$row=array_combine($lines[0],$lines[1]);
    expect($row['registered_by'])->toBe('WMI Registrar')->and($row['registered_at'])->toBe('2025-10-03 08:30:00')
        ->and($row['school_name'])->toBe('WESTERN INTERNATIONAL SCHOOL');
    $candidate=$this->get(route('wmi-management.registrations.export'))->assertOk()->streamedContent();
    expect($candidate)->toContain('registered_by','registered_at','WMI Registrar','2025-10-03 08:30:00');
    $this->postJson(route('wmi-management.students.import'),['wmi_year_id'=>$this->year->id,'file'=>UploadedFile::fake()->createWithContent('roundtrip.csv',$csv)])->assertOk()->assertJsonPath('skipped',1);
    $empty=$this->get(route('wmi-management.students.export',['q'=>'No Such Student']))->assertOk()->streamedContent();
    expect(count(explode("\n",trim($empty))))->toBe(1);
    $this->get(route('wmi-management.section','import-export'))->assertOk()->assertSee('CSV Template (2 Samples)')->assertSee('wmiStudentImportModal')->assertSee('action="/wmi-management/students/import"',false);
});

it('rejects malformed history CSV files without importing partial records',function($content){
    $this->postJson(route('wmi-management.students.import'),['wmi_year_id'=>$this->year->id,'file'=>UploadedFile::fake()->createWithContent('bad.csv',$content)])->assertUnprocessable()->assertJsonValidationErrors('file');
    expect(WmiRegistration::count())->toBe(0);
})->with([
    'empty'=>[''],
    'missing headings'=>["student_name\nDARA\n"],
    'headers only'=>[implode(',',\App\Support\WmiStudentCsv::HEADERS)."\n"],
    'extra cells'=>[implode(',',\App\Support\WmiStudentCsv::HEADERS)."\n".str_repeat('value,',count(\App\Support\WmiStudentCsv::HEADERS))."extra\n"],
]);

it('uses authoritative enrollment details for Western students and prevents repeat registration',function () {
    $western=array_replace($this->data,['student_source'=>'western','enrollment_id'=>$this->enrollment->id,'student_name'=>'Spoofed','campus_study'=>'Wrong','gender'=>'M']);
    $this->postJson(route('wmi-management.registrations.store'),$western)->assertCreated();$record=WmiRegistration::sole();
    expect($record->student_name)->toBe('WESTERN STUDENT')->and($record->student_code)->toBe('001234')->and($record->gender)->toBe('F')
        ->and($record->campus_study)->toBe('STD')->and($record->current_grade)->toBe('5A')->and($record->wmi_school_id)->toBeNull();
    $this->postJson(route('wmi-management.registrations.store'),$western)->assertUnprocessable();
    $this->getJson(route('wmi-management.registrations.enrollments',['q'=>'0012','academic_year_id'=>$this->academicYear->id]))->assertOk()->assertJsonPath('data.0.enrollment_id',$this->enrollment->id);
    $this->getJson(route('wmi-management.registrations.enrollments',['academic_year_id'=>$this->academicYear->id,'campus_id'=>$this->campus->id,'grade_id'=>$this->grade->id]))->assertOk()->assertJsonCount(1,'data');
    $this->getJson(route('wmi-management.registrations.enrollments',['academic_year_id'=>$this->academicYear->id,'campus_id'=>$this->otherCampus->id]))->assertOk()->assertJsonCount(0,'data');
    $otherGrade=Grade::create(['grade'=>'Grade 6']);
    $this->getJson(route('wmi-management.registrations.enrollments',['academic_year_id'=>$this->academicYear->id,'grade_id'=>$otherGrade->id]))->assertOk()->assertJsonCount(0,'data');
    expect($this->enrollment->fresh()->campus_id)->toBe($this->campus->id);
});

it('validates center year contest grade required details and seat collisions',function () {
    foreach([['grade_contest'=>'13'],['student_name'=>''],['student_source'=>'western','enrollment_id'=>null],['room_no'=>1],['wmi_exam_center_id'=>999]] as $invalid)
        $this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,$invalid))->assertUnprocessable();
    $this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['room_no'=>1,'seat_no'=>2]))->assertCreated();
    $this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['student_name'=>'ANOTHER','room_no'=>1,'seat_no'=>2]))->assertUnprocessable();
    $otherYear=WmiYear::create(['year'=>2025]);
    $this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['wmi_year_id'=>$otherYear->id]))->assertUnprocessable();
});

it('exports a permanent reference and imports committee IDs with leading zeros without modifying other fields',function () {
    $this->postJson(route('wmi-management.registrations.store'),$this->data)->assertCreated();$record=WmiRegistration::sole();
    $export=$this->get(route('wmi-management.registrations.export'));$export->assertOk();
    expect($export->streamedContent())->toContain('registration_reference','wmi_id_number',$record->reference,'OTHER STUDENT');
    $file=UploadedFile::fake()->createWithContent('ids.csv',"registration_reference,wmi_id_number\n{$record->reference},00WMI0260001\n");
    $this->postJson(route('wmi-management.registrations.import-ids'),['wmi_year_id'=>$this->year->id,'file'=>$file])->assertOk();
    expect($record->fresh()->wmi_id_number)->toBe('00WMI0260001')->and($record->fresh()->student_name)->toBe('OTHER STUDENT');
    $file=UploadedFile::fake()->createWithContent('ids.csv',"registration_reference,wmi_id_number\n{$record->reference},DIFFERENT\n");
    $this->postJson(route('wmi-management.registrations.import-ids'),['wmi_year_id'=>$this->year->id,'file'=>$file])->assertUnprocessable();
    expect($record->fresh()->wmi_id_number)->toBe('00WMI0260001');
});

it('rolls back ID imports with duplicate IDs or mismatched registration references',function () {
    foreach(['A','B'] as $name)$this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['student_name'=>$name]))->assertCreated();
    [$a,$b]=WmiRegistration::orderBy('id')->get()->all();
    foreach(["{$a->reference},SAME\n{$b->reference},SAME", "{$a->reference},VALID\nUNKNOWN,BAD"] as $rows){
        $file=UploadedFile::fake()->createWithContent('ids.csv',"registration_reference,wmi_id_number\n$rows\n");
        $this->postJson(route('wmi-management.registrations.import-ids'),['wmi_year_id'=>$this->year->id,'file'=>$file])->assertUnprocessable();
        expect(WmiRegistration::whereNotNull('wmi_id_number')->count())->toBe(0);
    }
});

it('reads XLSX committee ID cells as text',function () {
    $path=tempnam(sys_get_temp_dir(),'wmi');$zip=new ZipArchive();$zip->open($path,ZipArchive::OVERWRITE);
    $zip->addFromString('xl/workbook.xml','<workbook xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="IDs" r:id="s1"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels','<Relationships><Relationship Id="s1" Target="worksheets/sheet1.xml"/></Relationships>');
    $zip->addFromString('xl/worksheets/sheet1.xml','<worksheet><sheetData><row><c r="A1" t="inlineStr"><is><t>registration_reference</t></is></c><c r="B1" t="inlineStr"><is><t>wmi_id_number</t></is></c></row><row><c r="A2" t="inlineStr"><is><t>REF-1</t></is></c><c r="B2" t="inlineStr"><is><t>00012</t></is></c></row></sheetData></worksheet>');$zip->close();
    try {expect((new \App\Support\WmiIdSpreadsheet)->read($path,'xlsx')[0]['wmi_id_number'])->toBe('00012');} finally {unlink($path);}
});

it('assigns unseated candidates deterministically while preserving existing room and seat assignments',function () {
    foreach(['ZED','AMY','BOB'] as $name)$this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['student_name'=>$name]))->assertCreated();
    WmiRegistration::where('student_name','ZED')->update(['room_no'=>3,'seat_no'=>10]);
    $this->postJson(route('wmi-management.registrations.allocate'),['wmi_exam_center_id'=>$this->center->id,'capacity'=>1])->assertOk();
    expect(WmiRegistration::where('student_name','ZED')->first()->room_no)->toBe(3)
        ->and(WmiRegistration::where('student_name','AMY')->first()->room_no)->toBe(4)
        ->and(WmiRegistration::where('student_name','BOB')->first()->room_no)->toBe(5);
    $this->postJson(route('wmi-management.registrations.allocate'),['wmi_exam_center_id'=>$this->center->id,'capacity'=>25])->assertOk();
    expect(WmiRegistration::where('student_name','BOB')->first()->room_no)->toBe(5);
});

it('filters candidates and requires authentication for registration and import',function () {
    $this->postJson(route('wmi-management.registrations.store'),$this->data)->assertCreated();
    $filtered=$this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'candidates','q'=>'NO MATCH']))->assertOk();
    expect($filtered->viewData('registrations')->total())->toBe(0);
    $this->get(route('wmi-management.section',['section'=>'import-export']))->assertOk()->assertSee('Export Candidates')->assertSee('wmiIdImportModal')->assertDontSee('id="wmiSeatModal"',false);
    $this->get(route('wmi-management.section',['section'=>'settings','tab'=>'room-seats']))->assertOk()->assertSee('wmiSeatModal')->assertDontSee('id="wmiIdImportModal"',false);
    auth()->logout();$this->postJson(route('wmi-management.registrations.store'),$this->data)->assertUnauthorized();
    $this->postJson(route('wmi-management.registrations.allocate'),['wmi_exam_center_id'=>$this->center->id,'capacity'=>25])->assertUnauthorized();
});

it('sorts the candidate list numerically by room then seat with unassigned candidates last',function(){
    foreach([['ALPHA',10,1],['BRAVO',2,10],['CHARLIE',2,2],['DELTA',1,10],['ECHO',null,null]] as [$name,$room,$seat]){
        WmiRegistration::create(['reference'=>'ORDER-'.$name,'wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,
            'student_source'=>'other','wmi_school_id'=>$this->school->id,'student_name'=>$name,'gender'=>'F','current_grade'=>'5',
            'grade_contest'=>'5','campus_study'=>'Other','campus_registered'=>'Online','room_no'=>$room,'seat_no'=>$seat]);
    }
    $scope=['section'=>'preliminary-round','wmi_year_id'=>$this->year->id];
    $candidates=$this->get(route('wmi-management.section',[...$scope,'tab'=>'candidates']))->assertOk();
    expect($candidates->viewData('registrations')->pluck('student_name')->all())->toBe(['DELTA','CHARLIE','BRAVO','ALPHA','ECHO']);
    $preregistration=$this->get(route('wmi-management.section',[...$scope,'tab'=>'pre-registration']))->assertOk();
    expect($preregistration->viewData('registrations')->pluck('student_name')->all())->toBe(['ALPHA','BRAVO','CHARLIE','DELTA','ECHO']);
});

it('displays the candidate table only after a WMI year is selected',function(){
    $this->postJson(route('wmi-management.registrations.store'),$this->data)->assertCreated();
    $base=['section'=>'preliminary-round','tab'=>'candidates'];
    $initial=$this->get(route('wmi-management.section',$base))->assertOk()->assertSee('Select a WMI Year in the filters above')->assertDontSee('data-wmi-registration-edit',false)->assertDontSee('wmi-registration-table-wrap',false);
    expect((int)$initial->viewData('registrationSummary')->total)->toBe(0);
    expect($initial->viewData('candidateMetrics'))->toBe(['locations'=>['Phnom Penh'=>0,'Sihanouk Ville'=>0],'schools'=>0,'private'=>0,'public'=>0]);
    expect($initial->viewData('candidateRoomMetrics'))->toBe(['total'=>0,'locations'=>['Phnom Penh'=>0,'Sihanouk Ville'=>0]]);
    $view=$this->get(route('wmi-management.section',[...$base,'wmi_year_id'=>$this->year->id]))->assertOk()->assertSee('OTHER STUDENT')->assertSee('data-wmi-registration-edit',false)->assertDontSee('Select a WMI Year in the filters above');
    if(getenv('WMI_CANDIDATE_LAYOUT_QA'))file_put_contents(storage_path('app/private/wmi-seat-check/candidate-list.html'),$view->getContent());
});

it('counts candidates by exam location and distinct participating schools by type across all filtered pages',function(){
    $coast=WmiExamCenter::create(['wmi_year_id'=>$this->year->id,'name'=>'Coastal Center','name_key'=>'coast','location'=>'Sihanoukville']);
    $public=WmiSchool::create(['name_en'=>'Public School','name_key'=>'public school','school_type'=>'Public']);
    $western=WmiSchool::create(['name_en'=>'Western International School','name_key'=>'western','school_type'=>'Private']);
    $make=function($reference,$center,$source,$school){return WmiRegistration::create(['reference'=>$reference,'wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$center->id,'student_source'=>$source,'wmi_school_id'=>$school?->id,'student_name'=>$reference,'current_grade'=>'5','grade_contest'=>'5','gender'=>'M','campus_study'=>'STD','campus_registered'=>'Online']);};
    for($i=0;$i<16;$i++)$make('METRIC-'.$i,$this->center,'western',null);
    $make('METRIC-PUBLIC',$coast,'other',$public);$make('METRIC-PRIVATE',$coast,'other',$this->school);$make('METRIC-WESTERN',$coast,'other',$western);
    $scope=['section'=>'preliminary-round','tab'=>'candidates','wmi_year_id'=>$this->year->id];
    $result=$this->get(route('wmi-management.section',$scope))->assertOk()->assertSee('Total Candidate')->assertSee('Total Schools')->assertSee('Sihanouk Ville');
    expect((int)$result->viewData('registrationSummary')->total)->toBe(19);
    expect($result->viewData('candidateMetrics'))->toBe(['locations'=>['Phnom Penh'=>16,'Sihanouk Ville'=>3],'schools'=>3,'private'=>2,'public'=>1]);
    $filtered=$this->get(route('wmi-management.section',[...$scope,'wmi_exam_center_id'=>$this->center->id]))->assertOk();
    expect($filtered->viewData('candidateMetrics'))->toBe(['locations'=>['Phnom Penh'=>16,'Sihanouk Ville'=>0],'schools'=>1,'private'=>1,'public'=>0]);
    $empty=$this->get(route('wmi-management.section',[...$scope,'q'=>'NONE-MATCH']))->assertOk();
    expect($empty->viewData('candidateMetrics'))->toBe(['locations'=>['Phnom Penh'=>0,'Sihanouk Ville'=>0],'schools'=>0,'private'=>0,'public'=>0]);
});

it('counts assigned exam rooms once per center and year while following candidate filters',function(){
    $coast=WmiExamCenter::create(['wmi_year_id'=>$this->year->id,'name'=>'Coast','name_key'=>'coast','location'=>'Sihanouk Ville']);
    $next=WmiYear::create(['year'=>2027]);$nextCenter=WmiExamCenter::create(['wmi_year_id'=>$next->id,'name'=>'Next Center','name_key'=>'next','location'=>'Phnom Penh']);
    foreach([[$this->center,1],[$this->center,1],[$this->center,2],[$this->center,null],[$coast,1],[$coast,2],[$nextCenter,1]] as $i=>[$center,$room]){
        WmiRegistration::create(['reference'=>'ROOM-METRIC-'.$i,'wmi_year_id'=>$center->wmi_year_id,'wmi_exam_center_id'=>$center->id,'student_source'=>'other','student_name'=>'ROOM CANDIDATE '.$i,'current_grade'=>'5','grade_contest'=>'5','gender'=>'F','campus_study'=>'STD','campus_registered'=>'Online','room_no'=>$room,'seat_no'=>$room?$i+1:null]);
    }
    $scope=['section'=>'preliminary-round','tab'=>'candidates'];
    $all=$this->get(route('wmi-management.section',$scope))->assertOk()->assertSee('Exam Rooms');
    expect($all->viewData('candidateRoomMetrics'))->toBe(['total'=>0,'locations'=>['Phnom Penh'=>0,'Sihanouk Ville'=>0]]);
    $year=$this->get(route('wmi-management.section',[...$scope,'wmi_year_id'=>$this->year->id]))->assertOk();
    expect($year->viewData('candidateRoomMetrics'))->toBe(['total'=>4,'locations'=>['Phnom Penh'=>2,'Sihanouk Ville'=>2]]);
    $room=$this->get(route('wmi-management.section',[...$scope,'wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,'room_no'=>1]))->assertOk();
    expect($room->viewData('candidateRoomMetrics'))->toBe(['total'=>1,'locations'=>['Phnom Penh'=>1,'Sihanouk Ville'=>0]]);
    $empty=$this->get(route('wmi-management.section',[...$scope,'q'=>'NO MATCH']))->assertOk();
    expect($empty->viewData('candidateRoomMetrics'))->toBe(['total'=>0,'locations'=>['Phnom Penh'=>0,'Sihanouk Ville'=>0]]);
});

it('provides six searchable candidate filters with dependent options and matching report results',function(){
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->andReturn(null);
    $second=WmiExamCenter::create(['wmi_year_id'=>$this->year->id,'name'=>'Province','name_key'=>'province','location'=>'Province']);
    $next=WmiYear::create(['year'=>2027]);$nextCenter=WmiExamCenter::create(['wmi_year_id'=>$next->id,'name'=>'Next Center','name_key'=>'next','location'=>'Province']);
    $make=function($name,$center,$room,$seat,$campus='STD'){
        return WmiRegistration::create(['reference'=>'FILTER-'.str_replace(' ','-',$name),'wmi_year_id'=>$center->wmi_year_id,'wmi_exam_center_id'=>$center->id,
            'student_source'=>'other','student_name'=>$name,'current_grade'=>'5','grade_contest'=>'5','gender'=>'F','campus_study'=>$campus,'campus_registered'=>'Online','room_no'=>$room,'seat_no'=>$seat]);
    };
    $alpha=$make('ALPHA STUDENT',$this->center,1,1);$zulu=$make('ZULU STUDENT',$this->center,1,2,'BKK');
    $make('ROOM TWO STUDENT',$this->center,2,10);$make('OTHER CENTER STUDENT',$second,3,3);$make('NEXT YEAR STUDENT',$nextCenter,4,4);
    for($i=1;$i<=16;$i++)$make(sprintf('EXTRA %02d',$i),$this->center,10,$i);
    $scope=['section'=>'preliminary-round','tab'=>'candidates','wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id];
    $response=$this->get(route('wmi-management.section',$scope))->assertOk();
    expect($response->viewData('registrations')->total())->toBe(19)->and($response->viewData('candidateStudents'))->toHaveCount(19);
    expect($response->viewData('candidateRooms')->map(fn($n)=>(int)$n)->all())->toBe([1,2,10]);
    expect($response->viewData('candidateCenters')->modelKeys())->toBe([$second->id,$this->center->id]);
    $dom=new DOMDocument;@$dom->loadHTML($response->getContent());$xp=new DOMXPath($dom);
    $selects=$xp->query('//form[@data-candidate-filters]//select[@data-registration-filter]');$names=[];foreach($selects as $select)$names[]=$select->getAttribute('name');
    expect($names)->toBe(['wmi_year_id','wmi_exam_center_id','room_no','seat_no','candidate_id','campus_study']);
    $room=$this->get(route('wmi-management.section',[...$scope,'room_no'=>1]))->assertOk();
    expect($room->viewData('candidateSeats')->map(fn($n)=>(int)$n)->all())->toBe([1,2]);
    expect($room->viewData('candidateStudents')->pluck('student_name')->all())->toBe(['ALPHA STUDENT','ZULU STUDENT']);
    $selected=[...$scope,'room_no'=>1,'seat_no'=>2,'candidate_id'=>$zulu->id,'campus_study'=>'BKK'];
    $result=$this->get(route('wmi-management.section',$selected))->assertOk()->assertSee('seat_no=2',false);
    expect($result->viewData('registrations')->pluck('id')->all())->toBe([$zulu->id])->and((int)$result->viewData('registrationSummary')->total)->toBe(1);
    expect($result->viewData('candidateCampuses')->all())->toBe(['BKK']);
    unset($selected['section'],$selected['tab']);
    $this->get(route('wmi-management.candidate-reports',['format'=>'print','report'=>'candidates',...$selected]))->assertOk()->assertSee('ZULU STUDENT')->assertDontSee('ALPHA STUDENT')->assertDontSee('NEXT YEAR STUDENT');
    $this->get(route('wmi-management.section',[...$scope,'room_no'=>1,'seat_no'=>2,'campus_study'=>'STD']))->assertOk()->assertViewHas('registrations',fn($rows)=>$rows->total()===0);
    $this->getJson(route('wmi-management.section',[...$scope,'seat_no'=>'invalid']))->assertUnprocessable();
});

it('places all export choices under each candidates header button and keeps registration on pre registration',function(){
    $response=$this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'candidates','room_no'=>1,'seat_no'=>2,'campus_study'=>'STD']))->assertOk()->assertDontSee('data-wmi-registration-new',false)->assertDontSee('data-wmi-report-form',false);
    $dom=new DOMDocument;@$dom->loadHTML($response->getContent());$xp=new DOMXPath($dom);
    expect($xp->query('//section[contains(@class,"wmi-registration-list")]/div[contains(@class,"card-header")]//button[@data-bs-toggle="dropdown"]')->length)->toBe(3);
    foreach(['print','excel','pdf'] as $format){
        $links=$xp->query('//div[@aria-labelledby="wmiCandidateExport-'.$format.'"]/a');expect($links->length)->toBe(count(\App\Support\WmiCandidateReport::TYPES));$reports=[];
        foreach($links as $link){$url=parse_url($link->getAttribute('href'));parse_str($url['query'],$params);expect($url['path'])->toEndWith('/candidate-reports/'.$format);expect($params['room_no'])->toBe('1')->and($params['seat_no'])->toBe('2')->and($params['campus_study'])->toBe('STD');$reports[]=$params['report'];}
        expect($reports)->toBe(array_keys(\App\Support\WmiCandidateReport::TYPES));
    }
    $response->assertSee('Cover Exam Envelop');
    $this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'pre-registration']))->assertOk()->assertSee('data-wmi-registration-new',false)->assertDontSee('wmiCandidateExport-print');
});

it('applies registration filters together and updates the summary above the candidate list',function () {
    DB::table('users')->insert(['id'=>1,'name'=>'Registration Staff']);
    $this->actingAs(User::findOrFail(1));
    $this->postJson(route('wmi-management.registrations.store'),$this->data)->assertCreated();
    $selected=WmiRegistration::sole();
    $this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['student_name'=>'CAMPUS CANDIDATE','grade_contest'=>'6','registration_channel'=>'campus','registrar_campus_id'=>$this->otherCampus->id]))->assertCreated();
    $query=['section'=>'preliminary-round','tab'=>'pre-registration','wmi_year_id'=>$this->year->id,'campus_study'=>'Other','campus_registered'=>'Online','grade_contest'=>'5','q'=>'OTHER','registered_by'=>1,'registered_date'=>$selected->created_at->format('Y-m-d')];
    $this->get(route('wmi-management.section',$query))->assertOk()->assertSee('Datas Filter')->assertSee('data-wmi-filter-toggle',false)
        ->assertSee('Registered Date')->assertSee('Registration Staff')->assertSee('OTHER STUDENT')->assertDontSee('CAMPUS CANDIDATE')
        ->assertDontSee('class="card wmi-heading mb-3"',false)
        ->assertViewHas('registrations',fn($rows)=>$rows->total()===1)->assertViewHas('registrationSummary',fn($summary)=>(int)$summary->total===1);
    $this->get(route('wmi-management.section',array_replace($query,['registered_date'=>'2001-01-01'])))->assertOk()->assertViewHas('registrations',fn($rows)=>$rows->total()===0);
    $this->getJson(route('wmi-management.section',array_replace($query,['registered_date'=>'invalid'])))->assertUnprocessable();
});

it('renders the grouped registration list and deletes a registration without deleting its student or enrollment',function () {
    DB::table('users')->insert(['id'=>1,'name'=>'Registration Staff']);$this->actingAs(User::findOrFail(1));
    $this->postJson(route('wmi-management.registrations.store'),array_replace($this->data,['phone_number'=>'012345678','telegram_number'=>'098765432','email_address'=>'parent@example.com']))->assertCreated();
    $record=WmiRegistration::sole();
    $view=$this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'pre-registration']))->assertOk()
        ->assertSee('Student Name')->assertSee('Contact Info')->assertSee('Study Information')->assertSee('Registration Staff')
        ->assertSee('012345678')->assertSee('098765432')->assertSee('parent@example.com')->assertSee($record->created_at->format('d-M-Y'))
        ->assertSee('ti-brand-telegram',false)->assertSee('data-wmi-registration-delete',false)->assertSee('Registered Date:');
    if(getenv('WMI_PREREG_LAYOUT_QA'))file_put_contents(storage_path('app/private/wmi-seat-check/prereg-list.html'),$view->getContent());
    auth()->logout();$this->deleteJson(route('wmi-management.registrations.destroy',$record))->assertUnauthorized();
    $this->actingAs(User::findOrFail(1));
    $this->deleteJson(route('wmi-management.registrations.destroy',$record))->assertOk();
    expect(WmiRegistration::count())->toBe(0)->and(Student::count())->toBe(1)->and(StudentEnrollment::count())->toBe(1)
        ->and(WmiYear::count())->toBe(1)->and(WmiSchool::count())->toBe(1);
});

it('rejects deletion of a registration linked to exam data',function () {
    $this->postJson(route('wmi-management.registrations.store'),$this->data)->assertCreated();$record=WmiRegistration::sole();
    \Illuminate\Support\Facades\Schema::create('wmi_exam_scores',function(\Illuminate\Database\Schema\Blueprint $table){$table->id();$table->foreignId('wmi_registration_id')->constrained('wmi_registrations')->restrictOnDelete();});
    DB::table('wmi_exam_scores')->insert(['wmi_registration_id'=>$record->id]);
    $this->deleteJson(route('wmi-management.registrations.destroy',$record))->assertStatus(409);
    expect(WmiRegistration::count())->toBe(1)->and(DB::table('wmi_exam_scores')->count())->toBe(1);
});

it('removes only a reviewed online test application after backup and preserves school data',function(string $mode){
    \Illuminate\Support\Facades\Schema::table('users',fn($table)=>$table->string('email')->nullable());
    \Illuminate\Support\Facades\Schema::create('access_permissions',function($table){$table->id();$table->string('code')->unique();$table->string('module');$table->string('action');$table->string('name');$table->timestamps();});
    \Illuminate\Support\Facades\Schema::table('wmi_registrations',fn($table)=>$table->dropColumn('registration_channel'));
    (require database_path('migrations/2026_12_07_000010_create_wmi_online_applications.php'))->up();
    DB::table('users')->insert(['id'=>1,'name'=>'Test Cleanup Staff','email'=>'cleanup@example.com']);
    $this->postJson(route('wmi-management.registrations.store'),$this->data)->assertCreated();
    $registration=WmiRegistration::sole();
    $registration->update(['registration_channel'=>'online']);
    $application=\App\Models\WmiOnlineApplication::create(['reference'=>'WMI-ON-TEST','token_hash'=>str_repeat('a',64),'wmi_year_id'=>$this->year->id,
        'identity_hash'=>str_repeat('b',64),'status'=>'confirmed','information'=>['student_name'=>$registration->student_name],
        'receipt_path'=>'wmi-online-receipts/test.webp','receipt_name'=>'test.webp','payment_reference'=>'test',
        'wmi_registration_id'=>$registration->id,'confirmed_by'=>1,'confirmed_at'=>now()]);
    $application->events()->create(['action'=>'confirm','user_id'=>1]);
    \Illuminate\Support\Facades\Storage::disk('local')->put('wmi-online-receipts/test.webp','test receipt');
    $other=WmiRegistration::create(['reference'=>'UNRELATED','wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,
        'student_source'=>'other','student_name'=>'KEEP STUDENT','gender'=>'M','current_grade'=>'5','grade_contest'=>'5','campus_study'=>'STD','campus_registered'=>'STD']);
    $options=['reference'=>'WMI-ON-TEST'];
    if($mode!=='preview')$options+=['--apply'=>true,'--by'=>'cleanup@example.com','--expect-name'=>$registration->student_name,'--expect-year'=>2026];
    if($mode==='wrong-name')$options['--expect-name']='WRONG';
    if($mode==='missing-actor')unset($options['--by']);
    if($mode==='exam-data'){
        \Illuminate\Support\Facades\Schema::create('wmi_exam_scores',function($table){$table->id();$table->foreignId('wmi_registration_id')->constrained('wmi_registrations')->cascadeOnDelete();});
        DB::table('wmi_exam_scores')->insert(['wmi_registration_id'=>$registration->id]);
    }
    if($mode==='assigned-room')$registration->update(['room_no'=>1]);
    if($mode==='backup-failure')\Illuminate\Support\Facades\Storage::shouldReceive('disk')->with('local')->andReturn(new class{
        public function put(...$arguments){return false;}
    });
    $exit=in_array($mode,['preview','apply'],true)?0:1;
    $actual=\Illuminate\Support\Facades\Artisan::call('wmi:remove-test-application',$options);
    if($actual!==$exit)throw new \RuntimeException(\Illuminate\Support\Facades\Artisan::output());
    expect($actual)->toBe($exit);
    $expectedMessage=match($mode){
        'preview'=>'Preview only','apply'=>'Test application and registration removed',
        'wrong-name'=>'matching --expect-name','missing-actor'=>'Specify --by',
        'exam-data'=>'wmi_exam_scores','assigned-room'=>'assigned room_no','backup-failure'=>'Could not write recovery backup',
    };
    expect(\Illuminate\Support\Facades\Artisan::output())->toContain($expectedMessage);
    expect(WmiRegistration::whereKey($other->id)->exists())->toBeTrue()
        ->and(Student::count())->toBe(1)->and(StudentEnrollment::count())->toBe(1);
    $removed=$mode==='apply';
    expect(WmiRegistration::whereKey($registration->id)->exists())->toBe(!$removed)
        ->and(\App\Models\WmiOnlineApplication::whereKey($application->id)->exists())->toBe(!$removed)
        ->and(DB::table('wmi_online_application_events')->count())->toBe($removed?0:1);
    if($mode==='backup-failure')return;
    $backups=\Illuminate\Support\Facades\Storage::disk('local')->files('wmi-test-removals');
    expect($backups)->toHaveCount($removed?1:0);
    \Illuminate\Support\Facades\Storage::disk('local')->assertExists('wmi-online-receipts/test.webp');
    if($removed){
        $snapshot=json_decode(\Illuminate\Support\Facades\Storage::disk('local')->get($backups[0]),true,512,JSON_THROW_ON_ERROR);
        expect($snapshot['application']['reference'])->toBe('WMI-ON-TEST')->and($snapshot['registration']['id'])->toBe($registration->id)
            ->and($snapshot['events'])->toHaveCount(1)->and($snapshot['actor_email'])->toBe('cleanup@example.com');
    }
})->with(['preview','apply','wrong-name','missing-actor','exam-data','assigned-room','backup-failure']);

it('exports WMI sticker and A4 seat plans with saved seats filters and shared Scholarship layouts',function(string $type){
    $this->withHeader('Accept','application/json');
    $logo='data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/wmi_logo.png')));
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->with(2)->andReturn($logo);
    $base=['wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,'student_source'=>'other','student_name'=>'SEATED STUDENT','gender'=>'F','current_grade'=>'K','grade_contest'=>'K','campus_study'=>'Other','campus_registered'=>'Online','room_no'=>1];
    for($seat=1;$seat<=26;$seat++)WmiRegistration::create($base+['reference'=>'SEAT-REPORT-'.$seat,'seat_no'=>$seat]);
    WmiRegistration::create(array_replace($base,['reference'=>'NO-SEAT','student_name'=>'UNASSIGNED STUDENT','seat_no'=>null]));
    WmiRegistration::create(array_replace($base,['reference'=>'ROOM-2','student_name'=>'OTHER ROOM STUDENT','room_no'=>2,'seat_no'=>1]));
    $center=WmiExamCenter::create(['wmi_year_id'=>$this->year->id,'name'=>'Other Center','name_key'=>'other center','location'=>'Province']);
    WmiRegistration::create(array_replace($base,['reference'=>'CENTER-2','student_name'=>'OTHER CENTER STUDENT','wmi_exam_center_id'=>$center->id,'seat_no'=>1]));
    $year=WmiYear::create(['year'=>2027]);
    $nextCenter=WmiExamCenter::create(['wmi_year_id'=>$year->id,'name'=>'Next Year Center','name_key'=>'next year center','location'=>'Province']);
    WmiRegistration::create(array_replace($base,['wmi_exam_center_id'=>$nextCenter->id,'reference'=>'YEAR-2','student_name'=>'OTHER YEAR STUDENT','wmi_year_id'=>$year->id,'seat_no'=>1]));
    $scope=['report'=>$type,'wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,'room_no'=>1,'per_page'=>15];
    $print=$this->get(route('wmi-management.candidate-reports',['format'=>'print',...$scope]))->assertOk()
        ->assertSee('WMI 2026')->assertSee('February 7, 2026')
        ->assertDontSee('OTHER ROOM STUDENT')->assertDontSee('OTHER CENTER STUDENT')->assertDontSee('OTHER YEAR STUDENT')->assertDontSee('UNASSIGNED STUDENT')
        ->assertSee('1 candidates without an assigned room or seat are excluded.');
    $data=$print->original->getData();expect($data['pages'])->toHaveCount(2);
    if($type==='room-plan'){
        $print->assertDontSee('WMI Year: 2026')->assertSee('Preliminary Round - Cambodia')->assertSee('Exam Date:')->assertSee('Exam Center:')->assertSee('WMI Logo');
        expect(array_column($data['pages'][0]['rows'][0]['cells'],'role'))->toBe(['wmi-western-logo','wmi-report-title','wmi-report-logo']);
    }
    if($type==='seat-labels'){
        $print->assertSee('Western Logo 2')->assertSee('WMI Logo')->assertSee('Preliminary Round - Cambodia');
        $label=collect($data['pages'][0]['rows'])->flatMap(fn($row)=>$row['cells'])->firstWhere('style','label');
        expect($label['dual_logos'])->toBeTrue()->and($label['lines'][0]['text'])->toBe('WMI 2026')->and($label['lines'][0]['color'])->toBe('#203c65')->and($label['sticker_note'])->toBe('Preliminary Round - Cambodia');
        expect($label['lines'][2]['space_after'])->toBe(3)->and($label['lines'][3]['runs'][1])->toBe(['text'=>'K','size'=>12,'bold'=>true,'color'=>'#ed1c24']);
    }
    $cells=collect($data['pages'])->flatMap(fn($page)=>$page['rows'])->flatMap(fn($row)=>$row['cells']);
    $occupied=$cells->where('style',$type==='seat-labels'?'label':'desk')->values();
    expect($occupied)->toHaveCount(26);
    $savedSeats=$occupied->map(fn($cell)=>$type==='seat-labels'?(int)$cell['lines'][1]['runs'][1]['text']:(int)$cell['lines'][0]['text'])->sort()->values()->all();
    expect($savedSeats)->toBe(range(1,26));
    if($type==='room-plan')expect($occupied->take(5)->map(fn($cell)=>(int)$cell['lines'][0]['text'])->all())->toBe([1,10,11,20,21]);
    $excel=$this->get(route('wmi-management.candidate-reports',['format'=>'excel',...$scope]))->assertOk();
    $path=tempnam(sys_get_temp_dir(),'wmi-seat-test-');
    try{
        file_put_contents($path,$excel->getContent());$zip=new \ZipArchive;expect($zip->open($path))->toBeTrue();
        for($i=0;$i<$zip->numFiles;$i++){if(str_ends_with($zip->getNameIndex($i),'.xml')||str_ends_with($zip->getNameIndex($i),'.rels'))expect((new \DOMDocument)->loadXML($zip->getFromIndex($i)))->toBeTrue();}
        $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
        expect($sheet)->toContain('WMI 2026','SEATED STUDENT','paperSize="9"','orientation="portrait"','rowBreaks')->not->toContain('UNASSIGNED STUDENT');
        expect($zip->getFromName('xl/workbook.xml'))->toContain('WMI Seat Plan','Print_Area');
        if($type==='room-plan'){expect($sheet)->not->toContain('WMI Year: 2026');expect($sheet)->toContain('Preliminary Round - Cambodia','Exam Date:','Exam Center:');expect($zip->getFromName('xl/drawings/drawing1.xml'))->toContain('rId2','<xdr:col>53</xdr:col>');}
        if($type==='seat-labels'){expect($zip->getFromName('xl/media/secondary-logo.png'))->not->toBeFalse();expect($zip->getFromName('xl/drawings/drawing1.xml'))->toContain('rId2','WMI Logo','<xdr:col>16</xdr:col>');expect($sheet)->toContain('FF203c65');}
        $zip->close();
    }finally{unlink($path);}
    $pdf=$this->get(route('wmi-management.candidate-reports',['format'=>'pdf',...$scope]))->assertOk()->assertHeader('Content-Type','application/pdf');
    expect($pdf->getContent())->toStartWith('%PDF-');preg_match_all('~/Type\s*/Page\b~',$pdf->getContent(),$pages);expect($pages[0])->toHaveCount(2);
    $this->get(route('wmi-management.candidate-reports',['format'=>'print',...$scope,'q'=>'NO MATCH']))->assertOk()->assertSee('No candidates with assigned rooms and seats match the selected filters.');
    if(getenv('WMI_SEAT_QA')){
        $directory=storage_path('app/private/wmi-seat-check');if(!is_dir($directory))mkdir($directory,0755,true);
        file_put_contents($directory.'/'.$type.'.html',$print->getContent());file_put_contents($directory.'/'.$type.'.pdf',$pdf->getContent());file_put_contents($directory.'/'.$type.'.xlsx',$excel->getContent());
    }
})->with(['seat-labels','room-plan']);

it('keeps WMI seat rooms separate across centers and years without allocating seats',function(){
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->andReturn(null);
    $center=WmiExamCenter::create(['wmi_year_id'=>$this->year->id,'name'=>'Second Center','name_key'=>'second center','location'=>'Province']);
    foreach([$this->center,$center] as $index=>$item)WmiRegistration::create(['reference'=>'SEPARATE-'.$index,'wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$item->id,'student_source'=>'other','student_name'=>'ROOM STUDENT','gender'=>'M','current_grade'=>'5','grade_contest'=>'5','campus_study'=>'Other','campus_registered'=>'Online','room_no'=>1,'seat_no'=>7]);
    $before=WmiRegistration::orderBy('id')->get()->toArray();
    foreach(['seat-labels','room-plan'] as $type){
        $response=$this->get(route('wmi-management.candidate-reports',['format'=>'print','report'=>$type]))->assertOk();
        expect($response->viewData('pages'))->toHaveCount(2)->and(collect($response->viewData('pages'))->pluck('center')->all())->toEqualCanonicalizing(['Stadium','Second Center']);
    }
    expect(WmiRegistration::orderBy('id')->get()->toArray())->toBe($before);
});

it('summarizes all filtered WMI results by absence medal and contest grade',function(){
    foreach([['K','Gold','present','BCH'],['1','Gold Medal','present','BCH'],['12','Silver','present','STD'],['3','Bronze','present','STD'],['4',null,'absent','BCH'],['5','Merit','present','STD']] as $i=>[$grade,$award,$attendance,$campus]){
        $record=WmiRegistration::create(array_replace(collect($this->data)->except('reference_documents')->all(),['reference'=>'SUMMARY-'.$i,'student_name'=>'SUMMARY '.$i,'grade_contest'=>$grade,'campus_study'=>$campus,'campus_registered'=>'Online']));
        DB::table('wmi_scores')->insert(['registration_id'=>$record->id,'attendance'=>$attendance,'score_a'=>$attendance==='absent'?null:90,'score_b'=>$attendance==='absent'?null:95,'award'=>$award,'top_scorer'=>false,'version'=>1,'created_at'=>now(),'updated_at'=>now()]);
    }
    $base=['section'=>'preliminary-round','tab'=>'result','wmi_year_id'=>$this->year->id];
    $response=$this->get(route('wmi-management.section',$base))->assertOk()->assertSee('Gold Awards')->assertSee('Silver Awards')->assertSee('Bronze Awards')->assertSee('G12:');
    $summary=$response->viewData('resultSummary');
    expect($summary['total'])->toBe(6)->and($summary['absent'])->toBe(1)->and($summary['merit'])->toBe(1)->and($summary['participation'])->toBe(0)
        ->and($summary['awards']['gold']['total'])->toBe(2)->and($summary['awards']['gold']['grades']['K'])->toBe(1)
        ->and($summary['awards']['gold']['grades'][1])->toBe(1)->and($summary['awards']['silver']['grades'][12])->toBe(1)
        ->and($summary['awards']['bronze']['grades'][3])->toBe(1);
    if(getenv('WMI_RESULT_LAYOUT_QA'))file_put_contents(storage_path('app/private/wmi-seat-check/result-list.html'),$response->getContent());
    $filtered=$this->get(route('wmi-management.section',[...$base,'campus_study'=>'BCH']))->assertOk()->viewData('resultSummary');
    expect($filtered['total'])->toBe(3)->and($filtered['absent'])->toBe(1)->and($filtered['awards']['gold']['total'])->toBe(2)->and($filtered['awards']['silver']['total'])->toBe(0);
    $empty=$this->get(route('wmi-management.section',[...$base,'campus_study'=>'NONE']))->assertOk()->viewData('resultSummary');
    expect($empty['total'])->toBe(0)->and($empty['absent'])->toBe(0)->and($empty['awards']['gold']['total'])->toBe(0);
});

it('ranks WMI results by award then ascending contest grade and descending numeric total with absent candidates last',function(){
    $expected=[];
    foreach([['ABSENT',null,'absent',null,null],['SILVER','Silver','present',100,100],['GOLD LOW','Gold','present',80,80],['PARTICIPATION','Participation','present',90,90],['MERIT','Merit','present',90,95],['BRONZE','Bronze','present',98,98],['GOLD HIGH','Gold Medal','present',95,96]] as $i=>[$name,$award,$attendance,$a,$b]){
        $record=WmiRegistration::create(array_replace(collect($this->data)->except('reference_documents')->all(),['reference'=>'RANK-'.$i,'student_name'=>$name,'grade_contest'=>'5','campus_study'=>'Other','campus_registered'=>'Online']));
        DB::table('wmi_scores')->insert(['registration_id'=>$record->id,'score_a'=>$a,'score_b'=>$b,'award'=>$award,'attendance'=>$attendance,'version'=>1,'created_at'=>now(),'updated_at'=>now()]);
    }
    foreach([['GOLD K','K',10,10],['GOLD G2','2',50,50],['GOLD G10','10',100,100]] as $i=>[$name,$grade,$a,$b]){
        $record=WmiRegistration::create(array_replace(collect($this->data)->except('reference_documents')->all(),['reference'=>'RANK-GRADE-'.$i,'student_name'=>$name,'grade_contest'=>$grade,'campus_study'=>'Other','campus_registered'=>'Online']));
        DB::table('wmi_scores')->insert(['registration_id'=>$record->id,'score_a'=>$a,'score_b'=>$b,'award'=>'Gold','attendance'=>'present','version'=>1,'created_at'=>now(),'updated_at'=>now()]);
    }
    $base=['section'=>'preliminary-round','tab'=>'result','wmi_year_id'=>$this->year->id];
    $view=$this->get(route('wmi-management.section',$base))->assertOk();
    expect($view->viewData('resultRecords')->pluck('student_name')->all())->toBe(['GOLD K','GOLD G2','GOLD HIGH','GOLD LOW','GOLD G10','SILVER','BRONZE','MERIT','PARTICIPATION','ABSENT']);
    DB::table('wmi_scores')->where('registration_id',WmiRegistration::where('student_name','SILVER')->value('id'))->update(['top_scorer'=>true]);
    $top=$this->get(route('wmi-management.section',$base))->assertOk();
    expect($top->viewData('resultRecords')->pluck('student_name')->all())->toBe(['SILVER','GOLD K','GOLD G2','GOLD HIGH','GOLD LOW','GOLD G10','BRONZE','MERIT','PARTICIPATION','ABSENT']);
    $reversed=$this->get(route('wmi-management.section',[...$base,'sort'=>'award','direction'=>'asc']))->assertOk();
    expect($reversed->viewData('resultRecords')->first()->student_name)->toBe('SILVER')->and($reversed->viewData('resultRecords')->getCollection()->get(1)->student_name)->toBe('ABSENT');
});

it('filters sorts and paginates saved WMI results with awards and top scorer recognition',function(){
    for($i=1;$i<=27;$i++){
        $record=WmiRegistration::create(array_replace(collect($this->data)->except('reference_documents')->all(),['reference'=>'RESULT-LIST-'.$i,'student_name'=>sprintf('STUDENT %02d',$i),'campus_study'=>$i===1?'BCH':'STD','campus_registered'=>'Online','room_no'=>$i,'seat_no'=>1]));
        DB::table('wmi_scores')->insert(['registration_id'=>$record->id,'score_a'=>90,'score_b'=>95,'award'=>'Gold','top_scorer'=>$i===1,'version'=>1,'updated_by'=>1,'created_at'=>now(),'updated_at'=>now()]);
    }
    $base=['section'=>'preliminary-round','tab'=>'result'];
    $first=$this->get(route('wmi-management.section',$base))->assertOk()->assertSee('Result Filters')->assertSee('Top Scorer')->assertSee('wmi-award-icon-gold',false)->assertSee('table-sort-icon',false)->assertSee('25 / page');
    expect($first->viewData('resultRecords')->count())->toBe(25)->and($first->viewData('resultRecords')->total())->toBe(27)
        ->and($first->viewData('resultRecords')->first()->room_no)->toBe(1)
        ->and($first->viewData('resultSummary')['awards']['gold']['total'])->toBe(27);
    if(getenv('WMI_RESULT_LAYOUT_QA'))file_put_contents(storage_path('app/private/wmi-seat-check/result-list.html'),$first->getContent());
    $second=$this->get(route('wmi-management.section',[...$base,'page'=>2]))->assertOk();
    expect($second->viewData('resultRecords')->count())->toBe(2)->and($second->viewData('resultRecords')->firstItem())->toBe(26);
    $all=$this->get(route('wmi-management.section',[...$base,'per_page'=>'all','page'=>2]))->assertOk();
    expect($all->viewData('resultRecords')->count())->toBe(27)->and($all->viewData('resultRecords')->currentPage())->toBe(1);
    $this->get(route('wmi-management.section',[...$base,'campus_study'=>'BCH','room_no'=>1,'seat_no'=>1,'grade_contest'=>$this->data['grade_contest'],'wmi_exam_center_id'=>$this->center->id]))->assertOk()->assertViewHas('resultRecords',fn($r)=>$r->total()===1);
    $id=WmiRegistration::where('reference','RESULT-LIST-1')->value('id');
    $this->get(route('wmi-management.section',[...$base,'candidate_id'=>$id]))->assertOk()->assertViewHas('resultRecords',fn($r)=>$r->total()===1&&$r->first()->id===$id);
    foreach(\App\Http\Controllers\WmiResultController::COLUMNS as $key=>$label)$this->get(route('wmi-management.section',[...$base,'sort'=>$key,'direction'=>'desc']))->assertOk();
    $descending=$this->get(route('wmi-management.section',[...$base,'sort'=>'room_no','direction'=>'desc']))->assertOk();
    expect($descending->viewData('resultRecords')->first()->room_no)->toBe(1)
        ->and($descending->viewData('resultRecords')->getCollection()->get(1)->room_no)->toBe(27);
    $this->get(route('wmi-management.section',[...$base,'sort'=>'invalid']))->assertSessionHasErrors('sort');
    $this->get(route('wmi-management.section',[...$base,'per_page'=>15]))->assertSessionHasErrors('per_page');
    $other=WmiYear::create(['year'=>2031]);
    $this->get(route('wmi-management.section',[...$base,'wmi_year_id'=>$other->id]))->assertOk()->assertViewHas('resultRecords',fn($r)=>$r->total()===0);
});

it('imports committee scores awards and tied top scorers atomically and leaves results editable',function(){
    foreach(['ONE','TWO'] as $name)WmiRegistration::create(array_replace(collect($this->data)->except('reference_documents')->all(),['reference'=>'RESULT-'.$name,'student_name'=>$name,'campus_study'=>'Other','campus_registered'=>'Online']));
    \App\Models\WmiAward::create(['name'=>'Gold','name_key'=>'gold','sort_order'=>1,'discount'=>100,'status'=>true]);
    $template=$this->get(route('wmi-management.scoring.template'))->assertOk()->streamedContent();
    expect(substr_count(trim($template),"\n"))->toBe(2)->and($template)->toContain('score_a','top_scorer','SAMPLE STUDENT ONE','SAMPLE STUDENT TWO');
    $csv=implode(',',\App\Services\WmiScoreCsv::HEADERS)."\nRESULT-ONE,ONE,95,98,Gold,Yes\nRESULT-TWO,TWO,96,97,Gold,Yes\n";
    $url=route('wmi-management.scoring.import');
    $this->postJson($url,['wmi_year_id'=>$this->year->id,'confirm'=>1,'file'=>UploadedFile::fake()->createWithContent('results.csv',$csv)])->assertOk();
    expect(DB::table('wmi_scores')->count())->toBe(2)->and(DB::table('wmi_scores')->where('top_scorer',true)->count())->toBe(2);
    $one=WmiRegistration::where('reference','RESULT-ONE')->firstOrFail();
    expect((float)DB::table('wmi_scores')->where('registration_id',$one->id)->value('score_a'))->toBe(95.0);
    $this->putJson(route('wmi-management.scoring.update',$one),['score_a'=>90,'score_b'=>98,'version'=>1])->assertOk();
    expect(DB::table('wmi_scores')->where('registration_id',$one->id)->value('version'))->toBe(2)
        ->and((bool)DB::table('wmi_scores')->where('registration_id',$one->id)->value('top_scorer'))->toBeFalse();
    $before=DB::table('wmi_scores')->orderBy('id')->get()->toArray();
    foreach([
        str_replace('96,97','101,97',$csv),str_replace('RESULT-TWO','UNKNOWN',$csv),str_replace('TWO,96','WRONG NAME,96',$csv),
        str_replace('Gold','Unconfigured',$csv),str_replace('96,97','80,80',$csv),str_replace('RESULT-TWO,TWO','RESULT-ONE,ONE',$csv),
    ] as $invalid){
        $this->postJson($url,['wmi_year_id'=>$this->year->id,'confirm'=>1,'file'=>UploadedFile::fake()->createWithContent('results.csv',$invalid)])->assertUnprocessable();
        expect(DB::table('wmi_scores')->orderBy('id')->get()->toArray())->toEqual($before);
    }
    $other=WmiYear::create(['year'=>2030]);
    $this->postJson($url,['wmi_year_id'=>$other->id,'confirm'=>1,'file'=>UploadedFile::fake()->createWithContent('results.csv',$csv)])->assertUnprocessable();
    $this->postJson($url,['wmi_year_id'=>$this->year->id,'file'=>UploadedFile::fake()->createWithContent('results.csv',$csv)])->assertUnprocessable();
    $file=UploadedFile::fake()->createWithContent('results.csv',$csv);
    expect(fn()=>app(\App\Services\WmiScoreCsv::class)->import($file->getRealPath(),$this->year->id,1,false))->toThrow(\Illuminate\Validation\ValidationException::class);
    $this->mock(\App\Support\WmiPermissions::class)->shouldReceive('check')->andReturn(false);
    $this->get(route('wmi-management.scoring.template'))->assertForbidden();
    $this->postJson($url,['wmi_year_id'=>$this->year->id,'confirm'=>1,'file'=>$file])->assertForbidden();
});

it('records absent WMI attendance with A displays zero total and no award or top scorer',function(){
    $record=WmiRegistration::create(array_replace(collect($this->data)->except('reference_documents')->all(),['reference'=>'ABSENT-TEST','student_name'=>'ABSENT STUDENT','campus_study'=>'Other','campus_registered'=>'Online']));
    $url=route('wmi-management.scoring.update',$record);
    $this->putJson($url,['attendance'=>'absent','score_a'=>'A','score_b'=>'A','version'=>0])->assertOk();
    $score=DB::table('wmi_scores')->where('registration_id',$record->id)->first();
    expect($score->attendance)->toBe('absent')->and($score->score_a)->toBeNull()->and($score->score_b)->toBeNull()->and($score->award)->toBeNull()->and((bool)$score->top_scorer)->toBeFalse();
    $view=$this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'scoring','wmi_year_id'=>$this->year->id]))->assertOk()->assertSee('Attendance')->assertSee('data-absent-score',false);
    expect((float)$view->viewData('scoringRecords')->first()->total_score)->toBe(0.0);
    if(getenv('WMI_ABSENT_QA'))file_put_contents(storage_path('app/private/wmi-seat-check/absent-scoring.html'),$view->getContent());
    $this->putJson(route('wmi-management.scoring.top-scorers',$this->year),['students'=>[$record->id]])->assertUnprocessable();
    $this->putJson($url,['attendance'=>'present','score_a'=>0,'score_b'=>80,'version'=>1])->assertOk();
    expect(DB::table('wmi_scores')->where('registration_id',$record->id)->value('attendance'))->toBe('present');
    $this->putJson($url,['attendance'=>'present','score_a'=>'A','score_b'=>80,'version'=>2])->assertUnprocessable();
    $headers=implode(',',[...\App\Services\WmiScoreCsv::HEADERS,'attendance']);
    $csv=$headers."\nABSENT-TEST,ABSENT STUDENT,A,A,,No,Absent\n";
    $this->postJson(route('wmi-management.scoring.import'),['wmi_year_id'=>$this->year->id,'confirm'=>1,'file'=>UploadedFile::fake()->createWithContent('results.csv',$csv)])->assertOk();
    expect(DB::table('wmi_scores')->where('registration_id',$record->id)->value('attendance'))->toBe('absent');
    foreach([str_replace('A,A,,No','95,A,,No',$csv),str_replace('A,A,,No','A,A,Gold,No',$csv),str_replace('A,A,,No','A,A,,Yes',$csv)] as $bad){
        $this->postJson(route('wmi-management.scoring.import'),['wmi_year_id'=>$this->year->id,'confirm'=>1,'file'=>UploadedFile::fake()->createWithContent('results.csv',$bad)])->assertUnprocessable();
    }
});

it('filters and sorts WMI scoring across all pages and saves scores with version checks',function(){
    $one=WmiRegistration::create(array_replace(collect($this->data)->except('reference_documents')->all(),['campus_study'=>'Other','campus_registered'=>'Online','reference'=>'SCORE-1','student_name'=>'ALPHA','room_no'=>1,'seat_no'=>1,'grade_contest'=>'10']));
    $two=WmiRegistration::create(array_replace(collect($this->data)->except('reference_documents')->all(),['campus_study'=>'Other','campus_registered'=>'Online','reference'=>'SCORE-2','student_name'=>'BETA','room_no'=>2,'seat_no'=>1,'grade_contest'=>'2']));
    $url=fn($extra=[])=>route('wmi-management.section',['section'=>'preliminary-round','tab'=>'scoring','wmi_year_id'=>$this->year->id,...$extra]);
    $merit=\App\Models\WmiAward::create(['name'=>'Merit','name_key'=>'merit','sort_order'=>1,'discount'=>10,'status'=>true]);
    $view=$this->get($url())->assertOk()->assertSee('Scoring Filters')->assertSee('SEC. A')->assertSee('Total Score');
    expect($view->viewData('scoringRecords')->pluck('id')->all())->toBe([$one->id,$two->id]);
    $this->get($url(['room_no'=>2]))->assertOk()->assertViewHas('scoringRecords',fn($rows)=>$rows->pluck('id')->all()===[$two->id]);
    $this->get($url(['candidate_id'=>$one->id]))->assertOk()->assertViewHas('scoringRecords',fn($rows)=>$rows->pluck('id')->all()===[$one->id]);
    foreach(\App\Http\Controllers\WmiScoringController::COLUMNS as $key=>$label)$this->get($url(['sort'=>$key,'direction'=>'desc']))->assertOk();
    $this->get($url(['sort'=>'grade_contest']))->assertViewHas('scoringRecords',fn($rows)=>$rows->pluck('id')->all()===[$two->id,$one->id]);
    $save=route('wmi-management.scoring.update',$one);
    $this->putJson($save,['score_a'=>12.5,'score_b'=>0,'award_id'=>$merit->id,'version'=>0])->assertOk();
    expect(DB::table('wmi_scores')->where('registration_id',$one->id)->value('award'))->toBe('Merit');
    $this->get($url(['sort'=>'total_score','direction'=>'desc']))->assertViewHas('scoringRecords',fn($rows)=>(float)$rows->first()->total_score===12.5);
    $this->putJson($save,['score_a'=>99,'version'=>0])->assertConflict();
    $this->putJson($save,['score_a'=>20,'award'=>'Unconfigured','version'=>1])->assertUnprocessable();
    $this->putJson($save,['score_a'=>20,'award_id'=>999999,'version'=>1])->assertUnprocessable();
    $inactive=\App\Models\WmiAward::create(['name'=>'Inactive','name_key'=>'inactive','sort_order'=>2,'discount'=>0,'status'=>false]);
    $this->putJson($save,['score_a'=>20,'award_id'=>$inactive->id,'version'=>1])->assertUnprocessable();
    $this->putJson($save,['score_a'=>-1,'version'=>1])->assertUnprocessable();
    $this->putJson($save,['score_a'=>1.234,'version'=>1])->assertUnprocessable();
    $this->putJson($save,['score_a'=>100.01,'version'=>1])->assertUnprocessable();
    $this->putJson($save,['score_b'=>101,'version'=>1])->assertUnprocessable();
    $this->putJson($save,['score_a'=>100,'score_b'=>100,'version'=>1])->assertOk();
    $this->get($url(['candidate_id'=>$one->id]))->assertViewHas('scoringRecords',fn($rows)=>(float)$rows->first()->total_score===200.0);
    $this->putJson($save,['score_a'=>null,'score_b'=>null,'award_id'=>null,'version'=>2])->assertOk();
    $this->get($url(['candidate_id'=>$one->id]))->assertViewHas('scoringRecords',fn($rows)=>$rows->first()->total_score===null);
    $this->getJson($url(['sort'=>'invalid']))->assertUnprocessable();
    if(getenv('WMI_SCORING_QA')){file_put_contents(storage_path('app/private/wmi-seat-check/scoring.html'),$view->getContent());}
});

it('requires the scoring update permission without changing candidate scores',function(){
    $candidate=WmiRegistration::create(array_replace(collect($this->data)->except('reference_documents')->all(),['campus_study'=>'Other','campus_registered'=>'Online','reference'=>'SCORE-DENIED']));
    $this->mock(\App\Support\WmiPermissions::class)->shouldReceive('check')->withArgs(fn($user,$code)=>$code==='wmi-management.preliminary-round.scoring.update')->andReturn(false);
    $this->putJson(route('wmi-management.scoring.update',$candidate),['score_a'=>10,'version'=>0])->assertForbidden();
    expect(DB::table('wmi_scores')->count())->toBe(0);
});


it('manages WMI award names discounts and active status',function(){
    $url=route('wmi-management.awards.store');
    $this->postJson($url,['name'=>'  Gold   Award  ','sort_order'=>2,'discount'=>25.5,'status'=>true])->assertCreated();
    $award=\App\Models\WmiAward::sole();
    expect($award->name)->toBe('Gold Award')->and($award->discount)->toBe('25.50')->and($award->status)->toBeTrue();
    $this->postJson($url,['name'=>'gold award','sort_order'=>2,'discount'=>5,'status'=>true])->assertUnprocessable();
    $this->putJson($url.'/'.$award->id,['name'=>'Silver Award','sort_order'=>2,'discount'=>100,'status'=>true])->assertOk();
    foreach([-1,100.01,1.234] as $discount)$this->putJson($url.'/'.$award->id,['name'=>'Silver Award','sort_order'=>2,'discount'=>$discount,'status'=>true])->assertUnprocessable();
    $this->putJson($url.'/'.$award->id,['name'=>'Silver Award','discount'=>20,'status'=>true,'sort_order'=>0])->assertUnprocessable();
    expect($award->fresh()->sort_order)->toBe(2);
    $this->patchJson($url.'/'.$award->id.'/status',['status'=>false])->assertOk()->assertJsonPath('status',false);
    expect($award->fresh()->status)->toBeFalse()->and($award->fresh()->discount)->toBe('100.00');
    $view=$this->get(route('wmi-management.section',['section'=>'settings','tab'=>'assign-award']))->assertOk()->assertSee('Silver Award')->assertSee('data-award-status',false);
    if(getenv('WMI_AWARD_QA'))file_put_contents(storage_path('app/private/wmi-seat-check/awards.html'),$view->getContent());
    $this->deleteJson($url.'/'.$award->id)->assertOk();expect(\App\Models\WmiAward::count())->toBe(0);
});

it('enforces separate WMI award permissions on every endpoint',function(){
    $award=\App\Models\WmiAward::create(['name'=>'Gold','name_key'=>'gold','sort_order'=>2,'discount'=>20,'status'=>true]);
    $this->mock(\App\Support\WmiPermissions::class)->shouldReceive('check')->andReturnUsing(fn($user,$code)=>!str_starts_with($code,'wmi-management.settings.assign-award'));
    $this->get(route('wmi-management.section',['section'=>'settings','tab'=>'assign-award']))->assertForbidden();
    $url=route('wmi-management.awards.store');
    $this->postJson($url,[])->assertForbidden();$this->putJson($url.'/'.$award->id,[])->assertForbidden();
    $this->patchJson($url.'/'.$award->id.'/status',['status'=>false])->assertForbidden();$this->deleteJson($url.'/'.$award->id)->assertForbidden();
    expect($award->fresh()->status)->toBeTrue()->and(\App\Models\WmiAward::count())->toBe(1);
    $catalog=\App\Support\WmiPermissions::catalog();$parents=\App\Support\WmiPermissions::parents();
    foreach(['','create','update','delete'] as $action){$key='wmi-management.settings.assign-award'.($action?'.'.$action:'');expect($catalog)->toHaveKey($key);expect($parents[$key])->toBe($action?'wmi-management.settings.assign-award':'wmi-management.settings');}
});


it('lists WMI awards by order with name as the tie breaker',function(){
    $alpha=\App\Models\WmiAward::create(['name'=>'Alpha','name_key'=>'alpha','discount'=>0,'status'=>true,'sort_order'=>3]);
    $zulu=\App\Models\WmiAward::create(['name'=>'Zulu','name_key'=>'zulu','discount'=>0,'status'=>true,'sort_order'=>1]);
    $url=route('wmi-management.section',['section'=>'settings','tab'=>'assign-award']);
    $this->get($url)->assertOk()->assertViewHas('awards',fn($rows)=>$rows->pluck('id')->all()===[$zulu->id,$alpha->id]);
    $this->putJson(route('wmi-management.awards.update',$alpha),['name'=>'Alpha','discount'=>0,'status'=>true,'sort_order'=>1])->assertOk();
    $this->get($url)->assertOk()->assertViewHas('awards',fn($rows)=>$rows->pluck('id')->all()===[$alpha->id,$zulu->id]);
});


it('preserves assigned WMI awards during score edits and retains historical names',function(){
    $candidate=WmiRegistration::create(array_replace(collect($this->data)->except('reference_documents')->all(),['reference'=>'AWARDED','student_name'=>'AWARDED STUDENT','campus_study'=>'Other','campus_registered'=>'Online']));
    $award=\App\Models\WmiAward::create(['name'=>'Gold','name_key'=>'gold','sort_order'=>1,'discount'=>20,'status'=>true]);
    $url=route('wmi-management.scoring.update',$candidate);
    $this->putJson($url,['score_a'=>90,'score_b'=>95,'award_id'=>$award->id,'version'=>0])->assertOk();
    $award->update(['status'=>false]);
    $this->putJson($url,['score_a'=>91,'score_b'=>95,'version'=>1])->assertOk();
    $score=DB::table('wmi_scores')->where('registration_id',$candidate->id)->first();
    expect($score->award)->toBe('Gold')->and($score->award_id)->toBe($award->id);
    $this->putJson($url,['score_a'=>92,'score_b'=>95,'award_id'=>$award->id,'version'=>2])->assertOk();
    $award->delete();
    $score=DB::table('wmi_scores')->where('registration_id',$candidate->id)->first();
    expect($score->award)->toBe('Gold')->and($score->award_id)->toBeNull();
    $this->putJson($url,['score_a'=>92,'score_b'=>95,'award_id'=>null,'version'=>3])->assertOk();
    expect(DB::table('wmi_scores')->where('registration_id',$candidate->id)->value('award'))->toBeNull();
});


it('selects joint WMI top scorers from awarded students across grades and centers',function(){
    $otherYear=WmiYear::create(['year'=>2027]);
    $award=\App\Models\WmiAward::create(['name'=>'Gold','name_key'=>'gold','discount'=>0,'sort_order'=>1,'status'=>true]);
    $center=WmiExamCenter::create(['wmi_year_id'=>$this->year->id,'name'=>'Other Center','name_key'=>'other center','location'=>'Province']);
    $make=function($ref,$changes=[])use($award){
        $student=WmiRegistration::create(array_replace(collect($this->data)->except('reference_documents')->all(),['reference'=>$ref,'student_name'=>$ref,'campus_study'=>'Other','campus_registered'=>'Online'],$changes));
        DB::table('wmi_scores')->insert(['registration_id'=>$student->id,'score_a'=>100,'score_b'=>90,'award'=>'Gold','award_id'=>$award->id,'version'=>1,'created_at'=>now(),'updated_at'=>now()]);return $student;
    };
    $a=$make('TOP ALPHA',['grade_contest'=>'1']);$b=$make('TOP BETA',['grade_contest'=>'12','wmi_exam_center_id'=>$center->id]);$foreign=$make('OTHER YEAR',['wmi_year_id'=>$otherYear->id]);$unawarded=$make('NO AWARD');
    DB::table('wmi_scores')->where('registration_id',$unawarded->id)->update(['award'=>null,'award_id'=>null]);
    $url=route('wmi-management.scoring.top-scorers',$this->year);
    $this->putJson($url,['students'=>[$a->id,$b->id]])->assertOk();
    expect(DB::table('wmi_scores')->where('top_scorer',true)->count())->toBe(2);
    $view=$this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'scoring','wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id]))->assertOk()->assertSee('Joint Top Scorer');
    expect($view->viewData('topScorerCandidates')->pluck('id')->all())->toBe([$a->id,$b->id]);
    if(getenv('WMI_TOP_QA'))file_put_contents(storage_path('app/private/wmi-seat-check/top-scorers.html'),$view->getContent());
    foreach([[$foreign->id],[$unawarded->id],[$a->id,$a->id],[99999]] as $ids)$this->putJson($url,['students'=>$ids])->assertUnprocessable();
    DB::table('wmi_scores')->where('registration_id',$b->id)->update(['score_b'=>89]);
    $this->putJson($url,['students'=>[$a->id,$b->id]])->assertUnprocessable();
    expect(DB::table('wmi_scores')->where('top_scorer',true)->count())->toBe(2);
    $this->putJson($url,['students'=>[$a->id]])->assertOk();
    expect(DB::table('wmi_scores')->where('top_scorer',true)->pluck('registration_id')->all())->toBe([$a->id]);
    $this->putJson(route('wmi-management.scoring.update',$a),['score_a'=>99,'score_b'=>90,'version'=>1])->assertOk();
    expect(DB::table('wmi_scores')->where('registration_id',$a->id)->value('top_scorer'))->toBe(0);
    $this->putJson($url,['students'=>[]])->assertOk();
    $this->mock(\App\Support\WmiPermissions::class)->shouldReceive('check')->andReturnUsing(fn($user,$code)=>$code!=='wmi-management.preliminary-round.scoring.top-scorers');
    $this->putJson($url,['students'=>[$a->id]])->assertForbidden();
    expect(DB::table('wmi_scores')->where('top_scorer',true)->count())->toBe(0);
});
