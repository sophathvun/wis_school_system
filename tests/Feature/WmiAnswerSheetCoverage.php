<?php
// Uses the isolated registration fixtures in WmiRegistrationTest.
it('prints mixed WMI grades in seat order with each student paired to their own papers',function(){
    [$service,$a,$sheet,$first]=wmiAnswerFixture($this);[, $b]=wmiAnswerFixture($this,'B');
    $first->update(['room_no'=>2,'seat_no'=>3]);
    $base=collect($this->data)->except('reference_documents')->all()+['campus_study'=>'Other','campus_registered'=>'Online'];
    $second=\App\Models\WmiRegistration::create(array_replace($base,['reference'=>'MIX-GRADE','student_name'=>'GRADE SIX STUDENT','grade_contest'=>'6','room_no'=>2,'seat_no'=>1]));
    $ignored=\App\Models\WmiRegistration::create(array_replace($base,['reference'=>'MIX-IGNORE','student_name'=>'OTHER ROOM','grade_contest'=>'6','room_no'=>3,'seat_no'=>1]));
    $papers=collect([$a,$b]);
    foreach(['A','B'] as $set){$p=$service->paper(['wmi_year_id'=>$this->year->id,'grade'=>'6','set'=>$set,'question_count'=>15,'choice_count'=>5,'choice_style'=>'letters','points'=>5,'version'=>0],1);$service->key($p,array_fill(0,15,'A'),[...array_fill(0,10,5),...array_fill(0,5,10)],$p->version,1);$p->refresh();$service->approve($p,$p->version,1);$papers->push($p->fresh());}
    $payload=['scope'=>'all','sets'=>'multiple','version'=>$a->version,'paper_ids'=>$papers->pluck('id')->all(),'paper_versions'=>$papers->mapWithKeys(fn($p)=>[$p->id=>$p->version])->all(),'wmi_exam_center_id'=>$this->center->id,'room_no'=>2];
    $summary=$this->postJson(route('wmi-management.answer-sheets.print-summary',$a),$payload)->assertOk()->assertJsonPath('total',2);expect($summary->json('rooms'))->toHaveCount(2);
    $issue=$this->postJson(route('wmi-management.answer-sheets.issue',$a),$payload)->assertOk();$print=$this->get($issue->json('url'))->assertOk()->assertSee('Double-sided');$pages=$print->viewData('pages');expect($pages)->toHaveCount(4);
    foreach([[$second,'A','6'],[$second,'B','6'],[$first,'A','5'],[$first,'B','5']] as $i=>[$student,$set,$grade])expect($pages[$i])->toContain($student->student_name,'Set '.$set.' - Grade '.$grade);
    expect(\App\Models\WmiAnswerSheet::where('registration_id',$ignored->id)->count())->toBe(0);
    $single=array_replace($payload,['paper_ids'=>[$a->id,$papers[2]->id]]);$res=$this->postJson(route('wmi-management.answer-sheets.issue',$a),$single)->assertOk();expect($this->get($res->json('url'))->assertOk()->viewData('pages'))->toHaveCount(2);
    $this->postJson(route('wmi-management.answer-sheets.issue',$a),array_replace($payload,['paper_ids'=>[$a->id,$b->id,$papers[2]->id]]))->assertUnprocessable()->assertSee('every chosen grade');
    $this->postJson(route('wmi-management.answer-sheets.issue',$a),array_replace($payload,['paper_versions'=>[$a->id=>1]]))->assertUnprocessable();
    $this->postJson(route('wmi-management.answer-sheets.issue',$a),array_replace($payload,['scope'=>'selected','candidate_ids'=>[$first->id]]))->assertUnprocessable();
    $year=\App\Models\WmiYear::create(['year'=>2028]);$foreign=$service->paper(['wmi_year_id'=>$year->id,'grade'=>'6','set'=>'A','question_count'=>15,'choice_count'=>5,'choice_style'=>'letters','points'=>5,'version'=>0],1);
    $this->postJson(route('wmi-management.answer-sheets.issue',$a),array_replace($payload,['paper_ids'=>[$foreign->id]]))->assertUnprocessable();
    $service->key($papers[3],array_fill(0,15,'B'),[...array_fill(0,10,5),...array_fill(0,5,10)],$papers[3]->version,1);$changed=$papers[3]->fresh();
    $new=\App\Models\WmiRegistration::create(array_replace($base,['reference'=>'MIX-ROLLBACK','student_name'=>'NEW STUDENT','room_no'=>2,'seat_no'=>4]));
    $unapproved=$payload;$unapproved['paper_versions'][$changed->id]=$changed->version;
    $this->postJson(route('wmi-management.answer-sheets.issue',$a),$unapproved)->assertUnprocessable()->assertSee('Grade 6 Set B');
    expect(\App\Models\WmiAnswerSheet::where('registration_id',$new->id)->count())->toBe(0);
    if(getenv('WMI_ANSWERS_QA')){file_put_contents(storage_path('app/private/wmi-seat-check/answers-mixed-print.html'),$print->getContent());file_put_contents(storage_path('app/private/wmi-seat-check/answers-mixed-summary.json'),json_encode($summary->json()));$editor=$this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'answer-sheets','paper_id'=>$a->id,'wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,'room_no'=>2]))->assertOk();file_put_contents(storage_path('app/private/wmi-seat-check/answers-mixed-editor.html'),$editor->getContent());}
    \App\Models\WmiRegistration::create(array_replace($base,['reference'=>'MIX-THIRD-GRADE','student_name'=>'GRADE SEVEN STUDENT','grade_contest'=>'7','room_no'=>2,'seat_no'=>5]));
    $seven=$service->paper(['wmi_year_id'=>$this->year->id,'grade'=>'7','set'=>'A','question_count'=>15,'choice_count'=>5,'choice_style'=>'letters','points'=>5,'version'=>0],1);
    $threeGrades=$payload;$threeGrades['paper_ids'][]=$seven->id;$threeGrades['paper_versions'][$seven->id]=$seven->version;
    $three=$this->postJson(route('wmi-management.answer-sheets.print-summary',$a),$threeGrades)->assertOk()->assertJsonPath('total',4);
    expect($three->json('rooms'))->toHaveCount(3)->and(array_column($three->json('rooms'),'grade'))->toBe(['Grade 5','Grade 6','Grade 7'])->and(array_sum(array_column($three->json('rooms'),'count')))->toBe(4);
});

it('prints both WMI sets paired per student with room seat and all-student filtering',function(){
    [$service,$a,$sheet,$first]=wmiAnswerFixture($this);[, $b]=wmiAnswerFixture($this,'B');
    $base=collect($this->data)->except('reference_documents')->all()+['campus_study'=>'Other','campus_registered'=>'Online'];
    $second=\App\Models\WmiRegistration::create(array_replace($base,['reference'=>'PAIR-SECOND','student_name'=>'SECOND STUDENT','room_no'=>1,'seat_no'=>2]));
    $third=\App\Models\WmiRegistration::create(array_replace($base,['reference'=>'PAIR-THIRD','student_name'=>'THIRD STUDENT','room_no'=>2,'seat_no'=>1]));
    $payload=['version'=>$b->version,'sets'=>'both','scope'=>'all','wmi_exam_center_id'=>$this->center->id,'room_no'=>1];
    $response=$this->postJson(route('wmi-management.answer-sheets.issue',$b),$payload)->assertOk();
    $print=$this->get($response->json('url'))->assertOk()->assertSee('Flip on long edge')->assertSee('Double-sided');$pages=$print->viewData('pages');
    expect($pages)->toHaveCount(4);
    foreach([[$first,'A'],[$first,'B'],[$second,'A'],[$second,'B']] as $i=>[$candidate,$set])expect($pages[$i])->toContain($candidate->student_name,'Set '.$set.' - Grade 5');
    expect(\App\Models\WmiAnswerSheet::where('registration_id',$third->id)->count())->toBe(0)->and(\App\Models\WmiAnswerSheet::count())->toBe(4);
    $this->postJson(route('wmi-management.answer-sheets.issue',$a),array_replace($payload,['version'=>$a->version]))->assertOk();expect(\App\Models\WmiAnswerSheet::count())->toBe(4);
    $single=$this->postJson(route('wmi-management.answer-sheets.issue',$b),['version'=>$b->version,'sets'=>'selected','scope'=>'selected','candidate_ids'=>[$third->id,$second->id]])->assertOk();
    $singlePages=$this->get($single->json('url'))->assertOk()->viewData('pages');expect($singlePages)->toHaveCount(2)->and($singlePages[0])->toContain('SECOND STUDENT','Set B - Grade 5')->and($singlePages[1])->toContain('THIRD STUDENT');
    for($i=3;$i<=27;$i++)\App\Models\WmiRegistration::create(array_replace($base,['reference'=>'PAIR-MANY-'.$i,'student_name'=>'STUDENT '.$i,'room_no'=>1,'seat_no'=>$i]));
    $all=$this->postJson(route('wmi-management.answer-sheets.issue',$a),['version'=>$a->version,'sets'=>'both','scope'=>'all','wmi_exam_center_id'=>$this->center->id,'room_no'=>1])->assertOk();
    $token=basename(parse_url($all->json('url'),PHP_URL_PATH));expect(count(session('wmi-answer-print.'.$token.'.ids')))->toBe(54);
    $listUrl=route('wmi-management.section',['section'=>'preliminary-round','tab'=>'answer-sheets','paper_id'=>$a->id,'wmi_year_id'=>$this->year->id]);
    $summary=$this->get($listUrl)->assertOk()->assertSee('Matching Students')->assertSee('Number of Candidates')->assertSee('Total Candidates');
    expect($summary->viewData('answerPrintRooms')->map(fn($r)=>[(int)$r->room_no,(int)$r->candidate_count])->all())->toBe([[1,27],[2,1]])->and($summary->viewData('answerCandidates')->total())->toBe(28);
    $roomSummary=$this->get($listUrl.'&wmi_exam_center_id='.$this->center->id.'&room_no=2')->assertOk();
    expect($roomSummary->viewData('answerPrintRooms')->count())->toBe(1)->and((int)$roomSummary->viewData('answerPrintRooms')->first()->room_no)->toBe(2)->and((int)$roomSummary->viewData('answerPrintRooms')->first()->candidate_count)->toBe(1);
    expect($roomSummary->viewData('answerPrintRooms')->first()->grade_contest)->toBe('5');
    if(getenv('WMI_ANSWERS_QA')){file_put_contents(storage_path('app/private/wmi-seat-check/answers-duplex.html'),$print->getContent());$editor=$this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'answer-sheets','paper_id'=>$a->id,'wmi_year_id'=>$this->year->id]))->assertOk();file_put_contents(storage_path('app/private/wmi-seat-check/answers-duplex-editor.html'),$editor->getContent());}
});

