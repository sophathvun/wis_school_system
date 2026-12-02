<?php

require_once __DIR__.'/../Fixtures/G9ExamLanguage.php';

beforeEach(function(){ createG9ExamLanguageSchema($this); });

use App\Models\{G9ExamLanguageSelection,User};
use App\Services\G9ExamLanguageReports;
use Illuminate\Support\Facades\DB;

it('uses the campus and academic year signature settings for the G9 statistics preview',function(){
    languageReportRecords($this);
    DB::table('exam_language_signoffs')->insert([
        ['module'=>'g9','academic_year_id'=>1,'campus_id'=>1,'prepared_name'=>'Campus Preparer','prepared_position'=>'Prepared Position','prepared_date'=>'2026-11-30','approved_name'=>'Campus Approver','approved_position'=>'Approved Position','approved_date'=>'2026-12-02','updated_by'=>1],
        ['module'=>'g9','academic_year_id'=>2,'campus_id'=>1,'prepared_name'=>'Wrong Year','prepared_position'=>null,'prepared_date'=>null,'approved_name'=>null,'approved_position'=>null,'approved_date'=>null,'updated_by'=>1],
    ]);
    $response=$this->controller->report(g12Request($this->admin,['academic_year_id'=>1,'campus_id'=>1]),'campus','print',$this->forms,new G9ExamLanguageReports);
    expect($response->getContent())->toContain('Campus Preparer','Prepared Position','Campus Approver','Approved Position',\App\Support\G9CandidateReport::khmerDate('2026-11-30'),\App\Support\G9CandidateReport::khmerDate('2026-12-02'))->not->toContain('Wrong Year');
    $response=$this->controller->report(g12Request($this->admin,['academic_year_id'=>1,'campus_id'=>2]),'campus','print',$this->forms,new G9ExamLanguageReports);
    expect($response->getContent())->not->toContain('Campus Preparer','Campus Approver','មន្ត្រីការិយាល័យសិក្សា');
});

