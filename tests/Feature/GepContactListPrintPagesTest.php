<?php

it('prints selected classes on separate pages with their own headings and numbering', function ($pdfExport, $contactList) {
    $this->withoutVite();
    $record=static fn($class,$number)=>(object)[
        'campus_id'=>1,'level_id'=>1,'class_id'=>$class==='A'?1:2,'class_type_id'=>1,'group_id'=>1,
        'level'=>(object)['level_name'=>'Level 1'],'schoolClass'=>(object)['class_name'=>$class],
        'classType'=>(object)['type_name'=>'Part-Time'],'group'=>(object)['session_name'=>'Morning','group_code'=>'M'],
        'gepStudent'=>(object)['student_identifier'=>$class.$number,'profile'=>['full_name_en'=>$class.' Student '.$number,'gender'=>'M']],
        'student_type'=>'old','contact_phones'=>['home'=>'012345678','mother'=>'','father'=>''],
    ];
    // Interleave classes to ensure grouping does not depend on incoming student order.
    $records=collect([$record('A',1),$record('B',1),$record('B',2)]);
    foreach(range(2,27) as $number)$records->push($record('A',$number));
    $reportLabel=$contactList?'Student Contact List':'Student List';
    $html=view('gep.student-list-print',[
        'records'=>$records,'contactList'=>$contactList,'reportLabel'=>$reportLabel,
        'term'=>null,'termLabel'=>'2026 - Term 3','logo'=>null,'pdfExport'=>$pdfExport,
    ])->render();
    $doc=new DOMDocument;
    @$doc->loadHTML('<?xml encoding="UTF-8">'.$html);
    $xp=new DOMXPath($doc);
    $pages=$xp->query('//section[@class="gep-student-print-page"]');
    expect($pages->length)->toBe(3);
    expect($xp->evaluate('string(.//h1)',$pages->item(0)))->toBe($reportLabel.' of Level 1 - A');
    expect($xp->query('.//h1',$pages->item(1))->length)->toBe(0);
    expect($xp->evaluate('string(.//h1)',$pages->item(2)))->toBe($reportLabel.' of Level 1 - B');
    expect($xp->query('.//tbody/tr',$pages->item(0))->length)->toBe(26);
    expect($xp->evaluate('string(.//tbody/tr/td[1])',$pages->item(1)))->toBe('27');
    expect($xp->evaluate('string(.//tbody/tr/td[1])',$pages->item(2)))->toBe('1');
    expect($pages->item(0)->textContent)->not->toContain('B Student');
    expect($pages->item(2)->textContent)->not->toContain('A Student');
})->with([false,true])->with([false,true]);