it('rolls back WMI double-sided issuance when either set is missing or unapproved',function(){
    [$service,$a,$sheet,$candidate]=wmiAnswerFixture($this);
    $other=\App\Models\WmiRegistration::create(array_replace(collect($this->data)->except('reference_documents')->all(),['reference'=>'PAIR-ROLLBACK','student_name'=>'SECOND STUDENT','campus_study'=>'Other','campus_registered'=>'Online','room_no'=>1,'seat_no'=>2]));
    $payload=['version'=>$a->version,'sets'=>'both','scope'=>'all'];$url=route('wmi-management.answer-sheets.issue',$a);
    $this->postJson($url,$payload)->assertUnprocessable()->assertSee('both Set A and Set B');
    $b=$service->paper(['wmi_year_id'=>$this->year->id,'grade'=>'5','set'=>'B','question_count'=>15,'choice_count'=>5,'choice_style'=>'letters','points'=>5,'version'=>0],1);
    $this->postJson($url,$payload)->assertUnprocessable()->assertSee('Set B');expect(\App\Models\WmiAnswerSheet::count())->toBe(1);
    $service->key($b,array_fill(0,15,'A'),[...array_fill(0,10,5),...array_fill(0,5,10)],$b->version,1);$b->refresh();$service->approve($b,$b->version,1);
    $other->update(['seat_no'=>null]);$this->postJson($url,$payload)->assertUnprocessable();expect(\App\Models\WmiAnswerSheet::count())->toBe(1);
    $other->update(['seat_no'=>2]);$ok=$this->postJson($url,$payload)->assertOk();expect($this->get($ok->json('url'))->assertOk()->viewData('pages'))->toHaveCount(4);
});

