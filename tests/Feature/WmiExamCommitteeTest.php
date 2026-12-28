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
    (require database_path('migrations/2026_12_28_000002_create_wmi_policy_documents.php'))->up();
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
    $this->postJson(route('wmi-management.committees.test-notification',$record))->assertForbidden();
    $this->get(route('wmi-management.committees.assignment-preview',$record))->assertForbidden();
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

it('notifies linked accounts on approval and restricts personal assignment access',function(){
    Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->string('username')->nullable();$t->string('staff_id')->nullable();$t->integer('staff_profile_id')->nullable();$t->boolean('status')->default(true);$t->timestamps();});
    (require database_path('migrations/2026_08_04_000023_create_user_notifications_table.php'))->up();
    $this->mock(\App\Services\WebPushService::class)->shouldReceive('sendToUsers')->twice();
    $user=User::create(['name'=>'Assigned Controller','status'=>1]);
    $other=User::create(['name'=>'Other User','status'=>1]);
    $user->update(['staff_profile_id'=>77]);
    $linked=app(\App\Services\WmiCommitteeNotifications::class)->linkAssignments(['groups'=>['central'=>['members'=>[
        ['staff_id'=>77,'name'=>'Staff Account Link'],['staff_id'=>null,'name'=>$user->name],
    ]]]],[]);
    expect($linked['groups']['central']['members'][0]['user_id'])->toBe($user->id)->and($linked['groups']['central']['members'][1]['user_id'])->toBeNull();
    $this->payload['members'][0]['user_id']=$user->id;
    $this->payload['members'][3]['user_id']=$user->id;
    $invigilator=$this->service->invigilators($this->year->id,$this->center->id)[0];
    $this->payload['invigilator_users']=[$invigilator['person_id']=>$other->id];
    $record=$this->service->save($this->year,$this->center,$this->payload,null,0,1);
    expect(\App\Models\UserNotification::count())->toBe(0);
    DB::beginTransaction();
    try{
        $approved=$this->service->transition($record,'approve',1,1);
        expect(\App\Models\UserNotification::count())->toBe(2);
    }finally{DB::rollBack();}
    expect(\App\Models\UserNotification::count())->toBe(0)->and($record->fresh()->status)->toBe('draft');
    $record=$this->service->transition($record,'approve',1,1);
    expect(\App\Models\UserNotification::count())->toBe(2);
    $notifier=app(\App\Services\WmiCommitteeNotifications::class);
    $notifier->approved($record);expect(\App\Models\UserNotification::count())->toBe(2);
    expect($notifier->assignments($record->snapshot,$user->id))->toHaveCount(2);
    $request=Request::create('/','GET');$request->setUserResolver(fn()=>$user);
    $response=(new WmiExamCommitteeController)->myAssignment($request,$record,$notifier);
    expect($response->getContent())->toContain('My Committee Assignment','Assigned Rooms: 1, 2','Library Room')->not->toContain('Invigilator '.$this->center->id.'-2-2');
    $this->actingAs($user)->get(route('wmi-management.committees.my-assignment',$record))->assertOk()->assertSee('My Committee Assignment');
    $request->setUserResolver(fn()=>(new User)->forceFill(['id'=>999]));
    expect(fn()=>(new WmiExamCommitteeController)->myAssignment($request,$record,$notifier))->toThrow(HttpException::class);
    $record=$this->service->transition($record,'draft',2,1);
    expect(fn()=>(new WmiExamCommitteeController)->myAssignment($request,$record,$notifier))->toThrow(HttpException::class);
});

it('derives declaration signatory names and positions from active HRM staff',function(){
    Schema::create('access_positions',function(Blueprint $t){$t->id();$t->string('name');$t->timestamps();});
    Schema::create('hrm_staff',function(Blueprint $t){$t->id();$t->string('name_en');$t->string('name_kh')->nullable();$t->integer('position_id')->nullable();$t->boolean('status')->default(true);$t->softDeletes();$t->timestamps();});
    $position=\App\Models\Position::create(['name'=>'Academic Director']);
    $staff=\App\Models\Staff::create(['name_en'=>'HRM Signatory','position_id'=>$position->id,'status'=>true]);
    $this->payload['details']['prepared_staff_id']=$staff->id;$this->payload['details']['approver_staff_id']=$staff->id;
    $this->payload['details']['prepared_name']='Client supplied name';$this->payload['details']['prepared_position']='Client supplied position';
    $record=$this->service->save($this->year,$this->center,$this->payload,null,0,1);
    expect($record->content['details']['prepared_name'])->toBe('HRM Signatory')->and($record->content['details']['prepared_position'])->toBe('Academic Director')->and($record->content['details']['approver_name'])->toBe('HRM Signatory');
    $record=$this->service->transition($record,'approve',1,1);
    $staff->update(['name_en'=>'Later HRM Name']);
    expect($record->fresh()->snapshot['details']['prepared_name'])->toBe('HRM Signatory');
    $record=$this->service->transition($record,'draft',2,1);
    $staff->update(['status'=>false]);
    expect(fn()=>$this->service->save($this->year,$this->center,$this->payload,$record->id,3,1))->toThrow(ValidationException::class);
});

