<?php
// This file is loaded by WmiRegistrationTest so it uses the existing WMI fixtures.

it('imports two WMI invigilators with a substitute and prints their effective room assignments',function(){
    foreach([1,2] as $room)\App\Models\WmiRegistration::create([...collect($this->data)->except('reference_documents')->all(),'reference'=>'INV-ROOM-'.$room,'campus_study'=>'Other','campus_registered'=>'Online','room_no'=>$room,'seat_no'=>1]);
    $year=$this->year;$csv=$this->get(route('wmi-management.invigilators.download',[$year,'sample'=>1]))->assertOk()->streamedContent();
    expect(substr_count(trim($csv),"\n"))->toBe(2)->and($csv)->toContain('SAMPLE INVIGILATOR ONE','SAMPLE INVIGILATOR TWO','SAMPLE SUBSTITUTE','012345678');
    $import=route('wmi-management.invigilators.import',$year);
    $this->postJson($import,['version'=>0,'confirm'=>1,'file'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('sample.csv',$csv)])->assertOk();
    expect(\App\Models\WmiInvigilator::count())->toBe(3)->and(\App\Models\WmiInvigilatorAssignment::count())->toBe(2)->and((int)$year->fresh()->invigilator_version)->toBe(1);
    $this->get(route('wmi-management.section',['section'=>'settings','tab'=>'invigilators','wmi_year_id'=>$year->id]))->assertOk()->assertSee('SAMPLE SUBSTITUTE')->assertSee('Absent');
    $base=['wmi_year_id'=>$year->id,'wmi_exam_center_id'=>$this->center->id,'room_no'=>1];
    foreach(['envelope','attendance-cover','attendance'] as $type){
        $html=$this->get(route('wmi-management.candidate-reports',['format'=>'print','report'=>$type,...$base]))->assertOk()->assertSee('SAMPLE INVIGILATOR ONE')->assertSee('SAMPLE SUBSTITUTE')->assertDontSee('SAMPLE INVIGILATOR TWO');
        $data=$html->original->getData();expect($data['pages'][0]['invigilators'][1]['phone'])->toBe('077123456');
        $xlsx=$this->get(route('wmi-management.candidate-reports',['format'=>'excel','report'=>$type,...$base]))->assertOk();
        $file=tempnam(sys_get_temp_dir(),'wmi-inv-');file_put_contents($file,$xlsx->getContent());$zip=new \ZipArchive;$zip->open($file);$xml=$zip->getFromName('xl/worksheets/sheet1.xml');$zip->close();unlink($file);
        expect($xml)->toContain('SAMPLE INVIGILATOR ONE','SAMPLE SUBSTITUTE')->not->toContain('SAMPLE INVIGILATOR TWO');
        $pdf=$this->get(route('wmi-management.candidate-reports',['format'=>'pdf','report'=>$type,...$base]))->assertOk();expect($pdf->getContent())->toStartWith('%PDF');
        if(getenv('WMI_INVIGILATORS_QA')){
            $dir=storage_path('app/private/wmi-seat-check');file_put_contents($dir.'/invigilators-'.$type.'.html',$html->getContent());file_put_contents($dir.'/invigilators-'.$type.'.pdf',$pdf->getContent());
        }
    }
    $unassigned=$this->get(route('wmi-management.candidate-reports',['format'=>'print','report'=>'envelope',...$base,'room_no'=>2]))->assertOk()->assertDontSee('SAMPLE INVIGILATOR ONE');
    $export=$this->get(route('wmi-management.invigilators.download',$year))->assertOk()->streamedContent();
    $this->postJson($import,['version'=>1,'confirm'=>1,'file'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('round-trip.csv',$export)])->assertOk();
    expect(\App\Models\WmiInvigilatorAssignment::count())->toBe(2);
    $assignment=\App\Models\WmiInvigilatorAssignment::where('slot',2)->sole();$person=$assignment->person;
    $row=['exam_center'=>$this->center->name,'room_no'=>1,'slot'=>2,'attendance'=>'present','version'=>2]+$person->only(['code','name','gender','phone','position','campus']);
    $this->postJson(route('wmi-management.invigilators.save',$year),$row)->assertOk();
    expect($assignment->fresh()->substitute_id)->toBeNull()->and($assignment->fresh()->attendance)->toBe('present');
    $this->deleteJson(route('wmi-management.invigilators.remove',[$year,$assignment]),['version'=>2])->assertUnprocessable();
    $this->deleteJson(route('wmi-management.invigilators.remove',[$year,$assignment]),['version'=>3])->assertOk();
    expect(\App\Models\WmiInvigilatorAssignment::count())->toBe(1)->and(\App\Models\WmiInvigilator::count())->toBe(3);
    if(getenv('WMI_INVIGILATORS_QA')){
        file_put_contents(storage_path('app/private/wmi-seat-check/invigilators-sample.csv'),$csv);
        $html=$this->get(route('wmi-management.section',['section'=>'settings','tab'=>'invigilators','wmi_year_id'=>$year->id]))->assertOk()->getContent();
        file_put_contents(storage_path('app/private/wmi-seat-check/invigilators-settings.html'),$html);
    }
});

