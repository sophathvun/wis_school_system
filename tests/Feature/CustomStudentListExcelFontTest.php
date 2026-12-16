<?php

use App\Http\Controllers\ReportsController;
use App\Models\{Student,StudentEnrollment,Country};

it('assigns the Khmer OS Siemreap font to every Khmer value in custom student list Excel exports',function(){
    $student=(new Student(['student_id'=>'001234','full_name_en'=>'TEST STUDENT','full_name_kh'=>'សិស្ស សាកល្បង','gender_kh'=>'ប្រុស','date_of_birth'=>'2012-10-05','remarks'=>'ចំណាំ Test']))
        ->setRelation('familyMembers',collect())->setRelation('nationalityCountry',new Country(['nationality_name_kh'=>'ខ្មែរ']));
    $row=(new StudentEnrollment())->setRelation('student',$student);
    $keys=['student_id','full_name_en','full_name_kh','gender_kh','date_of_birth_kh','nationality_kh','remarks'];
    $controller=new ReportsController;
    $xml=(new ReflectionMethod($controller,'getStudentListWorksheetXml'))->invoke($controller,collect([$row]),array_map(fn($key)=>['key'=>$key,'label'=>$key],$keys));
    $styles=(new ReflectionMethod($controller,'xlsxStyles'))->invoke($controller);
    $doc=new DOMDocument;$doc->loadXML($xml);$xp=new DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $styleDoc=new DOMDocument;$styleDoc->loadXML($styles);$sx=new DOMXPath($styleDoc);$sx->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    foreach(['D5','E5','F5','G5','H5'] as $cell){
        $style=(int)$xp->evaluate('string(//s:c[@r="'.$cell.'"]/@s)');
        $font=(int)$sx->evaluate('string(//s:cellXfs/s:xf['.($style+1).']/@fontId)');
        expect($sx->evaluate('string(//s:fonts/s:font['.($font+1).']/s:name/@val)'))->toBe('Khmer OS Siemreap');
    }
    expect($xp->evaluate('string(//s:c[@r="B5"]/s:is/s:t)'))->toBe('001234')
        ->and($xp->evaluate('string(//s:c[@r="B5"]/@t)'))->toBe('inlineStr')
        ->and($xp->evaluate('string(//s:c[@r="C5"]/@s)'))->toBe('5')
        ->and($xp->evaluate('string(//s:row[@r="5"]/@ht)'))->toBe('28');
});
