<?php

use App\Models\{User,Student,StudentEnrollment,SchoolInfo,WmiYear,WmiExamCenter,WmiRegistration,WmiOnlineSetting,WmiOnlineApplication};
use App\Support\WmiPermissions;
use App\Services\WmiOnlineRegistration;
use Illuminate\Support\Facades\{DB,Schema,Storage};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;

it('shows a year-specific Telegram invitation after saving the application and continues to its private confirmation',function(){
    $link='https://t.me/+Tq88uoPGyK8zMGQ1';$this->setting->update(['telegram_group_url'=>$link]);
    ($this->submit)()->assertRedirect(route('wmi-public.telegram',$this->token));
    expect(WmiOnlineApplication::count())->toBe(1)->and(WmiOnlineApplication::sole()->status)->toBe('pending_review')->and(WmiRegistration::count())->toBe(0);
    $response=$this->get(route('wmi-public.telegram',$this->token))->assertOk()->assertHeader('Cache-Control','no-store, private')->assertHeader('Referrer-Policy','no-referrer')
        ->assertSee('Stay Connected')->assertSee('WMI 2027 Preliminary Round')->assertSee($link)->assertSee('View Application Status')->assertSee('data:image/svg+xml;base64,',false)->assertSeeInOrder(['Application Submitted Successfully',WmiOnlineApplication::sole()->reference,'Awaiting payment verification and IR confirmation.','Your submission is complete.','Stay Connected'])->assertDontSee('data-online-form',false);
    $qr=base64_decode(explode(',',$this->setting->fresh()->telegramQr(),2)[1]);expect($qr)->toContain('<svg');
    ($this->submit)()->assertRedirect(route('wmi-public.telegram',$this->token));expect(WmiOnlineApplication::count())->toBe(1);
    $this->get(route('wmi-public.status',$this->token))->assertOk()->assertSee('Application Submitted Successfully')->assertSee('Pending payment review')->assertSee('View Telegram group invitation');
    $this->get(route('wmi-public.telegram',str_repeat('z',64)))->assertNotFound();
    $this->setting->update(['enabled'=>false]);$this->get(route('wmi-public.telegram',$this->token))->assertOk();
    if(getenv('WMI_TELEGRAM_QA'))file_put_contents(storage_path('app/private/wmi-seat-check/telegram-invitation.html'),$response->getContent());
    $this->setting->update(['telegram_group_url'=>null]);
    $this->get(route('wmi-public.telegram',$this->token))->assertRedirect(route('wmi-public.status',$this->token));
});

it('validates Telegram links in yearly online settings and allows disabling the invitation',function(){
    $this->actingAs($this->actor);$url=route('wmi-management.online.settings',$this->year);
    foreach(['http://t.me/testgroup','https://evil.example/group','javascript:alert(1)','https://t.me/group?redirect=elsewhere'] as $link)$this->put($url,['enabled'=>1,'telegram_group_url'=>$link])->assertSessionHasErrors('telegram_group_url');
    $link='https://t.me/+Tq88uoPGyK8zMGQ1';
    $this->put($url,['enabled'=>1,'telegram_group_url'=>$link])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->setting->fresh()->telegram_group_url)->toBe($link);
    $other=WmiYear::create(['year'=>2028]);$this->put(route('wmi-management.online.settings',$other),['enabled'=>0,'telegram_group_url'=>'https://t.me/AnotherGroup'])->assertSessionHasNoErrors();
    expect($this->setting->fresh()->telegram_group_url)->toBe($link);
    $this->put($url,['enabled'=>1,'telegram_group_url'=>''])->assertSessionHasNoErrors();expect($this->setting->fresh()->telegram_group_url)->toBeNull();
    $this->grants['update']=false;$this->put($url,['enabled'=>1,'telegram_group_url'=>$link])->assertForbidden();
});

it('previews private receipt images inline and downloads real JPG bytes with review permission',function(){
    ($this->submit)()->assertRedirect();$application=WmiOnlineApplication::sole();
    $png=UploadedFile::fake()->image('payment.png',500,900);
    Storage::disk('local')->put('wmi-online-receipts/test.png',$png->getContent());$application->update(['receipt_path'=>'wmi-online-receipts/test.png']);
    $preview=route('wmi-management.online.receipt',[$application,'preview'=>1]);
    $this->get($preview)->assertRedirect();
    $this->actingAs($this->actor);
    $this->get($preview)->assertOk()->assertHeader('Content-Type','image/png')->assertHeader('Cache-Control','no-store, private');
    $response=$this->get(route('wmi-management.online.receipt',[$application,'format'=>'jpg']))->assertOk()->assertDownload('payment-slip.jpg')->assertHeader('Content-Type','image/jpeg');
    expect(getimagesizefromstring($response->getContent())['mime'])->toBe('image/jpeg');
    $this->get(route('wmi-management.online.show',$application))->assertOk()->assertSee('wmiPaymentSlipModal')->assertSee('Download JPG')->assertSee('data-receipt-zoom',false);
    $this->mock(WmiPermissions::class)->shouldReceive('check')->andReturn(false);
    $this->get($preview)->assertForbidden();
});

it('previews reference documents after the payment slip and downloads images as JPG',function(){
    ($this->submit)()->assertRedirect();$application=WmiOnlineApplication::sole();
    Storage::disk('local')->put('wmi-online-reference-documents/id.webp',UploadedFile::fake()->image('id.png',400,600)->getContent());
    Storage::disk('local')->put('wmi-online-reference-documents/proof.pdf',"%PDF-1.4\nProof");
    $application->update(['information'=>array_replace($application->information,['reference_documents'=>[
        ['path'=>'wmi-online-reference-documents/id.webp','name'=>'Student ID'],['path'=>'wmi-online-reference-documents/proof.pdf','name'=>'Proof PDF'],
    ]])]);
    $url=route('wmi-management.online.reference-document',[$application,0,'format'=>'jpg']);
    $this->get($url)->assertRedirect();$this->actingAs($this->actor);
    $jpg=$this->get($url)->assertOk()->assertDownload('reference-document-1.jpg')->assertHeader('Content-Type','image/jpeg');
    expect(getimagesizefromstring($jpg->getContent())['mime'])->toBe('image/jpeg');
    $this->get(route('wmi-management.online.reference-document',[$application,0,'preview'=>1]))->assertOk()->assertHeader('Cache-Control','no-store, private');
    $this->get(route('wmi-management.online.reference-document',[$application,1]))->assertOk()->assertDownload('reference-document-2.pdf');
    $this->get(route('wmi-management.online.reference-document',[$application,99,'preview'=>1]))->assertNotFound();
    $this->get(route('wmi-management.online.show',$application))->assertOk()->assertSeeInOrder(['Payment Slip','Attached Documents','Student ID','Proof PDF'])->assertSee('wmiReferenceDocument0')->assertSee('wmiReferenceDocument1');
    $this->mock(WmiPermissions::class)->shouldReceive('check')->andReturn(false);$this->get($url)->assertForbidden();
});

it('clears pending receipt warnings after payment verification and labels confirmed applications View',function(){
    ($this->submit)()->assertRedirect();$application=WmiOnlineApplication::sole();
    $application->update(['information'=>array_replace($application->information,['receipt_check'=>['manual_review_requested'=>true]])]);
    $this->actingAs($this->actor);
    $list=route('wmi-management.section',['section'=>'preliminary-round','tab'=>'online-applications','wmi_year_id'=>$application->wmi_year_id]);
    $detail=route('wmi-management.online.show',$application);$review=route('wmi-management.online.review',$application);
    $statusText=static function($response){
        $document=new DOMDocument;
        @$document->loadHTML($response->getContent());
        $xpath=new DOMXPath($document);
        return $xpath->evaluate('normalize-space(//*[contains(concat(" ", normalize-space(@class), " "), " wmi-online-status ")])');
    };
    $pending=$this->get($list)->assertOk()->assertSee('Receipt needs review')->assertSee('>Review</a>',false)->assertDontSee('@else');
    expect($statusText($pending))->toBe('Pending payment review');
    $this->get($detail)->assertOk()->assertSee('Receipt Requires Manual Review');
    $this->post($review,['stage'=>'accountant','action'=>'verify'])->assertRedirect();
    $verified=$this->get($list)->assertOk()->assertDontSee('Receipt needs review')->assertSee('>Review</a>',false)->assertDontSee('@else')
        ->assertSee('<span class="text-green">Payment verified</span>',false);
    expect($statusText($verified))->toBe('Payment verified | IR review');
    $this->post($review,['stage'=>'ir','action'=>'confirm'])->assertRedirect();
    $confirmed=$this->get($list)->assertOk()->assertSee('Confirmed')->assertDontSee('Receipt needs review')->assertSee('>View</a>',false)->assertDontSee('>Review</a>',false)->assertDontSee('@else');
    expect($statusText($confirmed))->toBe('Confirmed');
    $this->get($detail)->assertOk()->assertDontSee('Receipt Requires Manual Review')->assertSee('Payment verified.')->assertSee('Registration confirmed.');
    expect($application->fresh()->information['receipt_check']['manual_review_requested'])->toBeTrue();
});