it('exports the G9 MoEYS template with required filters and shared G12 formatting',function(){
    languageReportRecords($this);
    G9ExamLanguageSelection::where('student_id',5)->update(['exam_language'=>'khmer','reason'=>null]);
    DB::table('tb_student')->where('id',1)->update(['full_name_kh'=>'ខ សិស្ស','gender'=>'male','date_of_birth'=>'2011-01-25']);
    DB::table('tb_student')->where('id',5)->update(['full_name_kh'=>'ក សិស្ស','gender'=>'female','date_of_birth'=>'2010-02-15']);
    DB::table('tb_class')->where('id',1)->update(['class_name'=>'9A']);
    DB::table('exam_language_signoffs')->insert(['module'=>'g9','academic_year_id'=>1,'campus_id'=>1,'approved_date'=>'2026-12-02','updated_by'=>1]);
    $filters=['academic_year_id'=>1,'campus_id'=>1,'exam_language'=>'khmer'];
    $report=fn($f,$user=null)=>$this->controller->report(g12Request($user??$this->admin,$f),'moeys','excel',$this->forms,new G9ExamLanguageReports);
    foreach(['campus_id','exam_language'] as $key)expect(fn()=>$report(array_diff_key($filters,[$key=>true])))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(fn()=>$report(array_replace($filters,['exam_language'=>'not_exam'])))->toThrow(\Illuminate\Validation\ValidationException::class);
    $response=$report($filters+['page'=>99,'per_page'=>25]);expect($response->getContent())->toStartWith('PK');
    $file=tempnam(sys_get_temp_dir(),'g9-moeys');file_put_contents($file,$response->getContent());$zip=new \ZipArchive;$zip->open($file);
    $doc=new \DOMDocument;$doc->loadXML($zip->getFromName('xl/worksheets/sheet1.xml'));$xp=new \DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $value=fn($ref)=>$xp->evaluate('string(//s:c[@r="'.$ref.'"]/s:is/s:t)');
    expect($value('A5'))->toContain('ថ្នាក់ទី៩')->not->toContain('ថ្នាក់ទី១២');
    expect($value('B7'))->toBe('ក សិស្ស')->and($value('B8'))->toBe('ខ សិស្ស')->and($value('B9'))->toBe('');
    expect($value('C7'))->toBe('ស')->and($value('C8'))->toBe('ប')->and($value('D7'))->toBe('15/02/2010')->and($value('E7'))->toBe('A');
    expect($xp->evaluate('string(//s:c[@r="A7"]/s:v)'))->toBe('1');
    $dates=app(\App\Http\Controllers\ReportsController::class)->moeysKhmerDateLines('2026-12-02',$this->forms->rows(g12Request($this->admin,$filters))->first()->campus);
    expect($value('C10'))->toBe($dates[0])->and($value('C11'))->toBe($dates[1]);
    expect($xp->query('//s:sheetData/s:row[@r="9"]')->length)->toBe(0);
    $workbook=new \DOMDocument;$workbook->loadXML($zip->getFromName('xl/workbook.xml'));expect($workbook->getElementsByTagName('sheet')->length)->toBe(2);
    $wx=new \DOMXPath($workbook);$wx->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    expect($wx->evaluate('string(//s:definedName[@name="_xlnm.Print_Titles"][@localSheetId="0"])'))->toEndWith('!$6:$6');
    $stats=new \DOMDocument;$stats->loadXML($zip->getFromName('xl/worksheets/sheet2.xml'));$statsXp=new \DOMXPath($stats);$statsXp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $statValue=fn($ref)=>$statsXp->evaluate('string(//s:c[@r="'.$ref.'"]/s:is/s:t)');
    $statNumber=fn($ref)=>(int)$statsXp->evaluate('string(//s:c[@r="'.$ref.'"]/s:v)');
    expect($statNumber('A12'))->toBe(2)->and($statNumber('B12'))->toBe(1)->and($statNumber('I12'))->toBe(2)->and($statNumber('J12'))->toBe(1);
    foreach(range('C','H') as $column)expect($statNumber($column.'12'))->toBe(0);
    expect($statValue('A5'))->toBe($value('A4'))->and($statValue('F14'))->toBe($dates[0])->and($statValue('F15'))->toBe($dates[1]);
    expect($statValue('A7'))->toBe('សម្រាប់ឆ្នាំសិក្សា៖ ២០២៦-២០២៧');
    $source=new \ZipArchive;$source->open(resource_path('templates/g9-exam-language-moeys.xlsx'));
    $template=new \DOMDocument;$template->loadXML($source->getFromName('xl/worksheets/sheet2.xml'));$source->close();
    foreach(['cols','mergeCells','pageMargins'] as $element)expect($stats->saveXML($stats->getElementsByTagName($element)->item(0)))->toBe($template->saveXML($template->getElementsByTagName($element)->item(0)));
    if(getenv('G9_MOEYS_QA'))file_put_contents(storage_path('app/private/g9-moeys-students-statistics-qa.xlsx'),$response->getContent());
    $styles=new \DOMDocument;$styles->loadXML($zip->getFromName('xl/styles.xml'));$sx=new \DOMXPath($styles);$sx->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    foreach(['A7','C7','D7','E7'] as $ref){$id=(int)$xp->evaluate('string(//s:c[@r="'.$ref.'"]/@s)')+1;expect($sx->evaluate('string(//s:cellXfs/s:xf['.$id.']/s:alignment/@horizontal)'))->toBe('center');}
    foreach(['B7','C7'] as $ref){$id=(int)$xp->evaluate('string(//s:c[@r="'.$ref.'"]/@s)')+1;$font=(int)$sx->evaluate('string(//s:cellXfs/s:xf['.$id.']/@fontId)')+1;expect($sx->evaluate('string(//s:fonts/s:font['.$font.']/s:name/@val)'))->toBe('Khmer OS Siemreap');}
    foreach(range(0,$zip->numFiles-1) as $i)if(str_ends_with($zip->getNameIndex($i),'.xml'))expect(simplexml_load_string($zip->getFromIndex($i)))->not->toBeFalse();
    $zip->close();unlink($file);
    $user=examLanguageUser(['view','exam-language']);expect(fn()=>$report($filters,$user))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $rows=$this->forms->rows(g12Request($this->admin,$filters));$expanded=new \Illuminate\Database\Eloquent\Collection(array_fill(0,24,$rows->first()));
    $bytes=app(\App\Services\G9ExamLanguageMoeysWorkbook::class)->generate($expanded,'2026-2027','','english');
    file_put_contents($file,$bytes);$zip=new \ZipArchive;$zip->open($file);$xml=$zip->getFromName('xl/worksheets/sheet1.xml');
    expect($xml)->toContain('A1:F34','C32:F32',' (អង់គ្លេស)');$zip->close();unlink($file);
});

