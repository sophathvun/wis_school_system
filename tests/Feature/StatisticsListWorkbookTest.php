<?php

use App\Models\{AcademicYear, SchoolInfo, Student, StudentEnrollment, Grade, SchoolClass, Session};
use App\Services\StatisticsListWorkbook;
use App\Support\StatisticsListTemplate;

function statisticsWorkbookFixture(int $classes = 2): array
{
    $campus = new SchoolInfo(['campus_name_en' => 'SSK']); $campus->id = 2;
    $year = new AcademicYear(['academic_year' => '2026-2027']); $year->id = 1;
    $students = collect(); $rows = collect();
    for ($i = 0; $i < $classes; $i++) {
        $student = new Student; $student->forceFill(['id' => $i + 1, 'full_name_en' => $i === 0 ? '=TEST & <STUDENT>' : 'TEST STUDENT '.$i, 'student_id' => '00190'.$i, 'gender' => $i % 2 ? 'Male' : 'Female']);
        $enrollment = new StudentEnrollment(['campus_id' => 2, 'student_type' => $i % 2 ? 'old' : 'new', 'enrollment_status' => 'active']);
        $enrollment->setRelation('student', $student);
        $enrollment->setRelation('session', new Session(['session_short_name' => $i % 2 ? 'M' : 'III']));
        $enrollment->setRelation('schoolClass', new SchoolClass(['class_name' => '1A'.$i]));
        $enrollment->setRelation('grade', new Grade(['grade' => 'Grade 1', 'grade_short_name' => 'G1']));
        $students->push($enrollment);
        $rows->push(['campus_id' => 2, 'grade' => '1', 'grade_order' => 1, 'class_order' => $i, 'label' => '1A'.$i,
            'members' => collect([$enrollment]), 'new' => $i % 2 ? 0 : 1, 'monthly' => 0, 'cumulative' => 0]);
    }
    return ['year' => $year, 'campuses' => collect([$campus]), 'date' => '2026-12-18', 'students' => $students,
        'classes' => $rows, 'withdrawals' => collect(), 'monthlyWithdrawals' => collect(), 'transfers' => collect(), 'preparedBy' => 'TEST REGISTRAR'];
}

function statisticsWorkbookXml(ZipArchive $zip, string $path): DOMDocument
{
    $xml = $zip->getFromName($path);
    expect($xml)->not->toBeFalse();
    $doc = new DOMDocument;
    expect($doc->loadXML($xml, LIBXML_NONET))->toBeTrue();
    return $doc;
}

it('exports a campus template with dynamic class rows, formulas and only the selected student data', function () {
    $path = app(StatisticsListWorkbook::class)->create(statisticsWorkbookFixture(45), 'campus');
    try {
        $zip = new ZipArchive; expect($zip->open($path))->toBeTrue();
        $stats = statisticsWorkbookXml($zip, 'xl/worksheets/sheet1.xml');
        $xp = new DOMXPath($stats); $xp->registerNamespace('s', StatisticsListTemplate::NS);
        expect($xp->evaluate('string(//s:c[@r="J11"]/s:f)'))->toBe('SUM(D11,F11,H11)');
        expect($xp->evaluate('string(//s:c[@r="J56"]/s:f)'))->toBe('SUM(J11:J55)');
        expect($xp->evaluate('string(//s:c[@r="J57"]/s:f)'))->toBe('SUM(J56)');
        foreach (['sheet3.xml', 'sheet4.xml'] as $sheet) {
            $doc = statisticsWorkbookXml($zip, 'xl/worksheets/'.$sheet);
            expect($doc->textContent)->toContain('=TEST & <STUDENT>')->not->toContain('ALEX CHIN');
            expect($doc->getElementsByTagName('f')->length)->toBe(0);
            expect($doc->textContent)->toContain('001900');
        }
        expect($zip->locateName('xl/sharedStrings.xml'))->toBeFalse();
        expect($zip->locateName('xl/drawings/drawing1.xml'))->not->toBeFalse();
        $movements = statisticsWorkbookXml($zip, 'xl/worksheets/sheet2.xml');
        expect($movements->textContent)->not->toContain('SMITH SREYNA SOFIA')->not->toContain('SOUS SEIREY');
        $zip->close();
    } finally { unlink($path); }
});

