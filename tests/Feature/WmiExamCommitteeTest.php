<?php

use App\Models\{User,WmiYear,WmiExamCenter,WmiExamCommittee,WmiInvigilator,WmiInvigilatorAssignment};
use App\Services\WmiExamCommittees;
use App\Http\Controllers\WmiExamCommitteeController;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function(){
    $this->mock(\App\Support\WmiPermissions::class)->shouldReceive('check')->andReturn(true);
    $this->withoutMiddleware(\App\Http\Middleware\TrackUserPresence::class);$this->withoutMiddleware(\App\Http\Middleware\ResolveProgramWorkspace::class);$this->withoutVite();
    app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/wmi-views'));
    (require database_path('migrations/2026_11_18_000002_create_wmi_years.php'))->up();
    (require database_path('migrations/2026_12_06_000002_add_wmi_year_report_dates.php'))->up();
    (require database_path('migrations/2026_11_18_000003_create_wmi_exam_centers.php'))->up();
    (require database_path('migrations/2026_12_23_000005_create_wmi_invigilator_assignments.php'))->up();
    (require database_path('migrations/2026_12_28_000001_create_wmi_exam_committees.php'))->up();
    Schema::create('wmi_registrations',function(Blueprint $t){$t->id();$t->integer('wmi_year_id');$t->integer('wmi_exam_center_id');$t->integer('room_no')->nullable();});
    $this->actingAs((new User(['name'=>'Committee Manager']))->forceFill(['id'=>1]));
    $this->year=WmiYear::create(['year'=>2027,'contest_date'=>'2027-02-06','exam_start'=>'09:00','exam_end'=>'10:30']);
    $this->center=WmiExamCenter::create(['wmi_year_id'=>$this->year->id,'name'=>'WIS Stadium Campus','name_key'=>'stadium','location'=>'Phnom Penh']);
    $this->other=WmiExamCenter::create(['wmi_year_id'=>$this->year->id,'name'=>'Other Exam Center','name_key'=>'other','location'=>'Other City']);
    foreach([1,2] as $room)committeeRoom($this->year,$this->center,$room);
    committeeRoom($this->year,$this->other,7);
    $this->service=app(WmiExamCommittees::class);
    $this->payload=['declaration_number'=>'RW2627-015','details'=>['issue_date'=>'2026-12-28','issue_location'=>'Phnom Penh','prepared_name'=>'Prepared Registrar','prepared_position'=>'Registrar Director','approver_name'=>'Approved Academic Director','approver_position'=>'Vice President, Academics'],'members'=>[],'meetings'=>[
        ['date'=>'2027-02-03','time'=>'09:00','location'=>'Library Room','groups'=>['supervision','central','security','controllers']],
        ['date'=>'2027-02-03','time'=>'13:30','location'=>'Library Room','groups'=>['invigilating','data-entry']],
    ]];
    foreach(['supervision','central','security','controllers','data-entry'] as $key)$this->payload['members'][]=['group'=>$key,'staff_id'=>null,'name'=>'Committee '.ucfirst($key),'position'=>'School Staff','campus'=>'STD','phone'=>'085589898','title'=>$key==='controllers'?'Controller':'Member','overall'=>false,'rooms'=>$key==='controllers'?[1,2]:[],'quantity'=>$key==='security'?30:1];
});

function committeeRoom(WmiYear $year,WmiExamCenter $center,int $room): void
{
    DB::table('wmi_registrations')->insert(['wmi_year_id'=>$year->id,'wmi_exam_center_id'=>$center->id,'room_no'=>$room]);
    foreach([1,2] as $slot){$person=WmiInvigilator::create(['wmi_year_id'=>$year->id,'code'=>'C'.$center->id.'R'.$room.'S'.$slot,'name'=>'Invigilator '.$center->id.'-'.$room.'-'.$slot,'gender'=>'F','position'=>'Teacher Assistant','campus'=>'STD','phone'=>'085589898']);WmiInvigilatorAssignment::create(['wmi_year_id'=>$year->id,'wmi_exam_center_id'=>$center->id,'room_no'=>$room,'slot'=>$slot,'invigilator_id'=>$person->id,'attendance'=>'present']);}
}