it('saves fifteen WMI answers with mixed points before approving the saved key',function(){
    $service=app(\App\Services\WmiAnswerSheets::class);
    $paper=$service->paper(['wmi_year_id'=>$this->year->id,'grade'=>'1','set'=>'A','question_count'=>15,'choice_count'=>5,'choice_style'=>'letters','points'=>5,'version'=>0],1);
    $url=route('wmi-management.section',['section'=>'preliminary-round','tab'=>'answer-sheets','wmi_year_id'=>$this->year->id,'paper_id'=>$paper->id]);
    $unsaved=$this->get($url)->assertOk()->assertSee('data-key-saved-complete="0"',false);
    $this->postJson(route('wmi-management.answer-sheets.approve',$paper),['version'=>$paper->version])->assertUnprocessable()->assertSee('Save Draft Key before approving');
    $answers=array_map(fn($i)=>['A','B','C','D','E'][$i%5],range(0,14));$points=[...array_fill(0,10,5),...array_fill(0,5,10)];
    $this->postJson(route('wmi-management.answer-sheets.key',$paper),['version'=>$paper->version,'answers'=>$answers,'points'=>$points])->assertOk();
    $paper->refresh();expect($paper->draft_answers)->toBe($answers)->and($paper->draft_points)->toEqual($points)->and(array_sum($paper->draft_points))->toBe(100);
    $saved=$this->get($url)->assertOk()->assertSee('data-key-saved-complete="1"',false);
    $this->postJson(route('wmi-management.answer-sheets.approve',$paper),['version'=>$paper->version])->assertOk();
    expect($paper->fresh()->latestKey->answers)->toBe($answers)->and($paper->fresh()->latestKey->points)->toEqual($points);
    if(getenv('WMI_ANSWERS_QA')){file_put_contents(storage_path('app/private/wmi-seat-check/answers-key-unsaved-15.html'),$unsaved->getContent());file_put_contents(storage_path('app/private/wmi-seat-check/answers-key-saved-15.html'),$saved->getContent());}
});

