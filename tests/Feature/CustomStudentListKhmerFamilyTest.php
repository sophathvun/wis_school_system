<?php

use App\Http\Controllers\ReportsController;
use App\Models\{Student, StudentEnrollment, FamilyMember, Occupation, Country};

it('offers Khmer family columns with identical values in preview and Excel', function (string $relationship) {
    $member = (new FamilyMember(['relationship_type' => $relationship, 'full_name_kh' => 'ឈ្មោះសាកល្បង',
        'occupation_kh' => 'មុខរបរចាស់', 'nationality_kh' => 'សញ្ជាតិចាស់']))
        ->setRelation('occupationRecord', new Occupation(['occupation_name_kh' => 'គ្រូបង្រៀន']))
        ->setRelation('nationalityCountry', new Country(['nationality_name_kh' => 'ខ្មែរ']));
    $student = (new Student())->setRelation('familyMembers', collect([$member]));
    $row = (new StudentEnrollment())->setRelation('student', $student);
    $controller = new ReportsController;
    $definitions = (new ReflectionMethod($controller, 'getStudentListColumnDefinitions'))->invoke($controller);
    $keys = [$relationship.'_name_kh', $relationship.'_occupation_kh', $relationship.'_nationality_kh'];
    $expected = ['ឈ្មោះសាកល្បង', 'គ្រូបង្រៀន', 'ខ្មែរ'];
    $columns = array_map(fn ($key) => $definitions[$key], $keys);
    $method = new ReflectionMethod($controller, 'getStudentListColumnValue');
    foreach ($keys as $index => $key) {
        expect($definitions[$key]['group'])->toBe('Family')
            ->and($method->invoke($controller, $row, $key))->toBe($expected[$index]);
    }
    $html = view('reports._get-student-list', ['enrollments' => collect([$row]), 'selectedColumns' => $columns,
        'filters' => [], 'hasDataFilter' => true])->render();
    $doc = new DOMDocument; @$doc->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xp = new DOMXPath($doc);
    foreach ($expected as $index => $value) expect(trim($xp->evaluate('string(//tbody/tr/td['.($index+2).'])')))->toBe($value);

    $xml = (new ReflectionMethod($controller, 'getStudentListWorksheetXml'))->invoke($controller, collect([$row]), $columns);
    $doc = new DOMDocument; $doc->loadXML($xml); $xp = new DOMXPath($doc);
    $xp->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    $styles = new DOMDocument; $styles->loadXML((new ReflectionMethod($controller, 'xlsxStyles'))->invoke($controller));
    $sx = new DOMXPath($styles); $sx->registerNamespace('s', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
    foreach (['B5','C5','D5'] as $index => $cell) {
        expect($xp->evaluate('string(//s:c[@r="'.$cell.'"]/s:is/s:t)'))->toBe($expected[$index]);
        $style = (int) $xp->evaluate('string(//s:c[@r="'.$cell.'"]/@s)');
        $font = (int) $sx->evaluate('string(//s:cellXfs/s:xf['.($style+1).']/@fontId)');
        expect($sx->evaluate('string(//s:fonts/s:font['.($font+1).']/s:name/@val)'))->toBe('Khmer OS Siemreap');
    }
})->with(['mother', 'father', 'guardian']);

it('uses stored Khmer text when lookups are absent and leaves missing Khmer information empty', function (string $relationship) {
    $member = (new FamilyMember(['relationship_type' => $relationship, 'occupation_en' => 'Teacher', 'nationality_en' => 'Cambodian']))
        ->setRelation('occupationRecord', null)->setRelation('nationalityCountry', null);
    $student = (new Student())->setRelation('familyMembers', collect([$member]));
    $row = (new StudentEnrollment())->setRelation('student', $student);
    $controller = new ReportsController; $method = new ReflectionMethod($controller, 'getStudentListColumnValue');
    expect($method->invoke($controller, $row, $relationship.'_occupation_kh'))->toBe('-')
        ->and($method->invoke($controller, $row, $relationship.'_nationality_kh'))->toBe('-');
    $member->occupation_kh = 'គ្រូបង្រៀន'; $member->nationality_kh = 'ខ្មែរ';
    expect($method->invoke($controller, $row, $relationship.'_occupation_kh'))->toBe('គ្រូបង្រៀន')
        ->and($method->invoke($controller, $row, $relationship.'_nationality_kh'))->toBe('ខ្មែរ');
})->with(['mother', 'father', 'guardian']);