it('prints G9 MoEYS lists and statistics matching Excel with format permissions',function(){
    languageReportRecords($this);
    G9ExamLanguageSelection::where('student_id',5)->update(['exam_language'=>'khmer','reason'=>null]);
    $filters=['academic_year_id'=>1,'campus_id'=>1,'exam_language'=>'khmer'];
    $report=fn($type,$format,$f,$user=null)=>$this->controller->report(g12Request($user??$this->admin,$f),$type,$format,$this->forms,new G9ExamLanguageReports);
    $service=new \App\Services\G9ExamLanguageMoeysReport;
    foreach(['khmer','english'] as $language){
        G9ExamLanguageSelection::whereIn('student_id',[1,5])->update(['exam_language'=>$language]);$filters['exam_language']=$language;
        $rows=$this->forms->rows(g12Request($this->admin,$filters));
        $list=$service->pages($rows,'2026-2027',$language);$stats=$service->statistics($rows,'2026-2027',$language);
        expect(count($list))->toBe(1)->and(count($list[0]['rows']))->toBe(2);
        expect($list[0]['heading'][5])->toContain('ថ្នាក់ទី៩')->not->toContain('ថ្នាក់ទី១២');
        expect(count($stats[0]['counts']))->toBe(11)->and(count($stats[0]['headers']))->toBe(3);
        expect($stats[0]['counts'][0])->toBe('2')->and($stats[0]['counts'][8])->toBe('2');
        expect(array_slice($stats[0]['footer'],0,2))->toBe(array_slice($list[0]['footer'],0,2));
        foreach(['moeys-list','moeys-statistics'] as $type){
            $print=$report($type,'print',$filters)->getContent();expect($print)->toContain('A4 portrait',$type==='moeys-list'?'បញ្ជីឈ្មោះសិស្សថ្នាក់ទី៩ (MoEYS)':'ស្ថិតិសិស្សថ្នាក់ទី៩ (MoEYS)');
            $pdf=$report($type,'pdf',$filters);expect($pdf->getContent())->toStartWith('%PDF-');
            foreach(['campus_id','exam_language'] as $key)expect(fn()=>$report($type,'print',array_diff_key($filters,[$key=>true])))->toThrow(\Illuminate\Validation\ValidationException::class);
            if(getenv('G9_MOEYS_PRINT_QA')){
                file_put_contents(storage_path('app/private/g9-'.$type.'-'.$language.'.pdf'),$pdf->getContent());
                file_put_contents(storage_path('app/private/g9-'.$type.'-'.$language.'.html'),$print);
            }
        }
        $expanded=new \Illuminate\Database\Eloquent\Collection(array_fill(0,52,$rows->first()));$pages=$service->pages($expanded,'2026-2027',$language);
        expect(array_map(fn($page)=>count($page['rows']),$pages))->toBe([22,30]);
        expect(array_column($pages,'show_heading'))->toBe([true,false]);
        expect(view('g12-national-exams.moeys-list-page',['page'=>$pages[1]])->render())->not->toContain('moeys-motto','<h1>');
    }
    $printOnly=examLanguageUser(['view','exam-language','exam-language-reports-print']);
    foreach(['moeys-list','moeys-statistics'] as $type){expect($report($type,'print',$filters,$printOnly)->status())->toBe(200);expect(fn()=>$report($type,'pdf',$filters,$printOnly))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);}
    DB::table('access_user_permission_overrides')->where('user_id',$printOnly->id)->delete();
    $pdfOnly=examLanguageUser(['view','exam-language','exam-language-reports-pdf']);
    foreach(['moeys-list','moeys-statistics'] as $type){expect($report($type,'pdf',$filters,$pdfOnly)->status())->toBe(200);expect(fn()=>$report($type,'print',$filters,$pdfOnly))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);}
});