it('keeps each WMI exam center declaration separate and prevents stale or cross-center changes',function(){
    $record=$this->service->save($this->year,$this->center,$this->payload,null,0,1);
    expect($record->status)->toBe('draft')->and($record->revision)->toBe(1)->and($record->version)->toBe(1);
    $copy=$this->payload;$copy['declaration_number']='OTHER-001';$copy['members'][3]['rooms']=[7];
    $other=$this->service->save($this->year,$this->other,$copy,null,0,1);
    expect($other->id)->not->toBe($record->id)->and((int)$other->wmi_exam_center_id)->toBe($this->other->id);
    expect(fn()=>$this->service->save($this->year,$this->center,$this->payload,$record->id,0,1))->toThrow(ValidationException::class);
    expect(fn()=>$this->service->save($this->year,$this->other,$copy,$record->id,1,1))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    $year=WmiYear::create(['year'=>2028]);expect(fn()=>$this->service->save($year,$this->center,$this->payload,null,0,1))->toThrow(HttpException::class);
    $bad=$this->payload;$bad['members'][3]['rooms']=[7];expect(fn()=>$this->service->save($this->year,$this->center,$bad,$record->id,1,1))->toThrow(ValidationException::class);
    $sameNumber=$copy;$sameNumber['declaration_number']=$record->declaration_number;expect(fn()=>$this->service->save($this->year,$this->other,$sameNumber,$other->id,1,1))->toThrow(ValidationException::class);
});

it('uses only the selected center room invigilators and effective substitutes',function(){
    $duty=WmiInvigilatorAssignment::where('wmi_exam_center_id',$this->center->id)->first();
    $substitute=WmiInvigilator::create(['wmi_year_id'=>$this->year->id,'code'=>'SUB-1','name'=>'Present Substitute','gender'=>'F','position'=>'Teacher','campus'=>'BCH','phone'=>'012345678']);$duty->update(['attendance'=>'absent','substitute_id'=>$substitute->id]);
    $record=$this->service->save($this->year,$this->center,$this->payload,null,0,1);$document=$this->service->material($record);
    expect($document['room_count'])->toBe(2)->and($document['rooms'])->toBe([1,2])->and($document['groups']['invigilating']['members'])->toHaveCount(4)
        ->and(array_column($document['groups']['invigilating']['members'],'name'))->toContain('Present Substitute')->not->toContain($duty->person->name,'Invigilator '.$this->other->id.'-7-1');
    $record=$this->service->transition($record,'approve',1,1);expect($record->snapshot['groups']['security']['members'][0]['quantity'])->toBe(30);
});

it('requires complete room and controller coverage before approval',function(){
    $record=$this->service->save($this->year,$this->center,$this->payload,null,0,1);
    $slot=WmiInvigilatorAssignment::where('wmi_exam_center_id',$this->center->id)->where('room_no',2)->where('slot',2)->first();$slot->delete();
    expect(fn()=>$this->service->transition($record,'approve',1,1))->toThrow(ValidationException::class);
    expect($record->fresh()->status)->toBe('draft');
    WmiInvigilatorAssignment::create($slot->getAttributes());
    $bad=$this->payload;$bad['members'][3]['rooms']=[1];$record=$this->service->save($this->year,$this->center,$bad,$record->id,1,1);
    expect(fn()=>$this->service->transition($record,'approve',2,1))->toThrow(ValidationException::class);
    $bad['members'][3]['overall']=true;$bad['members'][3]['rooms']=[];$record=$this->service->save($this->year,$this->center,$bad,$record->id,2,1);
    expect($this->service->transition($record,'approve',3,1)->status)->toBe('approved');
});