function wmiAnswerFixture($test,string $set='A'): array
{
    $service=app(\App\Services\WmiAnswerSheets::class);
    $paper=$service->paper(['wmi_year_id'=>$test->year->id,'grade'=>'5','set'=>$set,'question_count'=>20,'choice_count'=>5,'choice_style'=>'letters','points'=>5,'version'=>0],1);
    $service->key($paper,array_fill(0,20,'A'),array_fill(0,20,5),$paper->version,1);
    $service->approve($paper->fresh(),$paper->fresh()->version,1);
    $candidate=\App\Models\WmiRegistration::first()??\App\Models\WmiRegistration::create([...collect($test->data)->except('reference_documents')->all(),'reference'=>'ANSWER-ONE','campus_study'=>'Other','campus_registered'=>'Online','room_no'=>1,'seat_no'=>1]);
    $sheet=$service->issue($paper->fresh(),[$candidate->id],$paper->fresh()->version,1)[0];
    return [$service,$paper->fresh(),$sheet,$candidate];
}
function wmiAnswerPixels($sheet,array $marks=[]): string
{
    $layout=app(\App\Support\WmiAnswerSheetLayout::class);$image=imagecreatetruecolor(1000,1414);
    $white=imagecolorallocate($image,255,255,255);$black=imagecolorallocate($image,0,0,0);imagefill($image,0,0,$white);
    foreach($layout::MARKERS as [$x,$y])imagefilledrectangle($image,$x-10,$y-10,$x+9,$y+9,$black);
    [$codeX,$codeY]=$layout->identityOrigin($sheet->snapshot['layout_version']);
    foreach($layout->bits($sheet->token) as $i=>$bit)if($bit==='1')imagefilledrectangle($image,$codeX+($i%12)*10,$codeY+intdiv($i,12)*10,$codeX+($i%12)*10+9,$codeY+intdiv($i,12)*10+9,$black);
    foreach($layout->questions($sheet->snapshot['question_count'],$sheet->snapshot['choices'],$sheet->snapshot['layout_version']) as $row)foreach($row['dots'] as $dot){
        imageellipse($image,$dot['x'],$dot['y'],(int)round($dot['radius']*2),(int)round($dot['radius']*2),$black);
        if(in_array($dot['label'],$marks[$row['number']]??[],true))imagefilledellipse($image,$dot['x'],$dot['y'],(int)round($dot['radius']*2-1),(int)round($dot['radius']*2-1),$black);
    }
    ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);return $bytes;
}