beforeEach(function(){
    $this->withoutMiddleware([\App\Http\Middleware\TrackUserPresence::class,\App\Http\Middleware\ResolveProgramWorkspace::class]);$this->withoutVite();
    app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/wmi-views'));
    Storage::fake('local');
    (require database_path('migrations/2026_07_31_000001_create_location_tables.php'))->up();
    (require base_path('tests/Fixtures/wmi-enrollment-schema.php'))();
    if(!Schema::hasColumn('tb_academic_year','lifecycle_status'))Schema::table('tb_academic_year',fn(Blueprint $t)=>$t->string('lifecycle_status')->default('pending'));
    Schema::create('access_permissions',function(Blueprint $t){$t->id();$t->string('code')->unique();$t->string('module');$t->string('action');$t->string('name');$t->timestamps();});
    Schema::table('tb_student_enrollment',fn(Blueprint $t)=>$t->string('enrollment_status')->default('active'));
    foreach(['000002_create_wmi_years','000003_create_wmi_exam_centers','000004_create_wmi_schools','000005_make_wmi_school_details_optional','000006_create_wmi_registrations'] as $migration)
        (require database_path('migrations/2026_11_18_'.$migration.'.php'))->up();
    (require database_path('migrations/2026_12_07_000010_create_wmi_online_applications.php'))->up();
    (require database_path('migrations/2026_12_22_000007_add_wmi_confirmation_contact.php'))->up();
    (require database_path('migrations/2026_12_16_000001_add_wmi_registration_reference_documents.php'))->up();
    (require database_path('migrations/2026_12_08_000023_add_wmi_online_payment_qr.php'))->up();
    (require database_path('migrations/2026_12_23_000006_add_wmi_online_telegram_group.php'))->up();
    $this->receiptResult=['status'=>'receipt_like','manual_review_required'=>false,'reason'=>'receipt_text_found','sha256'=>str_repeat('f',64)];
    $this->mock(\App\Services\WmiReceiptCheck::class)->shouldReceive('inspect')->andReturnUsing(fn()=>$this->receiptResult);
    $this->grants=['payment'=>true,'confirm'=>true,'update'=>true,'view'=>true];
    $this->mock(WmiPermissions::class)->shouldReceive('check')->andReturnUsing(function($user,$code){
        if(!$user)return false;
        return $this->grants[str_ends_with($code,'.payment')?'payment':(str_ends_with($code,'.confirm')?'confirm':(str_ends_with($code,'.update')?'update':'view'))];
    });
    DB::table('users')->insert(['id'=>1,'name'=>'Accountant / IR']);$this->actor=User::find(1);
    $this->year=WmiYear::create(['year'=>2027]);
    $this->center=WmiExamCenter::create(['wmi_year_id'=>$this->year->id,'name'=>'Stadium','name_key'=>'stadium','location'=>'Phnom Penh']);
    $this->setting=WmiOnlineSetting::create(['wmi_year_id'=>$this->year->id,'public_token'=>str_repeat('p',48),'enabled'=>true,'instructions'=>'Register for WMI','payment_instructions'=>'Payment instructions']);
    foreach(['Example School','Different School'] as $name)\App\Models\WmiSchool::create(['name_en'=>$name,'name_key'=>strtolower($name),'school_type'=>'Private']);
    $this->token=str_repeat('a',64);
    $this->data=['private_token'=>$this->token,'student_source'=>'other','student_name'=>'ONLINE STUDENT','date_of_birth'=>'2015-01-02','gender'=>'F','current_grade'=>'5A','grade_contest'=>'5',
        'school_name'=>'Example School','school_type'=>'Private','wmi_exam_center_id'=>$this->center->id,'phone_number'=>'012345678','payment_reference'=>'PAY-123','consent'=>'1'];
    $this->submit=function(array $override=[]){return $this->post(route('wmi-public.submit',$this->setting->public_token),[...$this->data,'reference_documents'=>[UploadedFile::fake()->image('student-id.jpg')],'receipt'=>UploadedFile::fake()->createWithContent('slip.pdf',"%PDF-1.4\nPayment"),...$override]);};
});

it('accepts public applications privately and only creates a candidate after payment and IR confirmation',function(){
    $this->get(route('wmi-public.form',$this->setting->public_token))->assertOk()->assertSee('WMI 2027')->assertSee('Other School Student')->assertSee('Payment instructions');
    ($this->submit)()->assertRedirect(route('wmi-public.status',$this->token));
    $application=WmiOnlineApplication::sole();
    expect($application->status)->toBe('pending_review')->and(WmiRegistration::count())->toBe(0)->and($application->token_hash)->toBe(hash('sha256',$this->token));
    $this->get(route('wmi-public.status',$this->token))->assertOk()->assertHeader('Cache-Control','no-store, private')->assertSee('Pending payment review')
        ->assertSee('Application Submitted Successfully')->assertSee('Application Reference')->assertSee($application->reference)
        ->assertSee('You do not need to submit it again.')->assertDontSee('data-online-form',false)->assertDontSee($application->receipt_path);
    $this->get(route('wmi-public.status',str_repeat('b',64)))->assertNotFound();
    $this->get(route('wmi-management.online.receipt',$application))->assertRedirect();
    $this->actingAs($this->actor);
    $url=route('wmi-management.online.review',$application);
    $this->post($url,['stage'=>'ir','action'=>'confirm'])->assertSessionHasErrors('action');
    $this->post($url,['stage'=>'accountant','action'=>'verify'])->assertRedirect();
    expect($application->fresh()->status)->toBe('payment_verified')->and(WmiRegistration::count())->toBe(0);
    $this->get(route('wmi-management.online.show',$application))->assertOk()->assertSee('IR Student Confirmation');
    $this->get(route('wmi-management.online.receipt',$application))->assertOk()->assertDownload('payment-slip.pdf');
    $this->post($url,['stage'=>'ir','action'=>'confirm'])->assertRedirect();
    $record=WmiRegistration::sole();
    expect($record->campus_registered)->toBe('Online')->and($record->registered_by)->toBeNull()->and($record->registered_by_label)->toBe('Online Applicant')
        ->and($record->reference_documents)->toBe($application->information['reference_documents'])
        ->and($application->fresh()->confirmed_by)->toBe($this->actor->id)->and($application->fresh()->payment_verified_by)->toBe($this->actor->id);
    $this->post($url,['stage'=>'ir','action'=>'confirm'])->assertRedirect();
    expect(WmiRegistration::count())->toBe(1)->and($application->events()->count())->toBe(3);
});

it('applies the WMI 2027 eligible range to online applications and exposes the configured table to the form',function(){
    (require database_path('migrations/2026_12_14_000003_add_wmi_contest_grade_eligibility.php'))->up();
    $this->get(route('wmi-public.form',$this->setting->public_token))->assertOk()->assertSee('data-grade-zero-from="2020-09-01"',false)->assertSee('K (Grade 0)');
    foreach(['2','6'] as $contest)($this->submit)(['date_of_birth'=>'2017-10-15','current_grade'=>'Grade 5','grade_contest'=>$contest])->assertSessionHasErrors('grade_contest');
    expect(WmiOnlineApplication::count())->toBe(0);
    ($this->submit)(['date_of_birth'=>'2017-10-15','current_grade'=>'Grade 5','grade_contest'=>'4'])->assertRedirect(route('wmi-public.status',$this->token));
    expect(WmiOnlineApplication::sole()->information['grade_contest'])->toBe('4');
});

it('allows a higher DOB recommendation than the current school grade online',function(){
    (require database_path('migrations/2026_12_14_000003_add_wmi_contest_grade_eligibility.php'))->up();
    foreach(['3','4'] as $contest)($this->submit)(['date_of_birth'=>'2015-10-15','current_grade'=>'Grade 3','grade_contest'=>$contest])->assertSessionHasErrors('grade_contest');
    expect(WmiOnlineApplication::count())->toBe(0);
    ($this->submit)(['date_of_birth'=>'2015-10-15','current_grade'=>'Grade 3','grade_contest'=>'5'])->assertRedirect(route('wmi-public.status',$this->token));
    expect(WmiOnlineApplication::sole()->information['grade_contest'])->toBe('5');
});

it('separates payment and IR permissions and protects receipts',function(){
    ($this->submit)();$application=WmiOnlineApplication::sole();$this->actingAs($this->actor);
    $this->grants['payment']=false;
    $this->post(route('wmi-management.online.review',$application),['stage'=>'accountant','action'=>'verify'])->assertForbidden();
    $this->grants['payment']=true;$this->grants['confirm']=false;
    $this->post(route('wmi-management.online.review',$application),['stage'=>'accountant','action'=>'verify'])->assertRedirect();
    $this->post(route('wmi-management.online.review',$application),['stage'=>'ir','action'=>'confirm'])->assertForbidden();
    $this->grants['view']=false;
    $this->get(route('wmi-management.online.receipt',$application))->assertForbidden();
    expect(WmiRegistration::count())->toBe(0);
});

