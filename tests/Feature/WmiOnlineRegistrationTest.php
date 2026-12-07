<?php

use App\Models\{User,Student,StudentEnrollment,SchoolInfo,WmiYear,WmiExamCenter,WmiRegistration,WmiOnlineSetting,WmiOnlineApplication};
use App\Support\WmiPermissions;
use App\Services\WmiOnlineRegistration;
use Illuminate\Support\Facades\{DB,Schema,Storage};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;

beforeEach(function(){
    $this->withoutMiddleware([\App\Http\Middleware\TrackUserPresence::class,\App\Http\Middleware\ResolveProgramWorkspace::class]);$this->withoutVite();
    app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/wmi-views'));
    Storage::fake('local');
    (require database_path('migrations/2026_07_31_000001_create_location_tables.php'))->up();
    (require base_path('tests/Fixtures/wmi-enrollment-schema.php'))();
    Schema::create('access_permissions',function(Blueprint $t){$t->id();$t->string('code')->unique();$t->string('module');$t->string('action');$t->string('name');$t->timestamps();});
    Schema::table('tb_student_enrollment',fn(Blueprint $t)=>$t->string('enrollment_status')->default('active'));
    foreach(['000002_create_wmi_years','000003_create_wmi_exam_centers','000004_create_wmi_schools','000005_make_wmi_school_details_optional','000006_create_wmi_registrations'] as $migration)
        (require database_path('migrations/2026_11_18_'.$migration.'.php'))->up();
    (require database_path('migrations/2026_12_07_000010_create_wmi_online_applications.php'))->up();
    $this->grants=['payment'=>true,'confirm'=>true,'update'=>true,'view'=>true];
    $this->mock(WmiPermissions::class)->shouldReceive('check')->andReturnUsing(function($user,$code){
        if(!$user)return false;
        return $this->grants[str_ends_with($code,'.payment')?'payment':(str_ends_with($code,'.confirm')?'confirm':(str_ends_with($code,'.update')?'update':'view'))];
    });
    DB::table('users')->insert(['id'=>1,'name'=>'Accountant / IR']);$this->actor=User::find(1);
    $this->year=WmiYear::create(['year'=>2027]);
    $this->center=WmiExamCenter::create(['wmi_year_id'=>$this->year->id,'name'=>'Stadium','name_key'=>'stadium','location'=>'Phnom Penh']);
    $this->setting=WmiOnlineSetting::create(['wmi_year_id'=>$this->year->id,'public_token'=>str_repeat('p',48),'enabled'=>true,'instructions'=>'Register for WMI','payment_instructions'=>'Payment instructions']);
    $this->token=str_repeat('a',64);
    $this->data=['private_token'=>$this->token,'student_source'=>'other','student_name'=>'ONLINE STUDENT','date_of_birth'=>'2015-01-02','gender'=>'F','current_grade'=>'5A','grade_contest'=>'5',
        'school_name'=>'Example School','school_type'=>'Private','wmi_exam_center_id'=>$this->center->id,'phone_number'=>'012345678','payment_reference'=>'PAY-123','consent'=>'1'];
    $this->submit=function(array $override=[]){return $this->post(route('wmi-public.submit',$this->setting->public_token),[...$this->data,'receipt'=>UploadedFile::fake()->createWithContent('slip.pdf',"%PDF-1.4\nPayment"),...$override]);};
});

it('accepts public applications privately and only creates a candidate after payment and IR confirmation',function(){
    $this->get(route('wmi-public.form',$this->setting->public_token))->assertOk()->assertSee('WMI 2027')->assertSee('Other School Student')->assertSee('Payment instructions');
    ($this->submit)()->assertRedirect(route('wmi-public.status',$this->token));
    $application=WmiOnlineApplication::sole();
    expect($application->status)->toBe('pending_review')->and(WmiRegistration::count())->toBe(0)->and($application->token_hash)->toBe(hash('sha256',$this->token));
    $this->get(route('wmi-public.status',$this->token))->assertOk()->assertHeader('Cache-Control','no-store, private')->assertSee('Pending payment review')->assertDontSee($application->receipt_path);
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
        ->and($application->fresh()->confirmed_by)->toBe($this->actor->id)->and($application->fresh()->payment_verified_by)->toBe($this->actor->id);
    $this->post($url,['stage'=>'ir','action'=>'confirm'])->assertRedirect();
    expect(WmiRegistration::count())->toBe(1)->and($application->events()->count())->toBe(3);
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
    $student=Student::create(['student_id'=>'WIS123','full_name_en'=>'PRIVATE WIS NAME','gender'=>'M','date_of_birth'=>'2015-01-02']);
    StudentEnrollment::create(['student_id'=>$student->id,'campus_id'=>$campus->id]);
    $this->get(route('wmi-public.form',$this->setting->public_token))->assertDontSee('PRIVATE WIS NAME');
    ($this->submit)(['student_source'=>'western','student_code'=>'WIS123','campus_id'=>$campus->id,'date_of_birth'=>'2016-01-02'])->assertSessionHasErrors('student_code');
    ($this->submit)(['student_source'=>'western','student_code'=>'WIS123','campus_id'=>$campus->id])->assertRedirect();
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
