<?php

use App\Services\G12ExamLanguageMoeysWorkbook;

it('uses the 11pt heading font without changing the template layout or body styles', function ($template, $sheetNumber, $ref) {
    $path=tempnam(sys_get_temp_dir(),'moeys-title-test-');
    copy(resource_path('templates/'.$template.'.xlsx'),$path);
    $zip=new ZipArchive;
    try {
        expect($zip->open($path))->toBeTrue();
        $service=new G12ExamLanguageMoeysWorkbook;
        $parse=new ReflectionMethod($service,'xml');
        [$sheet,$sheetXp]=$parse->invoke($service,$zip->getFromName('xl/worksheets/sheet'.$sheetNumber.'.xml'));
        [$before,$beforeXp]=$parse->invoke($service,$zip->getFromName('xl/styles.xml'));
        $cell=$sheetXp->query('//s:c[@r="'.$ref.'"]')->item(0);
        $oldStyle=$beforeXp->query('//s:cellXfs/s:xf')->item((int)$cell->getAttribute('s'));
        $oldFont=$beforeXp->query('//s:fonts/s:font')->item((int)$oldStyle->getAttribute('fontId'));
        $styleTitle=new ReflectionMethod($service,'styleTitle');
        $styleTitle->invoke($service,$zip,$sheetXp,$ref);
        $once=$zip->getFromName('xl/styles.xml');
        $styleTitle->invoke($service,$zip,$sheetXp,$ref);
        expect($zip->getFromName('xl/styles.xml'))->toBe($once);
        [$after,$afterXp]=$parse->invoke($service,$once);
        $newStyle=$afterXp->query('//s:cellXfs/s:xf')->item((int)$cell->getAttribute('s'));
        $newFont=$afterXp->query('//s:fonts/s:font')->item((int)$newStyle->getAttribute('fontId'));
        expect($newFont->getElementsByTagName('name')->item(0)->getAttribute('val'))->toBe('Khmer OS Muol Light');
        expect($newFont->getElementsByTagName('sz')->item(0)->getAttribute('val'))->toBe('11');
        $newStyle->setAttribute('fontId',$oldStyle->getAttribute('fontId'));
        $newStyle->removeAttribute('applyFont');$oldStyle->removeAttribute('applyFont');
        expect($newStyle->C14N())->toBe($oldStyle->C14N());
        $newFont->getElementsByTagName('name')->item(0)->setAttribute('val',$oldFont->getElementsByTagName('name')->item(0)->getAttribute('val'));
        $newFont->getElementsByTagName('sz')->item(0)->setAttribute('val',$oldFont->getElementsByTagName('sz')->item(0)->getAttribute('val'));
        expect($newFont->C14N())->toBe($oldFont->C14N());
        // Existing fonts remain unchanged, including the student-name and gender font.
        foreach($beforeXp->query('//s:fonts/s:font') as $id=>$font)
            expect($afterXp->query('//s:fonts/s:font')->item($id)->C14N())->toBe($font->C14N());
    } finally {
        $zip->close();unlink($path);
    }
})->with([
    ['g9-exam-language-moeys',1,'A5'],
    ['g9-exam-language-moeys',2,'A6'],
    ['g12-exam-language-moeys',1,'A6'],
    ['g12-exam-language-moeys-combined-khmer',1,'A6'],
    ['g12-exam-language-moeys-combined-khmer',2,'A6'],
    ['g12-exam-language-moeys-combined-khmer',3,'A6'],
    ['g12-exam-language-moeys-combined-khmer',4,'A6'],
    ['g12-exam-language-moeys-combined-english',1,'A6'],
    ['g12-exam-language-moeys-combined-english',2,'A6'],
    ['g12-exam-language-moeys-combined-english',3,'A6'],
    ['g12-exam-language-moeys-repeaters',1,'A6'],
    ['g12-exam-language-moeys-repeaters',2,'A6'],
]);