it('requires a correction reason and resets payment verification after applicant corrections',function(){
    ($this->submit)();$application=WmiOnlineApplication::sole();$this->actingAs($this->actor);$url=route('wmi-management.online.review',$application);
    $this->post($url,['stage'=>'accountant','action'=>'correction'])->assertSessionHasErrors('note');
    $this->post($url,['stage'=>'accountant','action'=>'verify']);
    $this->post($url,['stage'=>'ir','action'=>'correction','note'=>'Please correct the student name.'])->assertRedirect();
    auth()->logout();
    $this->get(route('wmi-public.status',$this->token))->assertSee('Please correct the student name.')->assertSee('Resubmit for Review');
    $this->post(route('wmi-public.resubmit',$this->token),[...$this->data,'student_name'=>'CORRECT NAME','receipt'=>UploadedFile::fake()->createWithContent('new.pdf',"%PDF-1.4\nNew")])->assertRedirect();
    expect($application->fresh()->status)->toBe('pending_review')->and($application->fresh()->payment_verified_by)->toBeNull()
        ->and($application->fresh()->information['student_name'])->toBe('CORRECT NAME')->and($application->events()->count())->toBe(4);
    $this->post(route('wmi-public.resubmit',$this->token),[...$this->data,'receipt'=>UploadedFile::fake()->createWithContent('new.pdf',"%PDF-1.4\nNew")])->assertSessionHasErrors('application');
});

it('blocks duplicate identities and makes browser retries idempotent',function(){
    ($this->submit)()->assertRedirect();($this->submit)()->assertRedirect();
    ($this->submit)(['private_token'=>str_repeat('b',64)])->assertSessionHasErrors('application');
    expect(WmiOnlineApplication::count())->toBe(1)->and(WmiOnlineApplication::sole()->events()->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles('wmi-online-receipts'))->toHaveCount(1);
});

it('flags matching names and birth dates across schools for staff without exposing other applications publicly',function(){
    ($this->submit)()->assertRedirect();$first=WmiOnlineApplication::sole();
    ($this->submit)(['private_token'=>str_repeat('b',64),'school_name'=>'Different School','student_name'=>' online   student '])->assertRedirect();
    $second=WmiOnlineApplication::latest('id')->first();
    $matches=\App\Support\WmiOnlineDuplicateReview::matches(collect([$first,$second]));
    expect($matches[$first->id])->toHaveCount(1)->and($matches[$first->id][0]['reference'])->toBe($second->reference);
    expect($matches[$second->id])->toHaveCount(1)->and(WmiOnlineApplication::count())->toBe(2);
    $this->get(route('wmi-public.status',$this->token))->assertOk()->assertDontSee('Possible Duplicate Application')->assertDontSee($second->reference);
    $this->actingAs($this->actor);
    $this->get(route('wmi-management.online.show',$first))->assertOk()->assertSee('Possible Duplicate Application')->assertSee($second->reference)->assertSee('Different School');
    $second->update(['information'=>[...$second->information,'date_of_birth'=>'2014-01-02']]);
    expect(\App\Support\WmiOnlineDuplicateReview::matches(collect([$first]))[$first->id])->toBeEmpty();
    $year=WmiYear::create(['year'=>2028]);$second->update(['wmi_year_id'=>$year->id,'information'=>[...$second->information,'date_of_birth'=>$first->information['date_of_birth']]]);
    expect(\App\Support\WmiOnlineDuplicateReview::matches(collect([$first]))[$first->id])->toBeEmpty();
});

it('flags existing candidates but excludes the applications own confirmed candidate',function(){
    ($this->submit)();$application=WmiOnlineApplication::sole();
    $registration=WmiRegistration::create(['wmi_year_id'=>$this->year->id,'reference'=>'WMI-EXISTING',
        'wmi_exam_center_id'=>$this->center->id,'campus_study'=>'OTHER','campus_registered'=>'Online',
        'student_source'=>'other','student_name'=>'Online   Student','date_of_birth'=>'2015-01-02','gender'=>'F','grade_contest'=>'5','current_grade'=>'5A','phone_number'=>'012345678']);
    $matches=\App\Support\WmiOnlineDuplicateReview::matches(collect([$application]))[$application->id];
    expect($matches)->toHaveCount(1)->and($matches[0]['type'])->toBe('registration');
    $application->update(['wmi_registration_id'=>$registration->id,'status'=>'confirmed']);
    expect(\App\Support\WmiOnlineDuplicateReview::matches(collect([$application]))[$application->id])->toBeEmpty();
});

it('enforces publishing dates file type consent and matching exam year',function(){
    $this->setting->update(['enabled'=>false]);($this->submit)()->assertForbidden();$this->setting->update(['enabled'=>true,'opens_at'=>now()->addDay()]);($this->submit)()->assertForbidden();
    $this->setting->update(['opens_at'=>null,'closes_at'=>now()->subMinute()]);($this->submit)()->assertForbidden();$this->setting->update(['closes_at'=>null]);
    ($this->submit)(['consent'=>null])->assertSessionHasErrors('consent');
    ($this->submit)(['receipt'=>UploadedFile::fake()->createWithContent('bad.html','<script>bad</script>')])->assertSessionHasErrors('receipt');
    $year=WmiYear::create(['year'=>2028]);$other=WmiExamCenter::create(['wmi_year_id'=>$year->id,'name'=>'Other','name_key'=>'other','location'=>'Province']);
    ($this->submit)(['wmi_exam_center_id'=>$other->id])->assertSessionHasErrors('wmi_exam_center_id');
    expect(WmiOnlineApplication::count())->toBe(0);
});

it('keeps rejection terminal and refuses duplicate candidates created during review',function(){
    ($this->submit)();$application=WmiOnlineApplication::sole();$this->actingAs($this->actor);$url=route('wmi-management.online.review',$application);
    $this->post($url,['stage'=>'accountant','action'=>'reject','note'=>'Payment could not be verified.'])->assertRedirect();
    expect($application->fresh()->status)->toBe('rejected');
    $this->post($url,['stage'=>'accountant','action'=>'verify'])->assertSessionHasErrors('action');
    auth()->logout();
    $this->get(route('wmi-public.status',$this->token))->assertSee('Payment could not be verified.')->assertDontSee('data-online-form',false);
    ($this->submit)(['private_token'=>str_repeat('b',64),'student_name'=>'SECOND STUDENT'])->assertRedirect();
    $second=WmiOnlineApplication::latest('id')->first();$this->actingAs($this->actor);
    $this->post(route('wmi-management.online.review',$second),['stage'=>'accountant','action'=>'verify']);
    WmiRegistration::create(['reference'=>'STAFF-REG','wmi_year_id'=>$this->year->id,'wmi_exam_center_id'=>$this->center->id,
        'student_source'=>'other','student_name'=>'SECOND STUDENT','date_of_birth'=>$this->data['date_of_birth'],'gender'=>'F','current_grade'=>'5A','grade_contest'=>'5','campus_study'=>'Other','campus_registered'=>'STD']);
    $this->post(route('wmi-management.online.review',$second),['stage'=>'ir','action'=>'confirm'])->assertSessionHasErrors('action');
    expect(WmiRegistration::count())->toBe(1)->and($second->fresh()->status)->toBe('payment_verified');
});

it('verifies Western ID birth date and campus without exposing student data and preserves WIS records',function(){
    $campus=SchoolInfo::create(['campus_name_en'=>'STD','status'=>1]);
    $student=Student::create(['student_id'=>'13130066','full_name_en'=>'PRIVATE WIS NAME','gender'=>'M','date_of_birth'=>'2015-01-02']);
    StudentEnrollment::create(['student_id'=>$student->id,'campus_id'=>$campus->id]);
    $this->get(route('wmi-public.form',$this->setting->public_token))->assertDontSee('PRIVATE WIS NAME');
    ($this->submit)(['student_source'=>'western','student_code'=>'13130066','campus_id'=>$campus->id,'date_of_birth'=>'2016-01-02'])->assertSessionHasErrors('student_code');
    ($this->submit)(['student_source'=>'western','student_code'=>'13130066','campus_id'=>$campus->id])->assertRedirect();
    $application=WmiOnlineApplication::sole();$this->actingAs($this->actor);$url=route('wmi-management.online.review',$application);
    $this->post($url,['stage'=>'accountant','action'=>'verify']);$this->post($url,['stage'=>'ir','action'=>'confirm'])->assertRedirect();
    expect(WmiRegistration::sole()->campus_study)->toBe('STD')->and(WmiRegistration::sole()->school->name_en)->toBe('WESTERN INTERNATIONAL SCHOOL')
        ->and($student->fresh()->full_name_en)->toBe('PRIVATE WIS NAME')->and(StudentEnrollment::count())->toBe(1);
});

