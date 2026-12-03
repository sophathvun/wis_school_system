<?php

use App\Models\{AcademicYear, Grade, SchoolInfo, Student, StudentEnrollment};

function studentListColumnTestRow(): StudentEnrollment {
    $row=new StudentEnrollment(['grade_id'=>1,'class_id'=>1]);
    $row->setRelation('student',new Student(['student_id'=>'17020041','full_name_en'=>'TEST STUDENT','full_name_kh'=>'សិស្ស សាកល្បង','gender'=>'female']));
    $row->setRelation('grade',new Grade(['grade'=>'Grade 1','grade_short_name'=>'1']));
    $row->setRelation('schoolClass',(object)['class_name'=>'B']);
    $row->setRelation('campus',new SchoolInfo(['campus_name_en'=>'BCH']));
    $row->setRelation('session',(object)['session_short_name'=>'III']);
    $row->setRelation('academicYear',new AcademicYear(['academic_year'=>'2026-2027']));
    $row->student->setRelation('familyMembers',collect());
    return $row;
}

it('aligns student IDs and genders with the headers in each student list print format',function($format,$pdfMode){
    $row=studentListColumnTestRow();
    $html=view('reports.print-student-list',[
        'enrollments'=>collect([$row]),'academicYear'=>new AcademicYear(['academic_year'=>'2026-2027']),
        'branding'=>null,'filters'=>['print_format'=>$format,'report_date'=>'2026-12-03'],'pdfMode'=>$pdfMode,
    ])->render();
    $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xpath=new DOMXPath($dom);
    $values=fn($path)=>array_map(fn($node)=>trim($node->textContent),iterator_to_array($xpath->query($path)));
    $headers=$values('//table/thead/tr/th');$cells=$values('//table/tbody/tr/td');
    if($format==='internal'){
        expect($headers)->toBe(['No.','Full-Name','នាមត្រកូល និងនាមខ្លួន','Student ID','Gender','Grade','Group','Remarks']);
        expect($cells)->toBe(['1','TEST STUDENT','សិស្ស សាកល្បង','17020041','F','1B','III','']);
    }else{
        expect($headers)->toHaveCount(7)->and($cells)->toBe(['1','17020041','សិស្ស សាកល្បង','ស្រី','1B','III','']);
    }
})->with(['internal','moeys'])->with(['print'=>false,'pdf'=>true]);

it('keeps contact names IDs genders and phone values aligned in print and PDF layouts',function($format,$pdfMode){
    $row=studentListColumnTestRow();$row->student->home_phone='011 989 898';
    $html=view('reports.print-student-contact-list',[
        'enrollments'=>collect([$row]),'academicYear'=>$row->academicYear,'branding'=>null,
        'filters'=>['print_format'=>$format,'report_date'=>'2026-12-03'],'pdfMode'=>$pdfMode,
    ])->render();
    $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xpath=new DOMXPath($dom);
    $values=fn($path)=>array_map(fn($node)=>trim($node->textContent),iterator_to_array($xpath->query($path)));
    $headers=$values('//table/thead/tr/th');$cells=$values('//table/tbody/tr/td');
    if($format==='internal'){
        expect(array_slice($headers,0,5))->toBe(['No.','នាមត្រកូល និងនាមខ្លួន','Full-Name','Student ID','Gender']);
        expect($cells)->toBe(['1','សិស្ស សាកល្បង','TEST STUDENT','17020041','F',...($pdfMode?[]:['1B']),'III','+85511989898','-','-']);
    }else{
        expect($cells)->toBe(['1','17020041','សិស្ស សាកល្បង','ស្រី','III','+85511989898','-','-']);
    }
    expect(count($headers))->toBe(count($cells));
})->with(['internal','moeys'])->with(['print'=>false,'pdf'=>true]);

it('exports Excel IDs after name columns with matching cell values and formatting',function($type,$isMoeys){
    $row=studentListColumnTestRow();$row->student->home_phone='011 989 898';
    $xml=(new ReflectionMethod(\App\Http\Controllers\ReportsController::class,'enrollmentsWorksheetXml'))
        ->invoke(new \App\Http\Controllers\ReportsController,collect([$row]),'Student List',false,$isMoeys,'2026-12-03',$type);
    $dom=new DOMDocument();expect($dom->loadXML($xml))->toBeTrue();$xpath=new DOMXPath($dom);
    $xpath->registerNamespace('x','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $values=fn($rowNumber)=>array_map(fn($node)=>$node->textContent,iterator_to_array($xpath->query('//x:row[@r="'.$rowNumber.'"]/x:c/x:is/x:t')));
    $headers=$values(9);$cells=$values(10);
    if($isMoeys){
        expect(array_slice($cells,0,3))->toBe(['1','17020041','សិស្ស សាកល្បង']);
    }else{
        $names=$type==='student-contact-list'?['សិស្ស សាកល្បង','TEST STUDENT']:['TEST STUDENT','សិស្ស សាកល្បង'];
        expect($headers[3])->toBe('Student ID')->and(array_slice($cells,0,5))->toBe(['1',...$names,'17020041','F']);
        expect($xpath->evaluate('string(//x:row[@r="10"]/x:c[@r="D10"]/@s)'))->toBe('5');
        $khmerColumn=$type==='student-contact-list'?'B10':'C10';
        expect($xpath->evaluate('string(//x:row[@r="10"]/x:c[@r="'.$khmerColumn.'"]/@s)'))->toBe('4');
    }
    expect(count($headers))->toBe(count($cells));
    if($type==='student-contact-list')expect(array_slice($cells,-3))->toBe(['+85511989898','-','-']);
})->with(['student-list','student-contact-list'])->with(['internal'=>false,'moeys'=>true]);