function languageReportRecords($test)
{
    DB::table('tb_session')->insert([['id'=>1,'session_short_name'=>'M'],['id'=>2,'session_short_name'=>'III'],['id'=>3,'session_short_name'=>'A']]);
    DB::table('tb_student_enrollment')->where('id',1)->update(['session_id'=>1]);
    DB::table('tb_student_enrollment')->where('id',2)->update(['session_id'=>2]);
    DB::table('tb_student')->where('id',1)->update(['gender'=>'male','full_name_kh'=>'សិស្សទីមួយ']);
    DB::table('tb_student')->where('id',2)->update(['gender'=>'female','full_name_kh'=>'សិស្សទីពីរ']);
    foreach([5,6] as $id){
        DB::table('tb_student')->insert(['id'=>$id,'student_id'=>'000'.$id,'full_name_en'=>'Report Student '.$id,'full_name_kh'=>'សិស្សសាកល្បង','gender'=>$id===5?'ស្រី':'male']);
        DB::table('tb_student_enrollment')->insert(['student_id'=>$id,'campus_id'=>1,'grade_id'=>1,'academic_year_id'=>1,'class_id'=>1,'session_id'=>$id===5?3:null]);
    }
    foreach([1=>'khmer',2=>'english',5=>'not_exam'] as $student=>$language)G9ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$student,'exam_language'=>$language,'reason'=>$language==='not_exam'?'Abroad':null,'updated_by'=>1]);
    return $test->forms->rows(g12Request($test->admin,['academic_year_id'=>1]));
}

it('reconciles language totals by campus, study group and gender without treating missing choices as Not Exam',function(){
    $rows=languageReportRecords($this);$reports=new G9ExamLanguageReports;
    $campus=$reports->pages($rows,'2026-2027','campus');
    expect($campus)->toHaveCount(2);
    $counts=array_map(fn($r)=>array_column($r['cells'],'value'),$campus[0]['tables'][0]['rows']);
    expect($counts[0][1])->toBe(1)->and($counts[1][1])->toBe(0)->and($counts[2][1])->toBe(1)->and($counts[3][1])->toBe(1)->and($counts[4][1])->toBe(3);
    $all=$reports->pages($rows,'2026-2027','all');$total=array_column($all[0]['tables'][0]['rows'][2]['cells'],'value');
    expect($total)->toHaveCount(22)->and(array_slice($total,2))->toBe([4,2,1,0,0,0,1,1,0,0,1,1,0,0,1,0,1,1,1,1]);
    expect(implode(' ',$all[0]['notes']))->toContain('មិនទាន់ជ្រើសរើសភាសាប្រឡង៖ 1','មិនទាន់កំណត់ក្រុម M/A/III៖ 1');
    expect($all[0]['orientation'])->toBe('landscape')->and($campus[0]['orientation'])->toBe('portrait');
});