it('saves year specific settings generates a real QR and registers review permissions',function(){
    $this->actingAs($this->actor);
    $this->put(route('wmi-management.online.settings',$this->year),['enabled'=>1,'opens_at'=>'2027-01-01T09:00','closes_at'=>'2027-02-01T17:00','instructions'=>'Updated instructions'])->assertRedirect();
    expect($this->setting->fresh()->opens_at->format('H:i'))->toBe('02:00');
    $this->get(route('wmi-management.online.qr',$this->setting))->assertOk()->assertHeader('Content-Type','image/svg+xml')->assertSee('<svg',false);
    expect(DB::table('access_permissions')->where('code','wmi-management.preliminary-round.online-applications.payment')->exists())->toBeTrue()
        ->and(DB::table('access_permissions')->where('code','wmi-management.preliminary-round.online-applications.confirm')->exists())->toBeTrue();
    $this->get(route('wmi-management.section',['section'=>'settings','tab'=>'online-registration']))->assertOk()->assertSee('Download QR');
    $this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'online-applications']))->assertOk()->assertSee('Online Applications');
});


it('looks up numeric Western IDs and returns only registration identity from the latest eligible placement',function(){
    Schema::table('tb_student',fn(Blueprint $t)=>$t->string('photo_path')->nullable());
    Schema::table('tb_student_enrollment',fn(Blueprint $t)=>$t->unsignedBigInteger('group_id')->nullable());
    Schema::create('tb_group',function(Blueprint $t){$t->id();$t->string('group_name');$t->timestamps();$t->softDeletes();});
    Storage::fake('public');Storage::disk('public')->put('students/test.jpg','photo fixture');
    $group=\App\Models\SchoolGroup::create(['group_name'=>'Morning']);
    $campus=SchoolInfo::create(['campus_name_en'=>'STD','status'=>1]);
    $student=Student::create(['student_id'=>'0013130066','photo_path'=>'students/test.jpg','full_name_en'=>'WESTERN STUDENT','full_name_kh'=>'សិស្ស','gender'=>'female','date_of_birth'=>'2015-01-02','home_phone'=>'012345678','email'=>'private@example.com']);
    $grade=\App\Models\Grade::create(['grade'=>'Grade 3']);$class=\App\Models\SchoolClass::create(['class_name'=>'A']);
    $year=\App\Models\AcademicYear::create(['academic_year'=>'2026-2027']);
    StudentEnrollment::create(['student_id'=>$student->id,'campus_id'=>$campus->id,'academic_year_id'=>$year->id,'grade_id'=>$grade->id,'class_id'=>$class->id,'group_id'=>$group->id]);
    StudentEnrollment::create(['student_id'=>$student->id,'campus_id'=>$campus->id,'academic_year_id'=>$year->id,'enrollment_status'=>'cancelled']);
    $url=route('wmi-public.lookup',$this->setting->public_token);
    $this->postJson($url,['student_code'=>'0013130066'])->assertOk()->assertHeader('Cache-Control','no-store, private')
        ->assertExactJson(['student'=>['student_code'=>'0013130066','student_name'=>'WESTERN STUDENT','student_name_kh'=>'សិស្ស','date_of_birth'=>'2015-01-02','gender'=>'F','current_grade'=>'3A','campus_study'=>'STD','campus_id'=>$campus->id,'academic_year'=>'2026-2027','grade_group'=>'3A - Morning','photo_url'=>Storage::disk('public')->url('students/test.jpg')]]);
    $this->postJson($url,['student_code'=>'99999999'])->assertUnprocessable()->assertJsonPath('message','No matching student found. Please check your Student ID or contact the WMI team.')->assertDontSee('WESTERN STUDENT');
    $this->postJson($url,['student_code'=>'WIS123'])->assertUnprocessable()->assertJsonStructure(['errors'=>['student_code']]);
    $year->update(['lifecycle_status'=>'started']);
    $older=\App\Models\AcademicYear::create(['academic_year'=>'2017-2018','lifecycle_status'=>'finished']);
    StudentEnrollment::create(['student_id'=>$student->id,'campus_id'=>$campus->id,'academic_year_id'=>$older->id,'grade_id'=>$grade->id,'class_id'=>$class->id]);
    $future=\App\Models\AcademicYear::create(['academic_year'=>'2027-2028','lifecycle_status'=>'pending']);
    StudentEnrollment::create(['student_id'=>$student->id,'campus_id'=>$campus->id,'academic_year_id'=>$future->id,'grade_id'=>$grade->id,'class_id'=>$class->id]);
    $this->postJson($url,['student_code'=>'0013130066'])->assertOk()->assertJsonPath('student.academic_year','2026-2027');
    $data=app(WmiOnlineRegistration::class)->information([...$this->data,'student_source'=>'western','student_code'=>'0013130066','campus_id'=>$campus->id],$this->year->id);
    expect(StudentEnrollment::find($data['enrollment_id'])->academic_year_id)->toBe($year->id);
    $future->update(['lifecycle_status'=>'finished']);$year->update(['lifecycle_status'=>'finished']);
    $this->postJson($url,['student_code'=>'0013130066'])->assertOk()->assertJsonPath('student.academic_year','2027-2028');
    $this->setting->update(['enabled'=>false]);
    $this->postJson($url,['student_code'=>'0013130066'])->assertForbidden();
});

it('formats Cambodia contact numbers and rejects invalid phone and Telegram values',function(){
    ($this->submit)(['phone_number'=>'+855 12 989 989','telegram_number'=>'0978989898'])->assertRedirect()->assertSessionHasNoErrors();
    $info=WmiOnlineApplication::sole()->information;
    expect($info['phone_number'])->toBe('012 989 989')->and($info['telegram_number'])->toBe('097 898 9898');
    ($this->submit)(['private_token'=>str_repeat('c',64),'student_name'=>'INVALID CONTACT','phone_number'=>'1234','telegram_number'=>'@name'])->assertSessionHasErrors(['phone_number','telegram_number']);
    ($this->submit)(['private_token'=>str_repeat('d',64),'student_source'=>'western','student_code'=>'12abc'])->assertSessionHasErrors('student_code');
});


it('shows configured exam schedule registration window and STD school address above student information',function(){
    Schema::table('wmi_years',function(Blueprint $t){$t->date('contest_date')->nullable();$t->string('exam_start')->nullable();$t->string('exam_end')->nullable();});
    Schema::table('tb_school_info',function(Blueprint $t){$t->string('address_en')->nullable();$t->string('google_map_url')->nullable();});
    $this->year->update(['contest_date'=>'2027-02-07','exam_start'=>'09:00:00','exam_end'=>'10:20:00']);
    $this->setting->update(['opens_at'=>now()->subDay(),'closes_at'=>now()->addDay()]);
    $campus=SchoolInfo::create(['campus_name_en'=>'STD','status'=>1,'address_en'=>'STD ADDRESS FROM SCHOOL INFORMATION','google_map_url'=>'https://maps.google.com/?q=STD']);
    WmiExamCenter::create(['wmi_year_id'=>$this->year->id,'name'=>'WIS-Preah Sihanouk Ville Campus','name_key'=>'shv','location'=>'Sihanouk Ville']);
    SchoolInfo::create(['campus_name_en'=>'SHV','status'=>1,'address_en'=>'SHV SCHOOL ADDRESS','google_map_url'=>'https://maps.google.com/?q=SHV']);
    $this->get(route('wmi-public.form',$this->setting->public_token))->assertOk()->assertSee('SHV SCHOOL ADDRESS')->assertSee('https://maps.google.com/?q=SHV',false)
        ->assertSeeInOrder(['WMI Preliminary Registration 2027','Who can join?','February 07, 2027','09:00 AM - 10:20 AM','STD ADDRESS FROM SCHOOL INFORMATION','View on Google Maps','$25.00','Registration Period','Student Information'])
        ->assertSee('https://maps.google.com/?q=STD',false)
        ->assertSee($this->setting->opens_at->timezone('Asia/Phnom_Penh')->format('F d, Y'));
    $campus->update(['google_map_url'=>'javascript:alert(1)']);
    $this->get(route('wmi-public.form',$this->setting->public_token))->assertOk()->assertDontSee('javascript:alert(1)',false);
});