it('allows an approver to test only their own notification without rooms or approval',function(){
    Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->string('username')->nullable();$t->string('staff_id')->nullable();$t->integer('staff_profile_id')->nullable();$t->boolean('status')->default(true);$t->timestamps();});
    (require database_path('migrations/2026_08_04_000023_create_user_notifications_table.php'))->up();
    $user=User::create(['name'=>'Test Approver','status'=>1]);$other=User::create(['name'=>'Other User','status'=>1]);
    $this->actingAs($user);$this->mock(\App\Services\WebPushService::class)->shouldReceive('sendToUsers')->once()->with([$user->id],\Mockery::type('array'));
    $record=$this->service->save($this->year,$this->center,$this->payload,null,0,$user->id);
    DB::table('wmi_registrations')->where('wmi_exam_center_id',$this->center->id)->delete();
    $this->postJson(route('wmi-management.committees.test-notification',$record),['user_id'=>$other->id])->assertOk()->assertJsonPath('message','Test notification sent to your notification bell.');
    $notification=\App\Models\UserNotification::sole();
    $this->get($notification->action_url)->assertOk()->assertSee('Staff Assignment Preview')->assertSee('Committee Supervision');
    expect((int)$notification->user_id)->toBe($user->id)->and($notification->type)->toBe('wmi-committee-test')->and($notification->action_url)->toContain('/'.$record->id.'/assignment-preview')->and($record->fresh()->status)->toBe('draft')->and($record->fresh()->version)->toBe(1);
});

function committeePolicyInput(string $kind,WmiYear $year): array
{
    $data=app(\App\Services\WmiPolicyDocuments::class)->defaults($kind,$year);
    $data['rules']=implode("\n",$data['rules']);$data['notes']=implode("\n",$data['notes']);return $data;
}

it('shows the assigned staff photo Khmer name English name position and campus from the linked HRM profile',function(){
    Schema::create('access_positions',function(Blueprint $t){$t->id();$t->string('name');$t->timestamps();});
    Schema::create('tb_school_info',function(Blueprint $t){$t->id();$t->string('campus_name_en');$t->softDeletes();});
    Schema::create('hrm_staff',function(Blueprint $t){$t->id();$t->string('name_en');$t->string('name_kh')->nullable();$t->integer('position_id')->nullable();$t->integer('primary_campus_id')->nullable();$t->string('photo_path')->nullable();$t->softDeletes();$t->timestamps();});
    Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->integer('staff_profile_id')->nullable();$t->timestamps();});
    $position=\App\Models\Position::create(['name'=>'Academic Director']);DB::table('tb_school_info')->insert(['id'=>1,'campus_name_en'=>'BCH']);
    $staff=\App\Models\Staff::create(['name_en'=>'SAMPLE STAFF MEMBER','name_kh'=>'សុខ សាន្ត','position_id'=>$position->id,'primary_campus_id'=>1,'photo_path'=>'staff/sample.webp']);
    $user=User::create(['name'=>'Account Display Name','staff_profile_id'=>$staff->id]);
    $member=['user_id'=>$user->id,'name'=>'Previous Name','position'=>'Previous Position','campus'=>'OLD'];
    $card=app(\App\Services\WmiCommitteeNotifications::class)->staffCard([$member]);
    expect($card)->toMatchArray(['name_kh'=>'សុខ សាន្ត','name_en'=>'SAMPLE STAFF MEMBER','position'=>'Academic Director','campus'=>'BCH'])->and($card['photo'])->toEndWith('/staff/sample.webp');
    $document=$this->service->material($this->service->save($this->year,$this->center,$this->payload,null,0,1));
    $assignment=['group'=>'central','label'=>'Central Exam Committee','duty'=>'Coordinate examination materials.','title'=>'Member','rooms'=>[],...$member];
    $html=view('wmi.committee-assignment',['document'=>$document,'committee'=>\App\Models\WmiExamCommittee::first(),'assignments'=>[$assignment],'meetings'=>[]])->render();
    expect($html)->toContain('staff/sample.webp','lang="km"','Academic Director','(BCH)');
    $start=strpos($html,'wmc-assignee-information');$cardHtml=substr($html,$start);
    expect(strpos($cardHtml,'សុខ សាន្ត'))->toBeLessThan(strpos($cardHtml,'SAMPLE STAFF MEMBER'));
    $fallback=app(\App\Services\WmiCommitteeNotifications::class)->staffCard([['name'=>'External Member','position'=>'Controller','campus'=>'STD']]);
    expect($fallback['name_en'])->toBe('External Member')->and($fallback['photo'])->toBeNull();
    if(getenv('WMI_COMMITTEE_QA'))file_put_contents(storage_path('app/private/wmi-seat-check/committee-staff-card.html'),$html);
});

