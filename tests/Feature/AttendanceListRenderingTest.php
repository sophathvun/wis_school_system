<?php

use App\Http\Controllers\ReportsController;
use App\Models\{StudentEnrollment,Student,Grade,SchoolClass,Session,AcademicYear,SchoolInfo};

it('preserves WIS monthly attendance register columns and workbook style',function($month,$days){
    $row=(new StudentEnrollment)->forceFill(['grade_id'=>1,'class_id'=>1]);
    $row->setRelation('student',(new Student)->forceFill(['student_id'=>'WIS001','full_name_en'=>'WIS STUDENT','gender'=>'M']));
    $row->setRelation('grade',(new Grade)->forceFill(['grade_short_name'=>'1','grade_order'=>1]));
    $row->setRelation('schoolClass',(new SchoolClass)->forceFill(['class_name'=>'A','class_order'=>1]));
    $row->setRelation('session',(new Session)->forceFill(['session_name'=>'Morning','session_short_name'=>'M']));
    $row->setRelation('academicYear',(new AcademicYear)->forceFill(['academic_year'=>'2026-2027']));
    $row->setRelation('campus',(new SchoolInfo)->forceFill(['campus_name_en'=>'WIS Campus']));
    $filters=['month'=>$month];
    $html=view('reports._table',['type'=>'attendance-list','enrollments'=>collect([$row]),'filters'=>$filters])->render();
    expect($html)->toContain('Class Attendance List Grade','1A','WIS001','WIS STUDENT','E+U')->not->toContain('attendance-term-label');
    $doc=new DOMDocument;@$doc->loadHTML($html);$xp=new DOMXPath($doc);
    expect($xp->query('//thead/tr[2]/th')->length)->toBe($days+2);
    $bytes=app(ReportsController::class)->attendanceWorkbook(collect([$row]),$filters,null);
    $path=tempnam(sys_get_temp_dir(),'wis-register-');file_put_contents($path,$bytes);
    try{
        $zip=new ZipArchive;expect($zip->open($path))->toBeTrue();
        expect($zip->getFromName('xl/worksheets/sheet1.xml'))->toContain('Class Attendance List Grade 1A','WIS001','WIS STUDENT','E+U','orientation="landscape"','Subject :')->not->toContain('GEP');
    }finally{$zip->close();unlink($path);}
})->with([['2027-02',28],['2028-02',29],['2026-04',30],['2026-12',31]]);