it('uploads replaces and serves the payment QR for public preview and download with settings permissions',function(){
    $url=route('wmi-management.online.settings',$this->year);
    $this->actingAs($this->actor);
    $this->post($url,['_method'=>'PUT','enabled'=>1,'payment_qr'=>UploadedFile::fake()->image('payment.png')])->assertRedirect()->assertSessionHasNoErrors();
    $first=$this->setting->fresh()->payment_qr_path;expect($first)->not->toBeNull();Storage::disk('local')->assertExists($first);expect(pathinfo($first,PATHINFO_EXTENSION))->toBe('webp');
    expect(getimagesizefromstring(Storage::disk('local')->get($first))['mime'])->toBe('image/webp');
    auth()->logout();$public=route('wmi-public.payment-qr',$this->setting->public_token);
    $this->get($public)->assertOk()->assertHeader('Content-Type','image/webp');
    $download=$this->get($public.'?download=1');expect(getimagesizefromstring($download->getContent())['mime'])->toBe('image/jpeg');$download->assertOk()->assertHeader('Content-Type','image/jpeg')->assertDownload('WMI-2027-Payment-QR.jpg');
    $this->get(route('wmi-public.form',$this->setting->public_token))->assertOk()->assertSee('data-payment-dialog',false)->assertSee('Download Payment QR (JPG)')->assertSee('<details open',false)->assertSee('Collapse')->assertSee('Expand');
    $this->get(route('wmi-public.payment-qr','invalid'))->assertNotFound();
    $this->actingAs($this->actor);$this->grants['update']=false;
    $this->post($url,['_method'=>'PUT','enabled'=>1,'payment_qr'=>UploadedFile::fake()->image('blocked.png')])->assertForbidden();
    $this->grants['update']=true;
    $this->post($url,['_method'=>'PUT','enabled'=>1,'payment_qr'=>UploadedFile::fake()->create('bad.svg',1,'image/svg+xml')])->assertSessionHasErrors('payment_qr');
    expect($this->setting->fresh()->payment_qr_path)->toBe($first);
    $this->post($url,['_method'=>'PUT','enabled'=>1,'payment_qr'=>UploadedFile::fake()->image('replacement.jpg')])->assertRedirect()->assertSessionHasNoErrors();
    Storage::disk('local')->assertMissing($first);Storage::disk('local')->assertExists($this->setting->fresh()->payment_qr_path);
    $saved=$this->setting->fresh()->payment_qr_path;
    $this->put($url,['enabled'=>1])->assertRedirect();expect($this->setting->fresh()->payment_qr_path)->toBe($saved);
});


it('accepts payment slip submissions without a payment reference',function(){
    unset($this->data['payment_reference']);
    $this->get(route('wmi-public.form',$this->setting->public_token))->assertOk()->assertDontSee('name="payment_reference"',false)->assertSee('data-receipt-drop',false);
    ($this->submit)()->assertRedirect()->assertSessionHasNoErrors();
    expect(WmiOnlineApplication::sole()->payment_reference)->toBe('');
});


it('checks receipts privately and requires an explicit manual review choice for uncertain files',function(){
    $this->receiptResult=['status'=>'needs_review','manual_review_required'=>true,'reason'=>'receipt_not_recognized','sha256'=>str_repeat('a',64)];
    $url=route('wmi-public.receipt-check',$this->setting->public_token);
    $this->postJson($url,['receipt'=>UploadedFile::fake()->image('portrait.jpg')])->assertOk()->assertHeader('Cache-Control','no-store, private')->assertJsonPath('manual_review_required',true)->assertJsonMissingPath('sha256');
    ($this->submit)()->assertSessionHasErrors('receipt');expect(WmiOnlineApplication::count())->toBe(0);
    ($this->submit)(['receipt_manual_review'=>1])->assertRedirect()->assertSessionHasNoErrors();
    $application=WmiOnlineApplication::sole();expect($application->status)->toBe('pending_review')->and($application->information['receipt_check']['manual_review_requested'])->toBeTrue()->and(WmiRegistration::count())->toBe(0);
    $this->actingAs($this->actor);$this->get(route('wmi-management.online.show',$application))->assertOk()->assertSee('Receipt Requires Manual Review');
    $this->post(route('wmi-management.online.review',$application),['stage'=>'accountant','action'=>'correction','note'=>'Upload a clear bank receipt.'])->assertRedirect();auth()->logout();
    $this->post(route('wmi-public.resubmit',$this->token),[...$this->data,'receipt'=>UploadedFile::fake()->image('replacement.jpg')])->assertSessionHasErrors('receipt');
    $this->setting->update(['enabled'=>false]);
    $this->postJson($url,['receipt'=>UploadedFile::fake()->image('portrait.jpg')])->assertForbidden();
    $this->postJson($url,['private_token'=>$this->token,'receipt'=>UploadedFile::fake()->image('portrait.jpg')])->assertOk();
});

it('identifies receipt text conservatively without approving payments',function(){
    $checker=new \App\Services\WmiReceiptCheck;
    expect($checker->classify('ABA Bank Transfer successful USD 25.00 Transaction ID 123456')['status'])->toBe('receipt_like')
        ->and($checker->classify('Family portrait at school')['manual_review_required'])->toBeTrue()
        ->and($checker->classify('Payment')['manual_review_required'])->toBeTrue()
        ->and($checker->classify('')['manual_review_required'])->toBeTrue();
});


it('routes PDF and unreadable image receipts to manual review without storing OCR text',function(){
    $checker=new \App\Services\WmiReceiptCheck;
    $pdf=$checker->inspect(UploadedFile::fake()->createWithContent('slip.pdf',"%PDF-1.4\nPayment receipt"));
    expect($pdf['manual_review_required'])->toBeTrue()->and($pdf['reason'])->toBe('pdf_manual_review')->and(array_keys($pdf))->not->toContain('text');
    $bad=$checker->inspect(UploadedFile::fake()->createWithContent('broken.png','not an image'));
    expect($bad['manual_review_required'])->toBeTrue()->and($bad['reason'])->toBe('image_not_readable');
    expect(glob(storage_path('app/private/wmi-ocr-tmp/*.png'))?:[])->toBeEmpty();
});


it('blocks detected personal photos even when manual review is requested',function(){
    $this->receiptResult=['status'=>'blocked_personal_photo','manual_review_required'=>false,'reason'=>'portrait_detected','sha256'=>str_repeat('b',64)];
    $this->postJson(route('wmi-public.receipt-check',$this->setting->public_token),['receipt'=>UploadedFile::fake()->image('selfie.jpg')])->assertOk()->assertJsonPath('status','blocked_personal_photo')->assertJsonPath('manual_review_required',false)->assertJsonPath('message',\App\Services\WmiReceiptCheck::message($this->receiptResult));
    ($this->submit)(['receipt_manual_review'=>1])->assertSessionHasErrors('receipt');
    expect(WmiOnlineApplication::count())->toBe(0)->and(Storage::disk('local')->allFiles('wmi-online-receipts'))->toBeEmpty();
    $this->receiptResult=['status'=>'receipt_like','manual_review_required'=>false,'reason'=>'receipt_text_found','sha256'=>str_repeat('c',64)];
    ($this->submit)()->assertRedirect()->assertSessionHasNoErrors();
    expect(WmiOnlineApplication::sole()->status)->toBe('pending_review');
});


it('recognizes Khmer bank receipt layouts without English transfer headings',function(){
    $checker=new \App\Services\WmiReceiptCheck;
    $samples=[
        '-3.00 USD THOU PISETH 64312447470 02, 2026 | 09:50PM Savings (012 547 740) trnx. 8c295a3a Canadia Bank Plc 12,285 KHR',
        '-10,000 KHR CHANTHOL SOEUR 64525626056 05, 2026 | 10:32PM Mobile Savings (004 703 713) 2.46 USD',
        '-4.00 USD TECH CHHEANG TRAY Nov 19, 2026 | 8:50PM Mobile Savings (600 864 745) 16,300.00 KHR 65450455846',
    ];
    foreach($samples as $sample)expect($checker->classify($sample)['status'])->toBe('receipt_like');
    foreach(['Mobile Savings (012 547 740) USD 25.00','USD 25.00 64312447470 2026 09:50PM','Savings 64312447470 USD 25.00','Personal photo 2026 09:50PM','Savings (012 547 740) USD 25.00 2026 09:50PM'] as $text)
        expect($checker->classify($text)['status'])->toBe('needs_review');
});


it('reports receipt evidence without exposing extracted bank text',function(){
    $result=(new \App\Services\WmiReceiptCheck)->classify('Mobile Savings (111 222 333) 25.00 USD 65450455846 Nov 19, 2026 | 8:50PM');
    expect($result['signals']['currency_amount'])->toBeTrue()->and($result['signals']['savings_label'])->toBeTrue()->and($result['signals']['transaction_number'])->toBeTrue()->and($result['signals']['time'])->toBeTrue()->and($result['signals']['date'])->toBeTrue();
    expect(json_encode($result))->not->toContain('111 222 333')->not->toContain('65450455846');
});

