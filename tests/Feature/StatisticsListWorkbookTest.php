<?php

use App\Models\{AcademicYear, SchoolInfo, Student, StudentEnrollment, Grade, SchoolClass, Session};
use App\Services\StatisticsListWorkbook;
use App\Support\StatisticsListTemplate;

/** Emulate libzip builds that cannot read a pending replacement until close(). */
class StatisticsPendingEntryZip extends ZipArchive
{
    private array $pending = [];
    public function addFromString(string $name, string $content, int $flags = ZipArchive::FL_OVERWRITE): bool
    {
        $result = parent::addFromString($name, $content, $flags);
        if ($result) $this->pending[$name] = true;
        return $result;
    }
    public function getFromName(string $name, int $len = 0, int $flags = 0): string|false
    {
        return isset($this->pending[$name]) ? false : parent::getFromName($name, $len, $flags);
    }
    public function close(): bool
    {
        $result = parent::close();
        if ($result) $this->pending = [];
        return $result;
    }
}

it('combines report color and title edits on libzip builds that cannot read pending entries', function () {
    $path = tempnam(sys_get_temp_dir(), 'statistics-libzip-');
    $book = new StatisticsListTemplate(resource_path('report-templates/statistics-list/campus.xlsx'), $path);
    $book->zip->close();
    $book->zip = new StatisticsPendingEntryZip;
    $book->zip->open($path);
    try {
        $book->removeFooterPictures();
        $book->standardValueColors('STATISTICS', ['D', 'E', 'F', 'G', 'H', 'I', 'N', 'O']);
        $book->setFontSize('STATISTICS', 'D8', 18);
        $book->setFontSize('STATISTICS', 'D8', 18);
        $book->finish([], 'STATISTICS');
        $zip = new ZipArchive; $zip->open($path);
        $sheet = statisticsWorkbookXml($zip, 'xl/worksheets/sheet1.xml');
        $xp = new DOMXPath($sheet); $xp->registerNamespace('s', StatisticsListTemplate::NS);
        $styles = statisticsWorkbookXml($zip, 'xl/styles.xml');
        $formats = $styles->getElementsByTagName('cellXfs')->item(0)->getElementsByTagName('xf');
        $fonts = $styles->getElementsByTagName('fonts')->item(0)->getElementsByTagName('font');
        $fontFor = fn($address) => $fonts->item((int) $formats->item((int) $xp->evaluate('string(//s:c[@r="'.$address.'"]/@s)'))->getAttribute('fontId'));
        expect($fontFor('D8')->getElementsByTagName('sz')->item(0)->getAttribute('val'))->toBe('18');
        foreach (['F11', 'N11', 'O11'] as $address) expect($fontFor($address)->getElementsByTagName('color')->item(0)->getAttribute('theme'))->toBe('1');
        $zip->close();
    } finally { unlink($path); }
});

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
        $styles = statisticsWorkbookXml($zip, 'xl/styles.xml');
        $styleIndex = (int) $xp->evaluate('string(//s:c[@r="D8"]/@s)');
        $format = $styles->getElementsByTagName('cellXfs')->item(0)->getElementsByTagName('xf')->item($styleIndex);
        $font = $styles->getElementsByTagName('fonts')->item(0)->getElementsByTagName('font')->item((int) $format->getAttribute('fontId'));
        expect($font->getElementsByTagName('sz')->item(0)->getAttribute('val'))->toBe('18');
        foreach (['sheet3.xml', 'sheet4.xml'] as $sheet) {
            $doc = statisticsWorkbookXml($zip, 'xl/worksheets/'.$sheet);
            expect($doc->textContent)->toContain('=TEST & <STUDENT>')->not->toContain('ALEX CHIN');
            expect($doc->getElementsByTagName('f')->length)->toBe(0);
            expect($doc->textContent)->toContain('001900');
        }
        expect($zip->locateName('xl/sharedStrings.xml'))->toBeFalse();
        expect($zip->locateName('xl/drawings/drawing1.xml'))->not->toBeFalse();
        $drawing = statisticsWorkbookXml($zip, 'xl/drawings/drawing1.xml');
        expect($drawing->getElementsByTagName('pic')->length)->toBe(1);
        foreach ([1, 2, 3] as $image) expect($zip->locateName('xl/media/image'.$image.'.png'))->toBeFalse();
        expect($zip->locateName('xl/media/image4.png'))->not->toBeFalse();
        $movements = statisticsWorkbookXml($zip, 'xl/worksheets/sheet2.xml');
        expect($movements->textContent)->not->toContain('SMITH SREYNA SOFIA')->not->toContain('SOUS SEIREY');
        $zip->close();
    } finally { unlink($path); }
});