it('exports list, campus and all-campus reports as print, native Excel and Khmer PDF',function(){
    languageReportRecords($this);$reports=new G9ExamLanguageReports;
    G9ExamLanguageSelection::where('student_id',1)->update(['phone_number'=>'011 989 898']);
    \Illuminate\Support\Facades\Storage::fake('public');
    $image=imagecreatetruecolor(200,120);imagefill($image,0,0,imagecolorallocate($image,35,65,110));imagestring($image,5,80,50,'WIS',imagecolorallocate($image,255,255,255));ob_start();imagepng($image);$logo=ob_get_clean();imagedestroy($image);
    \Illuminate\Support\Facades\Storage::disk('public')->put('test-report-logo.png',$logo);
    DB::table('tb_branding_setting')->insert(['report_logo_1_path'=>'test-report-logo.png']);
    foreach(['list','campus','all'] as $type){
        $request=fn()=>g12Request($this->admin,['academic_year_id'=>1,'per_page'=>25,'page'=>99]);
        $print=$this->controller->report($request(),$type,'print',$this->forms,$reports);
        expect($print->getContent())->toContain(G9ExamLanguageReports::TITLES[$type],'language-report-table');
        $excel=$this->controller->report($request(),$type,'excel',$this->forms,$reports);
        expect($excel->getContent())->toStartWith('PK')->and($excel->headers->get('Content-Type'))->toContain('spreadsheetml');
        $temp=tempnam(sys_get_temp_dir(),'language-xlsx-');file_put_contents($temp,$excel->getContent());
        $zip=new ZipArchive;$zip->open($temp);$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
        if($type!=='list'){
            expect($zip->getFromName('xl/media/language-logo.png'))->toBe($logo);
            expect($zip->getFromName('xl/drawings/language1.xml'))->toContain('School report logo');
        }
        foreach(range(0,$zip->numFiles-1) as $entry){
            $name=$zip->getNameIndex($entry);if(str_ends_with($name,'.xml')||str_ends_with($name,'.rels'))expect(simplexml_load_string($zip->getFromIndex($entry)))->not->toBeFalse();
        }
        if($type!=='list')expect($sheet)->toContain(G9ExamLanguageReports::TITLES[$type],'paperSize="9"');
        if($type==='list'){
            expect($sheet)->toContain('00123','t="inlineStr"');
            expect(substr_count($zip->getFromName('xl/workbook.xml'),'<sheet '))->toBe(4);
            expect($zip->getFromName('xl/worksheets/sheet2.xml'))->toContain('Student 2')->not->toContain('00123');
            expect($zip->getFromName('xl/worksheets/sheet3.xml'))->toContain('Abroad');
            expect($zip->getFromName('xl/worksheets/sheet4.xml'))->not->toContain('#REF!','<f');
            foreach([1=>'khmer',2=>'english',3=>'not_exam'] as $sheetNumber=>$language){
                $doc=new \DOMDocument;$doc->loadXML($zip->getFromName('xl/worksheets/sheet'.$sheetNumber.'.xml'));$xp=new \DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                $text=fn($ref)=>$xp->evaluate('string(//s:c[@r="'.$ref.'"]/s:is/s:t)');
                expect($text('L5'))->toBe($sheetNumber===1?'011 989 898':'');
                expect($text('R4'))->toBe('សាខា');
                $studentId=['khmer'=>1,'english'=>2,'not_exam'=>5][$language];
                $campus=DB::table('tb_student_enrollment as e')->join('tb_school_info as c','c.id','=','e.campus_id')->where('e.student_id',$studentId)->value('c.campus_name_en');
                expect($text('R5'))->toBe($campus)->and($text('Q5'))->toBe(['khmer'=>'Khmer','english'=>'English','not_exam'=>'Not Exam'][$language]);
                expect($text('S5'))->toBe($language==='not_exam'?'Abroad':'');
                expect($xp->evaluate('string(//s:dimension/@ref)'))->toBe('B1:S5');
                expect($xp->evaluate('string(//s:mergeCell[1]/@ref)'))->toBe('B1:S1');
            }

            foreach(range(1,4) as $n){$doc=new \DOMDocument;$doc->loadXML($zip->getFromName('xl/worksheets/sheet'.$n.'.xml'));$xp=new \DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');foreach($xp->query('//s:sheetData/s:row') as $row){$previous=0;foreach($xp->query('s:c',$row) as $cell){$column=0;foreach(str_split(preg_replace('/\d+$/','',$cell->getAttribute('r'))) as $letter)$column=$column*26+ord($letter)-64;expect($column)->toBeGreaterThan($previous);$previous=$column;}}}
        }
        if($type==='all')expect($sheet)->toContain('orientation="landscape"','mergeCell');
        $zip->close();unlink($temp);
        $pdf=$this->controller->report($request(),$type,'pdf',$this->forms,$reports);
        expect($pdf->getContent())->toStartWith('%PDF')->and($pdf->headers->get('Cache-Control'))->toContain('no-store');
        if(getenv('G9_REPORT_QA')){
            file_put_contents(storage_path('app/private/g9-language-report-'.$type.'.html'),$print->getContent());
            file_put_contents(storage_path('app/private/g9-language-report-'.$type.'.xlsx'),$excel->getContent());
            file_put_contents(storage_path('app/private/g9-language-report-'.$type.'.pdf'),$pdf->getContent());
        }
    }
});

it('paginates long lists without splitting student rows or losing overall statistics',function(){
    $rows=languageReportRecords($this);$reports=new G9ExamLanguageReports;
    // Synthetic large report collection, independent of the on-screen pagination.
    $expanded=collect();for($i=0;$i<8;$i++)foreach($rows as $row)$expanded->push($row);
    $pages=$reports->pages($expanded,'2026-2027','list');
    expect($pages)->toHaveCount(2)->and($pages[0]['tables'][0]['rows'])->toHaveCount(25)->and($pages[1]['tables'][0]['rows'])->toHaveCount(7);
    expect($pages[1]['tables'][0]['rows'][0]['cells'][0]['value'])->toBe(26);
});

it('honors report filters, workspace access, and keeps reporting read only',function(){
    languageReportRecords($this);$reports=new G9ExamLanguageReports;
    $user=examLanguageUser(['view','exam-language','exam-language-reports-print']);$before=G9ExamLanguageSelection::get()->toJson();
    $request=g12Request($user,['academic_year_id'=>1,'campus_id'=>2]);
    $html=$this->controller->report($request,'list','print',$this->forms,$reports)->getContent();
    expect($html)->toContain('Student 2')->not->toContain('Existing school name');
    expect(G9ExamLanguageSelection::get()->toJson())->toBe($before);
    $denied=new User(['id'=>999]);
    expect(fn()=>$this->controller->report(g12Request($denied,['academic_year_id'=>1]),'list','print',$this->forms,$reports))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});

it('requires each report format permission independently and permits authorized cross campus exports',function(){
    languageReportRecords($this);$reports=new G9ExamLanguageReports;
    $user=examLanguageUser(['view','exam-language']);
    foreach(['print','excel','pdf'] as $format){
        foreach(['list','campus','all'] as $type)expect(fn()=>$this->controller->report(g12Request($user,['academic_year_id'=>1,'campus_id'=>2]),$type,$format,$this->forms,$reports))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    }
    foreach(['print','excel','pdf'] as $format){
        $permission=DB::table('access_permissions')->where('code','g9-national-exams.exam-language-reports-'.$format)->value('id');
        DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>$permission,'allowed'=>true]);
        $response=$this->controller->report(g12Request($user,['academic_year_id'=>1,'campus_id'=>2]),'list',$format,$this->forms,$reports);
        expect($response->getStatusCode())->toBe(200);
        if($format==='print')expect($response->getContent())->toContain('Student 2');
        DB::table('access_user_permission_overrides')->where('permission_id',$permission)->delete();
    }
});