it('uses WMI template geometry for fifteen and ten questions and preserves issued legacy sheets',function(){
    $layout=app(\App\Support\WmiAnswerSheetLayout::class);
    foreach([15=>8,10=>5] as $count=>$left){
        $rows=$layout->questions($count,['A','B','C','D','E'],101);
        expect($rows)->toHaveCount($count)->and($rows[$left-1]['x'])->toBe($rows[0]['x'])->and($rows[$left]['x'])->toBeGreaterThan($rows[0]['x'])->and($rows[$left]['y'])->toBe($rows[0]['y']);
    }
    [$service,$paper,$sheet,$candidate]=wmiAnswerFixture($this);
    expect($sheet->snapshot['layout_version'])->toBe(101)->and($sheet->snapshot['school'])->toBe('Other School')->and($service->current($sheet))->toBeTrue();
    $image=imagecreatefromstring(wmiAnswerPixels($sheet));$ink=imagecolorallocate($image,0,0,0);imagesetthickness($image,3);
    imageline($image,620,390,645,340,$ink);imageline($image,645,340,670,390,$ink);imageline($image,632,371,658,371,$ink);
    ob_start();imagepng($image);$absent=ob_get_clean();imagedestroy($image);
    expect($service->upload($paper,$absent,1)->absence['state'])->toBe('absent');
    $old=$service->snapshot($paper,$candidate,8);
    expect($old)->not->toHaveKey('school');
    $legacy=\App\Models\WmiAnswerSheet::create(['paper_id'=>$paper->id,'registration_id'=>$candidate->id,'snapshot'=>$old,'fingerprint'=>hash('sha256',json_encode($old)),'token'=>'abcdef1234567890abcdef12']);
    expect($service->current($legacy))->toBeTrue()->and($service->svg($legacy))->toContain('Sheet ID: '.$legacy->token)->not->toContain('Preliminary Round</text>');
    $scan=$service->upload($paper,wmiAnswerPixels($legacy,array_fill(1,20,['A'])),1);
    expect($scan->sheet_id)->toBe($legacy->id)->and($scan->detected)->toBe(array_fill(0,20,'A'));
    $candidate->update(['student_name'=>'UPDATED STUDENT']);
    expect($service->current($legacy->fresh()))->toBeFalse()->and($service->current($sheet->fresh()))->toBeFalse();
});

it('configures WMI answer papers with approved keys and personalized A4 sheets',function(){
    [$service,$paper,$sheet,$candidate]=wmiAnswerFixture($this);
    $list=$this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'answer-sheets','wmi_year_id'=>$this->year->id]))->assertOk()->assertSee('Answer Sheet List')->assertSee('Set A')->assertSee('Link Students')->assertDontSee('Candidates for Set')->assertSee('Scan History')->assertDontSee($candidate->student_name);
    $url=route('wmi-management.section',['section'=>'preliminary-round','tab'=>'answer-sheets','wmi_year_id'=>$this->year->id,'paper_id'=>$paper->id]);
    $page=$this->get($url)->assertOk()->assertSee('Answer Sheets')->assertSee('Save Draft Key')->assertSee($candidate->student_name);
    expect($page->getContent())->not->toContain('@else','@endif','@if(');
    $print=$this->postJson(route('wmi-management.answer-sheets.issue',$paper),['candidate_ids'=>[$candidate->id],'version'=>$paper->version])->assertOk();
    $html=$this->get($print->json('url'))->assertOk()->assertSee('WMI PRELIMINARY ROUND')->assertSee('Set A')->assertSee($candidate->student_name)->assertDontSee('SCHOLARSHIP EXAMINATION');
    expect(\App\Models\WmiAnswerSheet::count())->toBe(1);
    $xml=new \DOMDocument;expect($xml->loadXML($service->svg($sheet)))->toBeTrue();
    $this->postJson(route('wmi-management.answer-sheets.paper'),['wmi_year_id'=>$this->year->id,'grade'=>'5','set'=>'A','question_count'=>25,'choice_count'=>5,'choice_style'=>'letters','points'=>4,'version'=>$paper->version])->assertUnprocessable();
    $this->postJson(route('wmi-management.answer-sheets.key',$paper),['version'=>1,'answers'=>array_fill(0,20,'B'),'points'=>array_fill(0,20,5)])->assertUnprocessable();
    $this->postJson(route('wmi-management.answer-sheets.key',$paper),['version'=>$paper->version,'answers'=>array_fill(0,20,'B'),'points'=>array_fill(0,20,6)])->assertUnprocessable();
    $service->key($paper,array_fill(0,20,'B'),array_fill(0,20,5),$paper->version,1);
    expect(fn()=>$service->issue($paper->fresh(),[$candidate->id],$paper->fresh()->version,1))->toThrow(\Illuminate\Validation\ValidationException::class);
    $service->approve($paper->fresh(),$paper->fresh()->version,1);
    expect($paper->fresh()->latestKey->revision)->toBe(2)->and(\App\Models\WmiAnswerKey::first()->answers)->toBe(array_fill(0,20,'A'));
    if(getenv('WMI_ANSWERS_QA')){
        file_put_contents(storage_path('app/private/wmi-seat-check/answers-paper-list.html'),$list->getContent());
        file_put_contents(storage_path('app/private/wmi-seat-check/answers-editor.html'),$page->getContent());
        file_put_contents(storage_path('app/private/wmi-seat-check/answers-print.html'),$html->getContent());
        file_put_contents(storage_path('app/private/wmi-seat-check/answers-sheet.svg'),$service->svg($sheet));
    }
});