it('recognizes Chip Mong Khmer merchant receipts without English payment headings',function(){
    $checker=new \App\Services\WmiReceiptCheck;
    $sample="WESTERN BOEUNG KAK\n25.00 USD\n26356163721009439\n487518712\nDec 22, 2026 | 04:37 PM\n25.00 USD\nTEST SENDER | 10227926\nWESTERN BOEUNG KAK | 10057007\nCHIP MONG BANK";
    foreach([$sample,str_replace('CHIP MONG BANK','CHIPMONGBANK',$sample)] as $text){
        $result=$checker->classify($text);
        expect($result['status'])->toBe('receipt_like')->and($result['manual_review_required'])->toBeFalse()
            ->and($result['signals']['payment_word'])->toBeFalse()
            ->and($result['signals']['chip_mong_bank'])->toBeTrue()
            ->and($result['signals']['transaction_number'])->toBeTrue()
            ->and($result['signals']['account_number'])->toBeTrue();
        expect(json_encode($result))->not->toContain('26356163721009439')->not->toContain('10057007');
        expect(\App\Services\WmiReceiptCheck::message($result))->toContain('accountant will still verify');
    }
    foreach([
        str_replace('CHIP MONG BANK','',$sample),
        str_replace('26356163721009439','',$sample),
        str_replace('04:37 PM','',$sample),
        str_replace('Dec 22, 2026','2026',$sample),
        str_replace('25.00 USD','',$sample),
        str_replace(['10227926','10057007'],'',$sample),
        str_replace('26356163721009439','263561637210094390123',$sample),
        'CHIP MONG BANK WESTERN BOEUNG KAK 25.00 USD',
    ] as $incomplete)expect($checker->classify($incomplete)['manual_review_required'])->toBeTrue();
});

it('accepts recognized Chip Mong receipt uploads for accountant review only',function(){
    $this->mock(\App\Services\WmiReceiptFaceCheck::class)->shouldReceive('portrait')->andReturn(false);
    $checker=new class extends \App\Services\WmiReceiptCheck {
        protected function readText(string $path,int $mode=11,?string $language=null): ?string {
            return "WESTERN BOEUNG KAK\n25.00 USD\n26356163721009439\nDec 22, 2026 | 04:37 PM\nTEST SENDER | 10227926\nWESTERN BOEUNG KAK | 10057007\nCHIP MONG BANK";
        }
    };
    $this->app->instance(\App\Services\WmiReceiptCheck::class,$checker);
    $this->postJson(route('wmi-public.receipt-check',$this->setting->public_token),['receipt'=>UploadedFile::fake()->image('chip-mong-receipt.png',974,1280)])
        ->assertOk()->assertJsonPath('status','receipt_like')->assertJsonPath('manual_review_required',false)->assertJsonMissingPath('sha256');
    ($this->submit)(['receipt'=>UploadedFile::fake()->image('chip-mong-receipt.png',974,1280)])->assertRedirect()->assertSessionHasNoErrors();
    expect(WmiOnlineApplication::sole()->status)->toBe('pending_review')->and(WmiRegistration::count())->toBe(0);
    expect(glob(storage_path('app/private/wmi-ocr-tmp/*.png'))?:[])->toBeEmpty();
});


it('retries faint portrait receipt values without relaxing receipt requirements',function(){
    $this->mock(\App\Services\WmiReceiptFaceCheck::class)->shouldReceive('portrait')->andReturn(false);
    $checker=new class extends \App\Services\WmiReceiptCheck {
        public int $calls=0;
        protected function readText(string $path,int $mode=11,?string $language=null): ?string {
            $this->calls++;
            return $this->calls===4?'10,000 KHR 64525626056 2026 10:32PM Mobile Savings (004 703 713) 2.46 USD':'10:32 PM';
        }
    };
    $result=$checker->inspect(UploadedFile::fake()->image('faint-receipt.png',576,1280),true);
    expect($checker->calls)->toBe(4)->and($result['status'])->toBe('receipt_like')
        ->and($result['diagnostics']['version'])->toBe('v8')
        ->and($result['diagnostics']['passes']['receipt_values']['signals']['savings_label'])->toBeTrue();
    expect(glob(storage_path('app/private/wmi-ocr-tmp/*.png'))?:[])->toBeEmpty();
});


it('uses assigned schools and rejects unassigned schools or mismatched school types',function(){
    \App\Models\WmiSchool::create(['name_en'=>'Public Test School','name_key'=>'public test school','school_type'=>'Public']);
    $this->get(route('wmi-public.form',$this->setting->public_token))->assertOk()->assertSee('Public Test School')->assertSee('data-school-type="Public"',false)->assertSee('select id="school-name"',false);
    ($this->submit)(['school_name'=>'Not Assigned School'])->assertSessionHasErrors('school_name');
    ($this->submit)(['school_name'=>'Public Test School','school_type'=>'Private'])->assertSessionHasErrors('school_name');
    ($this->submit)(['school_name'=>'Public Test School','school_type'=>'Public'])->assertRedirect()->assertSessionHasNoErrors();
    expect(WmiOnlineApplication::sole()->information['school_name'])->toBe('Public Test School')->and(WmiOnlineApplication::sole()->information['school_type'])->toBe('Public');
});


it('accepts Other School names in uppercase English and preserves them for corrections',function(){
    ($this->submit)(['school_name'=>'__other__','school_name_other'=>'  new   international school  '])->assertRedirect()->assertSessionHasNoErrors();
    $application=WmiOnlineApplication::sole();
    expect($application->information['school_name'])->toBe('NEW INTERNATIONAL SCHOOL')->and($application->information['school_other'])->toBeTrue();
    expect(\App\Models\WmiSchool::where('name_en','NEW INTERNATIONAL SCHOOL')->exists())->toBeFalse();
    $this->actingAs($this->actor);
    $this->post(route('wmi-management.online.review',$application),['stage'=>'accountant','action'=>'correction','note'=>'Check your details.'])->assertRedirect();auth()->logout();
    $this->get(route('wmi-public.status',$this->token))->assertOk()->assertSee('NEW INTERNATIONAL SCHOOL')->assertSee('data-custom-school',false);
    $this->actingAs($this->actor);
    $this->post(route('wmi-management.online.review',$application),['stage'=>'accountant','action'=>'verify'])->assertSessionHasErrors('action');
});

it('rejects blank non-English and inconsistent Other School details',function(){
    ($this->submit)(['school_name'=>'__other__','school_name_other'=>''])->assertSessionHasErrors('school_name_other');
    ($this->submit)(['school_name'=>'__other__','school_name_other'=>"\u{179F}\u{17B6}\u{179B}\u{17B6}"])->assertSessionHasErrors('school_name_other');
    ($this->submit)(['school_name'=>'__other__','school_name_other'=>'12345'])->assertSessionHasErrors('school_name_other');
    ($this->submit)(['school_name'=>'__other__','school_name_other'=>'example school','school_type'=>'Public'])->assertSessionHasErrors('school_type');
    expect(WmiOnlineApplication::count())->toBe(0);
});

it('stores reference documents privately with authorized review downloads and preserves them on correction',function(){
    ($this->submit)(['reference_documents'=>[UploadedFile::fake()->image('student-record.jpg'),UploadedFile::fake()->image('reference.png')]])->assertRedirect()->assertSessionHasNoErrors();
    $application=WmiOnlineApplication::sole();$documents=$application->information['reference_documents'];
    expect($documents)->toHaveCount(2);foreach($documents as $document){Storage::disk('local')->assertExists($document['path']);$bytes=Storage::disk('local')->get($document['path']);expect(strlen($bytes))->toBeLessThan(50000);expect(getimagesizefromstring($bytes)['mime'])->toBe('image/webp');}
    $url=route('wmi-management.online.reference-document',[$application,0]);
    $this->get($url)->assertRedirect();$this->actingAs($this->actor);
    $this->get($url)->assertOk()->assertDownload('reference-document-1.webp');
    $this->get(route('wmi-management.online.reference-document',[$application,99]))->assertNotFound();
    $this->grants['view']=false;$this->get($url)->assertForbidden();$this->grants['view']=true;
    app(WmiOnlineRegistration::class)->review($application,$this->actor,'correction','accountant','Check details');auth()->logout();
    $this->post(route('wmi-public.resubmit',$this->token),$this->data+['receipt'=>UploadedFile::fake()->create('payment.pdf',10,'application/pdf')])->assertRedirect()->assertSessionHasNoErrors();
    expect($application->fresh()->information['reference_documents'])->toBe($documents);
});
it('rejects unsupported oversized and excessive reference documents',function(){
    ($this->submit)(['reference_documents'=>[UploadedFile::fake()->create('script.txt',1,'text/plain')]])->assertSessionHasErrors('reference_documents.0');
    ($this->submit)(['reference_documents'=>[UploadedFile::fake()->create('large.pdf',10241,'application/pdf')]])->assertSessionHasErrors('reference_documents.0');
    ($this->submit)(['reference_documents'=>array_map(fn()=>UploadedFile::fake()->create('reference.pdf',1,'application/pdf'),range(1,6))])->assertSessionHasErrors('reference_documents');
    expect(WmiOnlineApplication::count())->toBe(0);expect(Storage::disk('local')->allFiles())->toBeEmpty();
});

it('requires reference documents for Other School applications',function(){
    ($this->submit)(['reference_documents'=>null])->assertSessionHasErrors('reference_documents');
    ($this->submit)(['reference_documents'=>[]])->assertSessionHasErrors('reference_documents');
    expect(WmiOnlineApplication::count())->toBe(0);
});