it('preserves central charts and historical formulas while linking current counts to the generated detail', function () {
    $path = app(StatisticsListWorkbook::class)->create(statisticsWorkbookFixture(), 'central');
    try {
        $zip = new ZipArchive; $zip->open($path);
        $main = statisticsWorkbookXml($zip, 'xl/worksheets/sheet9.xml');
        $xp = new DOMXPath($main); $xp->registerNamespace('s', StatisticsListTemplate::NS);
        expect($xp->evaluate('string(//s:c[@r="L15"]/s:f)'))->toBe('SUM(L14)');
        $summary = statisticsWorkbookXml($zip, 'xl/worksheets/sheet8.xml');
        $xp = new DOMXPath($summary); $xp->registerNamespace('s', StatisticsListTemplate::NS);
        expect($xp->evaluate('string(//s:c[@r="I7"]/s:f)'))->toBe("'18-Dec-2026'!L14");
        expect($xp->evaluate('string(//s:c[@r="AM7"]/s:f)'))->toBe("SUM('18-Dec-2026'!L12:L13)");
        expect($xp->evaluate('string(//s:c[@r="AM8"]/s:v)'))->toBe('0');
        foreach ($summary->getElementsByTagName('f') as $f) expect($f->getAttribute('t'))->not->toBe('shared');
        $source = new ZipArchive; $source->open(resource_path('report-templates/statistics-list/central.xlsx'));
        foreach (range(1, 4) as $n) expect($zip->getFromName('xl/drawings/drawing'.$n.'.xml'))->toBe($source->getFromName('xl/drawings/drawing'.$n.'.xml'));
        $source->close();
        expect($zip->locateName('xl/calcChain.xml'))->toBeFalse();
        expect($zip->getFromName('xl/workbook.xml'))->toContain('fullCalcOnLoad="1"');
        $zip->close();
    } finally { unlink($path); }
});

it('produces valid zero formulas for an empty campus', function () {
    $path = app(StatisticsListWorkbook::class)->create(statisticsWorkbookFixture(0), 'campus');
    try {
        $zip = new ZipArchive; $zip->open($path);
        $doc = statisticsWorkbookXml($zip, 'xl/worksheets/sheet1.xml');
        $xp = new DOMXPath($doc); $xp->registerNamespace('s', StatisticsListTemplate::NS);
        expect($xp->evaluate('string(//s:c[@r="J11"]/s:f)'))->toBe('0');
        $zip->close();
    } finally { unlink($path); }
});

it('extends the Central campus panels beyond the sample campus count and renames the report date tab', function () {
    $data = statisticsWorkbookFixture();
    foreach (range(3, 18) as $id) { $campus = new SchoolInfo(['campus_name_en' => 'Campus '.$id]); $campus->id = $id; $data['campuses']->push($campus); }
    $data['date'] = '2026-12-17';
    $path = app(StatisticsListWorkbook::class)->create($data, 'central');
    try {
        $zip = new ZipArchive; $zip->open($path);
        $doc = statisticsWorkbookXml($zip, 'xl/worksheets/sheet8.xml');
        $xp = new DOMXPath($doc); $xp->registerNamespace('s', StatisticsListTemplate::NS);
        expect($xp->evaluate('string(//s:c[@r="C23"]/s:is/s:t)'))->toBe('Campus 18');
        expect($xp->evaluate('string(//s:c[@r="AM24"]/s:f)'))->toBe('SUM(AM7:AM23)');
        expect($xp->evaluate('string(//s:c[@r="AM7"]/s:f)'))->toBe("SUM('17-Dec-2026'!L12:L13)");
        expect($zip->getFromName('xl/workbook.xml'))->toContain('name="17-Dec-2026"')->not->toContain('18-Dec-2026');
        $zip->close();
    } finally { unlink($path); }
});