it('follows WMI paper linking editing and deletion protections without printing',function(){
    [$service,$paper,$sheet,$candidate]=wmiAnswerFixture($this);
    $this->getJson(route('wmi-management.answer-sheets.preview',$paper))->assertOk()->assertJsonPath('title','Grade 5 · Set A');
    $this->postJson(route('wmi-management.answer-sheets.remove',$paper),['version'=>$paper->version])->assertUnprocessable();
    $this->postJson(route('wmi-management.answer-sheets.unlink',$paper),['version'=>$paper->version])->assertOk();$paper->refresh();
    expect(\App\Models\WmiAnswerSheet::count())->toBe(0);
    $this->postJson(route('wmi-management.answer-sheets.link',$paper),['version'=>$paper->version-1])->assertUnprocessable();
    $this->postJson(route('wmi-management.answer-sheets.link',$paper),['version'=>$paper->version])->assertOk();
    $new=\App\Models\WmiAnswerSheet::sole();expect($new->token)->not->toBe($sheet->token);
    $this->postJson(route('wmi-management.answer-sheets.link',$paper),['version'=>$paper->version])->assertOk();expect(\App\Models\WmiAnswerSheet::count())->toBe(1);
    $service->upload($paper,wmiAnswerPixels($new),1);
    $this->postJson(route('wmi-management.answer-sheets.unlink',$paper),['version'=>$paper->version])->assertUnprocessable();
    $this->postJson(route('wmi-management.answer-sheets.remove',$paper),['version'=>$paper->version])->assertUnprocessable();
    $unused=$service->paper(['wmi_year_id'=>$this->year->id,'grade'=>'6','set'=>'A','question_count'=>20,'choice_count'=>5,'choice_style'=>'letters','points'=>5,'version'=>0],1);
    $this->postJson(route('wmi-management.answer-sheets.remove',$unused),['version'=>$unused->version])->assertOk();expect(\App\Models\WmiAnswerPaper::find($unused->id))->toBeNull();
    [, $b]=wmiAnswerFixture($this,'B');
    \Illuminate\Support\Facades\DB::table('wmi_scores')->insert(['registration_id'=>$candidate->id,'score_b'=>80,'attendance'=>'present','version'=>1]);
    $this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'answer-sheets','wmi_year_id'=>$this->year->id]))->assertOk()->assertSee('Scan History');
    $this->postJson(route('wmi-management.answer-sheets.unlink',$b),['version'=>$b->version])->assertUnprocessable();
});