it('validates WMI invigilator room capacity conflicts imports year scope and stale edits atomically',function(){
    foreach([1,2] as $room)\App\Models\WmiRegistration::create([...collect($this->data)->except('reference_documents')->all(),'reference'=>'INV-CHECK-'.$room,'campus_study'=>'Other','campus_registered'=>'Online','room_no'=>$room,'seat_no'=>1]);
    $row=['exam_center'=>$this->center->name,'room_no'=>1,'slot'=>1,'code'=>'INV-001','name'=>'FIRST PERSON','gender'=>'Male','phone'=>'012345678','position'=>'Teacher','campus'=>'STD','attendance'=>'Present','version'=>0];
    $url=route('wmi-management.invigilators.save',$this->year);
    $this->postJson($url,$row)->assertOk();
    foreach([
        ['version'=>0],['version'=>1,'slot'=>3],['version'=>1,'room_no'=>99],['version'=>1,'gender'=>'invalid'],
        ['version'=>1,'room_no'=>2],['version'=>1,'attendance'=>'Absent'],
        ['version'=>1,'attendance'=>'Absent','substitute_code'=>'INV-001','substitute_name'=>'FIRST PERSON','substitute_gender'=>'M','substitute_phone'=>'012345678','substitute_position'=>'Teacher','substitute_campus'=>'STD'],
        ['version'=>1,'exam_center'=>'Unknown'],
    ] as $changes)$this->postJson($url,array_replace($row,$changes))->assertUnprocessable();
    expect((int)$this->year->fresh()->invigilator_version)->toBe(1)->and(\App\Models\WmiInvigilatorAssignment::count())->toBe(1)->and(\App\Models\WmiInvigilator::count())->toBe(1);
    $service=app(\App\Services\WmiInvigilators::class);
    $makeCsv=function($rows){$file=fopen('php://temp','w+');fputcsv($file,\App\Services\WmiInvigilators::HEADERS,',','"','');foreach($rows as $row)fputcsv($file,array_map(fn($key)=>$row[$key]??'',\App\Services\WmiInvigilators::HEADERS),',','"','');rewind($file);$text=stream_get_contents($file);fclose($file);return $text;};
    $changed=array_replace($row,['name'=>'CHANGED NAME']);$invalid=array_replace($row,['code'=>'NEW-002','name'=>'SECOND PERSON','slot'=>2,'room_no'=>99]);
    $import=route('wmi-management.invigilators.import',$this->year);
    foreach([$makeCsv([$changed,$invalid]),$makeCsv([$row,$row]),"wrong,headers\na,b\n"] as $csv)$this->postJson($import,['version'=>1,'confirm'=>1,'file'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('invalid.csv',$csv)])->assertUnprocessable();
    expect(\App\Models\WmiInvigilator::sole()->name)->toBe('FIRST PERSON')->and((int)$this->year->fresh()->invigilator_version)->toBe(1);
    $this->postJson($import,['version'=>1,'file'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('valid.csv',$makeCsv([$row]))])->assertUnprocessable()->assertJsonValidationErrors('confirm');
    $other=\App\Models\WmiYear::create(['year'=>2027]);
    $this->postJson(route('wmi-management.invigilators.save',$other),$row)->assertUnprocessable();
    $this->deleteJson(route('wmi-management.invigilators.remove',[$other,\App\Models\WmiInvigilatorAssignment::sole()]),['version'=>0])->assertNotFound();
    $this->mock(\App\Support\WmiPermissions::class)->shouldReceive('check')->andReturnUsing(fn($user,$code)=>!in_array($code,['wmi-management.settings.invigilators.update','wmi-management.settings.invigilators.import','wmi-management.settings.invigilators.export']));
    $this->postJson($url,$row)->assertForbidden();$this->postJson($import,[])->assertForbidden();
    $this->get(route('wmi-management.invigilators.download',$this->year))->assertForbidden();
    $this->get(route('wmi-management.invigilators.download',[$this->year,'sample'=>1]))->assertOk();
    $this->get(route('wmi-management.section',['section'=>'settings','tab'=>'invigilators','wmi_year_id'=>$this->year->id]))->assertOk()->assertDontSee('Save Assignment')->assertDontSee('Import CSV');
});
