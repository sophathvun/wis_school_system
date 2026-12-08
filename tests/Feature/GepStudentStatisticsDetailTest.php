<?php

use App\Support\GepStudentStatisticsDetail;
use Carbon\CarbonImmutable;

function gepStatisticsRecord(int $id, int $campus, string $group, string $gender, string $type='old', string $status='active', ?string $withdrawn=null): object
{
    return (object)[
        'id'=>$id,'campus_id'=>$campus,'level_id'=>1,'class_id'=>1,'class_type_id'=>1,
        'campus'=>(object)['campus_name_en'=>$campus===1?'BCH':'STD'],
        'level'=>(object)['level_name'=>'Level 1'],'schoolClass'=>(object)['class_name'=>'A'],
        'classType'=>(object)['type_name'=>'Part-Time'],'group'=>(object)['group_code'=>$group,'session_name'=>''],
        'gepStudent'=>(object)['profile'=>['gender'=>$gender]],'student_type'=>$type,'enrollment_status'=>$status,'payment_status'=>null,
        'enrolled_on'=>CarbonImmutable::parse('2026-09-01'),'withdrawn_on'=>$withdrawn?CarbonImmutable::parse($withdrawn):null,
    ];
}

it('calculates campus and grand totals from records rather than sample figures', function(){
    $records=collect([
        gepStatisticsRecord(1,1,'M','F','new'),gepStatisticsRecord(2,1,'A','M'),
        gepStatisticsRecord(3,2,'E','female'),gepStatisticsRecord(4,2,'E','M','new'),
        gepStatisticsRecord(5,1,'M','M','old','withdrawn','2026-11-05'),
        gepStatisticsRecord(6,1,'M','M','old','pending'),
    ]);
    $future=gepStatisticsRecord(7,1,'M','F');$future->enrolled_on=CarbonImmutable::parse('2026-12-01');$records->push($future);
    $october=gepStatisticsRecord(8,1,'A','F','old','withdrawn','2026-10-01');
    $december=gepStatisticsRecord(9,2,'E','F','old','withdrawn','2026-12-01');
    $withdrawals=collect([$records[4],$records[4],$october,$december]);
    $records[0]->payment_status='paid';$records[1]->payment_status='unpaid';
    $data=app(GepStudentStatisticsDetail::class)->summarize($records,$withdrawals,'2026-11');
    expect($data['grand'])->toBe([
        'm_total'=>1,'m_female'=>1,'a_total'=>1,'a_female'=>0,'e_total'=>2,'e_female'=>1,
        'total'=>4,'female'=>2,'old'=>2,'new'=>2,'monthly'=>1,'cumulative'=>2,'paid'=>1,'unpaid'=>1,
    ]);
    expect($data['campusRows'])->toHaveCount(2);
    foreach(array_keys($data['grand']) as $key)
        expect(array_sum(array_column(array_column($data['campusRows'],'counts'),$key)))->toBe($data['grand'][$key]);
});

it('includes a student before a later withdrawal and retains earlier withdrawals after re-enrollment', function(){
    $current=gepStatisticsRecord(1,1,'E','F','old','withdrawn','2026-12-01');
    $earlier=gepStatisticsRecord(2,1,'M','F','old','withdrawn','2026-10-01');
    $data=app(GepStudentStatisticsDetail::class)->summarize(collect([$current]),collect([$current,$earlier]),'2026-11');
    expect($data['grand']['total'])->toBe(1)->and($data['grand']['female'])->toBe(1)
        ->and($data['grand']['monthly'])->toBe(0)->and($data['grand']['cumulative'])->toBe(1);
});

it('sorts levels and classes in natural ascending order within each campus',function(){
    $records=collect();
    foreach([[10,'B'],[2,'B'],[1,'A'],[2,'A'],[11,'A']] as $id=>[$level,$class]){
        $record=gepStatisticsRecord($id+1,1,'M','F');
        $record->level_id=$level;$record->class_id=ord($class);
        $record->level->level_name='Level '.$level;$record->schoolClass->class_name=$class;
        $records->push($record);
    }
    $data=app(GepStudentStatisticsDetail::class)->summarize($records,collect(),'2026-11');
    expect(array_column($data['campusRows'][0]['rows'],'level'))->toBe([
        'Level 1 - A','Level 2 - A','Level 2 - B','Level 10 - B','Level 11 - A',
    ]);
});