it('summarizes language and gender across all filtered pages',function(){
    languageReportRecords($this);
    foreach(range(100,125) as $id){
        DB::table('tb_student')->insert(['id'=>$id,'student_id'=>(string)$id,'full_name_en'=>'Summary student '.$id,'gender'=>'male']);
        DB::table('tb_student_enrollment')->insert(['student_id'=>$id,'campus_id'=>1,'grade_id'=>1,'academic_year_id'=>1,'class_id'=>1]);
        G9ExamLanguageSelection::create(['academic_year_id'=>1,'student_id'=>$id,'exam_language'=>'khmer','updated_by'=>1]);
    }
    $view=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1,'page'=>2]),$this->forms);
    expect($view->getData()['records']->count())->toBe(5)
        ->and($view->getData()['languageSummary'])->toBe([
            'khmer'=>['total'=>27,'male'=>27,'female'=>0],
            'english'=>['total'=>1,'male'=>0,'female'=>1],
            'not_exam'=>['total'=>1,'male'=>0,'female'=>1],
            'unselected'=>['total'=>1,'male'=>1,'female'=>0],
        ]);
    $filtered=$this->controller->index(g12Request($this->admin,['academic_year_id'=>1,'campus_id'=>2]),$this->forms)->getData()['languageSummary'];
    expect($filtered['english'])->toBe(['total'=>1,'male'=>0,'female'=>1])->and($filtered['khmer']['total'])->toBe(0);
});

