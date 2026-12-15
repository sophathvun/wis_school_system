<?php

use App\Models\{WmiYear,WmiExamCenter,WmiRegistration};
use App\Support\{WmiExamCards,WmiCandidateReport};

it('renders a large exam card print list without generating raster card pages',function(){
    $cards=Mockery::mock(WmiExamCards::class)->makePartial();
    $cards->shouldNotReceive('pageImage');$cards->shouldNotReceive('pageBytes');
    app()->instance(WmiExamCards::class,$cards);
    $year=(new WmiYear)->forceFill(['id'=>1,'year'=>2026,'contest_date'=>'2026-02-07','exam_start'=>'09:00','exam_end'=>'10:20']);
    $center=(new WmiExamCenter)->forceFill(['id'=>1,'name'=>'Stadium Campus','location'=>'Phnom Penh','map_url'=>'https://example.com/location']);
    $records=collect(range(1,1000))->map(fn($i)=>(new WmiRegistration)->forceFill(['id'=>$i,'wmi_year_id'=>1,'wmi_exam_center_id'=>1,
        'student_name'=>$i===1000?'<script>alert(1)</script>':'CANDIDATE '.$i,'student_source'=>'western','campus_study'=>'BCH','grade_contest'=>'5','room_no'=>1,'seat_no'=>$i])
        ->setRelation('year',$year)->setRelation('center',$center));
    $data=app(WmiCandidateReport::class)->data($records,'exam-card');
    $html=view('wmi.candidate-report-print',$data)->render();
    expect($data['pages'])->toHaveCount(250)
        ->and(substr_count($html,'class="exam-card wmi-card-center-1"'))->toBe(1000)
        ->and(substr_count($html,'data:image/svg+xml,'))->toBe(1)
        ->and($html)->toContain('CANDIDATE 1','&lt;script&gt;alert(1)&lt;/script&gt;','February 07, 2026')
        ->not->toContain('data:image/png;base64,','<script>alert(1)</script>');
});