it('follows configured level order before sorting classes A to Z',function(){
    $records=collect();
    foreach([['Level 1',3,'A'],['YL2',2,'A'],['YL1',1,'B'],['YL1',1,'A']] as $id=>[$name,$order,$class]){
        $record=gepStatisticsRecord($id+1,1,'M','F');
        $record->level_id=$order;$record->class_id=ord($class);
        $record->level->level_name=$name;$record->level->sort_order=$order;
        $record->schoolClass->class_name=$class;$records->push($record);
    }
    $data=app(GepStudentStatisticsDetail::class)->summarize($records,collect(),'2026-11');
    expect(array_column($data['campusRows'][0]['rows'],'level'))->toBe([
        'YL1 - A','YL1 - B','YL2 - A','Level 1 - A',
    ]);
});

it('renders the sample columns and payment counts in print and PDF markup',function(){
    $data=app(GepStudentStatisticsDetail::class)->summarize(collect([gepStatisticsRecord(1,1,'M','F')]),collect(),'2026-11');
    $html=view('gep.student-statistics-detail-print',$data+['title'=>'Student Statistics for November 2026','termLabel'=>'2026 / Term 1','logo'=>null,'pdfExport'=>true])->render();
    expect($html)->toContain('Group M','Group A','Group E','Grand Total','Monthly','Cumulative','Paid','Unpaid','S. Total','size:A4 landscape');
    $doc=new DOMDocument;@$doc->loadHTML($html);$xp=new DOMXPath($doc);
    expect($xp->evaluate('string(//tbody/tr[2]/td[16])'))->toBe('0');
    expect($xp->evaluate('string(//tbody/tr[2]/td[17])'))->toBe('0');
    expect($xp->query('//thead/tr[1]/*')->length)->toBe(13);
    $temp=storage_path('app/private/gep-statistics-detail-pdf');if(!is_dir($temp))mkdir($temp,0755,true);
    $pdf=new Mpdf\Mpdf(['format'=>'A4-L','tempDir'=>$temp]);
    $pdf->WriteHTML(view('gep.student-statistics-detail-pdf',$data+['title'=>'Student Statistics for November 2026','termLabel'=>'2026 / Term 1','logo'=>null])->render());
    expect($pdf->page)->toBe(1);
});

it('exports grouped statistics headers numeric totals and payment formulas to Excel',function(){
    $data=app(GepStudentStatisticsDetail::class)->summarize(collect([
        gepStatisticsRecord(1,1,'M','F','new'),gepStatisticsRecord(2,2,'E','M'),
    ]),collect(),'2026-11');
    $data['campusRows'][0]['rows'][0]['counts']['paid']=1;
    $data['campusRows'][0]['counts']['paid']=1;$data['grand']['paid']=1;
    $data+=['title'=>'Student Statistics for November 2026','termLabel'=>'2026 / Term 1','logo'=>null];
    $bytes=app(App\Support\GepStatisticsDetailExport::class)->xlsx($data);
    $path=tempnam(sys_get_temp_dir(),'gep-statistics-test-');file_put_contents($path,$bytes);$zip=new ZipArchive;
    try{
        expect($zip->open($path))->toBeTrue();
        foreach(['xl/styles.xml','xl/workbook.xml','xl/worksheets/sheet1.xml'] as $part)
            expect(simplexml_load_string($zip->getFromName($part)))->not->toBeFalse();
        $doc=new DOMDocument;$doc->loadXML($zip->getFromName('xl/worksheets/sheet1.xml'));$xp=new DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        expect($xp->evaluate('string(//s:c[@r="D4"]/s:is/s:t)'))->toBe('Group M');
        expect($xp->query('//s:mergeCell[@ref="D4:E4"]')->length)->toBe(1);
        expect($xp->query('//s:mergeCell[@ref="O4:O5"]')->length)->toBe(1);
        expect($xp->evaluate('string(//s:c[@r="A6"]/s:is/s:t)'))->toBe('BCH');
        expect($xp->evaluate('string(//s:c[@r="D7"]/s:v)'))->toBe('1');
        expect($xp->evaluate('string(//s:c[@r="F7"]/s:is/s:t)'))->toBe('');
        expect($xp->evaluate('string(//s:c[@r="G7"]/s:is/s:t)'))->toBe('');
        expect($xp->query('//s:c[@r="F7" or @r="G7"]/s:v')->length)->toBe(0);
        expect($xp->evaluate('string(//s:c[@r="I10"]/s:v)'))->toBe('0');
        expect($xp->evaluate('string(//s:c[@r="P7"]/s:v)'))->toBe('1');
        expect($xp->evaluate('string(//s:c[@r="Q7"]/s:v)'))->toBe('0');
        expect($xp->evaluate('string(//s:c[@r="P8"]/s:f)'))->toBe('SUM(P7:P7)');
        expect($xp->evaluate('string(//s:c[@r="Q12"]/s:f)'))->toBe('SUM(Q8,Q11)');
        expect($xp->evaluate('string(//s:c[@r="J12"]/s:v)'))->toBe('2');
        expect($xp->evaluate('string(//s:c[@r="J7"]/s:f)'))->toBe('SUM(D7,F7,H7)');
        expect($xp->evaluate('string(//s:c[@r="K7"]/s:f)'))->toBe('SUM(E7,G7,I7)');
        expect($xp->evaluate('string(//s:c[@r="D8"]/s:f)'))->toBe('SUM(D7:D7)');
        expect($xp->evaluate('string(//s:c[@r="J12"]/s:f)'))->toBe('SUM(J8,J11)');
        expect($xp->query('//s:c[@r="P7" or @r="Q7"]/s:f')->length)->toBe(0);
        expect($zip->getFromName('xl/workbook.xml'))->toContain('calcMode="auto"');
        expect($xp->query('//s:pageSetup[@orientation="landscape"]')->length)->toBe(1);
        expect($zip->getFromName('xl/workbook.xml'))->toContain("'Student Statistics'!$4:$5");
        expect($zip->getFromName('xl/styles.xml'))->toContain('FF8EB4DF','FF205B69');
    }finally{$zip->close();unlink($path);}
});