it('freezes approved declarations rejects changed sources and preserves issued history through revisions',function(){
    $record=$this->service->save($this->year,$this->center,$this->payload,null,0,1);
    expect(fn()=>$this->service->transition($record,'issue',1,1))->toThrow(ValidationException::class);
    $record=$this->service->transition($record,'approve',1,1);expect($record->version)->toBe(2);
    expect(fn()=>$this->service->save($this->year,$this->center,$this->payload,$record->id,2,1))->toThrow(ValidationException::class);
    $this->year->update(['exam_start'=>'08:30']);expect(fn()=>$this->service->transition($record,'issue',2,1))->toThrow(ValidationException::class);
    $record=$this->service->transition($record,'draft',2,1);expect($record->snapshot)->toBeNull();
    $record=$this->service->transition($record,'approve',3,1);$record=$this->service->transition($record,'issue',4,1);$snapshot=$record->snapshot;
    WmiInvigilator::where('wmi_year_id',$this->year->id)->update(['name'=>'Later Staff Name']);$this->year->update(['exam_start'=>'07:30']);$this->center->update(['name'=>'Renamed Center']);
    expect($record->fresh()->snapshot)->toBe($snapshot)->and($snapshot['exam_start'])->toBe('08:30')->and($snapshot['center'])->toBe('WIS Stadium Campus');
    $response=(new WmiExamCommitteeController)->report(Request::create('/','GET'),$record->fresh(),'print',$this->service);
    expect($response->getContent())->toContain('WIS Stadium Campus','8:30 AM')->not->toContain('Later Staff Name','Renamed Center');
    $revision=$this->service->transition($record,'revise',5,1);expect($revision->revision)->toBe(2)->and($revision->status)->toBe('draft')->and($revision->version)->toBe(0)->and($record->fresh()->status)->toBe('issued');
    expect(fn()=>$this->service->transition($record,'revise',5,1))->toThrow(ValidationException::class);
});

it('protects committee management approval issue print and PDF permissions independently',function(){
    $record=$this->service->save($this->year,$this->center,$this->payload,null,0,1);
    $this->mock(\App\Support\WmiPermissions::class)->shouldReceive('check')->andReturnUsing(fn($user,$code)=>$code==='wmi-management.preliminary-round.exam-committees');
    $base=['wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,'committee_id'=>$record->id,'version'=>1];
    $this->postJson(route('wmi-management.committees.save'),$base+$this->payload)->assertForbidden();
    foreach(['approve','issue','draft','revise'] as $action)$this->postJson(route('wmi-management.committees.transition',[$record,$action]),['version'=>1])->assertForbidden();
    foreach(['print','pdf'] as $format)$this->get(route('wmi-management.committees.report',[$record,$format]))->assertForbidden();
    expect($record->fresh()->status)->toBe('draft');
});

it('renders center-scoped editors and generates a complete multi-page A4 appointment declaration',function(){
    foreach(range(3,50) as $room)committeeRoom($this->year,$this->center,$room);
    $data=$this->payload;$data['members'][3]['overall']=true;$data['members'][3]['rooms']=[];
    $record=$this->service->save($this->year,$this->center,$data,null,0,1);
    $request=Request::create('/wmi-management/preliminary-round','GET',['tab'=>'exam-committees','wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id]);
    $html=(new \App\Http\Controllers\WmiManagementController)->section($request,'preliminary-round')->render();
    expect($html)->toContain('Exam Committees','Declaration History','Committee Members','Prepared By','data-committee-member-dialog','data-member-add="controllers"','Print','PDF');
    $record=$this->service->transition($record,'approve',1,1);$record=$this->service->transition($record,'issue',2,1);
    $controller=new WmiExamCommitteeController;$print=$controller->report(Request::create('/','GET'),$record,'print',$this->service)->getContent();
    expect($print)->toContain('50 Exam Rooms','Exam Committee Appointing Declaration','Committee Security (30)','Library Room','Prepared Registrar','Approved Academic Director','Invigilator '.$this->center->id.'-50-2')->not->toContain('NOT AN ISSUED DECLARATION','Invigilator '.$this->other->id.'-7-1');
    $pdf=$controller->report(Request::create('/','GET'),$record,'pdf',$this->service);
    expect($pdf->getContent())->toStartWith('%PDF')->and($pdf->headers->get('Content-Type'))->toBe('application/pdf')->and($pdf->headers->get('Content-Disposition'))->toContain('attachment');
    preg_match_all('/\/Type\s*\/Page\b/',$pdf->getContent(),$pageObjects);
    expect(count($pageObjects[0]))->toBeGreaterThan(1)->toBeLessThan(10);
    if(getenv('WMI_COMMITTEE_QA')){$dir=storage_path('app/private/wmi-seat-check');if(!is_dir($dir))mkdir($dir,0755,true);file_put_contents($dir.'/wmi-committee-editor.html',$html);file_put_contents($dir.'/wmi-committee-issued.html',$print);file_put_contents($dir.'/wmi-committee-issued.pdf',$pdf->getContent());}
});