it('filters language choices and not selected consistently in the list and reports',function(){
    languageReportRecords($this);$reports=new G9ExamLanguageReports;
    foreach(['khmer'=>1,'english'=>2,'not_exam'=>5,'unselected'=>6] as $language=>$student){
        $request=g12Request($this->admin,['academic_year_id'=>1,'exam_language'=>$language]);
        expect($this->forms->rows($request)->pluck('student_id')->all())->toBe([$student]);
        $view=$this->controller->index($request,$this->forms);
        expect($view->getData()['records']->total())->toBe(1)->and($view->getData()['printCount'])->toBe(1);
        $html=$this->controller->report($request,'list','print',$this->forms,$reports)->getContent();
        expect(substr_count($html,'class="left"'))->toBe(2);
    }
    expect(fn()=>$this->controller->index(g12Request($this->admin,['academic_year_id'=>1,'exam_language'=>'other']),$this->forms))->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('prints both blank language contracts from the supplied templates with print authorization',function(){
    foreach(['khmer','english'] as $language){
        $response=$this->controller->blankContract(g12Request($this->admin,[]),$language);
        $expected='data:image/jpeg;base64,'.base64_encode(file_get_contents(resource_path('templates/g9-exam-language-contract-'.$language.'.jpg')));
        expect($response->getContent())->toContain($expected,'size:A4 portrait','Blank form','data-contract-print')->not->toContain('Student 1','00123');
        expect($response->headers->get('Cache-Control'))->toContain('no-store');
        if(getenv('G9_CONTRACT_QA'))file_put_contents(storage_path('app/private/g9-contract-'.$language.'.html'),$response->getContent());
    }
    expect(fn()=>$this->controller->blankContract(g12Request($this->admin,[]),'invalid'))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $user=examLanguageUser(['view','exam-language']);
    expect(fn()=>$this->controller->blankContract(g12Request($user,[]),'khmer'))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $user=examLanguageUser(['view','exam-language','exam-language-reports-print']);
    expect($this->controller->blankContract(g12Request($user,[]),'english')->status())->toBe(200);
});

it('downloads both blank contract PDFs and enforces the separate PDF permission',function(){
    foreach(['khmer','english'] as $language){
        $response=$this->controller->blankContract(g12Request($this->admin,['format'=>'pdf']),$language);
        expect($response->getContent())->toStartWith('%PDF')->and($response->headers->get('Content-Type'))->toBe('application/pdf');
        expect($response->headers->get('Content-Disposition'))->toContain('attachment;','contract-'.$language.'.pdf');
        expect($response->headers->get('Cache-Control'))->toContain('no-store');
        if(getenv('G9_CONTRACT_QA'))file_put_contents(storage_path('app/private/g9-contract-'.$language.'.pdf'),$response->getContent());
    }
    $printOnly=examLanguageUser(['view','exam-language','exam-language-reports-print']);
    expect(fn()=>$this->controller->blankContract(g12Request($printOnly,['format'=>'pdf']),'khmer'))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $pdfOnly=examLanguageUser(['view','exam-language','exam-language-reports-pdf']);
    expect($this->controller->blankContract(g12Request($pdfOnly,['format'=>'pdf']),'english')->status())->toBe(200);
});