it('compresses detailed reference images below 50 KB and rejects non-images',function(){
    $image=imagecreatetruecolor(1500,1000);
    for($y=0;$y<1000;$y+=2)for($x=0;$x<1500;$x+=2)imagefilledrectangle($image,$x,$y,$x+1,$y+1,mt_rand(0,0xffffff));
    ob_start();imagepng($image);$input=ob_get_clean();imagedestroy($image);
    $output=\App\Services\WmiReferenceImage::webp($input);
    expect(strlen($input))->toBeGreaterThan(50000)->and(strlen($output))->toBeLessThan(50000)->and(getimagesizefromstring($output)['mime'])->toBe('image/webp');
    expect(fn()=>\App\Services\WmiReferenceImage::webp('%PDF-1.4'))->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('accepts reference PDFs without converting or changing their contents',function(){
    $contents="%PDF-1.4\nReference document\n%%EOF";
    ($this->submit)(['reference_documents'=>[UploadedFile::fake()->createWithContent('birth-certificate.pdf',$contents)]])->assertRedirect()->assertSessionHasNoErrors();
    $application=WmiOnlineApplication::sole();$document=$application->information['reference_documents'][0];
    expect($document['name'])->toBe('birth-certificate.pdf')->and(Storage::disk('local')->get($document['path']))->toBe($contents);
    $this->actingAs($this->actor)->get(route('wmi-management.online.reference-document',[$application,0]))->assertOk()->assertDownload('reference-document-1.pdf');
});


it('displays online submission payment IR and activity timestamps in Cambodia time without changing stored UTC values',function(){
    config(['app.timezone'=>'UTC']);
    $this->travelTo(\Carbon\Carbon::parse('2026-12-22 17:57:35','UTC'));
    ($this->submit)()->assertRedirect();$application=WmiOnlineApplication::sole();
    $submitted=$application->getRawOriginal('created_at');
    $this->actingAs($this->actor);
    $this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'online-applications','wmi_year_id'=>$this->year->id]))->assertOk()->assertSee('23-Dec-2026 00:57')->assertSee('Cambodia time (UTC+7)');
    $this->travelTo(\Carbon\Carbon::parse('2026-12-22 18:34:08','UTC'));
    $review=route('wmi-management.online.review',$application);
    $this->post($review,['stage'=>'accountant','action'=>'verify'])->assertRedirect();
    $this->travelTo(\Carbon\Carbon::parse('2026-12-22 19:05:12','UTC'));
    $this->post($review,['stage'=>'ir','action'=>'confirm'])->assertRedirect();
    $before=$application->fresh()->getAttributes();
    $this->get(route('wmi-management.online.show',$application))->assertOk()->assertSee('23-Dec-2026 01:34')->assertSee('23-Dec-2026 02:05')->assertSee('23-Dec-2026 01:34:08')->assertSee('23-Dec-2026 02:05:12')->assertSee('23-Dec-2026 00:57:35');
    expect($application->fresh()->getRawOriginal('created_at'))->toBe($submitted)
        ->and($application->fresh()->getRawOriginal('payment_verified_at'))->toBe('2026-12-22 18:34:08')
        ->and($application->fresh()->getRawOriginal('confirmed_at'))->toBe('2026-12-22 19:05:12')
        ->and($application->fresh()->getAttributes())->toBe($before);
    $this->travelBack();
});


it('exports filtered online application lists as print Excel and PDF without registering candidates',function(){
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->with(2)->andReturn(null);
    $this->travelTo(\Carbon\Carbon::parse('2026-12-22 18:15:00','UTC'));
    ($this->submit)()->assertRedirect();$application=WmiOnlineApplication::sole();
    $copy=$application->replicate();$copy->reference='EXCLUDE-ME';$copy->identity_hash=hash('sha256','other-student');$copy->token_hash=hash('sha256','other-token');$copy->status='rejected';$copy->information=array_replace($application->information,['student_name'=>'OTHER STUDENT']);$copy->save();
    $this->actingAs($this->actor);
    $query=['wmi_year_id'=>$this->year->id,'status'=>'pending_review','q'=>'ONLINE STUDENT'];
    $list=$this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'online-applications',...$query]))->assertOk()->assertSee('Online Application List')->assertSee('wmi-candidate-export-menu',false);
    if(getenv('WMI_ONLINE_REPORT_QA'))file_put_contents(storage_path('app/private/wmi-seat-check/online-applications.html'),$list->getContent());
    $print=$this->get(route('wmi-management.online.export',['format'=>'print',...$query]))->assertOk()->assertSee('Online Application List of WMI 2027')->assertSee('ONLINE STUDENT')->assertDontSee('OTHER STUDENT')->assertSee('23-Dec-2026');
    expect($print->viewData('total'))->toBe(1)->and($print->viewData('summary')['online'])->toBe(1);
    expect($print->viewData('summary')['reviewStatuses'])->toBe([['label'=>'Confirmed','count'=>0,'percent'=>0.0],['label'=>'Payment Review','count'=>1,'percent'=>100.0],['label'=>'IR Review','count'=>0,'percent'=>0.0]]);
    $print->assertSee('Payment Review:')->assertSee('wmi-summary-status-1',false)->assertDontSee('Onsite:');
    $excel=$this->get(route('wmi-management.online.export',['format'=>'excel',...$query]))->assertOk()->assertHeader('Content-Type','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $file=tempnam(sys_get_temp_dir(),'wmi-online-export-');
    try{file_put_contents($file,$excel->getContent());$zip=new \ZipArchive;$zip->open($file);$xml=$zip->getFromName('xl/worksheets/sheet1.xml');expect($xml)->toContain('Online Application List of WMI 2027','ONLINE STUDENT','23-Dec-2026','Confirmed: 0 (0%)','Payment Review: 1 (100%)','IR Review: 0 (0%)')->not->toContain('OTHER STUDENT');$zip->close();}finally{unlink($file);}
    $pdf=$this->get(route('wmi-management.online.export',['format'=>'pdf',...$query]))->assertOk()->assertHeader('Content-Type','application/pdf');expect($pdf->getContent())->toStartWith('%PDF-');
    if(getenv('WMI_ONLINE_REPORT_QA')){file_put_contents(storage_path('app/private/wmi-seat-check/online-list.pdf'),$pdf->getContent());file_put_contents(storage_path('app/private/wmi-seat-check/online-list.html'),$print->getContent());file_put_contents(storage_path('app/private/wmi-seat-check/online-list.xlsx'),$excel->getContent());}
    $this->get(route('wmi-management.online.export',['format'=>'print',...$query,'q'=>'NOT FOUND']))->assertOk()->assertSee('No online applications match');
    expect(WmiRegistration::count())->toBe(0)->and(WmiOnlineApplication::count())->toBe(2);$this->travelBack();
});

it('requires separate online application export permissions',function(){
    $this->actingAs($this->actor);
    $this->mock(WmiPermissions::class)->shouldReceive('check')->andReturnUsing(fn($user,$code)=>!in_array($code,['wmi-management.preliminary-round.online-applications.print','wmi-management.preliminary-round.online-applications.excel','wmi-management.preliminary-round.online-applications.pdf'],true));
    foreach(['print','excel','pdf'] as $format)$this->get(route('wmi-management.online.export',['format'=>$format]))->assertForbidden();
    $this->get(route('wmi-management.section',['section'=>'preliminary-round','tab'=>'online-applications']))->assertOk()->assertDontSee('/wmi-management/online-application-reports/',false);
});


it('lets IR record a confirmation contact once and replaces the selector with a purple badge',function(){
    ($this->submit)()->assertRedirect();$application=WmiOnlineApplication::sole();$this->actingAs($this->actor);
    $url=route('wmi-management.online.confirmation-contact',$application);
    $this->postJson($url,['method'=>'telegram'])->assertConflict();
    $application->update(['status'=>'confirmed']);
    $list=route('wmi-management.section',['section'=>'preliminary-round','tab'=>'online-applications']);
    $view=$this->get($list)->assertOk()->assertSee('data-confirmation-contact',false)->assertSee('Confirmed-Telegram')->assertSee('Confirmed-Phone Call');
    if(getenv('WMI_CONTACT_QA'))file_put_contents(storage_path('app/private/wmi-seat-check/contact-list.html'),$view->getContent());
    $this->postJson($url,['method'=>'email'])->assertUnprocessable();
    $this->grants['confirm']=false;$this->postJson($url,['method'=>'telegram'])->assertForbidden();
    $this->get($list)->assertOk()->assertDontSee('data-confirmation-contact',false);$this->grants['confirm']=true;
    $this->travelTo(\Carbon\Carbon::parse('2026-12-22 07:00:15','UTC'));
    $this->postJson($url,['method'=>'telegram'])->assertOk()->assertJsonPath('label','Confirmed-Telegram')->assertJsonPath('recorded_by','Accountant / IR')->assertJsonPath('recorded_at','22-Dec-2026, 2:00:15pm');
    expect($application->fresh()->confirmation_contact)->toBe('telegram')->and($application->fresh()->confirmation_contact_by)->toBe($this->actor->id)->and($application->fresh()->confirmation_contact_at)->not->toBeNull();
    $this->get($list)->assertOk()->assertSee('wmi-confirmation-contact-badge',false)->assertSeeInOrder(['Confirmed-Telegram','by: Accountant / IR','22-Dec-2026, 2:00:15pm'])->assertDontSee('data-confirmation-contact',false);
    $this->postJson($url,['method'=>'phone'])->assertConflict();
    expect($application->fresh()->confirmation_contact)->toBe('telegram')->and($application->events()->where('action','confirmation_contact')->count())->toBe(1);
    $this->get(route('wmi-management.online.show',$application))->assertOk()->assertSee('Confirmed-Telegram');
    $this->travelBack();
});