it('leaves zero group details blank while preserving numeric counts and total formulas', function (string $mode) {
    $path = app(StatisticsListWorkbook::class)->create(statisticsWorkbookFixture(), $mode);
    try {
        $zip = new ZipArchive; $zip->open($path);
        $doc = statisticsWorkbookXml($zip, 'xl/worksheets/'.($mode === 'campus' ? 'sheet1.xml' : 'sheet9.xml'));
        $xp = new DOMXPath($doc); $xp->registerNamespace('s', StatisticsListTemplate::NS);
        $first = $mode === 'campus' ? 11 : 12;
        $startColumn = $mode === 'campus' ? 4 : 6;
        $populated = StatisticsListTemplate::col($startColumn).$first;
        expect($xp->evaluate('string(//s:c[@r="'.$populated.'"]/s:v)'))->toBe('1');
        // First class has no M/A students; the second class has M boys and no girls.
        foreach (range($startColumn + 2, $startColumn + 5) as $column) {
            $address = StatisticsListTemplate::col($column).$first;
            expect($xp->evaluate('count(//s:c[@r="'.$address.'"]/*)'))->toBe(0.0);
        }
        $female = StatisticsListTemplate::col($startColumn + 3).($first + 1);
        expect($xp->evaluate('count(//s:c[@r="'.$female.'"]/*)'))->toBe(0.0);
        $emptyGroup = StatisticsListTemplate::col($startColumn + 4);
        expect($xp->evaluate('string(//s:c[@r="'.$emptyGroup.($first + 2).'"]/s:f)'))->toBe('SUM('.$emptyGroup.$first.':'.$emptyGroup.($first + 1).')');
        expect($xp->evaluate('string(//s:c[@r="'.$emptyGroup.($first + 3).'"]/s:f)'))->toBe('SUM('.$emptyGroup.($first + 2).')');
    } finally { $zip->close(); unlink($path); }
})->with(['campus', 'central']);

it('starts Transfer and Drop records immediately below the column header with correctly resized Excel tables', function () {
    $data = statisticsWorkbookFixture();
    $student = $data['students']->first()->student;
    $data['transfers'] = collect([(object) ['student' => $student, 'fromClass' => new SchoolClass(['class_name' => 'A']), 'fromGrade' => new Grade(['grade' => 'Grade 7', 'grade_short_name' => 'G7']), 'fromSession' => null,
        'toClass' => null, 'toGrade' => null, 'toSession' => null, 'effective_on' => null, 'toCampus' => null, 'notes' => 'Transfer test']]);
    $data['monthlyWithdrawals'] = collect([(object) ['student' => $student, 'schoolClass' => null, 'grade' => null,
        'effective_on' => null, 'reason' => 'Withdrawal test', 'notes' => null]]);
    $path = app(StatisticsListWorkbook::class)->create($data, 'campus');
    try {
        $zip = new ZipArchive; $zip->open($path);
        $doc = statisticsWorkbookXml($zip, 'xl/worksheets/sheet2.xml');
        $xp = new DOMXPath($doc); $xp->registerNamespace('s', StatisticsListTemplate::NS);
        expect($xp->evaluate('string(//s:c[@r="B12"]/s:is/s:t)'))->toBe('=TEST & <STUDENT>')
            ->and($xp->evaluate('string(//s:c[@r="E12"]/s:is/s:t)'))->toBe('7A')
            ->and($xp->evaluate('string(//s:c[@r="N12"]/s:is/s:t)'))->toBe('=TEST & <STUDENT>')
            ->and($xp->evaluate('string(//s:c[@r="A12"]/s:f)'))->toBe('ROW()-11')
            ->and($xp->evaluate('string(//s:c[@r="M12"]/s:f)'))->toBe('ROW()-11');
        foreach ([1 => 'A11:K12', 2 => 'M11:T12'] as $id => $range) {
            $table = statisticsWorkbookXml($zip, 'xl/tables/table'.$id.'.xml');
            expect($table->documentElement->getAttribute('ref'))->toBe($range);
            foreach ($table->getElementsByTagName('autoFilter') as $filter) expect($filter->getAttribute('ref'))->toBe($range);
        }
    } finally { $zip->close(); unlink($path); }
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