it('leaves zero-student group cells blank while showing zero females in populated groups',function(){
    $data=app(GepStudentStatisticsDetail::class)->summarize(collect([gepStatisticsRecord(1,1,'E','M')]),collect(),'2026-11');
    foreach(['gep.student-statistics-detail-print','gep.student-statistics-detail-pdf'] as $view){
        $html=view($view,$data+['title'=>'Statistics','termLabel'=>'2026 / Term 1','logo'=>null,'pdfExport'=>true])->render();
        $doc=new DOMDocument;@$doc->loadHTML($html);$xp=new DOMXPath($doc);
        foreach([4,5,6,7] as $column)expect($xp->evaluate('string(//tbody/tr[2]/td['.$column.'])'))->toBe('');
        expect($xp->evaluate('string(//tbody/tr[2]/td[8])'))->toBe('1');
        expect($xp->evaluate('string(//tbody/tr[2]/td[9])'))->toBe('0');
    }
});


it('formats campus province and report date above both signatories',function(){
    $schools=collect();
    foreach([1=>'Phnom Penh',2=>'Preah Sihanouk'] as $id=>$province){
        $school=new App\Models\SchoolInfo;$school->id=$id;
        $school->setRelation('addressProvince',new App\Models\Province(['province_name_en'=>$province]));$schools->push($school);
    }
    $data=['filters'=>['report_date'=>'2026-12-15'],'campuses'=>$schools,'campusRows'=>[
        ['name'=>'BKK','rows'=>[['campus_id'=>1]]],['name'=>'SHV','rows'=>[['campus_id'=>2]]],
    ]];
    $blocks=App\Support\GepStatisticsSignatories::blocks($data);
    expect($blocks[0]['date_line'])->toBe('Phnom Penh, December 15, 2026.')
        ->and($blocks[1]['date_line'])->toBe('Preah Sihanouk Ville, December 15, 2026.');
    $html=view('gep._statistics-signatories',$data)->render();
    expect($html)->toContain('Phnom Penh, December 15, 2026.','Preah Sihanouk Ville, December 15, 2026.');
    expect(substr_count($html,'Phnom Penh, December 15, 2026.'))->toBe(2)
        ->and(substr_count($html,'Preah Sihanouk Ville, December 15, 2026.'))->toBe(2);
    expect(strpos($html,'Phnom Penh, December 15, 2026.'))->toBeLessThan(strpos($html,'Prepared By'));
    $rows=App\Support\GepStatisticsSignatories::excelRows($data,18);
    expect($rows[2]['values'][0])->toBe('Phnom Penh, December 15, 2026.')
        ->and($rows[2]['values'][9])->toBe('Phnom Penh, December 15, 2026.')
        ->and($rows[2]['merges'])->toBe([[0,8],[9,17]])
        ->and($rows[3]['values'][0])->toBe('Prepared By')->and($rows[3]['values'][9])->toBe('Approved By');
});


it('includes undated withdrawn students in cumulative dropouts without inventing a monthly date',function(){
    $undated=gepStatisticsRecord(1,1,'E','F','old','withdrawn');
    $dated=gepStatisticsRecord(2,1,'M','M','old','withdrawn','2026-11-08');
    $future=gepStatisticsRecord(3,1,'M','M','old','withdrawn');$future->enrolled_on=CarbonImmutable::parse('2026-12-01');
    $data=app(GepStudentStatisticsDetail::class)->summarize(collect([$undated,$dated,$future]),collect([$undated,$undated,$dated,$future]),'2026-11');
    expect($data['grand']['cumulative'])->toBe(2)->and($data['grand']['monthly'])->toBe(1)->and($data['grand']['total'])->toBe(0);
});