it('records the phone contact option for confirmed applications',function(){
    ($this->submit)()->assertRedirect();$application=WmiOnlineApplication::sole();$application->update(['status'=>'confirmed']);$this->actingAs($this->actor);
    $this->postJson(route('wmi-management.online.confirmation-contact',$application),['method'=>'phone'])->assertOk()->assertJsonPath('label','Confirmed-Phone Call');
    expect($application->fresh()->confirmation_contact)->toBe('phone');
});


it('packs online application date groups newest first into shared A4 pages for print Excel and PDF',function(){
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->with(2)->andReturn(null);
    ($this->submit)()->assertRedirect();$original=WmiOnlineApplication::sole();
    foreach([2,4,4,5,6,7,8,9,10] as $i=>$grade){
        $record=$i===0?$original:$original->replicate();$record->created_at='2026-12-'.($i<3?'20':($i<6?'21':'22')).' 18:00:00';$record->reference='PACKED-'.$i;$record->token_hash=hash('sha256','packed-token-'.$i);$record->identity_hash=hash('sha256','packed-student-'.$i);
        $record->information=array_replace($original->information,['student_name'=>$i===8?'A VERY LONG STUDENT NAME THAT MUST REMAIN FULLY VISIBLE':'PACKED STUDENT '.$i,'grade_contest'=>(string)$grade,'current_grade'=>$grade.'A','student_code'=>'230000'.$i,'phone_number'=>'012 345 678','email_address'=>'parent@example.com','school_name'=>'WESTERN INTERNATIONAL SCHOOL']);$record->save();
    }
    $this->actingAs($this->actor);$params=['wmi_year_id'=>$this->year->id];
    $print=$this->get(route('wmi-management.online.export',['format'=>'print',...$params]))->assertOk();$pages=$print->viewData('pages');
    expect(count($pages))->toBe(2)->and(count($pages[0]['groups']))->toBeGreaterThan(1)->and(collect($pages)->sum(fn($page)=>$page['students']->count()))->toBe(9);
    expect(collect($pages)->flatMap(fn($page)=>$page['students'])->pluck('number')->all())->toBe(range(1,9));
    expect(collect($pages)->flatMap(fn($page)=>$page['groups'])->pluck('label')->unique()->values()->all())->toBe(['Registered Date: 23-Dec-2026','Registered Date: 22-Dec-2026','Registered Date: 21-Dec-2026']);
    $pdf=$this->get(route('wmi-management.online.export',['format'=>'pdf',...$params]))->assertOk();
    expect(preg_match_all('~/Type\s*/Page\b~',$pdf->getContent()))->toBe(count($pages));
    $excel=$this->get(route('wmi-management.online.export',['format'=>'excel',...$params]))->assertOk();
    $path=tempnam(sys_get_temp_dir(),'packed-online-');
    try{file_put_contents($path,$excel->getContent());$zip=new \ZipArchive;$zip->open($path);$xml=$zip->getFromName('xl/worksheets/sheet1.xml');expect(substr_count($xml,'<brk '))->toBe(count($pages)-1);foreach(['23-Dec-2026','22-Dec-2026','21-Dec-2026'] as $date)expect($xml)->toContain('Registered Date: '.$date);
        $styles=$zip->getFromName('xl/styles.xml');$styleDoc=new \DOMDocument;$styleDoc->loadXML($styles);expect($styleDoc->getElementsByTagName('font')->item(3)->getElementsByTagName('name')->item(0)->getAttribute('val'))->toBe('Calibri');
        $sheetDoc=new \DOMDocument;$sheetDoc->loadXML($xml);$longRow=null;foreach($sheetDoc->getElementsByTagName('row') as $row)if(str_contains($row->textContent,'A VERY LONG STUDENT NAME'))$longRow=$row;expect($longRow)->not->toBeNull()->and((float)$longRow->getAttribute('ht'))->toBeGreaterThanOrEqual(80);$zip->close();}finally{unlink($path);}
    if(getenv('WMI_ONLINE_REPORT_QA')){file_put_contents(storage_path('app/private/wmi-seat-check/online-packed.pdf'),$pdf->getContent());file_put_contents(storage_path('app/private/wmi-seat-check/online-packed.html'),$print->getContent());file_put_contents(storage_path('app/private/wmi-seat-check/online-packed.xlsx'),$excel->getContent());}
});


it('filters IR contact completion consistently in lists and exports',function(){
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->with(2)->andReturn(null);
    ($this->submit)()->assertRedirect();$original=WmiOnlineApplication::sole();$ids=[];
    foreach([['confirmed',null],['confirmed','telegram'],['confirmed','phone'],['pending_review',null]] as $i=>[$status,$contact]){
        $record=$i===0?$original:$original->replicate();$record->reference='CONTACT-FILTER-'.$i;$record->identity_hash=hash('sha256','contact-'.$i);$record->token_hash=hash('sha256','token-'.$i);$record->status=$status;$record->confirmation_contact=$contact;$record->save();$ids[]=$record->id;
    }
    $this->actingAs($this->actor);$params=['section'=>'preliminary-round','tab'=>'online-applications','wmi_year_id'=>$this->year->id];
    $this->get(route('wmi-management.section',$params))->assertOk()->assertViewHas('applications',fn($rows)=>$rows->total()===4);
    foreach(['pending'=>[$ids[0]],'completed'=>[$ids[1],$ids[2]]] as $filter=>$expected){
        $view=$this->get(route('wmi-management.section',[...$params,'contact_status'=>$filter]))->assertOk()->assertViewHas('applications',fn($rows)=>$rows->pluck('id')->sort()->values()->all()===$expected)->assertSee('contact_status='.$filter,false);
        $this->get(route('wmi-management.online.export',['format'=>'print','wmi_year_id'=>$this->year->id,'contact_status'=>$filter]))->assertOk()->assertViewHas('total',count($expected));
        if(getenv('WMI_CONTACT_FILTER_QA')&&$filter==='pending')file_put_contents(storage_path('app/private/wmi-seat-check/contact-list.html'),$view->getContent());
    }
    $this->get(route('wmi-management.section',[...$params,'contact_status'=>'completed','status'=>'pending_review']))->assertOk()->assertViewHas('applications',fn($rows)=>$rows->total()===0);
    $this->getJson(route('wmi-management.section',[...$params,'contact_status'=>'bad']))->assertUnprocessable();
});


it('paginates online applications like enrollment with continuous numbering and selectable page sizes',function(){
    ($this->submit)()->assertRedirect();$original=WmiOnlineApplication::sole();
    for($i=1;$i<28;$i++){$copy=$original->replicate();$copy->reference='PAGE-'.$i;$copy->identity_hash=hash('sha256','page-'.$i);$copy->token_hash=hash('sha256','page-token-'.$i);$copy->save();}
    $this->actingAs($this->actor);$params=['section'=>'preliminary-round','tab'=>'online-applications','status'=>'pending_review','wmi_year_id'=>$this->year->id];
    $this->get(route('wmi-management.section',$params))->assertOk()->assertViewHas('applications',fn($rows)=>$rows->perPage()===25&&$rows->count()===25)->assertSee('premium-pagination',false)->assertSee('data-label="No."',false);
    $view=$this->get(route('wmi-management.section',[...$params,'page'=>2]))->assertOk()->assertViewHas('applications',fn($rows)=>$rows->firstItem()===26&&$rows->count()===3)->assertSee('>26</span>',false)->assertSee('status=pending_review',false);
    foreach([25,50,75,100] as $size)$this->get(route('wmi-management.section',[...$params,'per_page'=>$size]))->assertOk()->assertViewHas('applications',fn($rows)=>$rows->perPage()===$size);
    $this->get(route('wmi-management.section',[...$params,'per_page'=>'all','page'=>2]))->assertOk()->assertViewHas('applications',fn($rows)=>$rows->count()===28&&$rows->currentPage()===1)->assertSee('data-pagination-goto',false);
    $this->getJson(route('wmi-management.section',[...$params,'per_page'=>999]))->assertUnprocessable();
    if(getenv('WMI_PAGINATION_QA'))file_put_contents(storage_path('app/private/wmi-seat-check/contact-list.html'),$view->getContent());
});