it('keeps policy revisions immutable and schedules scoped to each center and year',function(){
    $service=app(\App\Services\WmiPolicyDocuments::class);$data=committeePolicyInput('schedule',$this->year);
    $record=$service->save($this->year,$this->center,'schedule',$data,null,0,1);
    expect(fn()=>$service->save($this->year,$this->other,'schedule',$data,$record->id,1,1))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    $year=WmiYear::create(['year'=>2028]);expect(fn()=>$service->save($year,$this->center,'schedule',$data,null,0,1))->toThrow(HttpException::class);
    expect(fn()=>$service->transition($record,'approve',0,1))->toThrow(ValidationException::class);
    $record=$service->transition($record,'approve',1,1);
    expect(fn()=>$service->save($this->year,$this->center,'schedule',$data,$record->id,2,1))->toThrow(ValidationException::class);
    expect($service->approvedForCenter($this->year->id,$this->other->id))->toBe([]);
    $revision=$service->transition($record,'revise',2,1);expect($revision->revision)->toBe(2)->and($revision->version)->toBe(0);
    expect(fn()=>$service->transition($record,'revise',2,1))->toThrow(ValidationException::class);
    $data['exam_start']='08:15';$data['exam_end']='09:35';$revision=$service->save($this->year,$this->center,'schedule',$data,$revision->id,0,1);$revision=$service->transition($revision,'approve',1,1);
    expect($service->approvedForCenter($this->year->id,$this->center->id)[0]['content']['exam_start'])->toBe('08:15')->and($record->fresh()->content['exam_start'])->toBe('09:00');
    $this->center->update(['name'=>'New Center Name']);expect($service->snapshot($record)['center'])->toBe('WIS Stadium Campus');
    $data['exam_end']='08:00';expect(fn()=>$service->save($this->year,$this->other,'schedule',$data,null,0,1))->toThrow(ValidationException::class);
});

it('attaches approved policy versions and center schedules to committee snapshots and filters duties by role',function(){
    $service=app(\App\Services\WmiPolicyDocuments::class);$records=[];
    foreach(array_keys($service::KINDS) as $kind){$data=committeePolicyInput($kind,$this->year);if($kind==='schedule'){$data['exam_date']='2027-02-07';$data['exam_start']='08:00';$data['exam_end']='09:20';}$record=$service->save($this->year,$kind==='schedule'?$this->center:null,$kind,$data,null,0,1);$records[$kind]=$service->transition($record,'approve',1,1);}
    $record=$this->service->save($this->year,$this->center,$this->payload,null,0,1);$material=$this->service->material($record);
    expect($material['exam_date'])->toBe('2027-02-07')->and($material['exam_start'])->toBe('08:00')->and($material['policies'])->toHaveCount(4);
    expect(array_column($service->visible($material,[['group'=>'invigilating']]),'kind'))->toContain('schedule','candidate','invigilator')->not->toContain('controller');
    expect(array_column($service->visible($material,[['group'=>'controllers']]),'kind'))->toContain('schedule','candidate','controller')->not->toContain('invigilator');
    expect($service->visible($material,[['group'=>'controllers'],['group'=>'invigilating']]))->toHaveCount(4);
    $record=$this->service->transition($record,'approve',1,1);$old=$record->snapshot;
    $revision=$service->transition($records['candidate'],'revise',2,1);$data=committeePolicyInput('candidate',$this->year);$data['rules']='New policy revision';$revision=$service->save($this->year,null,'candidate',$data,$revision->id,0,1);$service->transition($revision,'approve',1,1);
    expect($record->fresh()->snapshot)->toBe($old);
    expect(fn()=>$this->service->transition($record,'issue',2,1))->toThrow(ValidationException::class);
});