it('maps accepted WMI Set A and Set B scans to separate scores after staff review',function(){
    [$service,$a,$sheetA,$candidate]=wmiAnswerFixture($this);
    [, $b,$sheetB]=wmiAnswerFixture($this,'B');
    $marks=array_fill(1,20,['A']);$marks[2]=['A','B'];$marks[3]=[];
    $bytes=wmiAnswerPixels($sheetA,$marks);
    $uploaded=$this->postJson(route('wmi-management.answer-sheets.upload',$a),['image'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('sheet.png',$bytes)])->assertOk();
    $scan=\App\Models\WmiAnswerScan::findOrFail($uploaded->json('scan_id'));
    expect($scan->flags)->toMatchArray([2=>'multiple',3=>'blank'])->and(\Illuminate\Support\Facades\DB::table('wmi_scores')->count())->toBe(0);
    $scanB=$service->upload($b,wmiAnswerPixels($sheetB,array_fill(1,20,['A'])),1);
    $this->postJson(route('wmi-management.answer-sheets.upload',$a),['image'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('duplicate.png',$bytes)])->assertUnprocessable();
    $detail=$this->getJson(route('wmi-management.answer-sheets.detail',$scan))->assertOk()->assertJsonPath('stale',false);
    if(getenv('WMI_ANSWERS_QA')){
        $page=$this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'answer-sheets','paper_id'=>$a->id,'wmi_year_id'=>$this->year->id]))->assertOk();
        file_put_contents(storage_path('app/private/wmi-seat-check/answers-review.html'),$page->getContent());
    }
    $responses=$scan->detected;$responses[1]='A';
    $payload=['responses'=>$responses,'version'=>0,'reviewed'=>1,'attendance'=>'present'];
    $accept=route('wmi-management.answer-sheets.accept',$scan);
    $this->postJson($accept,$payload)->assertUnprocessable();
    $this->postJson($accept,$payload+['reason'=>'Checked mark against original'])->assertOk();
    $score=\Illuminate\Support\Facades\DB::table('wmi_scores')->where('registration_id',$candidate->id)->first();
    expect((float)$score->score_a)->toBe(95.0)->and($score->score_b)->toBeNull()->and($score->version)->toBe(1);
    $this->postJson($accept,$payload+['reason'=>'Already reviewed'])->assertUnprocessable();
    $this->getJson(route('wmi-management.answer-sheets.detail',$scanB))->assertJsonPath('stale',true);
    expect(fn()=>$service->accept($scanB,$scanB->detected,0,false,'','present',1))->toThrow(\Illuminate\Validation\ValidationException::class);
    $this->postJson(route('wmi-management.answer-sheets.recheck',$scanB))->assertOk();$scanB->refresh();
    $this->postJson(route('wmi-management.answer-sheets.accept',$scanB),['responses'=>$scanB->detected,'version'=>1,'reviewed'=>1,'attendance'=>'present'])->assertOk();
    $score=\Illuminate\Support\Facades\DB::table('wmi_scores')->where('registration_id',$candidate->id)->first();
    expect((float)$score->score_a)->toBe(95.0)->and((float)$score->score_b)->toBe(100.0)->and($score->version)->toBe(2)
        ->and(\Illuminate\Support\Facades\DB::table('wmi_answer_events')->where('action','scan-accepted')->count())->toBe(2);
    $this->get(route('wmi-management.answer-sheets.image',$scan))->assertOk()->assertHeader('X-Content-Type-Options','nosniff');
    if(getenv('WMI_ANSWERS_QA')){
        file_put_contents(storage_path('app/private/wmi-seat-check/answers-scan.png'),$bytes);
        file_put_contents(storage_path('app/private/wmi-seat-check/answers-detail.json'),json_encode($detail->json()));
    }
});

it('keeps numeric WMI answer papers separate by year grade and set',function(){
    $service=app(\App\Services\WmiAnswerSheets::class);
    $config=['wmi_year_id'=>$this->year->id,'grade'=>'1','set'=>'A','question_count'=>10,'choice_count'=>4,'choice_style'=>'numbers','points'=>10,'version'=>0];
    $paper=$service->paper($config,1);
    $service->key($paper,array_fill(0,10,'1'),array_fill(0,10,10),$paper->version,1);$paper->refresh();$service->approve($paper,$paper->version,1);$paper->refresh();
    expect($paper->choices)->toBe(['1','2','3','4']);
    expect(fn()=>$service->approve($paper,$paper->version,1))->toThrow(\Illuminate\Validation\ValidationException::class,'already approved');
    expect(fn()=>$service->paper($config,1))->toThrow(\Illuminate\Validation\ValidationException::class);
    $next=\App\Models\WmiYear::create(['year'=>2027]);
    foreach([['wmi_year_id'=>$next->id],['grade'=>'2'],['set'=>'B']] as $change)$service->paper(array_replace($config,$change),1);
    expect(\App\Models\WmiAnswerPaper::count())->toBe(4);
    $url=route('wmi-management.section',['section'=>'preliminary-round','tab'=>'answer-sheets','wmi_year_id'=>$next->id,'paper_id'=>$paper->id]);
    $this->get($url)->assertNotFound();
    $this->postJson(route('wmi-management.answer-sheets.paper'),array_replace($config,['grade'=>'3','points'=>11]))->assertUnprocessable();
});

it('protects WMI scans from wrong papers changed seating and changed answer keys',function(){
    [$service,$a,$sheet,$candidate]=wmiAnswerFixture($this);[, $b]=wmiAnswerFixture($this,'B');
    $bytes=wmiAnswerPixels($sheet,array_fill(1,20,['A']));
    expect(fn()=>$service->upload($b,$bytes,1))->toThrow(\Illuminate\Validation\ValidationException::class);
    $scan=$service->upload($a,$bytes,1);
    $service->key($a,array_fill(0,20,'B'),array_fill(0,20,5),$a->version,1);$service->approve($a->fresh(),$a->fresh()->version,1);
    expect(fn()=>$service->accept($scan,$scan->detected,0,false,'','present',1))->toThrow(\Illuminate\Validation\ValidationException::class);
    $service->recheck($scan,1);$scan->refresh();expect($scan->key->revision)->toBe(2);
    $candidate->update(['seat_no'=>2]);
    expect($service->current($sheet->fresh()))->toBeFalse();
    expect(fn()=>$service->upload($a,$bytes,1))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(fn()=>$service->accept($scan->fresh(),$scan->detected,0,false,'','present',1))->toThrow(\Illuminate\Validation\ValidationException::class);
    $updated=$service->issue($a->fresh(),[$candidate->id],$a->fresh()->version,1)[0];
    expect($updated->token)->not->toBe($sheet->token);
    $candidate->update(['grade_contest'=>'6']);
    expect(fn()=>$service->issue($a->fresh(),[$candidate->id],$a->fresh()->version,1))->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('clears both WMI scores awards and top scorer when a reviewed scan marks absent',function(){
    [$service,$paper,$sheet,$candidate]=wmiAnswerFixture($this);
    \Illuminate\Support\Facades\DB::table('wmi_scores')->insert(['registration_id'=>$candidate->id,'score_a'=>75,'score_b'=>80,'attendance'=>'present','award'=>'Gold','top_scorer'=>1,'version'=>2,'created_at'=>now(),'updated_at'=>now()]);
    $scan=$service->upload($paper,wmiAnswerPixels($sheet),1);
    expect(fn()=>$service->accept($scan,$scan->detected,2,false,'Invigilator confirmed absence','absent',1))->toThrow(\Illuminate\Validation\ValidationException::class);
    $this->postJson(route('wmi-management.answer-sheets.accept',$scan),['responses'=>$scan->detected,'version'=>2,'reviewed'=>1,'attendance'=>'absent','replace'=>1,'reason'=>'Invigilator confirmed absence'])->assertOk();
    $score=\Illuminate\Support\Facades\DB::table('wmi_scores')->first();
    expect($score->score_a)->toBeNull()->and($score->score_b)->toBeNull()->and($score->award)->toBeNull()->and($score->attendance)->toBe('absent')->and((bool)$score->top_scorer)->toBeFalse();
});

it('enforces separate WMI answer sheet and scoring permissions',function(){
    [$service,$paper,$sheet]=wmiAnswerFixture($this);$scan=$service->upload($paper,wmiAnswerPixels($sheet),1);
    $denied='';app()->instance(\App\Support\WmiPermissions::class,\Mockery::mock(\App\Support\WmiPermissions::class)->shouldReceive('check')->andReturnUsing(function($user,$code)use(&$denied){return !str_ends_with($code,$denied);})->getMock());
    foreach(['setup'=>'paper','key'=>'key','approve'=>'approve','print'=>'issue','scan'=>'upload','verify'=>'accept'] as $permission=>$action){
        $denied='answer-sheets.'.$permission;
        $this->postJson(route('wmi-management.answer-sheets.'.$action,$action==='paper'?[]:($action==='accept'?$scan:$paper)),[])->assertForbidden();
    }
    $denied='scoring.update';
    $this->postJson(route('wmi-management.answer-sheets.accept',$scan),['responses'=>$scan->detected,'version'=>0,'reviewed'=>1,'attendance'=>'present'])->assertForbidden();
    $denied='answer-sheets.replace';
    $this->postJson(route('wmi-management.answer-sheets.accept',$scan),['responses'=>$scan->detected,'version'=>0,'reviewed'=>1,'attendance'=>'present','replace'=>1])->assertForbidden();
    $denied='answer-sheets.print';
    $this->postJson(route('wmi-management.answer-sheets.print-summary',$paper),[])->assertForbidden();
    foreach(['link','unlink'] as $action)$this->postJson(route('wmi-management.answer-sheets.'.$action,$paper),['version'=>$paper->version])->assertForbidden();
    $denied='answer-sheets.setup';
    $this->postJson(route('wmi-management.answer-sheets.remove',$paper),['version'=>$paper->version])->assertForbidden();
    $this->postJson(route('wmi-management.answer-sheets.unlink',$paper),['version'=>$paper->version])->assertForbidden();
    expect(\Illuminate\Support\Facades\DB::table('wmi_scores')->count())->toBe(0);
});