it('renders four policy templates and exports A4 landscape schedules and portrait duties',function(){
    $service=app(\App\Services\WmiPolicyDocuments::class);$controller=new \App\Http\Controllers\WmiPolicyDocumentController;
    foreach(array_keys($service::KINDS) as $kind){
        $record=$service->save($this->year,$kind==='schedule'?$this->center:null,$kind,committeePolicyInput($kind,$this->year),null,0,1);$record=$service->transition($record,'approve',1,1);
        $html=$controller->report($record,'print',$service)->getContent();expect($html)->toContain('WMI 2027',$record->content['title'],'WMI Organizing Committee')->not->toContain('DRAFT — NOT AN APPROVED DOCUMENT');
        if($kind==='schedule')expect($html)->toContain('90 minutes','WIS Stadium Campus','Section A','Section B');
        $pdf=$controller->report($record,'pdf',$service)->getContent();expect($pdf)->toStartWith('%PDF');preg_match_all('/\/Type\s*\/Page\b/',$pdf,$pages);expect(count($pages[0]))->toBe(1);
        if(getenv('WMI_COMMITTEE_QA')){$dir=storage_path('app/private/wmi-seat-check');file_put_contents($dir.'/wmi-policy-'.$kind.'.pdf',$pdf);file_put_contents($dir.'/wmi-policy-'.$kind.'.html',$html);}
    }
    $request=Request::create('/wmi-management/settings','GET',['tab'=>'schedule-policies','wmi_year_id'=>$this->year->id]);
    $view=(new \App\Http\Controllers\WmiManagementController)->section($request,'settings')->render();expect($view)->toContain('Schedule &amp; Policies','Revision History','Save Draft');
    if(getenv('WMI_COMMITTEE_QA'))file_put_contents(storage_path('app/private/wmi-seat-check/wmi-policy-editor.html'),$view);
});

it('lets staff view only attached documents relevant to their own assignment',function(){
    $service=app(\App\Services\WmiPolicyDocuments::class);$controller=new \App\Http\Controllers\WmiPolicyDocumentController;$notifications=app(\App\Services\WmiCommitteeNotifications::class);
    $policies=[];foreach(['candidate','invigilator','controller'] as $kind){$p=$service->save($this->year,null,$kind,committeePolicyInput($kind,$this->year),null,0,1);$p=$service->transition($p,'approve',1,1);$policies[$kind]=$service->snapshot($p);}
    $record=$this->service->save($this->year,$this->center,$this->payload,null,0,1);$document=$this->service->material($record);$document['groups']['controllers']['members'][0]['user_id']=1;$record->update(['status'=>'approved','snapshot'=>$document]);
    $request=Request::create('/','GET');$request->setUserResolver(fn()=>(new User)->forceFill(['id'=>1]));
    $response=$controller->assignmentReport($request,$record,$policies['controller']['id'],'print',$service,$notifications,$this->service);expect($response->getContent())->toContain('Exam Controller Duties');
    expect(fn()=>$controller->assignmentReport($request,$record,$policies['invigilator']['id'],'print',$service,$notifications,$this->service))->toThrow(HttpException::class);
    $request->setUserResolver(fn()=>(new User)->forceFill(['id'=>999]));expect(fn()=>$controller->assignmentReport($request,$record,$policies['candidate']['id'],'pdf',$service,$notifications,$this->service))->toThrow(HttpException::class);
    $this->mock(\App\Support\WmiPermissions::class)->shouldReceive('check')->andReturn(false);
    $this->postJson(route('wmi-management.policies.save'))->assertForbidden();
    $p=\App\Models\WmiPolicyDocument::first();foreach(['approve','revise'] as $action)$this->postJson(route('wmi-management.policies.transition',[$p,$action]),['version'=>2])->assertForbidden();
    foreach(['print','pdf'] as $format)$this->get(route('wmi-management.policies.report',[$p,$format]))->assertForbidden();
});
