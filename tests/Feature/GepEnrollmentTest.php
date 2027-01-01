<?php

use App\Http\Controllers\GepEnrollmentController;
use App\Models\{GepEnrollment,GepStudent,Student,User};
use App\Support\{GepEnrollmentPermissions,ProgramWorkspace};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function(){
    Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');});
    (require database_path('migrations/2026_12_04_000021_create_user_report_preferences.php'))->up();
    Schema::create('access_permissions',function(Blueprint $t){$t->id();$t->string('code')->unique();$t->string('module');$t->string('action');$t->string('name');$t->timestamps();});
    Schema::create('access_roles',function(Blueprint $t){$t->id();$t->string('code');});
    Schema::create('access_role_permissions',function(Blueprint $t){$t->integer('role_id');$t->integer('permission_id');$t->timestamps();$t->unique(['role_id','permission_id']);});
    Schema::create('access_department_permissions',fn(Blueprint $t)=>$t->integer('permission_id'));
    Schema::create('access_user_permission_overrides',fn(Blueprint $t)=>$t->integer('permission_id'));
    Schema::create('tb_school_info',function(Blueprint $t){$t->id();$t->string('campus_name_en');$t->boolean('status')->default(true);$t->softDeletes();});
    Schema::create('tb_student',function(Blueprint $t){$t->id();$t->string('student_no')->unique();$t->string('student_id')->nullable()->unique();foreach(['full_name_en','full_name_kh','gender','home_phone','email','photo_path','current_address_en','previous_school'] as $field)$t->string($field)->nullable();$t->date('date_of_birth')->nullable();$t->boolean('status')->default(true);$t->timestamps();});
    Schema::create('tb_student_number_sequence',function(Blueprint $t){$t->id();$t->integer('last_number');});
    Schema::table('tb_student',function(Blueprint $t){$t->string('family_number')->nullable();$t->text('remarks')->nullable();});
    Schema::create('tb_family',function(Blueprint $t){$t->id();$t->string('family_number');$t->softDeletes();});
    Schema::create('tb_family_member',function(Blueprint $t){$t->id();$t->integer('family_id')->nullable();$t->integer('occupation_id')->nullable();$t->integer('nationality_country_id')->nullable();foreach(['full_name_en','full_name_kh','phone','relationship_type','workplace','occupation','occupation_en','occupation_kh','nationality_en','nationality_kh'] as $column)$t->string($column)->nullable();$t->softDeletes();});
    Schema::create('tb_family_student',function(Blueprint $t){$t->integer('student_id');$t->integer('family_id');$t->string('relationship_type')->nullable();foreach(['is_primary_contact','has_pickup_authorization','has_portal_access'] as $column)$t->boolean($column)->default(false);$t->timestamps();});
    Schema::create('tb_student_family_member',function(Blueprint $t){$t->integer('student_id');$t->integer('family_member_id');$t->string('relationship_type')->nullable();$t->boolean('is_primary_contact')->default(false);$t->timestamps();});
    Schema::create('tb_student_enrollment',function(Blueprint $t){$t->id();$t->integer('student_id');$t->integer('campus_id');$t->integer('academic_year_id')->default(1);$t->integer('class_id')->default(1);$t->integer('grade_id')->default(1);});
    Schema::create('tb_academic_year',function(Blueprint $t){$t->id();$t->string('academic_year');$t->string('period_type')->default('regular');});
    Schema::create('tb_grade',function(Blueprint $t){$t->id();$t->string('grade');$t->string('grade_short_name')->nullable();$t->integer('grade_order');});
    Schema::create('tb_class',function(Blueprint $t){$t->id();$t->integer('academic_year_id');$t->integer('grade_id');$t->string('class_name');});
    Schema::create('tb_country',function(Blueprint $t){$t->id();foreach(['country_name_en','country_name_kh','nationality_name_en','nationality_name_kh','flag_path'] as $name)$t->string($name)->nullable();$t->boolean('status')->default(1);});
    Schema::create('tb_occupation',function(Blueprint $t){$t->id();$t->string('occupation_name_en');$t->string('occupation_name_kh')->nullable();$t->boolean('status')->default(1);$t->softDeletes();});
    foreach(['province'=>'country','district'=>'province','commune'=>'district','village'=>'commune'] as $child=>$parent)Schema::create('tb_'.$child,function(Blueprint $t)use($child,$parent){$t->id();$t->integer($parent.'_id');$t->string($child.'_name_en');$t->string($child.'_name_kh')->nullable();$t->boolean('status')->default(1);});
    DB::table('tb_country')->insert([['id'=>1,'country_name_en'=>'Cambodia','nationality_name_en'=>'Cambodian'],['id'=>2,'country_name_en'=>'Thailand','nationality_name_en'=>'Thai']]);
    DB::table('tb_occupation')->insert(['id'=>1,'occupation_name_en'=>'Teacher']);
    foreach(['province'=>'country','district'=>'province','commune'=>'district','village'=>'commune'] as $child=>$parent)DB::table('tb_'.$child)->insert(['id'=>1,$parent.'_id'=>1,$child.'_name_en'=>ucfirst($child).' One']);
    DB::table('tb_academic_year')->insert([['id'=>1,'academic_year'=>'2026-2027'],['id'=>2,'academic_year'=>'2025-2026']]);
    DB::table('tb_grade')->insert(['id'=>1,'grade'=>'1','grade_order'=>1]);
    DB::table('tb_class')->insert([['id'=>1,'academic_year_id'=>1,'grade_id'=>1,'class_name'=>'1A'],['id'=>2,'academic_year_id'=>2,'grade_id'=>1,'class_name'=>'1B']]);
    Schema::create('tb_gep_academic_year',function(Blueprint $t){$t->id();$t->string('academic_year');$t->boolean('status')->default(true);});
    Schema::create('tb_gep_term',function(Blueprint $t){$t->id();$t->string('term_name');$t->boolean('status')->default(true);});
    Schema::create('tb_gep_term_assignment',function(Blueprint $t){$t->id();$t->integer('academic_year_id');$t->integer('term_id');$t->integer('sort_order');$t->string('lifecycle_status');});
    foreach(['level'=>'level_name','class_type'=>'type_name','class'=>'class_name','group'=>'session_name'] as $table=>$name)Schema::create('tb_gep_'.$table,function(Blueprint $t)use($name,$table){$t->id();$t->string($name);$t->integer('sort_order')->default(1);$t->boolean('status')->default(true);if($table==='group')$t->string('group_code');if($table==='level')$t->string('short_name')->nullable();});
    DB::table('users')->insert(['id'=>1,'name'=>'GEP Registrar']);DB::table('access_roles')->insert([['id'=>1,'code'=>'central-office-admin'],['id'=>2,'code'=>'campus']]);
    DB::table('tb_school_info')->insert([['id'=>1,'campus_name_en'=>'BKK'],['id'=>2,'campus_name_en'=>'STD']]);
    DB::table('tb_gep_academic_year')->insert(['id'=>1,'academic_year'=>'2026']);
    DB::table('tb_gep_term')->insert(['id'=>1,'term_name'=>'Term 1']);
    DB::table('tb_gep_term_assignment')->insert([['id'=>1,'academic_year_id'=>1,'term_id'=>1,'sort_order'=>1,'lifecycle_status'=>'started'],['id'=>2,'academic_year_id'=>1,'term_id'=>1,'sort_order'=>2,'lifecycle_status'=>'pending']]);
    foreach(['level'=>['level_name'=>'Level 1'],'class_type'=>['type_name'=>'Full-Time'],'class'=>['class_name'=>'A'],'group'=>['session_name'=>'Morning','group_code'=>'M']] as $table=>$values)DB::table('tb_gep_'.$table)->insert(['id'=>1,...$values]);
    DB::table('tb_student')->insert([['id'=>1,'student_no'=>'00000100','student_id'=>'WIS001','full_name_en'=>'EXISTING STUDENT','gender'=>'M','date_of_birth'=>'2010-01-01'],['id'=>2,'student_no'=>'00000101','student_id'=>'WIS002','full_name_en'=>'OTHER CAMPUS STUDENT','gender'=>'F','date_of_birth'=>'2011-01-01']]);
    DB::table('tb_student_number_sequence')->insert(['id'=>1,'last_number'=>101]);
    DB::table('tb_student_enrollment')->insert([['id'=>1,'student_id'=>1,'campus_id'=>1],['id'=>2,'student_id'=>2,'campus_id'=>2]]);
    (require database_path('migrations/2026_11_24_000001_create_gep_enrollments.php'))->up();
    (require database_path('migrations/2026_11_24_000002_add_gep_enrollment_photo_and_parents.php'))->up();
    (require database_path('migrations/2026_11_24_000003_separate_gep_student_profiles.php'))->up();
    (require database_path('migrations/2026_11_26_000001_create_gep_student_id_sequence.php'))->up();
    (require database_path('migrations/2026_11_26_000002_add_gep_enrollment_student_type.php'))->up();
    (require database_path('migrations/2026_12_04_000022_add_gep_enrollment_payment_status.php'))->up();
    (require database_path('migrations/2026_11_26_000004_create_gep_families.php'))->up();
    (require database_path('migrations/2026_11_29_000002_add_gep_withdrawal_details.php'))->up();
    (require database_path('migrations/2026_11_29_000003_register_gep_reentry_permission.php'))->up();
    (require database_path('migrations/2026_11_29_000004_create_gep_id_cards.php'))->up();
    (require database_path('migrations/2026_11_30_000001_create_gep_graduations.php'))->up();
    (require database_path('migrations/2026_12_08_000010_add_gep_certificate_qr_tokens.php'))->up();
    (require database_path('migrations/2026_11_30_000002_create_gep_attendance.php'))->up();
    (require database_path('migrations/2026_11_30_000003_create_gep_attendance_leave.php'))->up();
    (require database_path('migrations/2026_11_30_000005_add_gep_attendance_report_permissions.php'))->up();
    Schema::create('hrm_staff',fn(Blueprint $table)=>$table->id());
    DB::table('hrm_staff')->insert([['id'=>1],['id'=>2]]);
    (require database_path('migrations/2026_12_08_000020_create_gep_report_signatories.php'))->up();
    (require database_path('migrations/2026_12_08_000021_make_gep_signatory_dates_optional.php'))->up();
    $this->user=Mockery::mock(User::class)->makePartial();$this->user->id=1;$this->user->shouldReceive('isSuperAdmin')->andReturn(true);
    $this->request=function(array $data=[],string $method='POST'){$r=Request::create('/gep/students/enrollment',$method,$data);app()->instance('request',$r);$r->setUserResolver(fn()=>$this->user);return $r;};
    $this->payload=['source'=>'existing','student_id'=>1,'term_assignment_id'=>1,'campus_id'=>1,'level_id'=>1,'class_type_id'=>1,'class_id'=>1,'group_id'=>1,'enrollment_status'=>'active','enrolled_on'=>'2026-11-24'];
    $this->controller=app(GepEnrollmentController::class);
    $this->campusUser=function(array $denied=[]){
        $user=Mockery::mock(User::class)->makePartial();$user->id=1;$user->shouldReceive('isSuperAdmin')->andReturn(false);
        $user->shouldReceive('canAccessCampus')->andReturnUsing(fn($id)=>(int)$id===1);
        $user->shouldReceive('accessibleCampuses')->andReturnUsing(fn()=>App\Models\SchoolInfo::where('id',1));
        $user->shouldReceive('hasPermission')->andReturnUsing(fn($code,$campus)=>!in_array($code,$denied,true)&&(int)$campus===1);
        $this->user=$user;return $user;
    };
});

it('issues separate GEP completion certificates only for confirmed graduates and permitted campuses',function(){
    $this->withoutVite();
    (require database_path('migrations/2026_12_03_000010_create_gep_certificate_templates.php'))->up();
    DB::table('tb_gep_level')->where('id',1)->update(['level_name'=>'Level 12','short_name'=>'L12']);
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>2]));
    foreach(GepEnrollment::get() as $e){
        App\Models\GepGraduation::create(['enrollment_id'=>$e->id,'gep_student_id'=>$e->gep_student_id,'term_assignment_id'=>1,'campus_id'=>$e->campus_id,'level_id'=>1,'class_id'=>1,'class_type_id'=>1,'group_id'=>1,'graduation_date'=>'2026-11-30','status'=>'completed','snapshot'=>['name_en'=>$e->gepStudent->profile['full_name_en'],'identifier'=>$e->gepStudent->student_identifier,'display'=>['campus'=>$e->campus_id===1?'BKK':'STD','class'=>'A','level'=>'Level 12','term'=>'2026 / Term 1']]]);
    }
    $first=App\Models\GepGraduation::first();$pending=$first->replicate();$pending->active_slot=null;$pending->status='pending_result';$pending->save();
    $cancelled=$first->replicate();$cancelled->active_slot=null;$cancelled->status='cancelled';$cancelled->save();
    $report=app(App\Http\Controllers\GepCertificateReportController::class);$scope=['term_assignment_id'=>1];
    $data=$report->payload(($this->request)($scope,'GET'));expect($data['certificates'])->toHaveCount(2)->and($data['ready'])->toBeFalse();
    expect($data['certificates']->first()->values['course'])->toBe('Advanced Course (L12)');
    expect($report->index(($this->request)($scope,'GET'))->getContent())->toContain('Edit Template','Certificate of Completion','gepc-certificate-page','REPORT PREVIEW');
    expect(fn()=>$report->download(($this->request)($scope,'GET'),'pdf'))->toThrow(HttpException::class);
    $report->save(($this->request)([...$scope,'action'=>'save-date','given_date'=>'2026-04-28','level_class'=>'1:1','course_name'=>'Advanced Course (L12)']));
    $report->save(($this->request)([...$scope,'action'=>'edit-prefix','number_prefix'=>'1225']));
    ($this->campusUser)();
    $report->save(($this->request)([...$scope,'action'=>'assign-numbers']));
    expect($first->fresh()->certificate_number)->toBe('1225001')->and(App\Models\GepGraduation::where('campus_id',2)->first()->certificate_number)->toBeNull();
    expect(fn()=>$report->payload(($this->request)([...$scope,'campus_id'=>2],'GET')))->toThrow(HttpException::class);
    $report->save(($this->request)([...$scope,'action'=>'assign-numbers']));expect($first->fresh()->certificate_number)->toBe('1225001');
    $this->user=Mockery::mock(User::class)->makePartial();$this->user->id=1;$this->user->shouldReceive('isSuperAdmin')->andReturn(true);
    $report->save(($this->request)([...$scope,'action'=>'assign-numbers']));
    $pdf=$report->download(($this->request)($scope,'GET'),'pdf')->getContent();expect($pdf)->toStartWith('%PDF-');expect(preg_match_all('/\/Type\s*\/Page\b/',$pdf))->toBe(2);
    $print=$report->download(($this->request)([...$scope,'frame'=>'1'],'GET'),'print')->getContent();expect($print)->toContain('A4 portrait','gep-certificate/frame.jpg','Close','April 28, 2026');
    $layout=App\Support\GepCertificateLayout::defaults();$layout['fields']['title']['text']='GEP Completion Award';
    $report->saveTemplate(($this->request)([...$scope,'template_version'=>0,'template_data'=>json_encode($layout)]));
    expect(App\Models\GepCertificateTemplate::find(1)->version)->toBe(1);
    expect(fn()=>$report->saveTemplate(($this->request)(['template_version'=>0,'template_data'=>json_encode($layout)])))->toThrow(ValidationException::class);
    $bad=$layout;$bad['fields']['title']['text']='{{unknown}}';expect(fn()=>App\Support\GepCertificateLayout::validate($bad))->toThrow(ValidationException::class);
    ($this->campusUser)(['gep-reports.graduated-certificates.edit-template']);
    expect(fn()=>$report->saveTemplate(($this->request)(['template_version'=>1,'template_data'=>json_encode($layout)])))->toThrow(HttpException::class);
    if(getenv('GEP_CERTIFICATE_QA')){file_put_contents(storage_path('app/private/gep-certificate-qa.pdf'),$pdf);file_put_contents(storage_path('app/private/gep-certificate-qa.html'),$print);}
});

it('assigns GEP certificates across terms by campus term level class and English name and preserves existing numbers',function(){
    $this->withoutVite();(require database_path('migrations/2026_12_03_000010_create_gep_certificate_templates.php'))->up();
    DB::table('tb_gep_level')->where('id',1)->update(['level_name'=>'Level 12']);
    DB::table('tb_gep_class')->insert(['id'=>2,'class_name'=>'B']);
    DB::table('tb_gep_term')->insert(['id'=>2,'term_name'=>'Term 2']);DB::table('tb_gep_term_assignment')->where('id',2)->update(['term_id'=>2]);
    $make=function($name,$campus,$term,$class,$status='completed'){
        $this->controller->save(($this->request)([...$this->payload,'source'=>'new','student_id'=>null,'full_name_en'=>$name,'campus_id'=>$campus,'term_assignment_id'=>$term,'class_id'=>$class,'enrollment_status'=>$term===2?'pending':'active']));
        $row=GepEnrollment::latest('id')->first();
        return App\Models\GepGraduation::create(['enrollment_id'=>$row->id,'gep_student_id'=>$row->gep_student_id,'term_assignment_id'=>$term,'campus_id'=>$campus,'level_id'=>1,'class_id'=>$class,'class_type_id'=>1,'group_id'=>1,'graduation_date'=>'2026-11-30','status'=>$status,'active_slot'=>$status==='cancelled'?null:1,'snapshot'=>['name_en'=>$name,'name_kh'=>'','identifier'=>$row->gepStudent->student_identifier,'display'=>['campus'=>$campus===1?'BKK':'STD','class'=>$class===1?'A':'B','level'=>'Level 12','term'=>'2026 / Term '.$term]]]);
    };
    $std=$make('AAA STD',2,1,1);$term2=$make('AAA TERM TWO',1,2,1);$classB=$make('AAA CLASS B',1,1,2);$zulu=$make('ZULU',1,1,1);$alpha=$make('ALPHA',1,1,1);
    $pending=$make('PENDING',1,1,1,'pending_result');$cancelled=$make('CANCELLED',1,1,1,'cancelled');
    $existing=$make('EXISTING',1,1,1);$existing->update(['certificate_number'=>'OLD001']);
    $report=app(App\Http\Controllers\GepCertificateReportController::class);$scope=['term_assignment_ids'=>[2,1]];
    $data=$report->payload(($this->request)($scope,'GET'));
    expect($data['certificates']->pluck('id')->all())->toBe([$alpha->id,$existing->id,$zulu->id,$classB->id,$term2->id,$std->id])
        ->and($data['assignableCount'])->toBe(5)->and($data['termLabel'])->toContain('Term 1','Term 2');
    $report->save(($this->request)([...$scope,'action'=>'save-date','given_date'=>'2026-12-08','level_class'=>'1:1','course_name'=>'Advanced Course']));
    $report->save(($this->request)([...$scope,'action'=>'edit-prefix','number_prefix'=>'MULTI']));
    $report->save(($this->request)([...$scope,'action'=>'assign-numbers']));
    expect($alpha->fresh()->certificate_number)->toBe('MULTI001')->and($zulu->fresh()->certificate_number)->toBe('MULTI002')
        ->and($classB->fresh()->certificate_number)->toBe('MULTI003')->and($term2->fresh()->certificate_number)->toBe('MULTI004')
        ->and($std->fresh()->certificate_number)->toBe('MULTI005')->and($existing->fresh()->certificate_number)->toBe('OLD001')
        ->and($pending->fresh()->certificate_number)->toBeNull()->and($cancelled->fresh()->certificate_number)->toBeNull();
    $report->save(($this->request)([...$scope,'action'=>'assign-numbers']));expect($std->fresh()->certificate_number)->toBe('MULTI005');
    $report->save(($this->request)(['term_assignment_id'=>2,'action'=>'save-date','given_date'=>'2027-01-09']));
    $data=$report->payload(($this->request)($scope,'GET'),true);
    expect($data['ready'])->toBeTrue()->and($data['commonGivenDate'])->toBeNull()
        ->and($data['certificates']->firstWhere('id',$alpha->id)->values['given_date'])->toBe('December 8, 2026')
        ->and($data['certificates']->firstWhere('id',$term2->id)->values['given_date'])->toBe('January 9, 2027');
    $html=$report->index(($this->request)($scope,'GET'))->getContent();expect($html)->toContain('term_assignment_ids[]','multiple','Selected Term','Term 2')->not->toContain('Apply Filters');
    ($this->campusUser)();$data=$report->payload(($this->request)($scope,'GET'));expect($data['certificates']->pluck('id')->all())->not->toContain($std->id);
    expect(fn()=>$report->payload(($this->request)(['term_assignment_ids'=>[1,999]],'GET')))->toThrow(HttpException::class);
});

it('shows optional GEP certificate verification QR codes in preview print and PDF and rejects cancelled certificates',function(){
    $this->withoutVite();(require database_path('migrations/2026_12_03_000010_create_gep_certificate_templates.php'))->up();
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();
    $graduate=App\Models\GepGraduation::create(['enrollment_id'=>$row->id,'gep_student_id'=>$row->gep_student_id,'term_assignment_id'=>1,'campus_id'=>1,'level_id'=>1,'class_id'=>1,'class_type_id'=>1,'group_id'=>1,'graduation_date'=>'2026-11-30','status'=>'completed','active_slot'=>1,'certificate_number'=>'QR2026001','snapshot'=>['name_en'=>'EXISTING STUDENT','name_kh'=>'','identifier'=>'GEP001','display'=>['campus'=>'BKK','class'=>'A','level'=>'Level 12','term'=>'2026 / Term 1']]]);
    App\Models\GepCertificateSetting::create(['term_assignment_id'=>1,'given_date'=>'2026-12-08','number_prefix'=>'QR2026']);
    $token=$graduate->qr_token;expect(strlen($token))->toBe(40)->and($graduate->toArray())->not->toHaveKey('qr_token');
    $report=app(App\Http\Controllers\GepCertificateReportController::class);$scope=['term_assignment_ids'=>[1],'certificate_show_qr'=>'1'];
    $data=$report->payload(($this->request)($scope,'GET'));$certificate=$data['certificates']->first();
    expect($data['certificateShowQr'])->toBeTrue()->and($certificate->certificate_verification_url)->toBe(App\Support\GepCertificateQr::url($token))
        ->and($certificate->certificate_qr_image)->toStartWith('data:image/png;base64,');
    $dimensions=getimagesizefromstring(base64_decode(substr($certificate->certificate_qr_image,strlen('data:image/png;base64,'))));expect([$dimensions[0],$dimensions[1]])->toBe([420,420]);
    $print=$report->download(($this->request)($scope,'GET'),'print')->getContent();expect($print)->toContain('Scan to Verify.','Verify:','QR code to verify this GEP certificate');
    $without=$report->download(($this->request)([...$scope,'certificate_show_qr'=>'0'],'GET'),'print')->getContent();expect($without)->not->toContain('QR code to verify this GEP certificate','Scan to Verify.');
    $pdf=$report->download(($this->request)($scope,'GET'),'pdf')->getContent();expect($pdf)->toStartWith('%PDF-')->toContain('/Subtype /Image');
    $noQr=$report->download(($this->request)([...$scope,'certificate_show_qr'=>'0'],'GET'),'pdf')->getContent();expect($noQr)->not->toContain('/Subtype /Image');
    $verification=app(App\Http\Controllers\GepCertificateVerificationController::class);
    expect($verification->show($token)->getContent())->toContain('Verified GEP Certificate','QR2026001','EXISTING STUDENT','08 Dec 2026')->not->toContain('Home Phone','Mother');
    expect($verification->show($token)->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');
    $this->get(route('gep-certificate.verify',$token))->assertOk()->assertHeader('X-Robots-Tag','noindex, nofollow');
    $this->get(route('gep-certificate.verify',str_repeat('x',40)))->assertNotFound();
    $graduate->update(['notes'=>'Changed notes']);expect($graduate->fresh()->qr_token)->toBe($token);
    $graduate->update(['status'=>'cancelled','active_slot'=>null]);expect(fn()=>$verification->show($token))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    $this->get(route('gep-certificate.verify',$token))->assertNotFound();
    $layout=App\Support\GepCertificateLayout::defaults();unset($layout['fields']['qr']);expect(App\Support\GepCertificateLayout::validate($layout)['fields']['qr'])->toHaveKeys(['x','y','width']);
    if(getenv('GEP_CERTIFICATE_QR_QA')){file_put_contents(storage_path('app/private/gepc-qr-qa.pdf'),$pdf);file_put_contents(storage_path('app/private/gepc-qr-qa.html'),$print);}
});

it('filters numbers and prints certificates for multiple selected students across terms',function(){
    $this->withoutVite();(require database_path('migrations/2026_12_03_000010_create_gep_certificate_templates.php'))->up();
    foreach(['ZULU','ALPHA','BRAVO'] as $index=>$name){
        $term=$index===2?2:1;
        $this->controller->save(($this->request)([...$this->payload,'source'=>'new','student_id'=>null,'full_name_en'=>$name,'term_assignment_id'=>$term,'enrollment_status'=>$term===2?'pending':'active']));
        $row=GepEnrollment::latest('id')->first();
        App\Models\GepGraduation::create(['enrollment_id'=>$row->id,'gep_student_id'=>$row->gep_student_id,'term_assignment_id'=>$term,'campus_id'=>1,'level_id'=>1,'class_id'=>1,'class_type_id'=>1,'group_id'=>1,'graduation_date'=>'2026-11-30','status'=>'completed','active_slot'=>1,'snapshot'=>['name_en'=>$name,'name_kh'=>'','identifier'=>(string)$index,'display'=>['campus'=>'BKK','class'=>'A','level'=>'Level 12','term'=>'2026 / Term '.$term]]]);
    }
    $rows=App\Models\GepGraduation::orderBy('id')->get();$report=app(App\Http\Controllers\GepCertificateReportController::class);
    $scope=['term_assignment_ids'=>[1,2],'student_ids'=>[$rows[2]->gep_student_id,$rows[1]->gep_student_id]];
    $data=$report->payload(($this->request)($scope,'GET'));
    expect($data['certificates']->pluck('id')->all())->toBe([$rows[1]->id,$rows[2]->id])->and($data['students'])->toHaveCount(3)->and($data['assignableCount'])->toBe(2);
    $report->save(($this->request)([...$scope,'action'=>'save-date','given_date'=>'2026-12-08']));
    $report->save(($this->request)([...$scope,'action'=>'edit-prefix','number_prefix'=>'SELECT']));
    $report->save(($this->request)([...$scope,'action'=>'assign-numbers']));
    expect($rows[0]->fresh()->certificate_number)->toBeNull()->and($rows[1]->fresh()->certificate_number)->toBe('SELECT001')->and($rows[2]->fresh()->certificate_number)->toBe('SELECT002');
    $data=$report->payload(($this->request)($scope,'GET'),true);expect($data['certificates'])->toHaveCount(2)->and($data['ready'])->toBeTrue();
    $html=$report->index(($this->request)($scope,'GET'))->getContent();expect($html)->toContain('id="gepc-students" name="student_ids[]" multiple','name="student_ids[]" value="'.$rows[1]->gep_student_id.'"');
    $print=$report->download(($this->request)($scope,'GET'),'print')->getContent();expect($print)->toContain('ALPHA','BRAVO')->not->toContain('ZULU');
    expect($report->payload(($this->request)(['term_assignment_id'=>1,'student_id'=>$rows[1]->gep_student_id],'GET'))['certificates'])->toHaveCount(1);
    expect(fn()=>$report->payload(($this->request)([...$scope,'student_ids'=>[999]],'GET')))->toThrow(ValidationException::class);
});

it('rolls back multi term certificate numbering when any participating term lacks settings',function(){
    (require database_path('migrations/2026_12_03_000010_create_gep_certificate_templates.php'))->up();
    foreach([1,2] as $id){
        $this->controller->save(($this->request)([...$this->payload,'student_id'=>$id,'term_assignment_id'=>$id,'enrollment_status'=>$id===2?'pending':'active']));
        $row=GepEnrollment::latest('id')->first();
        App\Models\GepGraduation::create(['enrollment_id'=>$row->id,'gep_student_id'=>$row->gep_student_id,'term_assignment_id'=>$id,'campus_id'=>1,'level_id'=>1,'class_id'=>1,'class_type_id'=>1,'group_id'=>1,'graduation_date'=>'2026-11-30','status'=>'completed','active_slot'=>1,'snapshot'=>['name_en'=>'STUDENT '.$id,'name_kh'=>'','identifier'=>(string)$id,'display'=>['campus'=>'BKK','class'=>'A','level'=>'Level 12','term'=>'2026 / Term '.$id]]]);
    }
    $report=app(App\Http\Controllers\GepCertificateReportController::class);
    $report->save(($this->request)(['term_assignment_id'=>1,'action'=>'save-date','given_date'=>'2026-12-08']));
    $report->save(($this->request)(['term_assignment_id'=>1,'action'=>'edit-prefix','number_prefix'=>'ATOMIC']));
    expect(fn()=>$report->save(($this->request)(['term_assignment_ids'=>[1,2],'action'=>'assign-numbers'])))->toThrow(ValidationException::class);
    expect(App\Models\GepGraduation::whereNotNull('certificate_number')->count())->toBe(0)
        ->and(App\Models\GepCertificateSetting::where('term_assignment_id',1)->first()->next_sequence)->toBe(0);
});

it('saves GEP customized columns per user separately from WIS and restores their order',function(){
    $report=app(App\Http\Controllers\GepCustomStudentListController::class);
    $preference=App\Support\CustomStudentListPreference::class;
    $preference::save(1,['student_id','gender']);
    $keys=['father_phone','student_id','full_name_en'];
    $report->savePreference(($this->request)(['selected_columns'=>$keys]));
    expect($report->payload(($this->request)([],'GET'))['filters']['selected_columns'])->toBe($keys)
        ->and($preference::columns(1))->toBe(['student_id','gender']);
    $report->payload(($this->request)(['selected_columns'=>['full_name_kh']],'GET'));
    expect($report->payload(($this->request)([],'GET'))['selected']->pluck('key')->all())->toBe($keys);
    DB::table('users')->insert(['id'=>2,'name'=>'Other GEP User']);$this->user->id=2;
    expect($report->payload(($this->request)([],'GET'))['filters']['selected_columns'])->toBe(App\Support\GepCustomStudentList::DEFAULTS);
    $report->savePreference(($this->request)(['selected_columns'=>['student_id']]));
    expect($report->payload(($this->request)([],'GET'))['filters']['selected_columns'])->toBe(['student_id']);
    $this->user->id=1;
    expect($report->payload(($this->request)([],'GET'))['filters']['selected_columns'])->toBe($keys);
    $report->savePreference(($this->request)(['selected_columns'=>[]]));
    expect($report->payload(($this->request)([],'GET'))['filters']['selected_columns'])->toBe([]);
    foreach([['unknown'],['student_id','student_id']] as $invalid)expect(fn()=>$report->savePreference(($this->request)(['selected_columns'=>$invalid])))->toThrow(ValidationException::class);
    ($this->campusUser)(['gep-reports.customize-student-list.view']);
    expect(fn()=>$report->savePreference(($this->request)(['selected_columns'=>['student_id']])))->toThrow(HttpException::class);
    expect($preference::columns(1,'gep-custom-student-list'))->toBe([]);
});

it('expands all GEP student terms in descending year and configured term order within campus access',function(){
    $this->controller->save(($this->request)($this->payload));$first=GepEnrollment::first();
    DB::table('tb_gep_term')->insert([['id'=>2,'term_name'=>'Term 3'],['id'=>3,'term_name'=>'Term 1']]);
    DB::table('tb_gep_term_assignment')->where('id',2)->update(['term_id'=>2,'sort_order'=>3]);
    DB::table('tb_gep_academic_year')->insert(['id'=>2,'academic_year'=>'2027']);
    DB::table('tb_gep_term_assignment')->insert(['id'=>3,'academic_year_id'=>2,'term_id'=>3,'sort_order'=>1,'lifecycle_status'=>'pending']);
    $clone=function(array $data)use($first){$record=$first->replicate();$record->forceFill(['active_slot'=>null,...$data]);$record->save();return $record;};
    $term3=$clone(['term_assignment_id'=>2,'enrolled_on'=>'2026-01-01']);
    $nextYear=$clone(['term_assignment_id'=>3,'enrolled_on'=>'2025-01-01']);
    $otherCampus=$clone(['campus_id'=>2,'term_assignment_id'=>3]);
    $deleted=$clone(['term_assignment_id'=>3]);$deleted->delete();
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2]));
    $data=$this->controller->studentEnrollments(($this->request)([],'GET'),$first)->getData(true)['data'];
    expect(array_column($data,'id'))->toBe([$otherCampus->id,$nextYear->id,$term3->id,$first->id])
        ->and($data[1])->toMatchArray(['academic_year'=>'2027','term'=>'Term 1','campus'=>'BKK','level'=>'Level 1','class'=>'A']);
    ($this->campusUser)();
    $scoped=$this->controller->studentEnrollments(($this->request)([],'GET'),$first)->getData(true)['data'];
    expect(array_column($scoped,'id'))->toBe([$nextYear->id,$term3->id,$first->id]);
    expect(fn()=>$this->controller->studentEnrollments(($this->request)([],'GET'),$otherCampus))->toThrow(HttpException::class);
    ($this->campusUser)(['gep-students.enrollment.view']);
    expect(fn()=>$this->controller->studentEnrollments(($this->request)([],'GET'),$first))->toThrow(HttpException::class);
});

it('downloads full resolution GEP student photos as JPG with campus permissions',function($format){
    Storage::fake('public');$this->controller->save(($this->request)($this->payload));
    $record=GepEnrollment::first();$image=imagecreatetruecolor(900,1200);imagefill($image,0,0,imagecolorallocate($image,30,100,200));
    ob_start();if($format==='jpg')imagejpeg($image,null,98);else imagepng($image);$bytes=ob_get_clean();imagedestroy($image);
    $path='gep_student_photos/original.'.$format;Storage::disk('public')->put($path,$bytes);$record->gepStudent->update(['photo_path'=>$path]);
    $response=$this->controller->downloadPhoto(($this->request)([],'GET'),$record->fresh());$download=$response->getContent();
    expect($response->headers->get('Content-Type'))->toBe('image/jpeg')
        ->and($response->headers->get('Content-Disposition'))->toContain('attachment; filename=','.jpg"')
        ->and(array_slice(getimagesizefromstring($download),0,3))->toBe([900,1200,IMAGETYPE_JPEG]);
    if($format==='jpg')expect($download)->toBe($bytes);
    expect(Storage::disk('public')->get($path))->toBe($bytes);
    $attendance=app(App\Http\Controllers\GepAttendanceController::class);
    ($this->campusUser)(['gep-students.enrollment.view']);
    $attendancePhoto=$attendance->downloadPhoto(($this->request)([],'GET'),$record->fresh());
    expect($attendancePhoto->headers->get('Content-Type'))->toBe('image/jpeg')
        ->and(array_slice(getimagesizefromstring($attendancePhoto->getContent()),0,3))->toBe([900,1200,IMAGETYPE_JPEG]);
    ($this->campusUser)(['gep-attendance.view']);
    expect(fn()=>$attendance->downloadPhoto(($this->request)([],'GET'),$record))->toThrow(HttpException::class);
    ($this->campusUser)();$record->campus_id=2;
    expect(fn()=>$attendance->downloadPhoto(($this->request)([],'GET'),$record))->toThrow(HttpException::class);
    expect(fn()=>$this->controller->downloadPhoto(($this->request)([],'GET'),$record))->toThrow(HttpException::class);
    $record->campus_id=1;Storage::disk('public')->delete($path);
    expect(fn()=>$this->controller->downloadPhoto(($this->request)([],'GET'),$record))->toThrow(HttpException::class);
})->with(['jpg','png']);

it('customizes GEP columns in order with family values, sorting, Excel and campus restrictions',function(){
    $this->withoutVite();
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>2]));
    $student=GepEnrollment::first()->gepStudent;
    $student->update(['profile'=>[...$student->profile,'family_number'=>'GEP-F1','home_phone'=>'0012345']]);
    App\Models\GepFamily::updateOrCreate(['family_number'=>'GEP-F1'],['parent_information'=>['father'=>['name_en'=>'CURRENT FATHER','phone'=>'=1+1']]]);
    $logo=Mockery::mock(App\Support\GepReportBranding::class);$logo->shouldReceive('logo')->andReturn(null);app()->instance(App\Support\GepReportBranding::class,$logo);
    $report=app(App\Http\Controllers\GepCustomStudentListController::class);
    $scope=['term_assignment_id'=>1,'selected_columns'=>['father_phone','home_phone','student_id','father_name_en','full_name_en'],'sort_by'=>'full_name_en','sort_dir'=>'desc'];
    $data=$report->payload(($this->request)($scope,'GET'));
    expect($data['selected']->pluck('key')->all())->toBe($scope['selected_columns'])->and($data['total'])->toBe(2);
    expect($data['records']->items()[0]['full_name_en'])->toBe('OTHER CAMPUS STUDENT');
    expect($data['records']->items()[1]['father_name_en'])->toBe('CURRENT FATHER')->and($data['records']->items()[1]['home_phone'])->toBe('0012345');
    expect($report->index(($this->request)($scope,'GET'))->getContent())->toContain('Selected Column Order','CURRENT FATHER','data-custom-sort','Excel');
    expect($report->payload(($this->request)(['term_assignment_id'=>1,'columns_submitted'=>1],'GET'))['selected'])->toHaveCount(0);
    expect($report->payload(($this->request)([],'GET'))['ready'])->toBeFalse();
    $stale=$report->payload(($this->request)([...$scope,'term_assignment_id'=>2,'campus_id'=>1,'level_class'=>'1:1','group_id'=>1],'GET'));
    expect($stale['campuses'])->toHaveCount(0)->and($stale['filters'])->not->toHaveKey('campus_id');
    $path=tempnam(sys_get_temp_dir(),'gep-custom-');file_put_contents($path,$report->download(($this->request)($scope,'GET'))->getContent());
    try{$zip=new ZipArchive;expect($zip->open($path))->toBeTrue();$xml=$zip->getFromName('xl/worksheets/sheet1.xml');$zip->close();
        expect($xml)->toContain('Father Phone','CURRENT FATHER','0012345','=1+1')->not->toContain('<f>');
        expect(strpos($xml,'Father Phone'))->toBeLessThan(strpos($xml,'Home Phone'));
    }finally{unlink($path);}
    expect(fn()=>$report->download(($this->request)([],'GET')))->toThrow(HttpException::class);
    expect(fn()=>$report->payload(($this->request)([...$scope,'selected_columns'=>['unknown']],'GET')))->toThrow(ValidationException::class);
    ($this->campusUser)();
    expect($report->payload(($this->request)($scope,'GET'))['total'])->toBe(1);
    expect(fn()=>$report->payload(($this->request)([...$scope,'campus_id'=>2],'GET')))->toThrow(HttpException::class);
    ($this->campusUser)(['gep-reports.customize-student-list.view']);
    expect(fn()=>$report->payload(($this->request)($scope,'GET')))->toThrow(HttpException::class);
});

it('tracks payment separately by term with campus permissions, audit history and payment filters',function(){
    $this->controller->save(($this->request)($this->payload));
    $first=GepEnrollment::first();
    expect($first->payment_status)->toBe('unpaid');
    $this->controller->updatePayment(($this->request)(['payment_status'=>'paid'],'PATCH'),$first);
    expect($first->fresh()->payment_status)->toBe('paid')->and($first->fresh()->payment_updated_by)->toBe(1)
        ->and($first->fresh()->payment_updated_at)->not->toBeNull();
    $event=DB::table('tb_gep_enrollment_history')->where('action','payment updated')->first();
    expect(json_decode($event->before_values,true))->toBe(['payment_status'=>'unpaid'])
        ->and(json_decode($event->after_values,true))->toBe(['payment_status'=>'paid']);
    $this->controller->updatePayment(($this->request)(['payment_status'=>'paid'],'PATCH'),$first);
    expect(DB::table('tb_gep_enrollment_history')->where('action','payment updated')->count())->toBe(1);
    $this->controller->save(($this->request)([...$this->payload,'term_assignment_id'=>2,'enrollment_status'=>'pending']));
    expect(GepEnrollment::where('term_assignment_id',2)->first()->payment_status)->toBe('unpaid')
        ->and($first->fresh()->payment_status)->toBe('paid');
    expect($this->controller->fetch(($this->request)(['payment_status'=>'paid'],'GET'))->getData(true)['records']['total'])->toBe(1);
    $this->controller->updatePayment(($this->request)(['payment_status'=>'not_recorded'],'PATCH'),$first);
    expect($this->controller->fetch(($this->request)(['payment_status'=>'not_recorded'],'GET'))->getData(true)['records']['total'])->toBe(1);
    expect(fn()=>$this->controller->updatePayment(($this->request)(['payment_status'=>'invalid'],'PATCH'),$first))->toThrow(ValidationException::class);
    ($this->campusUser)(['gep-students.enrollment.payment']);
    expect(fn()=>$this->controller->updatePayment(($this->request)(['payment_status'=>'paid'],'PATCH'),$first))->toThrow(HttpException::class);
    expect(fn()=>$this->controller->save(($this->request)([...$this->payload,'payment_status'=>'paid']),$first))->toThrow(HttpException::class);
    // Editing other fields must preserve an unconfirmed legacy payment status.
    $this->controller->save(($this->request)([...$this->payload,'notes'=>'Confirmed class']),$first);
    expect($first->fresh()->payment_status)->toBeNull();
    ($this->campusUser)();
    $first->update(['enrollment_status'=>'completed']);
    DB::table('tb_gep_term_assignment')->where('id',1)->update(['lifecycle_status'=>'finished']);
    $this->controller->updatePayment(($this->request)(['payment_status'=>'paid'],'PATCH'),$first);
    expect($first->fresh()->payment_status)->toBe('paid')->and($first->fresh()->enrollment_status)->toBe('completed');
    $first->update(['campus_id'=>2]);
    expect(fn()=>$this->controller->updatePayment(($this->request)(['payment_status'=>'unpaid'],'PATCH'),$first))->toThrow(HttpException::class);
    expect(DB::table('access_permissions')->where('code','gep-students.enrollment.payment')->exists())->toBeTrue();
});

it('reports GEP detail statistics for one or all permitted campuses with approved withdrawal history',function(){
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>2]));
    $enrollment=GepEnrollment::first();
    $this->controller->updatePayment(($this->request)(['payment_status'=>'paid'],'PATCH'),$enrollment);
    $snapshot=[...$enrollment->getAttributes(),'withdrawn_on'=>'2026-11-26'];
    DB::table('tb_gep_enrollment_history')->insert(['enrollment_id'=>$enrollment->id,'action'=>'withdrawn','after_values'=>json_encode($snapshot)]);
    // The current enrollment remains active: re-entry must not erase the earlier dropout.
    $logo=Mockery::mock(App\Support\GepReportBranding::class);$logo->shouldReceive('logo')->andReturn(null);app()->instance(App\Support\GepReportBranding::class,$logo);
    $report=app(App\Http\Controllers\GepStudentStatisticsDetailController::class);
    $scope=['term_assignment_id'=>1,'month'=>'2026-11'];
    $all=$report->payload(($this->request)($scope,'GET'));
    expect($all['grand']['total'])->toBe(2)->and($all['grand']['female'])->toBe(1)
        ->and($all['grand']['monthly'])->toBe(1)->and($all['campusRows'])->toHaveCount(2)
        ->and($all['grand']['paid'])->toBe(1)->and($all['grand']['unpaid'])->toBe(1);
    expect($report->payload(($this->request)([...$scope,'campus_id'=>2],'GET'))['grand']['total'])->toBe(1);
    $nextTerm=$enrollment->replicate();$nextTerm->term_assignment_id=2;$nextTerm->enrollment_status='pending';$nextTerm->save();
    $next=$report->payload(($this->request)([...$scope,'term_assignment_id'=>2,'campus_id'=>2],'GET'));
    expect($next['campuses']->pluck('id')->all())->toBe([1])->and($next['filters'])->not->toHaveKey('campus_id');
    expect($all['campuses']->pluck('id')->all())->toBe([1,2]);
    $html=$report->download(($this->request)($scope,'GET'),'print')->getContent();
    expect($html)->toContain('Student Statistics for November 2026','S. Total','BKK','STD','Close');
    $pdf=$report->download(($this->request)($scope,'GET'),'pdf')->getContent();
    expect($pdf)->toStartWith('%PDF-');
    expect(preg_match_all('/\/Type\s*\/Page\b/',$pdf))->toBe(1);
    if(getenv('GEP_STATISTICS_QA')){file_put_contents(storage_path('app/private/gep-statistics-detail-qa.pdf'),$pdf);file_put_contents(storage_path('app/private/gep-statistics-detail-qa.html'),$html);}
    ($this->campusUser)();
    $restricted=$report->payload(($this->request)($scope,'GET'));
    expect($restricted['campusRows'])->toHaveCount(1)->and($restricted['grand']['total'])->toBe(1);
    expect(fn()=>$report->payload(($this->request)([...$scope,'campus_id'=>2],'GET')))->toThrow(HttpException::class);
    ($this->campusUser)(['gep-reports.student-statistics-detail.view']);
    expect(fn()=>$report->payload(($this->request)($scope,'GET')))->toThrow(HttpException::class);
});

it('includes report dates and campus signatories in statistics outputs',function(){
    Schema::table('tb_school_info',fn(Blueprint $table)=>$table->integer('address_province_id')->nullable());
    DB::table('tb_province')->where('id',1)->update(['province_name_en'=>'Phnom Penh']);
    DB::table('tb_province')->insert(['id'=>2,'country_id'=>1,'province_name_en'=>'Preah Sihanouk']);
    DB::table('tb_school_info')->where('id',1)->update(['address_province_id'=>1]);
    DB::table('tb_school_info')->where('id',2)->update(['address_province_id'=>2]);
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>2]));
    foreach([1=>'BKK',2=>'STD'] as $campus=>$name)\App\Models\GepReportSignatory::create([
        'campus_id'=>$campus,'prepared_by_staff_id'=>1,'approved_by_staff_id'=>2,
        'prepared_by_name'=>$name.' Preparer','prepared_by_position'=>$name.' Registrar',
        'approved_by_name'=>$name.' Approver','approved_by_position'=>$name.' Director',
    ]);
    app()->instance(App\Support\GepReportBranding::class,Mockery::mock(App\Support\GepReportBranding::class)->shouldReceive('logo')->andReturn(null)->getMock());
    $report=app(App\Http\Controllers\GepStudentStatisticsDetailController::class);
    $scope=['term_assignment_id'=>1,'month'=>'2026-11','report_date'=>'2026-12-08','campus_id'=>1];
    $data=$report->payload(($this->request)($scope,'GET'));
    expect($data['reportDate'])->toBe('08-Dec-2026')->and($data['signatories']->keys()->all())->toBe([1]);
    $this->withoutVite();app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/help-views'));
    $preview=view('gep.student-statistics-detail',$data)->render();
    expect($preview)->toContain('name="report_date"','data-premium-date-today','report_date=2026-12-08','Prepared By','Approved By','BKK Preparer','BKK Approver')->not->toContain('STD Preparer');
    expect(strpos($preview,'id="statistics-month"'))->toBeLessThan(strpos($preview,'id="statistics-report-date"'));
    foreach(['print','pdf'] as $format){
        $html=$format==='print'?$report->download(($this->request)($scope,'GET'),'print')->getContent():view('gep.student-statistics-detail-pdf',$data)->render();
        expect($html)->toContain('Phnom Penh, December 08, 2026.','Prepared By','Approved By','BKK Preparer','BKK Approver','BKK Registrar','BKK Director')->not->toContain('STD Preparer');
    }
    foreach(['xlsx','xlsx-cen','xlsx-campus'] as $format){
        $bytes=$report->download(($this->request)($scope,'GET'),$format)->getContent();
        $path=tempnam(sys_get_temp_dir(),'gep-signatures-');file_put_contents($path,$bytes);$zip=new ZipArchive;
        try{
            expect($zip->open($path))->toBeTrue();$xml=$zip->getFromName('xl/worksheets/sheet1.xml');
            expect(simplexml_load_string($xml))->not->toBeFalse();
            expect($xml)->toContain('Phnom Penh, December 08, 2026.','Prepared By','Approved By','BKK Preparer','BKK Approver','BKK Registrar','BKK Director','<f>SUM(')->not->toContain('STD Preparer');
            if(getenv('GEP_STATISTICS_QA'))file_put_contents(storage_path('app/private/gep-statistics-signatories-'.$format.'.xlsx'),$bytes);
        }finally{$zip->close();unlink($path);}
    }
    $all=$report->payload(($this->request)(array_diff_key($scope,['campus_id'=>true]),'GET'));
    expect(view('gep.student-statistics-detail-print',$all)->render())->toContain('BKK Preparer','STD Preparer','BKK Approver','STD Approver','Phnom Penh, December 08, 2026.','Preah Sihanouk Ville, December 08, 2026.');
    $default=$report->payload(($this->request)(array_diff_key($scope,['report_date'=>true]),'GET'));
    expect($default['filters']['report_date'])->toBe(now('Asia/Phnom_Penh')->toDateString());
    expect(fn()=>$report->payload(($this->request)([...$scope,'report_date'=>'2026-02-30'],'GET')))->toThrow(ValidationException::class);
    expect($report->payload(($this->request)([...$scope,'report_date'=>'2027-01-01'],'GET'))['grand'])->toBe($data['grand']);
    ($this->campusUser)();
    expect($report->payload(($this->request)(array_diff_key($scope,['campus_id'=>true]),'GET'))['signatories']->keys()->all())->toBe([1]);
    if(getenv('GEP_STATISTICS_QA')){
        file_put_contents(storage_path('app/private/gep-statistics-signatories.pdf'),$report->download(($this->request)($scope,'GET'),'pdf')->getContent());
        file_put_contents(storage_path('app/private/gep-statistics-signatories.html'),$preview);
    }
});

it('counts undated withdrawn enrollments and prefers corrected dates over undated history',function(){
    $this->controller->save(($this->request)($this->payload));
    $record=GepEnrollment::first();$record->update(['enrollment_status'=>'withdrawn']);
    DB::table('tb_gep_enrollment_history')->insert(['enrollment_id'=>$record->id,'action'=>'withdrawn','after_values'=>json_encode($record->getAttributes())]);
    app()->instance(App\Support\GepReportBranding::class,Mockery::mock(App\Support\GepReportBranding::class)->shouldReceive('logo')->andReturn(null)->getMock());
    $controller=app(App\Http\Controllers\GepStudentStatisticsDetailController::class);$scope=['term_assignment_id'=>1,'month'=>'2026-11'];
    $data=$controller->payload(($this->request)($scope,'GET'));
    expect($data['grand']['cumulative'])->toBe(1)->and($data['grand']['monthly'])->toBe(0)->and($data['undatedWithdrawals'])->toBe(1);
    expect($controller->download(($this->request)($scope,'GET'),'print')->getContent())->toContain('have no Withdrawn Date');
    $record->update(['withdrawn_on'=>'2026-11-27']);
    $data=$controller->payload(($this->request)($scope,'GET'));
    expect($data['grand']['cumulative'])->toBe(1)->and($data['grand']['monthly'])->toBe(1)->and($data['undatedWithdrawals'])->toBe(0);
});

it('exports CEN statistics with template styled campus rosters and formula totals',function(){
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>2]));
    $first=GepEnrollment::first();
    $first->gepStudent->update(['profile'=>[...$first->gepStudent->profile,'full_name_en'=>'=Literal Student','date_of_birth'=>'2010-01-01']]);
    DB::table('tb_gep_student')->where('id',$first->gep_student_id)->update(['student_identifier'=>'000123']);
    $snapshot=[...$first->getAttributes(),'withdrawn_on'=>'2026-11-26'];
    DB::table('tb_gep_enrollment_history')->insert(['enrollment_id'=>$first->id,'action'=>'withdrawn','after_values'=>json_encode($snapshot)]);
    $logo=Mockery::mock(App\Support\GepReportBranding::class);$logo->shouldReceive('logo')->andReturn(null);app()->instance(App\Support\GepReportBranding::class,$logo);
    $report=app(App\Http\Controllers\GepStudentStatisticsDetailController::class);$scope=['term_assignment_id'=>1,'month'=>'2026-11'];
    $check=function($bytes,$names){
        $path=tempnam(sys_get_temp_dir(),'gep-cen-test-');file_put_contents($path,$bytes);$zip=new ZipArchive;
        try{
            expect($zip->open($path))->toBeTrue();
            for($i=0;$i<$zip->numFiles;$i++)if(str_ends_with($zip->getNameIndex($i),'.xml')){
                $part=new DOMDocument;expect($part->loadXML($zip->getFromIndex($i)))->toBeTrue();
                $compatibility=new DOMXPath($part);
                $compatibility->registerNamespace('mc','http://schemas.openxmlformats.org/markup-compatibility/2006');
                foreach($compatibility->query('//*[@mc:Ignorable]') as $node){
                    foreach(preg_split('/\s+/',trim($node->getAttributeNS('http://schemas.openxmlformats.org/markup-compatibility/2006','Ignorable'))) as $prefix){
                        expect($node->lookupNamespaceURI($prefix),$zip->getNameIndex($i).' declares ignorable prefix '.$prefix)->not->toBeNull();
                    }
                }
            }
            $doc=new DOMDocument;$doc->loadXML($zip->getFromName('xl/workbook.xml'));
            expect(array_map(fn($s)=>$s->getAttribute('name'),iterator_to_array($doc->getElementsByTagName('sheet'))))->toBe($names);
            $sheet=new DOMDocument;$sheet->loadXML($zip->getFromName('xl/worksheets/sheet1.xml'));$xp=new DOMXPath($sheet);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            expect($xp->evaluate('string(//s:c[@r="I11"]/s:f)'))->toBe('SUM(C11,E11,G11)')
                ->and($xp->evaluate('string(//s:c[@r="C12"]/s:f)'))->toBe('SUM(C11:C11)');
            return [$zip->getFromName('xl/worksheets/sheet1.xml'),$zip->getFromName('xl/worksheets/sheet2.xml')];
        }finally{$zip->close();unlink($path);}
    };
    $download=$report->download(($this->request)($scope,'GET'),'xlsx-cen');
    expect($download->headers->get('Content-Disposition'))->toBe('attachment; filename="NOVEMBER_2026_GEP Student_Statistics.xlsx"');
    $bytes=$download->getContent();
    [$statistics,$roster]=$check($bytes,['Statistics','BKK','STD']);
    expect($statistics)->toContain('Student Statistics for November 2026','SUM(C12,C15)','Group M')->not->toContain('2013-2014');
    expect($roster)->toContain('Student Name List (BKK)','=Literal Student','000123','COUNTA(F8:F8)','DATEDIF(D8,TODAY()')->not->toContain('<f>=Literal');
    $data=$report->payload(($this->request)($scope,'GET'),true);
    expect($data['listRecords'])->toHaveCount($data['grand']['total']);
    $withLogo=$data;
    $withLogo['logo']='data:image/png;base64,'.base64_encode(\Illuminate\Http\UploadedFile::fake()->image('gep.png',80,20)->getContent());
    $logoBytes=app(App\Support\GepCenStatisticsExport::class)->xlsx($withLogo);
    $logoPath=tempnam(sys_get_temp_dir(),'gep-cen-logo-');file_put_contents($logoPath,$logoBytes);$logoZip=new ZipArchive;
    try{
        expect($logoZip->open($logoPath))->toBeTrue();
        foreach([1,2,3] as $sheet)expect($logoZip->getFromName('xl/worksheets/_rels/sheet'.$sheet.'.xml.rels'))->toContain('drawing'.$sheet.'.xml')
            ->and($logoZip->getFromName('xl/drawings/drawing'.$sheet.'.xml'))->toContain('r:embed="rId1"')
            ->and($logoZip->getFromName('xl/drawings/_rels/drawing'.$sheet.'.xml.rels'))->toContain('../media/image1.png');
    }finally{$logoZip->close();unlink($logoPath);}
    $check($report->download(($this->request)([...$scope,'campus_id'=>1],'GET'),'xlsx-cen')->getContent(),['Statistics','BKK']);
    if(getenv('GEP_CEN_QA'))file_put_contents(storage_path('app/private/gep-cen-qa.xlsx'),$bytes);
    ($this->campusUser)();
    expect($report->payload(($this->request)($scope,'GET'),true)['listRecords']->pluck('campus_id')->unique()->all())->toBe([1]);
    expect(fn()=>$report->download(($this->request)([...$scope,'campus_id'=>2],'GET'),'xlsx-cen'))->toThrow(HttpException::class);
    ($this->campusUser)(['gep-reports.student-statistics-detail.view']);
    expect(fn()=>$report->download(($this->request)($scope,'GET'),'xlsx-cen'))->toThrow(HttpException::class);
});

it('exports campus statistics lists monthly transfers term withdrawals and new students using template formulas',function(){
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>2]));
    $first=GepEnrollment::first();
    $first->gepStudent->update(['profile'=>[...$first->gepStudent->profile,'home_phone'=>'012345678']]);
    DB::table('tb_gep_student')->where('id',$first->gep_student_id)->update(['student_identifier'=>'000123']);
    $before=$first->getAttributes();
    foreach([
        ['withdrawn',[...$before,'withdrawn_on'=>'2026-11-25','withdrawal_reason'=>'Monthly withdrawal']],
        ['withdrawn',[...$before,'withdrawn_on'=>'2026-10-25','withdrawal_reason'=>'Earlier withdrawal']],
        ['withdrawn',[...$before,'withdrawn_on'=>'2026-12-25','withdrawal_reason'=>'Later term withdrawal']],
        ['withdrawn',[...$before,'term_assignment_id'=>2,'withdrawn_on'=>'2026-10-25','withdrawal_reason'=>'Other term withdrawal']],
        ['transferred',[...$before,'campus_id'=>2,'effective_on'=>'2026-11-26','reason'=>'Monthly transfer']],
        ['transferred',[...$before,'campus_id'=>2,'effective_on'=>'2026-12-26','reason'=>'Future transfer']],
    ] as [$action,$after])DB::table('tb_gep_enrollment_history')->insert(['enrollment_id'=>$first->id,'action'=>$action,'before_values'=>json_encode($before),'after_values'=>json_encode($after)]);
    $logo=Mockery::mock(App\Support\GepReportBranding::class);$logo->shouldReceive('logo')->andReturn(null);app()->instance(App\Support\GepReportBranding::class,$logo);
    $report=app(App\Http\Controllers\GepStudentStatisticsDetailController::class);$scope=['term_assignment_id'=>1,'month'=>'2026-11'];
    $check=function($response,$names){
        $path=tempnam(sys_get_temp_dir(),'gep-campus-test-');file_put_contents($path,$response->getContent());$zip=new ZipArchive;
        try{
            expect($zip->open($path))->toBeTrue();
            $workbook=new DOMDocument;$workbook->loadXML($zip->getFromName('xl/workbook.xml'));
            expect(array_map(fn($s)=>$s->getAttribute('name'),iterator_to_array($workbook->getElementsByTagName('sheet'))))->toBe($names);
            $parts=[];
            foreach($names as $index=>$name){
                $xml=$zip->getFromName('xl/worksheets/sheet'.($index+1).'.xml');$doc=new DOMDocument;expect($doc->loadXML($xml))->toBeTrue();
                $xp=new DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');
                $rows=array_map(fn($r)=>(int)$r->getAttribute('r'),iterator_to_array($xp->query('//s:sheetData/s:row')));
                expect($rows)->toBe(array_values(array_unique($rows)));$sorted=$rows;sort($sorted);expect($rows)->toBe($sorted);
                $parts[$name]=$xml;
            }
            expect($zip->getFromName('xl/styles.xml'))->not->toContain('Ignorable');
            return $parts;
        }finally{$zip->close();unlink($path);}
    };
    $response=$report->download(($this->request)($scope,'GET'),'xlsx-campus');
    $parts=$check($response,['Statistics','Student List BKK','Transfer Drop BKK','New Students BKK','Student List STD','Transfer Drop STD','New Students STD']);
    expect($parts['Statistics'])->toContain('SUM(D7,F7,H7)','SUM(D7:D7)','SUM(D8,D11)','Paid','Unpaid');
    expect($parts['Student List BKK'])->toContain('000123','COUNTA(E7:E7)')->not->toContain('OTHER CAMPUS STUDENT');
    expect($parts['Transfer Drop BKK'])->toContain('Monthly transfer','Monthly withdrawal','Earlier withdrawal','Later term withdrawal','012345678','COUNT(A11:A13)','COUNT(M11:M13)','Drop Out List (Selected Term)')->not->toContain('Future transfer','Other term withdrawal');
    expect($parts['Transfer Drop STD'])->toContain('<f>COUNT(M11:M11)</f><v>0</v>');
    expect($parts['New Students BKK'])->toContain('000123','COUNTA(D10:D10)','GEP New Enrolment');
    if(getenv('GEP_CAMPUS_QA'))file_put_contents(storage_path('app/private/gep-campus-qa.xlsx'),$response->getContent());
    $single=$report->download(($this->request)([...$scope,'campus_id'=>1],'GET'),'xlsx-campus');
    expect($single->headers->get('Content-Disposition'))->toBe('attachment; filename="BKK_2026-Term 1_Statistics_List_Report.xlsx"');
    $check($single,['Statistics','Student List BKK','Transfer Drop BKK','New Students BKK']);
    ($this->campusUser)();
    $check($report->download(($this->request)($scope,'GET'),'xlsx-campus'),['Statistics','Student List BKK','Transfer Drop BKK','New Students BKK']);
    expect(fn()=>$report->download(($this->request)([...$scope,'campus_id'=>2],'GET'),'xlsx-campus'))->toThrow(HttpException::class);
    // An outgoing transfer must remain available after the final student leaves a campus.
    $first->update(['campus_id'=>2]);
    DB::table('tb_gep_enrollment_history')->where('action','withdrawn')->delete();
    $empty=$check($report->download(($this->request)($scope,'GET'),'xlsx-campus'),['Statistics','Student List BKK','Transfer Drop BKK','New Students BKK']);
    expect($empty['Statistics'])->toContain('SUM(0)')->and($empty['Transfer Drop BKK'])->toContain('Monthly transfer')
        ->and($empty['Student List BKK'])->toContain('No students')->not->toContain('OTHER CAMPUS STUDENT');
    ($this->campusUser)(['gep-reports.student-statistics-detail.view']);
    expect(fn()=>$report->download(($this->request)($scope,'GET'),'xlsx-campus'))->toThrow(HttpException::class);
});

it('summarizes GEP campuses by configured level order with distinct and new counts and exports',function(){
    $this->withoutVite();
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>2]));
    $first=GepEnrollment::first();$second=GepEnrollment::orderByDesc('id')->first();
    DB::table('tb_gep_level')->where('id',1)->update(['sort_order'=>20]);
    DB::table('tb_gep_level')->where('id',1)->update(['short_name'=>'L1']);
    DB::table('tb_gep_level')->insert([['id'=>2,'level_name'=>'YL2','sort_order'=>1,'status'=>1],['id'=>3,'level_name'=>'Hidden Level','sort_order'=>0,'status'=>0]]);
    $second->update(['level_id'=>2,'student_type'=>'old']);
    $duplicate=$first->replicate();$duplicate->active_slot=null;$duplicate->save();
    $withdrawn=$first->replicate();$withdrawn->active_slot=null;$withdrawn->enrollment_status='withdrawn';$withdrawn->save();
    $pending=$first->replicate();$pending->active_slot=null;$pending->enrollment_status='pending';$pending->save();
    $logo=Mockery::mock(App\Support\GepReportBranding::class);$logo->shouldReceive('logo')->andReturn(null);app()->instance(App\Support\GepReportBranding::class,$logo);
    $report=app(App\Http\Controllers\GepStudentStatisticsSummaryController::class);$scope=['term_assignment_id'=>1];
    $data=$report->payload(($this->request)($scope,'GET'));
    $dashboard=app(App\Services\GepDashboard::class)->data(($this->request)($scope,'GET'));
    expect($dashboard['statistics'])->toBe($data['statistics']);
    expect($data['statistics']['columns'])->toBe(['YL2','L1'])
        ->and($data['statistics']['columnTotals'])->toBe([1,1])->and($data['statistics']['columnNewTotals'])->toBe([0,1])
        ->and($data['statistics']['grandTotal'])->toBe(2)->and($data['statistics']['grandNewTotal'])->toBe(1);
    expect($report->payload(($this->request)([...$scope,'campus_id'=>2],'GET'))['statistics']['grandTotal'])->toBe(1);
    expect($report->index(($this->request)($scope,'GET'))->getContent())->toContain('data-gep-statistics-filters','REPORT PREVIEW','New:');
    expect($report->download(($this->request)($scope,'GET'),'print')->getContent())->toContain('size:A4 landscape','Close','Grand Total');
    $pdf=$report->download(($this->request)($scope,'GET'),'pdf')->getContent();
    expect($pdf)->toStartWith('%PDF-');expect(preg_match_all('/\/Type\s*\/Page\b/',$pdf))->toBe(1);
    $path=tempnam(sys_get_temp_dir(),'gep-summary-test-');file_put_contents($path,$report->download(($this->request)($scope,'GET'),'xlsx')->getContent());
    try{$zip=new ZipArchive;expect($zip->open($path))->toBeTrue();$xml=$zip->getFromName('xl/worksheets/sheet1.xml');$zip->close();expect($xml)->toContain('YL2','L1','Grand Total','New: 1')->not->toContain('Level 1');}finally{unlink($path);}
    if(getenv('GEP_STATISTICS_QA'))file_put_contents(storage_path('app/private/gep-statistics-summary-qa.pdf'),$pdf);
    ($this->campusUser)();$restricted=$report->payload(($this->request)($scope,'GET'));
    expect($restricted['statistics']['rows'])->toHaveCount(1)->and($restricted['statistics']['grandTotal'])->toBe(1);
    expect(fn()=>$report->payload(($this->request)([...$scope,'campus_id'=>2],'GET')))->toThrow(HttpException::class);
    ($this->campusUser)(['gep-reports.student-statistics.view']);
    expect(fn()=>$report->payload(($this->request)($scope,'GET')))->toThrow(HttpException::class);
});

it('prints GEP photo sizes with missing photos omitted and campus access enforced',function(){
    $this->withoutVite();Storage::fake('public');
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>1]));
    $student=GepEnrollment::first()->gepStudent;
    $image=Illuminate\Http\UploadedFile::fake()->image('photo.jpg',600,800);
    Storage::disk('public')->put('gep_student_photos/report.jpg',file_get_contents($image->getRealPath()));
    $student->update(['photo_path'=>'gep_student_photos/report.jpg']);
    $report=app(App\Http\Controllers\GepStudentPhotoReportController::class);
    $scope=['term_assignment_id'=>1,'campus_id'=>1];
    $empty=$report->payload(($this->request)([],'GET'));expect($empty['hasDataFilter'])->toBeFalse();
    $data=$report->payload(($this->request)($scope,'GET'));expect($data['photoMissingCount'])->toBe(1)->and($data['photoPages'])->toHaveCount(1);
    expect($data['photoPages'][0])->toHaveCount(1);
    $html=$report->index(($this->request)($scope,'GET'))->getContent();expect($html)->toContain('Photo 4×6 cm','Photo 3×4 cm','No photo','data-gep-photo-filters');
    foreach(['4x6','3x4'] as $size){
        $input=[...$scope,'photo_size'=>$size];
        expect($report->download(($this->request)($input,'GET'),'print')->getContent())->toContain('student-photo-size-'.$size);
        $pdf=$report->download(($this->request)($input,'GET'),'pdf')->getContent();expect($pdf)->toStartWith('%PDF-');
        expect(preg_match_all('/\/Type\s*\/Page\b/',$pdf))->toBe(1);
        if(getenv('GEP_PHOTO_QA'))file_put_contents(storage_path('app/private/gep-photo-'.$size.'-qa.pdf'),$pdf);
    }
    // Outside-storage paths must never be exposed or exported.
    $student->update(['photo_path'=>'../private/secret.jpg']);
    expect($report->payload(($this->request)($scope,'GET'))['photoMissingCount'])->toBe(2);
    ($this->campusUser)();expect(fn()=>$report->payload(($this->request)([...$scope,'campus_id'=>2],'GET')))->toThrow(HttpException::class);
    ($this->campusUser)(['gep-reports.student-photos.view']);expect(fn()=>$report->payload(($this->request)($scope,'GET')))->toThrow(HttpException::class);
});

it('cascades GEP photo campuses classes and student options',function(){
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>1]));
    $first=GepEnrollment::first();$second=GepEnrollment::orderByDesc('id')->first();
    $class=$first->schoolClass->replicate();$class->timestamps=false;$class->class_name='B';$class->save();
    $second->update(['class_id'=>$class->id]);
    $next=$first->replicate();$next->term_assignment_id=2;$next->campus_id=2;$next->save();
    $report=app(App\Http\Controllers\GepStudentPhotoReportController::class);
    expect($report->payload(($this->request)([],'GET'))['campuses'])->toHaveCount(0);
    $term=$report->payload(($this->request)(['term_assignment_id'=>1],'GET'));
    expect($term['campuses']->pluck('id')->all())->toBe([1])->and($term['classes'])->toHaveCount(0);
    $scope=['term_assignment_id'=>1,'campus_id'=>1];
    $campus=$report->payload(($this->request)($scope,'GET'));expect($campus['classes'])->toHaveCount(2)->and($campus['students'])->toHaveCount(2);
    $selected=$report->payload(($this->request)([...$scope,'level_class'=>$first->level_id.':'.$class->id,'student_id'=>$first->gep_student_id],'GET'));
    expect($selected['students']->pluck('id')->all())->toBe([$second->gep_student_id])->and($selected['filters'])->not->toHaveKey('student_id');
    $changed=$report->payload(($this->request)([...$scope,'term_assignment_id'=>2],'GET'));
    expect($changed['campuses']->pluck('id')->all())->toBe([2])->and($changed['filters'])->not->toHaveKey('campus_id');
    expect($changed['classes'])->toHaveCount(0)->and($changed['students'])->toHaveCount(0);
});

function gepAttendanceFixture($test): array
{
    $test->travelTo(\Carbon\Carbon::parse('2026-11-30 10:00:00','Asia/Phnom_Penh'));
    $test->controller->save(($test->request)($test->payload));$row=GepEnrollment::firstOrFail();
    return ['term_assignment_id'=>1,'campus_id'=>1,'level_id'=>1,'class_id'=>1,'class_type_id'=>1,'group_id'=>1,'date'=>'2026-11-30',
        'marks'=>[['enrollment_id'=>$row->id,'version'=>0,'status'=>'T','missed_sessions'=>1,'remarks'=>'Late for the first session']]];
}

it('scopes the GEP student list to report campuses and cascades placement filters',function(){
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>2]));
    $report=app(App\Http\Controllers\GepStudentListReportController::class);
    ($this->campusUser)();
    $waiting=$report->payload(($this->request)(['term_assignment_id'=>1],'GET'));
    expect($waiting['total'])->toBe(0);
    $data=$report->payload(($this->request)(['term_assignment_id'=>1,'campus_id'=>1],'GET'));
    expect($data['total'])->toBe(1)->and($data['options']['campus_id']->pluck('id')->all())->toBe([1])
        ->and($data['options']['students']->count())->toBe(1)->and($data['male']+$data['female'])->toBe(1);
    expect(fn()=>$report->payload(($this->request)(['campus_id'=>2],'GET')))->toThrow(HttpException::class);
    expect(fn()=>$report->download(($this->request)(['student_id'=>GepStudent::where('student_id',2)->value('id')],'GET'),'xlsx'))->toThrow(HttpException::class);
    ($this->campusUser)(['gep-reports.student-list.view']);
    expect(fn()=>$report->payload(($this->request)([],'GET')))->toThrow(HttpException::class);
});

it('prepares GEP blank monthly attendance lists with separate class registers and WIS exports',function(){
    $this->withoutVite();
    $this->controller->save(($this->request)($this->payload));
    $first=GepEnrollment::first();
    $profile=$first->gepStudent;$profile->update(['profile'=>[...$profile->profile,'full_name_en'=>'=Literal GEP Student','full_name_kh'=>'សិស្ស','gender'=>'F']]);
    DB::table('tb_gep_group')->insert(['id'=>2,'session_name'=>'Evening','group_code'=>'E']);
    DB::table('tb_gep_class')->insert(['id'=>2,'class_name'=>'B','sort_order'=>2]);
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'group_id'=>2]));
    $this->controller->save(($this->request)([...$this->payload,'source'=>'new','full_name_en'=>'CLASS B STUDENT','student_id'=>null,'class_id'=>2]));
    $this->controller->save(($this->request)([...$this->payload,'source'=>'new','full_name_en'=>'WITHDRAWN STUDENT','student_id'=>null]));
    GepEnrollment::latest('id')->first()->update(['enrollment_status'=>'withdrawn']);
    $logo='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';
    $branding=Mockery::mock(App\Support\GepReportBranding::class);$branding->shouldReceive('logo')->andReturn($logo);app()->instance(App\Support\GepReportBranding::class,$branding);
    $report=app(App\Http\Controllers\GepAttendanceListReportController::class);
    $scope=['term_assignment_id'=>1,'campus_id'=>1,'month'=>'2028-02','report_date'=>'2028-02-01'];
    $data=$report->payload(($this->request)($scope,'GET'));
    expect($data['attendanceEnrollments'])->toHaveCount(3)->and($data['total'])->toBe(3);
    $preview=view('gep._student-list-report-content',$data+['errors'=>new \Illuminate\Support\ViewErrorBag])->render();
    expect($preview)->toContain('REPORT PREVIEW','name="month"','Class Attendance List','Level 1 - A','E+U','2026 / Term 1')->not->toContain('WITHDRAWN STUDENT');
    expect($preview)->toContain('data-premium-date-picker','data-premium-date-today','data-premium-date-input','name="report_date" value="2028-02-01"');
    $print=$report->download(($this->request)($scope,'GET'),'print')->getContent();
    expect($print)->toContain($logo,'GEP Report Logo','data-report-action="close"','size:A4 landscape','February','29','Full-Time / E','CLASS B STUDENT','Teacher :','Room :','Session :')->not->toContain('Subject :');
    expect(substr_count($print,'attendance-print-layout"'))->toBe(3);
    $single=$report->payload(($this->request)([...$scope,'class_ids'=>[2]],'GET'));
    expect($single['total'])->toBe(1);
    $bytes=$report->download(($this->request)($scope,'GET'),'xlsx')->getContent();
    $path=tempnam(sys_get_temp_dir(),'gep-attendance-test-');file_put_contents($path,$bytes);
    try{
        $zip=new ZipArchive;expect($zip->open($path))->toBeTrue();
        $book=new DOMDocument;$book->loadXML($zip->getFromName('xl/workbook.xml'));
        expect($book->getElementsByTagName('sheet')->length)->toBe(3);
        $xml=implode('',array_map(fn($i)=>$zip->getFromName('xl/worksheets/sheet'.$i.'.xml'),range(1,3)));
        expect($xml)->toContain('Class Attendance List Level','2026 / Term 1','=Literal GEP Student','E+U','orientation="landscape"','Teacher :','Room :','Session :','B8:O8')->not->toContain('<f>','WITHDRAWN STUDENT','Subject :');
        expect($zip->getFromName('xl/media/report-logo.png'))->toBe(base64_decode(explode(',',$logo)[1]));
    }finally{$zip->close();unlink($path);}
    $pdf=$report->download(($this->request)($scope,'GET'),'pdf')->getContent();
    expect($pdf)->toStartWith('%PDF-');
    if(getenv('GEP_ATTENDANCE_LIST_QA')){
        file_put_contents(storage_path('app/private/gep-attendance-list-qa.pdf'),$pdf);
        file_put_contents(storage_path('app/private/gep-attendance-list-qa.html'),$print);
        file_put_contents(storage_path('app/private/gep-attendance-list-preview-qa.html'),$preview);
    }
    expect(fn()=>$report->download(($this->request)(['term_assignment_id'=>1],'GET'),'xlsx'))->toThrow(HttpException::class);
    expect(fn()=>$report->payload(($this->request)([...$scope,'month'=>'2028-13'],'GET')))->toThrow(ValidationException::class);
    ($this->campusUser)();
    expect(fn()=>$report->payload(($this->request)([...$scope,'campus_id'=>2],'GET')))->toThrow(HttpException::class);
    ($this->campusUser)(['gep-reports.attendance-list.view']);
    expect(fn()=>$report->payload(($this->request)($scope,'GET')))->toThrow(HttpException::class);
});

it('exports all filtered GEP student list rows with the GEP report logo and preview pagination',function(){
    $this->controller->save(($this->request)($this->payload));
    $first=GepEnrollment::first();$base=$first->getAttributes();unset($base['id']);
    foreach(range(1,16) as $i){
        $s=GepStudent::create(['source'=>'new','student_identifier'=>'261970'.str_pad($i,2,'0',STR_PAD_LEFT),'profile'=>['full_name_en'=>'=Literal Student '.$i,'full_name_kh'=>'សិស្ស','gender'=>'F']]);
        GepEnrollment::create([...$base,'gep_student_id'=>$s->id,'enrollment_status'=>$i===16?'withdrawn':'active']);
    }
    $report=app(App\Http\Controllers\GepStudentListReportController::class);
    $first->update(['student_type'=>'old']);
    GepEnrollment::where('id','!=',$first->id)->update(['student_type'=>'new']);
    $scope=['term_assignment_id'=>1,'campus_id'=>$first->campus_id,'page'=>2];$data=$report->payload(($this->request)($scope,'GET'));
    expect($data['total'])->toBe(16)->and($data['records']->count())->toBe(1)->and($data['male']+$data['female'])->toBe(16);
    expect($data['newTotal'])->toBe(15)->and($data['newMale'])->toBe(0)->and($data['newFemale'])->toBe(15);
    $secondClass=$first->schoolClass->replicate();$secondClass->timestamps=false;$secondClass->class_name='B';$secondClass->save();
    $first->update(['class_id'=>$secondClass->id]);
    $classScope=['term_assignment_id'=>1,'campus_id'=>$first->campus_id];
    $singleClass=$report->payload(($this->request)([...$classScope,'class_ids'=>[$secondClass->id]],'GET'));
    expect($singleClass['total'])->toBe(1);
    $multipleClasses=$report->payload(($this->request)([...$classScope,'class_ids'=>[$base['class_id'],$secondClass->id]],'GET'));
    expect($multipleClasses['total'])->toBe(16);
    $secondLevel=$first->level->replicate();$secondLevel->timestamps=false;$secondLevel->level_name='Multi-level report test';$secondLevel->save();
    $first->update(['level_id'=>$secondLevel->id]);
    $singleLevel=$report->payload(($this->request)([...$classScope,'level_ids'=>[$secondLevel->id]],'GET'));
    expect($singleLevel['total'])->toBe(1)->and($singleLevel['options']['class_id']->pluck('id')->all())->toBe([$secondClass->id]);
    $multipleLevels=$report->payload(($this->request)([...$classScope,'level_ids'=>[$base['level_id'],$secondLevel->id]],'GET'));
    expect($multipleLevels['total'])->toBe(16);
    expect($report->payload(($this->request)($classScope,'GET'))['total'])->toBe(16);
    expect(fn()=>$report->payload(($this->request)([...$classScope,'level_ids'=>[999999]],'GET')))->toThrow(HttpException::class);
    $first->update(['level_id'=>$base['level_id']]);
    expect(fn()=>$report->payload(($this->request)([...$classScope,'class_ids'=>[999999]],'GET')))->toThrow(HttpException::class);
    $first->update(['class_id'=>$base['class_id']]);
    expect(fn()=>$report->payload(($this->request)(['enrollment_status'=>'withdrawn','campus_id'=>$first->campus_id],'GET')))->toThrow(\Illuminate\Validation\ValidationException::class);
    $logoData='data:image/png;base64,'.base64_encode(\Illuminate\Http\UploadedFile::fake()->image('gep.png',80,20)->getContent());
    $logo=Mockery::mock(App\Support\GepReportBranding::class);$logo->shouldReceive('logo')->andReturn($logoData);app()->instance(App\Support\GepReportBranding::class,$logo);
    $this->withoutVite();
    $print=$report->download(($this->request)($scope,'GET'),'print')->getContent();
    expect($print)->toContain($logoData,'GEP Report Logo','Student List of','Session:','size:A4 portrait','=Literal Student 15')->not->toContain('=Literal Student 16','Withdrawn');
    expect($print)->toContain('នាមត្រកូល និងនាមខ្លួន','Remarks','align="center">Student ID','align="left">=Literal Student',now('Asia/Bangkok')->format('F d, Y'));
    $xlsx=$report->download(($this->request)($scope,'GET'),'xlsx');$path=tempnam(sys_get_temp_dir(),'gep-list-');file_put_contents($path,$xlsx->getContent());
    try{$zip=new ZipArchive;$zip->open($path);$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');expect($zip->getFromName('xl/media/image1.png'))->not->toBeFalse();$zip->close();expect($sheet)->toContain('=Literal Student 15','GEP Student List')->not->toContain('<f>','=Literal Student 16','Withdrawn');}finally{unlink($path);}
    expect($report->download(($this->request)($scope,'GET'),'pdf')->getContent())->toStartWith('%PDF-');
    $printData=$report->payload(($this->request)($scope,'GET'),true);
    $printData['records']=collect(array_fill(0,30,$printData['records']->first()));
    $pagedPrint=view('gep.student-list-print',$printData+['logo'=>$logoData])->render();
    expect(substr_count($pagedPrint,'<section class="gep-student-print-page">'))->toBe(2);
    expect($pagedPrint)->toContain('align="center">26</td>','align="center">27</td>','align="center">30</td>');
    if(getenv('GEP_STUDENT_PRINT_QA'))file_put_contents(storage_path('app/private/gep-student-list-qa.html'),str_replace('</head>','<style>'.file_get_contents(resource_path('css/pages/gep-attendance-report-print.css')).file_get_contents(resource_path('css/pages/gep-student-list-print.css')).'</style></head>',$pagedPrint));
    $html=view('gep._student-list-report-content',$data+['errors'=>new Illuminate\Support\ViewErrorBag])->render();
    expect($html)->toContain('Student Name / ID','Class Type','REPORT PREVIEW','Enrollment Status','Total Students','New Students');
});

it('records and corrects GEP attendance with optimistic locking and immutable audits without changing WIS',function(){
    $data=gepAttendanceFixture($this);$c=app(App\Http\Controllers\GepAttendanceController::class);
    $wis=DB::table('tb_student_enrollment')->get()->toJson();$profile=GepStudent::first()->toArray();
    $response=$c->save(($this->request)($data));expect($response->getStatusCode())->toBe(200)
        ->and($response->getData(true)['saved'][0]['version'])->toBe(1)->and($response->getData(true)['saved'][0]['can_edit'])->toBeTrue();
    $first=DB::table('tb_gep_attendance')->first();expect($first->status)->toBe('T')->and($first->missed_sessions)->toBe(1);
    expect(fn()=>$c->save(($this->request)($data)))->toThrow(HttpException::class);
    $data['marks'][0]=[...$data['marks'][0],'version'=>1,'status'=>'P','missed_sessions'=>9,'remarks'=>'Corrected'];$c->save(($this->request)($data));
    $saved=DB::table('tb_gep_attendance')->first();expect($saved->status)->toBe('P')->and($saved->missed_sessions)->toBe(0)->and($saved->version)->toBe(2);
    $history=$c->history(($this->request)([],'GET'),$saved->id)->getData(true);
    expect($history['events'])->toHaveCount(2)->and($history['events'][0]['before']['status'])->toBe('T')
        ->and(DB::table('tb_student_enrollment')->get()->toJson())->toBe($wis)->and(GepStudent::first()->toArray())->toBe($profile);
});

it('blocks non school days and holidays but allows Saturday when configured for GEP',function(){
    $data=gepAttendanceFixture($this);$c=app(App\Http\Controllers\GepAttendanceController::class);$data['date']='2026-11-28';
    expect(fn()=>$c->save(($this->request)($data)))->toThrow(ValidationException::class);
    $calendar=['term_assignment_id'=>1,'campus_id'=>1,'version'=>0,'weekdays'=>[1,2,3,4,5,6],'holidays'=>[]];
    $c->calendar(($this->request)($calendar));$c->save(($this->request)($data));
    expect(DB::table('tb_gep_attendance')->count())->toBe(1);
    $calendar['version']=1;$calendar['holidays']=[['date'=>'2026-11-30','name'=>'Public Holiday']];$c->calendar(($this->request)($calendar));
    $data['date']='2026-11-30';expect(fn()=>$c->save(($this->request)($data)))->toThrow(ValidationException::class);
    expect(fn()=>$c->calendar(($this->request)($calendar)))->toThrow(HttpException::class);
    $data['date']='2026-11-29';expect(fn()=>$c->save(($this->request)($data)))->toThrow(ValidationException::class);
    $data['date']='2026-12-01';expect(fn()=>$c->save(($this->request)($data)))->toThrow(ValidationException::class);
    expect(DB::table('tb_gep_attendance_events')->where('action','calendar_updated')->count())->toBe(2);
});

it('requires separate GEP attendance actions and enforces campus and past date boundaries',function(){
    $data=gepAttendanceFixture($this);$c=app(App\Http\Controllers\GepAttendanceController::class);
    ($this->campusUser)(['gep-attendance.create']);expect(fn()=>$c->save(($this->request)($data)))->toThrow(HttpException::class);
    ($this->campusUser)(['gep-attendance.edit']);$past=$data;$past['date']='2026-11-20';expect(fn()=>$c->save(($this->request)($past)))->toThrow(HttpException::class);
    $c->save(($this->request)($data));$data['marks'][0]['version']=1;expect(fn()=>$c->save(($this->request)($data)))->toThrow(HttpException::class);
    $data['campus_id']=2;expect(fn()=>$c->save(($this->request)($data)))->toThrow(HttpException::class);
    ($this->campusUser)(['gep-attendance.settings']);expect(fn()=>$c->calendar(($this->request)(['term_assignment_id'=>1,'campus_id'=>1,'version'=>0,'weekdays'=>[1],'holidays'=>[]])))->toThrow(HttpException::class);
    ($this->campusUser)(['gep-attendance.delete']);expect(fn()=>$c->delete(($this->request)(['version'=>1,'reason'=>'Wrong student']),1))->toThrow(HttpException::class);
    expect(DB::table('tb_gep_attendance')->count())->toBe(1)->and(DB::table('tb_gep_attendance_events')->count())->toBe(1);
});

it('allows create-only GEP staff to add blank attendance within seven days while protecting existing marks and older dates',function(){
    $data=gepAttendanceFixture($this);$controller=app(App\Http\Controllers\GepAttendanceController::class);
    GepEnrollment::first()->update(['enrolled_on'=>'2026-11-01']);
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-01 12:00:00','Asia/Bangkok'));
    ($this->campusUser)(['gep-attendance.edit']);
    foreach(['2026-11-30','2026-11-24'] as $date){
        $data['date']=$date;$data['marks'][0]['version']=0;
        $controller->save(($this->request)($data));
        $data['marks'][0]['version']=1;
        expect(fn()=>$controller->save(($this->request)($data)))->toThrow(HttpException::class);
    }
    $data['date']='2026-11-23';$data['marks'][0]['version']=0;
    expect(fn()=>$controller->save(($this->request)($data)))->toThrow(HttpException::class);
    expect(DB::table('tb_gep_attendance')->count())->toBe(2);
});

it('soft deletes and restores GEP marks while preserving author and deletion reason',function(){
    $data=gepAttendanceFixture($this);$c=app(App\Http\Controllers\GepAttendanceController::class);$c->save(($this->request)($data));
    $c->delete(($this->request)(['version'=>1,'reason'=>'Wrong attendance selected']),1);
    expect(DB::table('tb_gep_attendance')->value('deleted_at'))->not->toBeNull();
    expect(fn()=>$c->save(($this->request)($data)))->toThrow(HttpException::class);
    $data['marks'][0]['version']=2;$data['marks'][0]['status']='E';$c->save(($this->request)($data));
    $row=DB::table('tb_gep_attendance')->first();expect($row->deleted_at)->toBeNull()->and($row->status)->toBe('E')->and($row->version)->toBe(3)->and($row->created_by)->toBe(1);
    $events=$c->history(($this->request)([],'GET'),1)->getData(true)['events'];expect($events)->toHaveCount(3)->and($events[1]['reason'])->toBe('Wrong attendance selected');
});

it('rejects changed rosters and duplicate daily marks across terms atomically',function(){
    $data=gepAttendanceFixture($this);$c=app(App\Http\Controllers\GepAttendanceController::class);$bad=$data;
    $bad['marks'][]=['enrollment_id'=>999,'version'=>0,'status'=>'P','missed_sessions'=>0];
    expect(fn()=>$c->save(($this->request)($bad)))->toThrow(ValidationException::class);expect(DB::table('tb_gep_attendance')->count())->toBe(0);
    $c->save(($this->request)($data));$row=GepEnrollment::first();$other=$row->replicate();$other->term_assignment_id=2;$other->save();
    $data['term_assignment_id']=2;$data['marks'][0]['enrollment_id']=$other->id;expect(fn()=>$c->save(($this->request)($data)))->toThrow(ValidationException::class);
    expect(DB::table('tb_gep_attendance')->count())->toBe(1);
    $row->update(['enrollment_status'=>'withdrawn','withdrawn_on'=>'2026-11-30']);$data['term_assignment_id']=1;$data['marks'][0]['enrollment_id']=$row->id;
    expect(fn()=>$c->save(($this->request)($data)))->toThrow(ValidationException::class);
});

it('cascades GEP attendance options and retains historical placement after a transfer',function(){
    $data=gepAttendanceFixture($this);$c=app(App\Http\Controllers\GepAttendanceController::class);$c->save(($this->request)($data));$row=GepEnrollment::first();
    $row->update(['campus_id'=>2]);
    $view=$c->index(($this->request)(['tab'=>'records','term_assignment_id'=>1,'campus_id'=>1,'student_id'=>$row->gep_student_id,'from'=>'2026-11-01','to'=>'2026-11-30'],'GET'))->getData();
    expect($view['records']->total())->toBe(1)->and($view['options']['campus_id']->pluck('id')->all())->toBe([1,2])->and($view['summary']['T'])->toBe(1);
    ($this->campusUser)();expect(fn()=>$c->index(($this->request)(['campus_id'=>2],'GET')))->toThrow(HttpException::class);
    expect(fn()=>$c->history(($this->request)([],'GET'),1))->not->toThrow(HttpException::class);
    $row->update(['campus_id'=>1]);$empty=$c->index(($this->request)(['term_assignment_id'=>2,'campus_id'=>1,'level_id'=>1,'class_id'=>1,'group_id'=>1],'GET'))->getData();
    expect($empty['options']['campus_id'])->toHaveCount(0)->and($empty['students'])->toHaveCount(0)->and($empty['ready'])->toBeFalse();
});

it('renders GEP daily records and calendar with floating labels and premium calendars',function(){
    $data=gepAttendanceFixture($this);$c=app(App\Http\Controllers\GepAttendanceController::class);$c->save(($this->request)($data));$this->actingAs($this->user);
    GepEnrollment::first()->gepStudent->update(['photo_path'=>'gep_student_photos/test.webp']);
    $student=GepEnrollment::first()->gepStudent;
    App\Models\GepFamily::where('family_number',$student->profile['family_number'])->firstOrFail()->update(['parent_information'=>[
        'father'=>['name_en'=>'Attendance Father','phone'=>'012 345 678'],
        'mother'=>['name_en'=>'Attendance Mother','phone'=>'098 765 432'],
    ]]);
    foreach(['daily','records','settings'] as $tab){
        $request=($this->request)([...array_diff_key($data,['marks'=>1]),'tab'=>$tab],'GET');
        $view=app(App\Http\Controllers\GepAcademicController::class)->index($request,'attendance');expect($view->name())->toBe($tab==='records'?'gep.attendance-reports':'gep.attendance');
        $html=view($tab==='records'?'gep._attendance-reports-content':'gep._attendance-content',$view->getData()+['errors'=>new Illuminate\Support\ViewErrorBag])->render();
        expect($html)->toContain('Academic Year / Term')->not->toContain('placeholder=');
        if($tab==='daily')expect($html)->toContain('data-premium-date-today','P — Apply to Blank','Apply Leave','data-attendance-row');
        if($tab==='records')expect($html)->toContain('Stu. Attendance Detail','Attendance Statistics','REPORT PREVIEW');
        if($tab==='daily')expect($html)->toContain('data-gep-photo','gep-photo-view-trigger',route('gep.attendance.photo.download',GepEnrollment::first()));
        if($tab==='daily')expect($html)->toContain('<th>Student ID / Name</th><th>Family Information</th><th>Attendance</th>','Attendance Father','012 345 678','Attendance Mother','098 765 432','ti ti-phone');
        if($tab==='settings')expect($html)->toContain('School Week / Day','Saturday','Save Calendar');
    }
    expect(App\Support\PermissionHierarchy::groups()['gep-attendance']['actions'])->toContain('gep-attendance.create','gep-attendance.settings');
});

it('exports GEP attendance only with export permission and neutralizes spreadsheet formulas',function(){
    $data=gepAttendanceFixture($this);$data['marks'][0]['remarks']='=TEST()';$c=app(App\Http\Controllers\GepAttendanceController::class);$c->save(($this->request)($data));
    ($this->campusUser)(['gep-attendance.export']);expect(fn()=>$c->export(($this->request)(['term_assignment_id'=>1],'GET')))->toThrow(HttpException::class);
    ($this->campusUser)();$response=$c->export(($this->request)(['term_assignment_id'=>1,'from'=>'2026-11-01','to'=>'2026-11-30'],'GET'));
    ob_start();$response->sendContent();$csv=ob_get_clean();expect($csv)->toContain("'=TEST()",'2026-11-30',GepStudent::first()->student_identifier);
    expect(fn()=>$c->export(($this->request)(['term_assignment_id'=>1,'campus_id'=>2],'GET')))->toThrow(HttpException::class);
});

it('applies GEP calendars to all permitted campuses with per campus audits and conflict rollback',function(){
    gepAttendanceFixture($this);$c=app(App\Http\Controllers\GepAttendanceController::class);$this->actingAs($this->user);
    $view=$c->index(($this->request)(['tab'=>'settings','term_assignment_id'=>1,'campus_id'=>0],'GET'))->getData();
    expect($view['allCampuses'])->toBeTrue()->and($view['calendarVersions'])->toBe([1=>0,2=>0]);
    $html=view('gep._attendance-content',$view+['errors'=>new Illuminate\Support\ViewErrorBag])->render();expect($html)->toContain('All Campuses','Apply to 2 permitted campuses','calendar_versions');
    $data=['term_assignment_id'=>1,'campus_id'=>0,'version'=>0,'calendar_versions'=>$view['calendarVersions'],'weekdays'=>[1,2,3,4,5,6],'holidays'=>[['date'=>'2026-12-01','name'=>'Holiday']]];
    $c->calendar(($this->request)($data));expect(DB::table('tb_gep_attendance_calendar')->count())->toBe(2)->and(DB::table('tb_gep_attendance_events')->where('action','calendar_updated')->count())->toBe(2);
    expect(DB::table('tb_gep_attendance_calendar')->where('campus_id',2)->value('holidays'))->toContain('2026-12-01');
    $data['calendar_versions']=[1=>1,2=>0];$data['weekdays']=[1];expect(fn()=>$c->calendar(($this->request)($data)))->toThrow(HttpException::class);
    expect(DB::table('tb_gep_attendance_calendar')->where('campus_id',1)->value('version'))->toBe(1)->and(DB::table('tb_gep_attendance_events')->count())->toBe(2);
    $c->calendar(($this->request)(['term_assignment_id'=>1,'campus_id'=>1,'version'=>1,'weekdays'=>[1],'holidays'=>[]]));
    $mixed=$c->index(($this->request)(['tab'=>'settings','term_assignment_id'=>1,'campus_id'=>0],'GET'))->getData();expect($mixed['calendarMixed'])->toBeTrue()->and($mixed['calendarSource'])->toBe('BKK');
});

it('limits all campus GEP calendar updates to campuses with settings grants',function(){
    gepAttendanceFixture($this);$c=app(App\Http\Controllers\GepAttendanceController::class);($this->campusUser)();
    $data=['term_assignment_id'=>1,'campus_id'=>0,'version'=>0,'calendar_versions'=>[1=>0],'weekdays'=>[1,2,3,4,5],'holidays'=>[]];
    $c->calendar(($this->request)($data));expect(DB::table('tb_gep_attendance_calendar')->pluck('campus_id')->all())->toBe([1]);
    ($this->campusUser)(['gep-attendance.settings']);expect(fn()=>$c->calendar(($this->request)($data)))->toThrow(HttpException::class);
    expect(fn()=>$c->index(($this->request)(['tab'=>'settings','campus_id'=>0],'GET')))->toThrow(HttpException::class);
});

it('applies P to all blank GEP class students without replacing saved attendance or leave',function(){
    $data=gepAttendanceFixture($this);$c=app(App\Http\Controllers\GepAttendanceController::class);$c->save(($this->request)($data));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2]));
    $scope=array_diff_key($data,['marks'=>1]);$result=$c->present(($this->request)($scope))->getData(true);
    expect($result['count'])->toBe(1)->and(DB::table('tb_gep_attendance')->where('enrollment_id',1)->value('status'))->toBe('T')->and(DB::table('tb_gep_attendance')->where('enrollment_id',2)->value('status'))->toBe('P');
    expect($c->present(($this->request)($scope))->getData(true)['count'])->toBe(0);
});

it('records multi day approved GEP leave skipping weekends and holidays and protects generated marks',function(){
    $data=gepAttendanceFixture($this);$c=app(App\Http\Controllers\GepAttendanceController::class);$scope=array_diff_key($data,['marks'=>1]);
    $c->calendar(($this->request)(['term_assignment_id'=>1,'campus_id'=>1,'version'=>0,'weekdays'=>[1,2,3,4,5],'holidays'=>[['date'=>'2026-12-01','name'=>'Holiday']]]));
    $leave=$scope+['enrollment_id'=>1,'start_date'=>'2026-11-30','end_date'=>'2026-12-06','reason'=>'Family travel','missed_sessions'=>2];
    expect($c->leave(($this->request)($leave))->getData(true)['count'])->toBe(4);
    expect(DB::table('tb_gep_attendance')->pluck('attendance_date')->all())->toBe(['2026-11-30','2026-12-02','2026-12-03','2026-12-04'])
        ->and(DB::table('tb_gep_attendance')->where('status','E')->count())->toBe(4)->and(DB::table('tb_gep_attendance')->value('missed_sessions'))->toBe(2);
    expect($c->present(($this->request)($scope))->getData(true)['count'])->toBe(0);
    $data['marks'][0]['version']=1;expect(fn()=>$c->save(($this->request)($data)))->toThrow(ValidationException::class);
    expect(fn()=>$c->delete(($this->request)(['version'=>1,'reason'=>'Wrong']),1))->toThrow(HttpException::class);
    expect(fn()=>$c->leave(($this->request)($leave)))->toThrow(ValidationException::class);
    expect(DB::table('tb_gep_attendance_leave')->count())->toBe(1);
});

it('cancels only remaining GEP leave days while retaining past attendance and audit history',function(){
    $data=gepAttendanceFixture($this);$c=app(App\Http\Controllers\GepAttendanceController::class);$scope=array_diff_key($data,['marks'=>1]);
    $c->leave(($this->request)($scope+['enrollment_id'=>1,'start_date'=>'2026-11-30','end_date'=>'2026-12-03','reason'=>'Approved leave','missed_sessions'=>1]));
    $this->travelTo(\Carbon\Carbon::parse('2026-12-02 10:00:00','Asia/Phnom_Penh'));
    $c->cancelLeave(($this->request)(['version'=>1,'reason'=>'Returned early']),1);
    expect(DB::table('tb_gep_attendance')->whereNull('deleted_at')->count())->toBe(2)->and(DB::table('tb_gep_attendance_leave')->value('status'))->toBe('cancelled')
        ->and(DB::table('tb_gep_attendance_events')->where('action','leave_cancelled')->count())->toBe(2);
    $scope['date']='2026-12-02';expect($c->present(($this->request)($scope))->getData(true)['count'])->toBe(1);
    $mark=DB::table('tb_gep_attendance')->where('attendance_date','2026-12-02')->first();expect($mark->leave_id)->toBeNull()->and($mark->status)->toBe('P')->and($mark->version)->toBe(3);
    expect(fn()=>$c->cancelLeave(($this->request)(['version'=>1,'reason'=>'Again']),1))->toThrow(HttpException::class);
});

it('enforces GEP leave permissions range eligibility and rolls back on attendance conflicts',function(){
    $data=gepAttendanceFixture($this);$c=app(App\Http\Controllers\GepAttendanceController::class);$scope=array_diff_key($data,['marks'=>1]);
    $leave=$scope+['enrollment_id'=>1,'start_date'=>'2026-11-30','end_date'=>'2026-12-03','reason'=>'Leave','missed_sessions'=>0];
    ($this->campusUser)(['gep-attendance.leave-create']);expect(fn()=>$c->leave(($this->request)($leave)))->toThrow(HttpException::class);
    ($this->campusUser)();$other=$leave;$other['campus_id']=2;expect(fn()=>$c->leave(($this->request)($other)))->toThrow(HttpException::class);
    $bad=$leave;$bad['end_date']='2027-05-01';expect(fn()=>$c->leave(($this->request)($bad)))->toThrow(ValidationException::class);
    $data['date']='2026-11-30';$c->save(($this->request)($data));expect(fn()=>$c->leave(($this->request)($leave)))->toThrow(ValidationException::class);
    expect(DB::table('tb_gep_attendance_leave')->count())->toBe(0)->and(DB::table('tb_gep_attendance')->count())->toBe(1);
    $leave['start_date']='2026-12-01';$c->leave(($this->request)($leave));
    ($this->campusUser)(['gep-attendance.leave-cancel']);expect(fn()=>$c->cancelLeave(($this->request)(['version'=>1,'reason'=>'Returned']),1))->toThrow(HttpException::class);
});

it('renders every day of the selected GEP attendance month including leap days and month boundaries',function($date,$count,$previous,$next){
    $html=view('gep._attendance-days',['filters'=>['date'=>$date],'calendar'=>['weekdays'=>[1,2,3,4,5],'holidays'=>[substr($date,0,8).'01'=>'Public holiday']]])->render();
    $dom=new DOMDocument;@$dom->loadHTML($html);$xpath=new DOMXPath($dom);
    expect($xpath->query('//button[contains(concat(" ",normalize-space(@class)," ")," gep-attendance-day ")]')->length)->toBe($count)
        ->and($xpath->query('//button[@aria-current="date"]')->length)->toBe(1)
        ->and($xpath->query('//button[@aria-current="date"]')->item(0)->getAttribute('data-attendance-date'))->toBe($date)
        ->and($xpath->query('//button[@aria-label="Previous month"]')->item(0)->getAttribute('data-attendance-date'))->toBe($previous)
        ->and($xpath->query('//button[@aria-label="Next month"]')->item(0)->getAttribute('data-attendance-date'))->toBe($next);
    expect($html)->toContain('Today','is-non-school-day')->not->toContain('data-premium-date-input');
})->with([
    ['2026-11-30',30,'2026-10-30','2026-12-30'],
    ['2028-02-29',29,'2028-01-29','2028-03-29'],
    ['2027-01-31',31,'2026-12-31','2027-02-28'],
]);

it('reports GEP absence days separately from missed sessions and includes zero attendance students in statistics',function(){
    $data=gepAttendanceFixture($this);$c=app(App\Http\Controllers\GepAttendanceController::class);$c->save(($this->request)($data));
    foreach(['2026-11-25'=>'E','2026-11-26'=>'U','2026-11-27'=>'P'] as $date=>$status){$mark=$data;$mark['date']=$date;$mark['marks'][0]['status']=$status;$mark['marks'][0]['missed_sessions']=5;$c->save(($this->request)($mark));}
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2]));$student=GepStudent::orderBy('id')->first();
    $report=app(App\Http\Controllers\GepAttendanceReportController::class);
    $scope=['tab'=>'records','report'=>'statistics','term_assignment_id'=>1,'campus_id'=>1,'from'=>'2026-11-24','to'=>'2026-11-30'];
    $stats=$report->payload(($this->request)($scope,'GET'));
    expect($stats['statistics'])->toHaveCount(2)->and($stats['statistics'][0]['E'])->toBe(1)->and($stats['statistics'][0]['U'])->toBe(1)->and($stats['statistics'][0]['absent'])->toBe(2)
        ->and($stats['statistics'][0]['P'])->toBe(1)->and($stats['statistics'][0]['T'])->toBe(1)->and($stats['statistics'][1]['recorded'])->toBe(0);
    $detail=$report->payload(($this->request)([...$scope,'report'=>'detail','student_id'=>$student->id],'GET'));
    expect($detail['studentRecords'])->toHaveCount(3)->and($detail['summary']['P'])->toBe(1)->and($detail['student']['code'])->toBe($student->student_identifier)->and($detail['student']['level'])->toBe('Level 1');
    $range=$report->payload(($this->request)([...$scope,'from'=>'2026-11-26','to'=>'2026-11-27'],'GET'));expect($range['summary']->get('E',0))->toBe(0)->and($range['summary']['P'])->toBe(1);
    $empty=$report->payload(($this->request)([...$scope,'report'=>'detail'],'GET'));expect($empty['student'])->toBeNull()->and($empty['records']->total())->toBe(0);
    $student->enrollments()->update(['enrollment_status'=>'withdrawn','withdrawn_on'=>'2026-11-29']);
    expect($report->payload(($this->request)($scope,'GET'))['statistics'])->toHaveCount(2);
});

it('exports all GEP attendance report rows to Print Excel and PDF while keeping preview pagination',function(){
    $data=gepAttendanceFixture($this);$c=app(App\Http\Controllers\GepAttendanceController::class);$c->save(($this->request)($data));
    $sample=(array)DB::table('tb_gep_attendance')->first();unset($sample['id']);
    foreach(range(1,20) as $i)DB::table('tb_gep_attendance')->insert([...$sample,'attendance_date'=>sprintf('2026-11-%02d',$i),'remarks'=>'=Literal & Khmer ខ្មែរ '.$i]);
    $logoData='data:image/png;base64,'.base64_encode(\Illuminate\Http\UploadedFile::fake()->image('gep-report.png',80,20)->getContent());
    $logo=Mockery::mock(App\Support\GepReportBranding::class);$logo->shouldReceive('logo')->andReturn($logoData);app()->instance(App\Support\GepReportBranding::class,$logo);
    $this->actingAs($this->user);$this->withoutVite();
    $scope=['term_assignment_id'=>1,'student_id'=>GepStudent::first()->id,'from'=>'2026-11-01','to'=>'2026-11-30','page'=>2];
    $report=app(App\Http\Controllers\GepAttendanceReportController::class);
    $preview=$report->payload(($this->request)([...$scope,'report'=>'detail'],'GET'));expect($preview['records']->total())->toBe(21)->and($preview['records']->count())->toBe(6);
    $print=$report->download(($this->request)($scope,'GET'),'detail','print');$html=$print->getContent();expect(substr_count($html,'att-record-status'))->toBe(21)->and($html)->toContain('GEP Student Attendance Detail','=Literal &amp; Khmer',$logoData,'GEP Report Logo');
    $xlsx=$report->download(($this->request)($scope,'GET'),'detail','xlsx');$path=tempnam(sys_get_temp_dir(),'gep-report-');file_put_contents($path,$xlsx->getContent());
    try{$zip=new ZipArchive;$zip->open($path);$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');$zip->close();expect(substr_count($sheet,'<row '))->toBe(25)->and($sheet)->toContain('=Literal &amp; Khmer','GEP Student Attendance Detail')->not->toContain('<f>');}finally{unlink($path);}
    $pdf=$report->download(($this->request)($scope,'GET'),'detail','pdf');expect($pdf->getContent())->toStartWith('%PDF-')->and($pdf->headers->get('Content-Type'))->toBe('application/pdf');
    $stats=$report->download(($this->request)($scope,'GET'),'statistics','print');expect($stats->getContent())->toContain('Attendance Statistics','Total Absent');
    $statsPdf=$report->download(($this->request)($scope,'GET'),'statistics','pdf');expect($statsPdf->getContent())->toStartWith('%PDF-');
});

it('requires GEP report and export permissions and rejects forged or stale selections',function(){
    $data=gepAttendanceFixture($this);$this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>2]));
    $scope=['term_assignment_id'=>1,'report'=>'statistics','from'=>'2026-11-01','to'=>'2026-11-30'];$report=app(App\Http\Controllers\GepAttendanceReportController::class);
    ($this->campusUser)(['gep-attendance.statistics']);expect(fn()=>$report->payload(($this->request)($scope,'GET')))->toThrow(HttpException::class);
    ($this->campusUser)();$visible=$report->payload(($this->request)($scope,'GET'));expect($visible['statistics'])->toHaveCount(1)->and($visible['options']['campus_id']->pluck('id')->all())->toBe([1]);
    expect(fn()=>$report->payload(($this->request)([...$scope,'campus_id'=>2],'GET')))->toThrow(HttpException::class);
    foreach(['print'=>'print','xlsx'=>'excel','pdf'=>'pdf'] as $format=>$action){($this->campusUser)(['gep-attendance.'.$action]);expect(fn()=>$report->download(($this->request)($scope,'GET'),'statistics',$format))->toThrow(HttpException::class);}
    ($this->campusUser)();expect(fn()=>$report->download(($this->request)([...$scope,'student_id'=>999],'GET'),'detail','print'))->toThrow(ValidationException::class);
    expect(fn()=>$report->download(($this->request)($scope,'GET'),'detail','print'))->toThrow(ValidationException::class);
    expect(fn()=>$report->payload(($this->request)([...$scope,'term_assignment_id'=>999],'GET')))->toThrow(ValidationException::class);
    expect(fn()=>$report->payload(($this->request)([...$scope,'from'=>'2026-12-01','to'=>'2026-11-01'],'GET')))->toThrow(ValidationException::class);
});

it('renders the GEP report workspace with two report tabs floating filters and export controls',function(){
    $data=gepAttendanceFixture($this);app(App\Http\Controllers\GepAttendanceController::class)->save(($this->request)($data));$this->actingAs($this->user);
    $report=app(App\Http\Controllers\GepAttendanceReportController::class);
    foreach(['detail','statistics'] as $kind){$payload=$report->payload(($this->request)(['report'=>$kind,'term_assignment_id'=>1,'student_id'=>GepStudent::first()->id],'GET'));
        $html=view('gep._attendance-reports-content',$payload+['errors'=>new Illuminate\Support\ViewErrorBag])->render();
        expect($html)->toContain('gep-report-navigation','gep-report-main','Stu. Attendance Detail','Attendance Statistics','Print','Excel','PDF','data-gep-report-date-range','data-range-toggle','gep-attendance-records-per-page')->not->toContain('placeholder=');
    }
    $permissions=App\Support\PermissionHierarchy::groups()['gep-attendance']['actions'];expect($permissions)->toContain('gep-attendance.detail','gep-attendance.statistics','gep-attendance.print','gep-attendance.excel','gep-attendance.pdf');
    expect(DB::table('access_role_permissions')->where('role_id',2)->whereIn('permission_id',DB::table('access_permissions')->whereIn('action',['detail','statistics','print','excel','pdf'])->where('module','gep-attendance')->pluck('id'))->count())->toBe(0);
});

it('promotes into a pending term while preserving identity family source status and WIS data',function(){
    $this->controller->save(($this->request)($this->payload));
    $row=GepEnrollment::firstOrFail();$profile=$row->gepStudent->toArray();$wis=DB::table('tb_student_enrollment')->get()->toJson();
    $data=[...$this->payload,'source_term'=>1,'enrollments'=>[$row->id],'term_assignment_id'=>2];
    app(App\Http\Controllers\GepPromotionController::class)->store(($this->request)($data));
    $new=GepEnrollment::orderByDesc('id')->first();
    expect($new->enrollment_status)->toBe('pending')->and($new->student_type)->toBe('old')->and($new->gep_student_id)->toBe($row->gep_student_id)
        ->and($row->fresh()->enrollment_status)->toBe('active')->and($row->gepStudent->fresh()->toArray())->toBe($profile)
        ->and(DB::table('tb_student_enrollment')->get()->toJson())->toBe($wis)
        ->and(DB::table('tb_gep_enrollment_history')->where('action','promoted')->count())->toBe(1);
});

it('promotes into a started term and completes the source without duplicating students',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();
    DB::table('tb_gep_term_assignment')->where('id',2)->update(['lifecycle_status'=>'started']);
    $data=[...$this->payload,'source_term'=>1,'enrollments'=>[$row->id],'term_assignment_id'=>2];
    $controller=app(App\Http\Controllers\GepPromotionController::class);$controller->store(($this->request)($data));
    expect($row->fresh()->enrollment_status)->toBe('completed')->and(GepEnrollment::orderByDesc('id')->value('enrollment_status'))->toBe('active')->and(GepStudent::count())->toBe(1);
    expect(fn()=>$controller->store(($this->request)($data)))->toThrow(ValidationException::class);
    expect(GepEnrollment::count())->toBe(2);
});

it('rejects invalid promotion destinations and ineligible source statuses',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();
    $controller=app(App\Http\Controllers\GepPromotionController::class);
    $data=[...$this->payload,'source_term'=>1,'enrollments'=>[$row->id]];
    expect(fn()=>$controller->store(($this->request)($data)))->toThrow(ValidationException::class);
    $data['term_assignment_id']=2;$row->enrollment_status='withdrawn';$row->save();
    expect(fn()=>$controller->store(($this->request)($data)))->toThrow(ValidationException::class);
    $row->enrollment_status='completed';$row->save();DB::table('tb_gep_level')->where('id',1)->update(['status'=>0]);
    expect(fn()=>$controller->store(($this->request)($data)))->toThrow(ValidationException::class);
    expect(GepEnrollment::count())->toBe(1);
});

it('rolls back the entire promotion when a later student is already enrolled',function(){
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2]));
    $rows=GepEnrollment::orderBy('id')->get();
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'term_assignment_id'=>2,'enrollment_status'=>'pending']));
    $history=DB::table('tb_gep_enrollment_history')->count();
    expect(fn()=>app(App\Http\Controllers\GepPromotionController::class)->store(($this->request)([...$this->payload,'source_term'=>1,'term_assignment_id'=>2,'enrollments'=>$rows->pluck('id')->all()])))->toThrow(ValidationException::class);
    expect(GepEnrollment::count())->toBe(3)->and(DB::table('tb_gep_enrollment_history')->count())->toBe($history);
});

it('restricts promotion to permitted source and destination campuses',function(){
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>2]));$row=GepEnrollment::firstOrFail();
    ($this->campusUser)();$data=[...$this->payload,'source_term'=>1,'term_assignment_id'=>2,'enrollments'=>[$row->id]];
    expect(fn()=>app(App\Http\Controllers\GepPromotionController::class)->store(($this->request)($data)))->toThrow(HttpException::class);
    $data['campus_id']=2;
    expect(fn()=>app(App\Http\Controllers\GepPromotionController::class)->store(($this->request)($data)))->toThrow(HttpException::class);
    expect(GepEnrollment::count())->toBe(1);
});

it('requires a dedicated campus promotion grant even when enrollment create and edit are allowed',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();
    ($this->campusUser)(['gep-students.promotion.promote']);
    $request=($this->request)([...$this->payload,'source_term'=>1,'term_assignment_id'=>2,'enrollments'=>[$row->id]]);
    $controller=app(App\Http\Controllers\GepPromotionController::class);
    expect($controller->index(($this->request)(['source_term'=>1],'GET'))->getData()['canPromote'])->toBeFalse();
    expect(fn()=>$controller->store($request))->toThrow(HttpException::class);
    expect(GepEnrollment::count())->toBe(1);
});

it('allows campus staff with promotion permission to promote without general enrollment edit or create grants',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();
    ($this->campusUser)(['gep-students.enrollment.create','gep-students.enrollment.edit']);
    app(App\Http\Controllers\GepPromotionController::class)->store(($this->request)([...$this->payload,'source_term'=>1,'term_assignment_id'=>2,'enrollments'=>[$row->id]]));
    expect(GepEnrollment::count())->toBe(2)->and(GepEnrollment::orderByDesc('id')->value('campus_id'))->toBe(1);
});

it('does not allow promotion to change a student campus even for staff with access to both campuses',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();
    expect(fn()=>app(App\Http\Controllers\GepPromotionController::class)->store(($this->request)([...$this->payload,'campus_id'=>2,'source_term'=>1,'term_assignment_id'=>2,'enrollments'=>[$row->id]])))->toThrow(ValidationException::class);
    expect(GepEnrollment::count())->toBe(1);
});

it('registers promotion permissions idempotently and grants no campus role automatically',function(){
    $migration=require database_path('migrations/2026_11_27_000002_add_gep_promotion_permission.php');$migration->up();$migration->up();
    $permission=DB::table('access_permissions')->where('code','gep-students.promotion.promote')->first();
    expect($permission->module)->toBe('gep-students.promotion')->and($permission->action)->toBe('promote');
    expect(DB::table('access_role_permissions')->where('permission_id',$permission->id)->pluck('role_id')->all())->toBe([1]);
    $tree=App\Support\PermissionHierarchy::tree(App\Models\Permission::all());
    expect(json_encode($tree))->toContain('gep-students.promotion.promote');
});

it('loads only eligible promotion candidates and requires an explicit source term',function(){
    $this->controller->save(($this->request)($this->payload));
    $controller=app(App\Http\Controllers\GepPromotionController::class);
    expect($controller->index(($this->request)([],'GET'))->getData()['records']->total())->toBe(0);
    expect($controller->index(($this->request)(['source_term'=>1],'GET'))->getData()['records']->total())->toBe(1);
    $viewData=$controller->index(($this->request)(['source_term'=>1],'GET'))->getData();
    $html=view('gep._promotion-content',$viewData)->with('errors',new Illuminate\Support\ViewErrorBag)->render();
    expect($html)->toContain('Destination enrollment','EXISTING STUDENT','Review promotion');
    GepEnrollment::first()->update(['enrollment_status'=>'withdrawn']);
    expect($controller->index(($this->request)(['source_term'=>1],'GET'))->getData()['records']->total())->toBe(0);
});

it('shows campus scoped promotion history with source destination and promoter and opens the new promotion modal on request',function(){
    $this->controller->save(($this->request)($this->payload));$source=GepEnrollment::firstOrFail();
    $controller=app(App\Http\Controllers\GepPromotionController::class);
    $controller->store(($this->request)([...$this->payload,'source_term'=>1,'term_assignment_id'=>2,'enrollments'=>[$source->id]]));
    $data=$controller->index(($this->request)([],'GET'))->getData();
    expect($data['history']->total())->toBe(1)->and($data['history'][0]->source->id)->toBe($source->id)
        ->and($data['history'][0]->target->term_assignment_id)->toBe(2)->and($data['history'][0]->promoted_by)->toBe('GEP Registrar')->and($data['openPromotion'])->toBeFalse();
    $html=view('gep._promotion-content',$data)->with('errors',new Illuminate\Support\ViewErrorBag)->render();
    expect($html)->toContain('PROMOTION HISTORY','New Promotion','gep-promotion-modal','GEP Registrar','Promotion From','Promotion To');
    expect($controller->index(($this->request)(['open_promotion'=>1,'source_term'=>1],'GET'))->getData()['openPromotion'])->toBeTrue();
    expect($controller->index(($this->request)(['history_search'=>'NOT FOUND'],'GET'))->getData()['history']->total())->toBe(0);
    expect($controller->index(($this->request)(['history_term'=>1],'GET'))->getData()['history']->total())->toBe(0);
    expect($controller->index(($this->request)(['history_term'=>2],'GET'))->getData()['history']->total())->toBe(1);
    ($this->campusUser)();
    expect($controller->index(($this->request)(['history_campus'=>2],'GET'))->getData()['history']->total())->toBe(0);
    GepEnrollment::where('term_assignment_id',2)->update(['campus_id'=>2]);
    expect($controller->index(($this->request)([],'GET'))->getData()['history']->total())->toBe(0);
});

it('cascades promotion history campus level class and group options using destination enrollments',function(){
    foreach(['level'=>['level_name'=>'Level 2'],'class'=>['class_name'=>'B'],'group'=>['session_name'=>'Evening','group_code'=>'E']] as $table=>$values)
        DB::table('tb_gep_'.$table)->insert(['id'=>2,...$values]);
    $controller=app(App\Http\Controllers\GepPromotionController::class);
    foreach([[1,1,1,1],[1,1,2,2],[1,2,2,1],[2,2,2,2]] as $i=>[$campus,$level,$class,$group]){
        $this->controller->save(($this->request)([...$this->payload,'source'=>'new','student_id'=>null,'full_name_en'=>'HISTORY STUDENT '.$i,'campus_id'=>$campus]));
        $source=GepEnrollment::orderByDesc('id')->first();
        $controller->store(($this->request)([...$this->payload,'source_term'=>1,'term_assignment_id'=>2,'enrollments'=>[$source->id],'campus_id'=>$campus,'level_id'=>$level,'class_id'=>$class,'group_id'=>$group]));
    }
    $data=$controller->index(($this->request)(['history_term'=>2,'history_campus'=>1,'history_level'=>1,'history_class'=>2],'GET'))->getData();
    expect($data['historyOptions']['campuses']->pluck('id')->all())->toBe([1,2])
        ->and($data['historyOptions']['levels']->pluck('id')->all())->toBe([1,2])
        ->and($data['historyOptions']['classes']->pluck('id')->all())->toBe([1,2])
        ->and($data['historyOptions']['groups']->pluck('id')->all())->toBe([2])->and($data['history']->total())->toBe(1);
    $data=$controller->index(($this->request)(['history_term'=>2,'history_campus'=>1,'history_level'=>2,'history_class'=>1,'history_group'=>2],'GET'))->getData();
    expect(isset($data['historyFilters']['history_class']))->toBeFalse()->and(isset($data['historyFilters']['history_group']))->toBeFalse()
        ->and($data['historyOptions']['classes']->pluck('id')->all())->toBe([2])->and($data['historyOptions']['groups']->pluck('id')->all())->toBe([1])
        ->and($data['history']->total())->toBe(1);
    $data=$controller->index(($this->request)(['history_term'=>1],'GET'))->getData();
    expect($data['historyOptions']['levels']->count())->toBe(0)->and($data['history']->total())->toBe(0);
    ($this->campusUser)();
    $data=$controller->index(($this->request)(['history_term'=>2],'GET'))->getData();
    expect($data['historyOptions']['campuses']->pluck('id')->all())->toBe([1])->and($data['history']->total())->toBe(3);
    $html=view('gep._promotion-history',$data)->render();
    expect($html)->toContain('history_level','history_class','history_group');
});

it('lists promotion source years newest first and terms in descending order within each year',function(){
    DB::table('tb_gep_academic_year')->insert([['id'=>2,'academic_year'=>'2027'],['id'=>3,'academic_year'=>'2025']]);
    DB::table('tb_gep_term_assignment')->insert([
        ['id'=>3,'academic_year_id'=>2,'term_id'=>1,'sort_order'=>1,'lifecycle_status'=>'pending'],
        ['id'=>4,'academic_year_id'=>3,'term_id'=>1,'sort_order'=>4,'lifecycle_status'=>'finished'],
        ['id'=>5,'academic_year_id'=>2,'term_id'=>1,'sort_order'=>4,'lifecycle_status'=>'pending'],
    ]);
    $data=app(App\Http\Controllers\GepPromotionController::class)->index(($this->request)([],'GET'))->getData();
    expect($data['terms']->pluck('id')->all())->toBe([5,3,2,1,4]);
});

it('returns live promotion search results and rows scoped to the term filters and campus permissions',function(){
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>2]));
    $controller=app(App\Http\Controllers\GepPromotionController::class);
    $query=function(array $params)use($controller){$request=($this->request)($params,'GET');$request->headers->set('Accept','application/json');return $controller->index($request)->getData(true);};
    $data=$query(['source_term'=>1,'search'=>'EXISTING']);
    expect($data['total'])->toBe(1)->and($data['students'][0]['name'])->toBe('EXISTING STUDENT')->and($data['rows'])->toContain('EXISTING STUDENT')->and(count($data['students']))->toBe(1);
    expect($data['filters']['source_term'])->toBe(1)->and($data['student_filter_ready'])->toBeFalse()
        ->and(array_column($data['source_options']['campus_id'],'id'))->toBe([1,2])
        ->and($data['source_options']['level_id'][0])->toHaveKeys(['id','label'])
        ->and(array_column($data['target_terms'],'id'))->toContain(2)
        ->and($data['target_terms'][0])->toHaveKeys(['id','label','state']);
    $id=$data['students'][0]['id'];
    expect($query(['source_term'=>1,'search'=>$id])['total'])->toBe(1);
    expect($query(['source_term'=>2,'search'=>'EXISTING'])['total'])->toBe(0);
    expect($query(['source_term'=>1,'search'=>'NOT A STUDENT'])['students'])->toBe([]);
    ($this->campusUser)();
    expect($query(['source_term'=>1,'search'=>'OTHER CAMPUS'])['total'])->toBe(0);
    $view=$controller->index(($this->request)(['source_term'=>1],'GET'))->getData();
    $html=view('gep._promotion-content',$view)->with('errors',new Illuminate\Support\ViewErrorBag)->render();
    expect($html)->toContain('name="student_ids[]"','multiple')->not->toContain('promotionSearchResults','name="search"','>Find students</button>');
});

it('cascades promotion source options by term campus level class and group using eligible enrollments',function(){
    foreach([2,3] as $id){
        DB::table('tb_gep_class')->insert(['id'=>$id,'class_name'=>'Class '.$id]);
        DB::table('tb_gep_level')->insert(['id'=>$id,'level_name'=>'Level '.$id]);
        DB::table('tb_gep_group')->insert(['id'=>$id,'session_name'=>'Group '.$id,'group_code'=>'G'.$id]);
    }
    foreach([
        ['campus_id'=>1,'class_id'=>1,'level_id'=>1,'group_id'=>1],
        ['campus_id'=>1,'class_id'=>1,'level_id'=>2,'group_id'=>2],
        ['campus_id'=>1,'class_id'=>2,'level_id'=>2,'group_id'=>1],
        ['campus_id'=>2,'class_id'=>2,'level_id'=>1,'group_id'=>2],
        ['term_assignment_id'=>2,'class_id'=>3,'level_id'=>3,'group_id'=>3,'enrollment_status'=>'pending'],
    ] as $i=>$values)$this->controller->save(($this->request)([...$this->payload,'source'=>'new','student_id'=>null,'full_name_en'=>'FILTER STUDENT '.$i,...$values]));
    $controller=app(App\Http\Controllers\GepPromotionController::class);
    $data=$controller->index(($this->request)(['source_term'=>1,'campus_id'=>1,'class_id'=>1,'level_id'=>2],'GET'))->getData();
    expect($data['sourceOptions']['campus_id']->pluck('id')->all())->toBe([1,2])
        ->and($data['sourceOptions']['class_id']->pluck('id')->all())->toBe([1,2])
        ->and($data['sourceOptions']['level_id']->pluck('id')->all())->toBe([1,2])
        ->and($data['sourceOptions']['group_id']->pluck('id')->all())->toBe([2])
        ->and($data['records']->total())->toBe(1);
    $data=$controller->index(($this->request)(['source_term'=>1,'campus_id'=>2],'GET'))->getData();
    expect($data['sourceOptions']['class_id']->pluck('id')->all())->toBe([2])
        ->and($data['sourceOptions']['level_id']->pluck('id')->all())->toBe([1]);
    $data=$controller->index(($this->request)(['source_term'=>1,'campus_id'=>1,'class_id'=>2,'level_id'=>1,'group_id'=>2],'GET'))->getData();
    expect($data['filters']['level_id'])->toBe(1)->and(isset($data['filters']['class_id']))->toBeFalse()->and(isset($data['filters']['group_id']))->toBeFalse()
        ->and($data['sourceOptions']['class_id']->pluck('id')->all())->toBe([1])
        ->and($data['sourceOptions']['group_id']->pluck('id')->all())->toBe([1])->and($data['records']->total())->toBe(1);
    ($this->campusUser)();
    $data=$controller->index(($this->request)(['source_term'=>1],'GET'))->getData();
    expect($data['sourceOptions']['campus_id']->pluck('id')->all())->toBe([1])->and($data['records']->total())->toBe(3);
    $data=$controller->index(($this->request)([],'GET'))->getData();
    foreach($data['sourceOptions'] as $options)expect($options->count())->toBe(0);
});

it('enrolls an existing student with a GEP identity and leaves every WIS field and enrollment unchanged',function(){
    expect($this->user->isSuperAdmin())->toBeTrue();
    expect(GepEnrollmentPermissions::allows($this->user,'create'))->toBeTrue();
    $before=DB::table('tb_student')->get()->toJson();$wis=DB::table('tb_student_enrollment')->get()->toJson();
    $request=($this->request)($this->payload);
    expect($request->user())->toBe($this->user);
    expect(GepEnrollmentPermissions::allows($request->user(),'create'))->toBeTrue();
    $response=$this->controller->save($request);
    expect($response->getStatusCode())->toBe(201)->and($response->getData(true)['data']['gep_student']['gep_code'])->toBe('GEP-000001')
        ->and(DB::table('tb_student')->get()->toJson())->toBe($before)->and(DB::table('tb_student_enrollment')->get()->toJson())->toBe($wis)
        ->and(DB::table('tb_gep_enrollment_history')->value('action'))->toBe('created');
});

it('creates a new student with optional guardian blank and no WIS enrollment',function(){
    $data=[...$this->payload,'source'=>'new','student_id'=>null,'full_name_en'=>'NEW GEP STUDENT','gender'=>'F','date_of_birth'=>'2012-06-15'];
    $this->controller->save(($this->request)($data));
    $student=GepStudent::firstOrFail();
    expect($student->profile['family_number'])->toBe('GEP-F26195718');
    expect($student->profile['full_name_en'])->toBe('NEW GEP STUDENT')->and($student->student_id)->toBeNull()->and($student->student_identifier)->toBe('26195718')->and(GepEnrollment::first()->guardian_name)->toBeNull()
        ->and(Student::count())->toBe(2)->and(DB::table('tb_student_enrollment')->count())->toBe(2)->and(DB::table('tb_student_number_sequence')->value('last_number'))->toBe(101);
});

it('rejects duplicate student term enrollment and permits another pending term without duplicating identity',function(){
    $this->controller->save(($this->request)($this->payload));
    expect(fn()=>$this->controller->save(($this->request)($this->payload)))->toThrow(ValidationException::class);
    $this->controller->save(($this->request)([...$this->payload,'term_assignment_id'=>2,'enrollment_status'=>'pending']));
    expect(GepStudent::count())->toBe(1)->and(GepEnrollment::count())->toBe(2);
    expect(GepEnrollment::orderBy('id')->pluck('student_type')->all())->toBe(['new','old']);
});

it('allows staff to correct student type and preserves it when editing without a type',function(){
    $this->controller->save(($this->request)([...$this->payload,'student_type'=>'old']));
    $record=GepEnrollment::firstOrFail();
    expect($record->student_type)->toBe('old');
    $this->controller->save(($this->request)($this->payload),$record);
    expect($record->fresh()->student_type)->toBe('old');
    $this->controller->save(($this->request)([...$this->payload,'student_type'=>'new']),$record);
    expect($record->fresh()->student_type)->toBe('new');
    expect(fn()=>$this->controller->save(($this->request)([...$this->payload,'student_type'=>'other']),$record))->toThrow(ValidationException::class);
});

it('rejects invalid settings or lifecycle without creating a student or audit entry',function($change,$updates){
    foreach($updates as [$table,$values])DB::table($table)->where('id',1)->update($values);
    expect(fn()=>$this->controller->save(($this->request)([...$this->payload,...$change])))->toThrow(ValidationException::class);
    expect(GepEnrollment::count())->toBe(0)->and(GepStudent::count())->toBe(0)->and(DB::table('tb_gep_enrollment_history')->count())->toBe(0);
})->with([
    'future active'=>[['term_assignment_id'=>2],[]], 'finished'=>[[],[['tb_gep_term_assignment',['lifecycle_status'=>'finished']]]],
    'inactive year'=>[[],[['tb_gep_academic_year',['status'=>false]]]], 'inactive term'=>[[],[['tb_gep_term',['status'=>false]]]],
    'inactive level'=>[[],[['tb_gep_level',['status'=>false]]]], 'unknown class'=>[['class_id'=>999],[]],
    'unknown campus'=>[['campus_id'=>999],[]], 'inactive campus'=>[[],[['tb_school_info',['status'=>false]]]],
]);

it('checks duplicates within GEP and leaves an independent WIS record unchanged',function(){
    $data=[...$this->payload,'source'=>'new','student_id'=>null,'full_name_en'=>' existing student ','date_of_birth'=>'2010-01-01','gender'=>'M'];
    $this->controller->save(($this->request)($data));
    expect(fn()=>$this->controller->save(($this->request)($data)))->toThrow(ValidationException::class);
    expect(Student::count())->toBe(2)->and(GepStudent::count())->toBe(1);
});

it('enforces campus grants on creation, student lookup, lists, edit and history',function(){
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>2]));$other=GepEnrollment::firstOrFail();
    ($this->campusUser)();
    expect(fn()=>$this->controller->save(($this->request)([...$this->payload,'campus_id'=>2])))->toThrow(HttpException::class);
    expect(fn()=>$this->controller->save(($this->request)([...$this->payload,'student_id'=>2])))->toThrow(HttpException::class);
    expect(fn()=>$this->controller->save(($this->request)($this->payload,'PUT'),$other))->toThrow(HttpException::class);
    expect(fn()=>$this->controller->history(($this->request)([],'GET'),$other))->toThrow(HttpException::class);
    $search=$this->controller->students(($this->request)(['q'=>'STUDENT','campus_id'=>1],'GET'))->getData(true);
    expect(array_column($search['data'],'student_id'))->toBe(['WIS001']);
    $list=$this->controller->fetch(($this->request)([],'GET'))->getData(true);expect($list['summary']['total'])->toBe(0);
});

it('protects individual actions when a user has only view permission',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();
    ($this->campusUser)(array_map(fn($a)=>'gep-students.enrollment.'.$a,array_keys(GepEnrollmentPermissions::ACTIONS)));
    expect($this->controller->fetch(($this->request)([],'GET'))->getData(true)['records']['data'][0]['permissions'])->toBe(['edit'=>false,'delete'=>false,'history'=>false,'payment'=>false]);
    expect(fn()=>$this->controller->save(($this->request)($this->payload)))->toThrow(HttpException::class);
    expect(fn()=>$this->controller->save(($this->request)($this->payload,'PUT'),$row))->toThrow(HttpException::class);
    expect(fn()=>$this->controller->delete(($this->request)([],'DELETE'),$row))->toThrow(HttpException::class);
});

it('updates only GEP information, records changes and retains deleted activity and student identity',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();$original=Student::find(1)->toJson();
    $this->controller->save(($this->request)([...$this->payload,'notes'=>'Updated GEP note','full_name_en'=>'MUST NOT CHANGE'],'PUT'),$row);
    expect($row->fresh()->notes)->toBe('Updated GEP note')->and(Student::find(1)->toJson())->toBe($original);
    $history=$this->controller->history(($this->request)([],'GET'),$row)->getData(true)['data'];
    expect(array_column($history,'action'))->toBe(['updated','created']);
    $this->controller->delete(($this->request)([],'DELETE'),$row);
    expect(GepEnrollment::count())->toBe(0)->and(GepEnrollment::withTrashed()->count())->toBe(1)->and(GepStudent::count())->toBe(1)->and(Student::count())->toBe(2);
    expect(DB::table('tb_gep_enrollment_history')->count())->toBe(3);
    $this->controller->save(($this->request)($this->payload));expect(GepEnrollment::count())->toBe(1)->and(GepStudent::count())->toBe(1);
});

it('returns activity history with historical assignment labels and enforces history campus permissions',function(){
    $this->controller->save(($this->request)($this->payload));
    $row=GepEnrollment::first();
    $this->controller->save(($this->request)([...$this->payload,'notes'=>'Updated history note'],'PUT'),$row);
    $result=$this->controller->history(($this->request)([],'GET'),$row)->getData(true);
    expect(array_column($result['data'],'action'))->toBe(['updated','created'])
        ->and($result['lookups']['term_assignment_id'][1])->toBe(['year'=>'2026','term'=>'Term 1'])
        ->and($result['lookups']['campus_id'][1])->toBe('BKK')
        ->and($result['lookups']['level_id'][1])->toBe('Level 1')
        ->and($result['lookups']['class_type_id'][1])->toBe('Full-Time');
    ($this->campusUser)(['gep-students.enrollment.history']);
    expect(fn()=>$this->controller->history(($this->request)([],'GET'),$row))->toThrow(HttpException::class);
});

it('shows GEP profiles to enrollment viewers with resolved family details and campus scoped siblings',function(){
    $this->mock(\App\Support\GepReportBranding::class)->shouldReceive('logo')->andReturn('data:image/png;base64,logo');
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>2]));
    $first=GepEnrollment::first();$second=GepEnrollment::latest('id')->first();
    foreach([$first,$second] as $record)$record->gepStudent->update(['profile'=>[...$record->gepStudent->profile,'family_number'=>'GEP-SHARED','nationality_country_id'=>1,'birth_province_id'=>1,'family_history'=>[['private'=>'audit']]]]);
    DB::table('tb_gep_family')->where('family_number','GEP-SHARED')->update(['parent_information'=>json_encode(['mother'=>['name_en'=>'GEP MOTHER','occupation_id'=>1,'nationality_country_id'=>1,'phone'=>'012345678']])]);
    ($this->campusUser)(['gep-students.enrollment.create','gep-students.enrollment.edit']);
    $result=$this->controller->studentProfile(($this->request)([],'GET'),$first->fresh())->getData(true);
    expect($result['student']['full_name_en'])->toBe('EXISTING STUDENT')
        ->and($result['student']['nationality_country']['nationality_name_en'])->toBe('Cambodian')
        ->and($result['student']['birth_province']['province_name_en'])->toBe('Province One')
        ->and($result['student']['families'][0]['members'][0]['full_name_en'])->toBe('GEP MOTHER')
        ->and($result['student']['families'][0]['members'][0]['occupation_en'])->toBe('Teacher')
        ->and($result['student'])->not->toHaveKey('family_history')->and($result['siblings'])->toBe([]);
    expect(fn()=>$this->controller->studentProfile(($this->request)([],'GET'),$second))->toThrow(HttpException::class);
    $this->user=Mockery::mock(User::class)->makePartial();$this->user->id=1;$this->user->shouldReceive('isSuperAdmin')->andReturn(true);
    $all=$this->controller->studentProfile(($this->request)([],'GET'),$first->fresh())->getData(true);
    expect($all['siblings'])->toHaveCount(1)->and($all['siblings'][0]['name_en'])->toBe('OTHER CAMPUS STUDENT');
});

it('paginates and summarizes the filtered GEP records and keeps completed historical students visible',function(){
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2]));
    $active=$this->controller->fetch(($this->request)([],'GET'))->getData(true)['summary'];
    expect($active['active-male'])->toBe(1)->and($active['active-female'])->toBe(1);
    DB::table('tb_gep_enrollment')->where('id',1)->update(['enrollment_status'=>'completed']);
    DB::table('tb_gep_enrollment')->where('id',2)->update(['enrollment_status'=>'withdrawn']);
    $statuses=$this->controller->fetch(($this->request)([],'GET'))->getData(true)['summary'];
    expect($statuses['active-male'])->toBe(0)->and($statuses['active-female'])->toBe(0)
        ->and($statuses['completed-male'])->toBe(1)->and($statuses['completed-female'])->toBe(0)
        ->and($statuses['withdrawn-male'])->toBe(0)->and($statuses['withdrawn-female'])->toBe(1);
    $list=$this->controller->fetch(($this->request)(['enrollment_status'=>'completed','perPage'=>'all','page'=>99],'GET'))->getData(true);
    expect($list['summary'])->toBe(['total'=>1,'male'=>1,'female'=>0,'active'=>0,'pending'=>0,'completed'=>1,'withdrawn'=>0,'new'=>1,'new-male'=>1,'new-female'=>0,'active-male'=>0,'active-female'=>0,'completed-male'=>1,'completed-female'=>0,'withdrawn-male'=>0,'withdrawn-female'=>0])->and($list['records']['current_page'])->toBe(1)->and($list['records']['data'])->toHaveCount(1);
    $filtered=$this->controller->fetch(($this->request)(['search'=>'GEP-000002'],'GET'))->getData(true);expect($filtered['records']['data'])->toHaveCount(1);
    $this->controller->fetch(($this->request)(['campus_id'=>2],'GET'))->getData(true);expect(GepEnrollment::count())->toBe(2);
});

it('blocks changes and deletion after the term has finished',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();
    DB::table('tb_gep_term_assignment')->where('id',1)->update(['lifecycle_status'=>'finished']);
    expect(fn()=>$this->controller->save(($this->request)($this->payload,'PUT'),$row))->toThrow(ValidationException::class);
    expect(fn()=>$this->controller->delete(($this->request)([],'DELETE'),$row))->toThrow(ValidationException::class);
    expect(DB::table('tb_gep_enrollment_history')->count())->toBe(1);
});

it('renders enrollment page data with campus scoped permissions',function(){
    ($this->campusUser)();$view=$this->controller->index(($this->request)([],'GET'));
    expect($view->name())->toBe('gep.enrollments')->and($view->getData()['options']['campuses']->pluck('id')->all())->toBe([1]);
});

it('provides current enrollment filter scopes only for permitted campuses without student data',function(){
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'campus_id'=>2,'student_id'=>2]));
    ($this->campusUser)();
    $options=$this->controller->index(($this->request)([],'GET'))->getData()['options'];
    expect($options['filterScopes']->count())->toBe(1);
    $scopes=$this->controller->fetch(($this->request)([],'GET'))->getData(true)['filterScopes'];
    expect($scopes)->toHaveCount(1)->and($scopes[0])->toBe(['academic_year_id'=>1,'term_assignment_id'=>1,'campus_id'=>1,'level_id'=>1,'class_id'=>1,'class_type_id'=>1,'group_id'=>1]);
    GepEnrollment::where('campus_id',1)->first()->delete();
    expect($this->controller->fetch(($this->request)([],'GET'))->getData(true)['filterScopes'])->toBe([]);
});

it('filters student lookup by year campus and class on the same permitted enrollment',function(){
    DB::table('tb_student_enrollment')->where('student_id',2)->update(['academic_year_id'=>2,'class_id'=>2]);
    $lookup=fn($filters)=>$this->controller->students(($this->request)($filters,'GET'))->getData(true)['data'];
    expect(array_column($lookup(['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1]),'id'))->toBe([1])
        ->and($lookup(['academic_year_id'=>2,'campus_id'=>1]))->toBe([])
        ->and(array_column($lookup(['academic_year_id'=>2,'class_id'=>2]),'id'))->toBe([2]);
    DB::table('tb_student_enrollment')->insert(['student_id'=>2,'campus_id'=>1,'academic_year_id'=>1,'class_id'=>1]);
    // Separate historical rows must not satisfy different filters together.
    expect($lookup(['academic_year_id'=>2,'campus_id'=>1,'class_id'=>2]))->toBe([]);
    DB::table('tb_student_enrollment')->where('student_id',2)->where('campus_id',1)->delete();
    ($this->campusUser)();
    expect(array_column($lookup([]),'id'))->toBe([1]);
    $options=$this->controller->index(($this->request)([],'GET'))->getData()['options'];
    expect($options['lookupYears']->pluck('id')->all())->toBe([1])->and($options['lookupClasses']->pluck('id')->all())->toBe([1]);
});

it('saves optional mother father and guardian details without changing shared WIS information',function(){
    $wis=DB::table('tb_student')->get()->toJson();
    $this->controller->save(($this->request)([...$this->payload,'mother_name_en'=>'MOTHER NAME','mother_name_kh'=>'Mother Khmer',
        'mother_phone'=>'012 345 678','mother_occupation'=>'Teacher','mother_nationality'=>'Cambodian','mother_workplace'=>'Phnom Penh',
        'father_name_en'=>'FATHER NAME','father_phone'=>'098 765 432','guardian_name_en'=>'','guardian_phone'=>'']));
    $row=GepEnrollment::firstOrFail();
    expect($row->parent_information['mother']['name_en'])->toBe('MOTHER NAME')
        ->and($row->parent_information['mother']['occupation'])->toBe('Teacher')
        ->and($row->parent_information['father']['name_en'])->toBe('FATHER NAME')
        ->and($row->parent_information['guardian']['name_en'])->toBeNull()
        ->and(DB::table('tb_student')->get()->toJson())->toBe($wis);
    $this->controller->save(($this->request)([...$this->payload,'mother_name_en'=>'UPDATED MOTHER'],'PUT'),$row);
    expect($row->fresh()->parent_information['mother']['name_en'])->toBe('UPDATED MOTHER');
    $audit=json_decode(DB::table('tb_gep_enrollment_history')->orderByDesc('id')->value('after_values'),true);
    expect($audit['parent_information']['mother']['name_en'])->toBe('UPDATED MOTHER');
});

it('accepts an entirely blank optional parent section',function(){
    $empty=[];
    foreach(['mother','father','guardian'] as $parent)foreach(['name_en','name_kh','occupation','nationality','phone','workplace'] as $field)$empty[$parent.'_'.$field]='';
    $this->controller->save(($this->request)([...$this->payload,...$empty]));
    expect(GepEnrollment::firstOrFail()->parent_information['guardian']['name_en'])->toBeNull();
});

it('stores a cropped GEP photo as exactly 600 by 800 WebP under 40 KB and preserves the WIS photo',function(){
    \Illuminate\Support\Facades\Storage::fake('public');
    DB::table('tb_student')->where('id',1)->update(['photo_path'=>'student_photos/wis-original.webp']);
    $request=($this->request)($this->payload);
    $request->files->set('photo',\Illuminate\Http\UploadedFile::fake()->image('crop.png',600,800));
    $this->controller->save($request);
    $member=GepStudent::firstOrFail();$bytes=\Illuminate\Support\Facades\Storage::disk('public')->get($member->photo_path);
    $size=getimagesizefromstring($bytes);
    expect($size[0])->toBe(600)->and($size[1])->toBe(800)->and($size['mime'])->toBe('image/webp')
        ->and(strlen($bytes))->toBeLessThan(40*1024)->and(Student::find(1)->photo_path)->toBe('student_photos/wis-original.webp');
    expect($this->controller->fetch(($this->request)([],'GET'))->getData(true)['records']['data'][0]['gep_student']['photo_url'])->toContain($member->photo_path);
    $row=GepEnrollment::firstOrFail();$request=($this->request)($this->payload,'PUT');
    $request->files->set('photo',\Illuminate\Http\UploadedFile::fake()->image('second.png',600,800));
    $this->controller->save($request,$row);
    \Illuminate\Support\Facades\Storage::disk('public')->assertMissing($member->photo_path);
    \Illuminate\Support\Facades\Storage::disk('public')->assertExists($member->fresh()->photo_path);
});

it('rejects uncropped photos before any enrollment or file is created',function(){
    \Illuminate\Support\Facades\Storage::fake('public');
    $request=($this->request)($this->payload);
    $request->files->set('photo',\Illuminate\Http\UploadedFile::fake()->image('original.png',1200,1600));
    expect(fn()=>$this->controller->save($request))->toThrow(ValidationException::class);
    expect(GepEnrollment::count())->toBe(0)->and(\Illuminate\Support\Facades\Storage::disk('public')->allFiles())->toBe([]);
});

it('rolls back identity enrollment and photo when audit storage fails',function(){
    \Illuminate\Support\Facades\Storage::fake('public');
    DB::statement("CREATE TRIGGER reject_gep_audit BEFORE INSERT ON tb_gep_enrollment_history BEGIN SELECT RAISE(ABORT, 'audit unavailable'); END");
    $request=($this->request)([...$this->payload,'source'=>'new','full_name_en'=>'ROLLBACK STUDENT','gender'=>'F','date_of_birth'=>'2012-06-15']);
    $request->files->set('photo',\Illuminate\Http\UploadedFile::fake()->image('crop.png',600,800));
    expect(fn()=>$this->controller->save($request))->toThrow(\Illuminate\Database\QueryException::class);
    expect(Student::count())->toBe(2)->and(GepStudent::count())->toBe(0)->and(GepEnrollment::count())->toBe(0)
        ->and(\Illuminate\Support\Facades\Storage::disk('public')->allFiles())->toBe([]);
});

it('measures the exact saved portrait and protects photo processing from view only users',function(){
    $request=($this->request)([]);
    $request->files->set('photo',\Illuminate\Http\UploadedFile::fake()->image('crop.png',600,800));
    $result=$this->controller->photoSize($request,app(\App\Services\StudentPhotoProcessor::class))->getData(true);
    expect($result['width'])->toBe(600)->and($result['height'])->toBe(800)->and($result['bytes'])->toBeLessThan(40*1024);
    ($this->campusUser)(['gep-students.enrollment.create','gep-students.enrollment.edit']);
    expect(fn()=>$this->controller->photoSize(($this->request)([]),app(\App\Services\StudentPhotoProcessor::class)))->toThrow(HttpException::class);
});

it('prefills Western family information without copying remarks and preserves independent GEP family edits',function($link){
    DB::table('tb_student')->where('id',1)->update(['family_number'=>'WIS-F1','remarks'=>'Registrar review: internal import note']);
    DB::table('tb_family')->insert(['id'=>1,'family_number'=>'WIS-F1']);
    DB::table('tb_family_member')->insert([
        ['id'=>1,'family_id'=>1,'relationship_type'=>'mother','full_name_en'=>'CURRENT MOTHER','phone'=>'012345678','occupation_id'=>1,'nationality_country_id'=>1,'workplace'=>'School'],
        ['id'=>2,'family_id'=>1,'relationship_type'=>'father','full_name_en'=>'CURRENT FATHER','phone'=>'098765432','occupation_id'=>null,'nationality_country_id'=>1,'workplace'=>'Office'],
        ['id'=>3,'family_id'=>null,'relationship_type'=>'mother','full_name_en'=>'OLD MOTHER','phone'=>'011111111','occupation_id'=>null,'nationality_country_id'=>null,'workplace'=>null],
    ]);
    if($link==='family link')DB::table('tb_family_student')->insert(['student_id'=>1,'family_id'=>1]);
    DB::table('tb_student_family_member')->insert(['student_id'=>1,'family_member_id'=>3,'relationship_type'=>'mother']);
    $before=DB::table('tb_family_member')->get()->toJson();
    $data=$this->controller->profile(($this->request)(['student_id'=>1],'GET'))->getData(true);
    expect($data['parent_information']['mother'])->toMatchArray(['name_en'=>'CURRENT MOTHER','phone'=>'012345678','occupation_id'=>1,'occupation'=>'Teacher','nationality_country_id'=>1,'workplace'=>'School'])
        ->and($data['parent_information']['father']['name_en'])->toBe('CURRENT FATHER')
        ->and($data['profile'])->not->toHaveKey('remarks');
    $this->controller->save(($this->request)($this->payload));$member=GepStudent::first();
    expect($member->profile)->not->toHaveKey('remarks');
    $existing=$this->controller->profile(($this->request)(['gep_student_id'=>$member->id],'GET'))->getData(true);
    expect($existing['parent_information']['father']['name_en'])->toBe('CURRENT FATHER');
    DB::transaction(fn()=>$member->saveFamilyInformation(['mother'=>['name_en'=>'GEP MOTHER']],$this->user));
    $independent=$this->controller->profile(($this->request)(['student_id'=>1],'GET'))->getData(true);
    expect($independent['parent_information'])->toBe(['mother'=>['name_en'=>'GEP MOTHER']])
        ->and(DB::table('tb_family_member')->get()->toJson())->toBe($before)
        ->and(DB::table('tb_student')->where('id',1)->value('remarks'))->toBe('Registrar review: internal import note')
        ->and(file_get_contents(resource_path('views/gep/_student-profile-fields.blade.php')))->toContain('gep-form-remarks');
    ($this->campusUser)();expect(fn()=>$this->controller->profile(($this->request)(['student_id'=>2],'GET')))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
})->with(['family number','family link']);

it('stores all WIS style fields in a separate editable GEP profile',function(){
    $wis=DB::table('tb_student')->get()->toJson();
    $fields=['full_name_en'=>'GEP COPY NAME','full_name_kh'=>'ឈ្មោះសិស្ស','gender'=>'F','date_of_birth'=>'2012-02-03',
        'nationality_country_id'=>1,'family_number'=>'GEP-F001','home_phone'=>'012 345 678','email'=>'gep@example.test','remarks'=>'GEP only remarks',
        'birth_country_id'=>1,'birth_province_id'=>1,'birth_district_id'=>1,'birth_commune_id'=>1,'birth_village_id'=>1,
        'address_country_id'=>1,'address_province_id'=>1,'address_district_id'=>1,'address_commune_id'=>1,'address_village_id'=>1,
        'address_house_no_en'=>'10','address_house_no_kh'=>'១០','address_street_en'=>'12','address_street_kh'=>'១២',
        'current_address_en'=>'GEP home address','current_address_kh'=>'អាសយដ្ឋាន','previous_school'=>'Another School',
        'experienced_english'=>'Two years','test_result'=>'Level 3','tested_by'=>'GEP Teacher'];
    $this->controller->save(($this->request)([...$this->payload,...$fields,'student_identifier'=>'WIS001','mother_occupation_id'=>1,'mother_nationality_country_id'=>1]));
    $row=GepEnrollment::firstOrFail();$profile=$row->gepStudent->profile;
    foreach($fields as $key=>$value)expect((string)$profile[$key])->toBe((string)($key==='home_phone'?'+85512345678':$value));
    expect($profile['gender_kh'])->toBe('ស្រី')->and($row->gepStudent->student_identifier)->toBe('WIS001')
        ->and(DB::table('tb_student')->get()->toJson())->toBe($wis);
    $this->controller->save(($this->request)([...$this->payload,'full_name_en'=>'UPDATED GEP NAME','current_address_en'=>'Updated GEP address'],'PUT'),$row);
    expect($row->fresh()->gepStudent->profile['full_name_en'])->toBe('UPDATED GEP NAME')
        ->and($row->fresh()->gepStudent->profile['birth_village_id'])->toBe(1)
        ->and(DB::table('tb_student')->get()->toJson())->toBe($wis);
    $list=$this->controller->fetch(($this->request)(['search'=>'UPDATED GEP NAME'],'GET'))->getData(true);
    expect($list['summary']['total'])->toBe(1)->and($list['records']['data'][0]['gep_student'])->not->toHaveKey('student');
});

it('uses a protected cloud photo fallback for WIS enrollment profiles while keeping independent GEP photos',function(){
    config(['student_photos.cloud_serve'=>true,'student_photos.cloud_copy'=>false]);
    \Illuminate\Support\Facades\Storage::fake('public');
    DB::table('tb_student')->where('id',1)->update(['photo_path'=>'student_photos/cloud-only.webp']);
    $before=DB::table('tb_student')->get()->toJson();
    $data=$this->controller->profile(($this->request)(['student_id'=>1],'GET'))->getData(true);
    expect($data['photo_url'])->toContain('/student-photos/1/image?','signature=')->not->toContain('/storage/');
    expect(\Illuminate\Support\Facades\URL::hasValidSignature(Request::create($data['photo_url'])))->toBeTrue();
    $this->controller->save(($this->request)($this->payload));
    $member=GepStudent::firstOrFail();$member->update(['photo_path'=>'gep_student_photos/independent.webp']);
    $data=$this->controller->profile(($this->request)(['student_id'=>1],'GET'))->getData(true);
    expect($data['photo_url'])->toContain('/storage/gep_student_photos/independent.webp')
        ->and(DB::table('tb_student')->get()->toJson())->toBe($before);
    ($this->campusUser)();
    expect(fn()=>$this->controller->profile(($this->request)(['student_id'=>2],'GET')))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    \Illuminate\Support\Facades\Storage::disk('public')->assertMissing('student_photos/cloud-only.webp');
});

it('keeps copied WIS details as a snapshot when the WIS profile changes',function(){
    $preview=$this->controller->profile(($this->request)(['student_id'=>1],'GET'))->getData(true);
    expect($preview['profile']['date_of_birth'])->toBe('2010-01-01');
    $this->controller->save(($this->request)($this->payload));
    DB::table('tb_student')->where('id',1)->update(['full_name_en'=>'CHANGED IN WIS']);
    $member=GepStudent::firstOrFail();
    expect($member->profile['full_name_en'])->toBe('EXISTING STUDENT')->and($member->profile['date_of_birth'])->toBe('2010-01-01');
    $preview=$this->controller->profile(($this->request)(['student_id'=>1],'GET'))->getData(true);
    expect($preview['profile']['full_name_en'])->toBe('EXISTING STUDENT');
});

it('can find and enroll a GEP only student again without creating any WIS identity',function(){
    $this->controller->save(($this->request)([...$this->payload,'source'=>'new','student_id'=>null,'full_name_en'=>'GEP ONLY STUDENT','date_of_birth'=>null,'student_identifier'=>'GEP-ONLY-100']));
    $member=GepStudent::firstOrFail();
    $matches=$this->controller->students(($this->request)(['q'=>'GEP ONLY','campus_id'=>1],'GET'))->getData(true)['data'];
    expect($matches[0]['gep_student_id'])->toBe($member->id);
    $profile=$this->controller->profile(($this->request)(['gep_student_id'=>$member->id],'GET'))->getData(true);
    expect($profile['profile']['full_name_en'])->toBe('GEP ONLY STUDENT');
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>null,'gep_student_id'=>$member->id,'term_assignment_id'=>2,'enrollment_status'=>'pending']));
    expect(GepStudent::count())->toBe(1)->and(GepEnrollment::count())->toBe(2)->and(Student::count())->toBe(2);
});

it('validates location hierarchy and returns only children of the selected location',function(){
    $this->controller->save(($this->request)([...$this->payload,'birth_country_id'=>1,'birth_province_id'=>1,'birth_district_id'=>1]));
    $list=$this->controller->locations(($this->request)(['type'=>'province','parent_id'=>1],'GET'))->getData(true);
    expect(array_column($list['data'],'id'))->toBe([1]);
    expect($this->controller->locations(($this->request)(['type'=>'province','parent_id'=>2],'GET'))->getData(true)['data'])->toBe([]);
    expect(fn()=>$this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'birth_country_id'=>2,'birth_province_id'=>1])))->toThrow(ValidationException::class);
    expect(fn()=>$this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'address_district_id'=>1])))->toThrow(ValidationException::class);
    ($this->campusUser)(['gep-students.enrollment.create','gep-students.enrollment.edit']);
    expect(fn()=>$this->controller->locations(($this->request)(['type'=>'province','parent_id'=>1],'GET')))->toThrow(HttpException::class);
});

it('links only permitted GEP families and protects selected profiles by campus',function(){
    $this->controller->save(($this->request)([...$this->payload,'family_number'=>'GEP-FAMILY','mother_name_en'=>'GEP MOTHER']));
    $first=GepStudent::firstOrFail();
    $this->controller->save(($this->request)([...$this->payload,'source'=>'new','student_id'=>null,'full_name_en'=>'GEP SIBLING','existing_family_id'=>$first->id]));
    expect(GepStudent::latest('id')->first()->profile['family_number'])->toBe('GEP-FAMILY');
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>2,'family_number'=>'OTHER FAMILY']));
    $other=GepStudent::latest('id')->first();
    ($this->campusUser)();
    expect(fn()=>$this->controller->profile(($this->request)(['gep_student_id'=>$other->id],'GET')))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect(fn()=>$this->controller->profile(($this->request)(['student_id'=>2],'GET')))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect(fn()=>$this->controller->save(($this->request)([...$this->payload,'source'=>'new','student_id'=>null,'full_name_en'=>'CAMPUS CHILD','existing_family_id'=>$other->id])))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect(GepStudent::count())->toBe(3);
});

it('rejects duplicate GEP student IDs and unknown country and parent settings',function(){
    $this->controller->save(($this->request)([...$this->payload,'student_identifier'=>'GEP100']));
    foreach([['student_identifier'=>'GEP100'],['nationality_country_id'=>999],['mother_occupation_id'=>999]] as $invalid){
        expect(fn()=>$this->controller->save(($this->request)([...$this->payload,'source'=>'new','student_id'=>null,'full_name_en'=>'ANOTHER GEP',...$invalid])))->toThrow(ValidationException::class);
    }
    expect(GepStudent::count())->toBe(1);
});

it('continues the six digit sequence across academic years after direct imports',function(){
    DB::table('tb_gep_student')->insert(['student_identifier'=>'26193510','source'=>'new','profile'=>json_encode(['full_name_en'=>'IMPORTED'])]);
    $allocator=app(\App\Services\GepStudentIdAllocator::class);
    DB::transaction(function()use($allocator){expect($allocator->allocate('2027'))->toBe('27195718');});
    DB::transaction(function()use($allocator){expect($allocator->allocate('2026'))->toBe('26195719');});
    expect(GepStudent::first()->student_identifier)->toBe('26193510');
    expect(fn()=>$allocator->allocate('2027'))->toThrow(LogicException::class);
});

it('advances the GEP ID starting point without rewinding higher counters or changing existing IDs',function(){
    GepStudent::create(['student_identifier'=>'26195718','source'=>'new','profile'=>['full_name_en'=>'EXISTING']]);
    $migration=require database_path('migrations/2026_11_30_000004_advance_gep_student_id_sequence.php');$migration->up();
    $allocator=app(\App\Services\GepStudentIdAllocator::class);
    DB::transaction(fn()=>expect($allocator->allocate('2026'))->toBe('26195719'));
    DB::table('tb_gep_student_id_sequence')->update(['last_number'=>196000]);$migration->up();$migration->down();
    expect(DB::table('tb_gep_student_id_sequence')->value('last_number'))->toBe(196000)->and(GepStudent::first()->student_identifier)->toBe('26195718');
    DB::transaction(fn()=>expect($allocator->allocate('2026'))->toBe('26196001'));
});

it('advances the counter for imported models and never renumbers an existing GEP student',function(){
    $member=GepStudent::create(['student_identifier'=>'25194000','source'=>'new','profile'=>['full_name_en'=>'IMPORTED']]);
    expect($member->profile['family_number'])->toBe('GEP-F25194000');
    expect(DB::table('tb_gep_student_id_sequence')->value('last_number'))->toBe(194000);
    expect(fn()=>$member->update(['student_identifier'=>'26194001']))->toThrow(ValidationException::class);
    $member->refresh();
    DB::transaction(function(){expect(app(\App\Services\GepStudentIdAllocator::class)->allocate('2027'))->toBe('27195718');});
    DB::table('tb_gep_student_id_sequence')->update(['last_number'=>194100]);
    expect(app(\App\Services\GepStudentIdAllocator::class)->synchronize())->toBe(194100);
});

it('previews and imports GEP profiles enrollments and families separately without changing WIS',function(){
    $transfer=app(\App\Services\GepDataTransfer::class);$wis=DB::table('tb_student')->get()->toJson();
    $students=[['student_identifier'=>'26193510','full_name_en'=>'IMPORTED GEP','gender'=>'F','date_of_birth'=>'2010-01-01','home_phone'=>'012345678','nationality_en'=>'Cambodian']];
    DB::beginTransaction();$transfer->import('students',$students,$this->user);DB::rollBack();
    expect(GepStudent::count())->toBe(0)->and(DB::table('tb_gep_student_id_sequence')->value('last_number'))->toBe(190000);
    DB::transaction(fn()=>$transfer->import('students',$students,$this->user));
    expect(GepStudent::count())->toBe(1)->and(GepEnrollment::count())->toBe(0);
    DB::transaction(fn()=>$transfer->import('students',[['student_identifier'=>'26193510','full_name_en'=>'IMPORTED GEP','home_phone'=>'']],$this->user));
    expect(GepStudent::first()->profile['home_phone'])->toBe('+85512345678');
    $row=['student_identifier'=>'26193510','academic_year'=>'2026','term'=>'Term 1','campus'=>'Campus One','level'=>'Level 1','class'=>'A','class_type'=>'Full-Time','group'=>'M','enrollment_status'=>'completed','enrolled_on'=>'2026-01-01'];
    $row['campus']=DB::table('tb_school_info')->where('id',1)->value('campus_name_en');
    DB::table('tb_gep_term_assignment')->where('id',2)->delete();
    DB::transaction(fn()=>$transfer->import('enrollments',[$row],$this->user));
    $family=['student_identifier'=>'26193510','academic_year'=>'2026','term'=>'Term 1','relationship_type'=>'mother','full_name_en'=>'MOTHER NAME','phone'=>'012345678','nationality'=>'Cambodia','occupation'=>'Teacher'];
    DB::transaction(fn()=>$transfer->import('families',[$family],$this->user));
    expect(GepStudent::first()->familyInformation()['mother']['phone'])->toBe('+85512345678')
        ->and(GepEnrollment::first()->enrollment_status)->toBe('completed')
        ->and(DB::table('tb_student')->get()->toJson())->toBe($wis);
    foreach(['students','enrollments','families'] as $type){expect($transfer->samples($type))->toHaveCount(2);expect($transfer->export($type,$this->user))->toHaveCount(1);}
    expect(app(\App\Services\GepStudentIdAllocator::class)->synchronize())->toBe(193510);
});

it('reuses setting matches during an import and refreshes them after success or failure',function(){
    $names=\App\Support\GepTransferNames::class;
    DB::enableQueryLog();DB::flushQueryLog();
    $names::withImportCache(function()use($names){
        for($i=0;$i<20;$i++)expect($names::country(['any'=>'Cambodia']))->toBe(1);
        for($i=0;$i<20;$i++)expect($names::country(['any'=>'Unknown']))->toBeNull();
    });
    $queries=DB::getQueryLog();DB::disableQueryLog();
    expect($queries)->toHaveCount(2);
    DB::table('tb_country')->insert(['id'=>3,'country_name_en'=>'Cambodia']);
    // An ambiguous setting must not reuse the previous successful import's match.
    expect($names::withImportCache(fn()=>$names::country(['any'=>'Cambodia'])))->toBeNull();
    expect(fn()=>$names::withImportCache(function()use($names){
        expect($names::country(['any'=>'Thailand']))->toBe(2);
        throw new \RuntimeException('Import failed');
    }))->toThrow(\RuntimeException::class);
    DB::table('tb_country')->where('id',2)->update(['country_name_en'=>'Changed']);
    expect($names::country(['any'=>'Thailand']))->toBeNull();
});

it('imports a historical fifth term only in its assigned year',function(){
    $transfer=app(\App\Services\GepDataTransfer::class);
    DB::table('tb_gep_term')->insert(['id'=>5,'term_name'=>'Term 5','status'=>true]);
    DB::table('tb_gep_academic_year')->insert(['id'=>5,'academic_year'=>'2020','status'=>true]);
    DB::table('tb_gep_term_assignment')->insert(['academic_year_id'=>5,'term_id'=>5,'sort_order'=>5,'lifecycle_status'=>'finished']);
    $transfer->import('students',[['student_identifier'=>'HISTORY-5','full_name_en'=>'HISTORY TEST']],$this->user);
    $row=$transfer->samples('enrollments')[0];
    $row=array_replace($row,['student_identifier'=>'HISTORY-5','academic_year'=>'2020','term'=>'Term 5',
        'campus'=>DB::table('tb_school_info')->where('id',1)->value('campus_name_en'),
        'enrollment_status'=>'completed','enrolled_on'=>'2020-10-01']);
    DB::transaction(fn()=>$transfer->import('enrollments',[$row],$this->user));
    expect(GepEnrollment::first()->termAssignment->term->term_name)->toBe('Term 5')
        ->and(GepEnrollment::first()->enrollment_status)->toBe('completed');
    $row['academic_year']='2026';$row['enrolled_on']='2026-10-01';
    expect(fn()=>DB::transaction(fn()=>$transfer->import('enrollments',[$row],$this->user)))->toThrow(ValidationException::class);
    expect(GepEnrollment::count())->toBe(1)
        ->and(DB::table('tb_gep_term_assignment')->where('academic_year_id',1)->where('term_id',5)->exists())->toBeFalse();
});

it('imports levels by full name or abbreviation and rejects ambiguous level matches atomically',function(){
    $transfer=app(\App\Services\GepDataTransfer::class);
    DB::table('tb_gep_term_assignment')->where('id',2)->delete();
    DB::table('tb_gep_level')->where('id',1)->update(['level_name'=>'Young Learner 5','short_name'=>'YL5']);
    $transfer->import('students',[['student_identifier'=>'LEVEL-TEST','full_name_en'=>'LEVEL TEST']],$this->user);
    $row=array_replace($transfer->samples('enrollments')[0],[
        'student_identifier'=>'LEVEL-TEST','level'=>'YL5',
        'campus'=>DB::table('tb_school_info')->where('id',1)->value('campus_name_en'),
    ]);
    DB::transaction(fn()=>$transfer->import('enrollments',[$row],$this->user));
    expect(GepEnrollment::first()->level_id)->toBe(1);
    $row['level']='Young Learner 5';
    DB::transaction(fn()=>$transfer->import('enrollments',[$row],$this->user));
    expect(GepEnrollment::count())->toBe(1)->and(GepEnrollment::first()->level_id)->toBe(1);
    DB::table('tb_gep_level')->insert(['id'=>2,'level_name'=>'YL5','short_name'=>'OTHER']);
    $row['level']='YL5';$row['notes']='Must not save';
    expect(fn()=>DB::transaction(fn()=>$transfer->import('enrollments',[$row],$this->user)))
        ->toThrow(ValidationException::class,'Level name or abbreviation');
    expect(GepEnrollment::count())->toBe(1)->and(GepEnrollment::first()->notes)->not->toBe('Must not save');
});

it('synchronizes enrollment statuses when switching terms backwards and finishing without changing payment or withdrawals',function(){
    Schema::table('tb_gep_term_assignment',function(Blueprint $t){$t->integer('started_slot')->nullable();$t->timestamps();});
    $this->controller->save(($this->request)($this->payload));
    DB::table('tb_gep_term_assignment')->where('id',1)->update(['lifecycle_status'=>'finished']);
    DB::table('tb_gep_term_assignment')->where('id',2)->update(['lifecycle_status'=>'started','started_slot'=>1]);
    $first=GepEnrollment::first();
    $first->update(['enrollment_status'=>'completed']);
    $later=$first->replicate();$later->term_assignment_id=2;$later->enrollment_status='completed';$later->save();
    $withdrawn=$first->replicate();$withdrawn->enrollment_status='withdrawn';$withdrawn->active_slot=null;$withdrawn->save();
    $graduated=$first->replicate();$graduated->enrollment_status='graduated';$graduated->active_slot=null;$graduated->save();
    $deleted=$first->replicate();$deleted->enrollment_status='completed';$deleted->active_slot=null;$deleted->save();$deleted->delete();
    $payment=DB::table('tb_gep_enrollment')->orderBy('id')->pluck('payment_status','id')->all();
    $controller=app(\App\Http\Controllers\GepTermAssignmentController::class);
    $assignment=\App\Models\GepTermAssignment::findOrFail(1);
    $controller->start(($this->request)(['confirm_finish_current'=>true]),$assignment);
    expect($first->refresh()->enrollment_status)->toBe('active')->and($later->refresh()->enrollment_status)->toBe('pending')
        ->and($withdrawn->refresh()->enrollment_status)->toBe('withdrawn')->and($graduated->refresh()->enrollment_status)->toBe('graduated')
        ->and(GepEnrollment::withTrashed()->find($deleted->id)->enrollment_status)->toBe('completed')
        ->and(DB::table('tb_gep_enrollment_history')->where('action','term_status_synced')->count())->toBe(2);
    $controller->finish(($this->request)(),$assignment);
    expect($first->refresh()->enrollment_status)->toBe('completed')->and($later->refresh()->enrollment_status)->toBe('pending')
        ->and(DB::table('tb_gep_enrollment')->orderBy('id')->pluck('payment_status','id')->all())->toBe($payment);
    $controller->start(($this->request)(),\App\Models\GepTermAssignment::findOrFail(2));
    expect($first->refresh()->enrollment_status)->toBe('completed')->and($later->refresh()->enrollment_status)->toBe('active');
});

it('preserves historical GEP IDs during import without advancing the new ID sequence',function(){
    $rows=[['student_identifier'=>'17L7B0010','full_name_en'=>'LEGACY ONE'],['student_identifier'=>'GEP-0020','full_name_en'=>'LEGACY TWO']];
    DB::transaction(fn()=>app(\App\Services\GepDataTransfer::class)->import('students',$rows,$this->user));
    expect(GepStudent::orderBy('id')->pluck('student_identifier')->all())->toBe(['17L7B0010','GEP-0020'])
        ->and(GepStudent::first()->profile['family_number'])->toBe('GEP-F17L7B0010')
        ->and(GepEnrollment::count())->toBe(0)
        ->and(DB::table('tb_gep_student_id_sequence')->value('last_number'))->toBe(190000);
});

it('imports family details before enrollment and preserves them across terms without duplicate exports',function(){
    $transfer=app(\App\Services\GepDataTransfer::class);
    DB::transaction(fn()=>$transfer->import('students',[['student_identifier'=>'26190001','full_name_en'=>'FAMILY PROFILE']],$this->user));
    $family=['student_identifier'=>'26190001','relationship_type'=>'mother','full_name_en'=>'MOTHER','phone'=>'012345678'];
    DB::beginTransaction();$transfer->import('families',[$family],$this->user);DB::rollBack();
    expect(GepStudent::first()->familyInformation())->toBe([]);
    DB::transaction(fn()=>$transfer->import('families',[$family],$this->user));
    expect(GepEnrollment::count())->toBe(0)->and($transfer->export('families',$this->user))->toHaveCount(1);
    $member=GepStudent::first();
    $base=['gep_student_id'=>$member->id,'campus_id'=>1,'level_id'=>1,'class_id'=>1,'class_type_id'=>1,'group_id'=>1,'enrollment_status'=>'pending','enrolled_on'=>'2026-01-01'];
    GepEnrollment::create([...$base,'term_assignment_id'=>1]);GepEnrollment::create([...$base,'term_assignment_id'=>2]);
    DB::transaction(fn()=>$transfer->import('families',[[...$family,'phone'=>'','full_name_en'=>'CORRECTED MOTHER']],$this->user));
    $export=$transfer->export('families',$this->user);
    expect($export)->toHaveCount(1)->and($export[0]['full_name_en'])->toBe('CORRECTED MOTHER')->and($export[0]['phone'])->toBe('+85512345678')
        ->and(array_key_exists('term',$export[0]))->toBeFalse()->and(array_key_exists('academic_year',$export[0]))->toBeFalse();
    expect($transfer->columns('families'))->not->toContain('term')->not->toContain('academic_year');
});

it('copies historical family details into the student profile without changing enrollment snapshots',function(){
    $this->controller->save(($this->request)([...$this->payload,'mother_name_en'=>'EARLIER MOTHER','mother_phone'=>'012345678']));
    $member=GepStudent::first();$profile=$member->profile;unset($profile['parent_information']);$member->update(['profile'=>$profile]);
    $snapshot=DB::table('tb_gep_enrollment')->get()->toJson();
    (require database_path('migrations/2026_11_26_000003_move_gep_family_information_to_students.php'))->up();
    (require database_path('migrations/2026_11_26_000004_create_gep_families.php'))->up();
    expect($member->fresh()->profile['parent_information']['mother']['name_en'])->toBe('EARLIER MOTHER')
        ->and(DB::table('tb_gep_enrollment')->get()->toJson())->toBe($snapshot);
    $this->controller->save(($this->request)([...$this->payload,'gep_student_id'=>$member->id,'student_id'=>null,'term_assignment_id'=>2,'enrollment_status'=>'pending']));
    expect(GepEnrollment::latest('id')->first()->parent_information['mother']['name_en'])->toBe('EARLIER MOTHER');
    $this->controller->save(($this->request)([...$this->payload,'term_assignment_id'=>2,'enrollment_status'=>'pending','mother_name_en'=>'CORRECTED MOTHER']),GepEnrollment::latest('id')->first());
    expect($member->fresh()->familyInformation()['mother']['name_en'])->toBe('CORRECTED MOTHER')
        ->and(GepEnrollment::orderBy('id')->first()->parent_information['mother']['name_en'])->toBe('EARLIER MOTHER');
    $records=$this->controller->fetch(($this->request)([],'GET'))->getData(true)['records']['data'];
    foreach($records as $record)expect($record['parent_information']['mother']['name_en'])->toBe('CORRECTED MOTHER');
});

it('links siblings by Family Number and exports shared parents once',function(){
    $transfer=app(\App\Services\GepDataTransfer::class);
    DB::transaction(fn()=>$transfer->import('students',[
        ['student_identifier'=>'26190001','family_number'=>'GEP-F26190001','full_name_en'=>'FIRST SIBLING'],
        ['student_identifier'=>'26190002','family_number'=>'GEP-F26190001','full_name_en'=>'SECOND SIBLING'],
        ['student_identifier'=>'26190003','family_number'=>'GEP-F26190003','full_name_en'=>'OTHER FAMILY'],
    ],$this->user));
    $mother=['family_number'=>'GEP-F26190001','relationship_type'=>'mother','full_name_en'=>'SHARED MOTHER','phone'=>'012345678'];
    DB::transaction(fn()=>$transfer->import('families',[$mother],$this->user));
    $members=GepStudent::orderBy('id')->get();
    foreach($members->take(2) as $member)expect($member->familyInformation()['mother']['name_en'])->toBe('SHARED MOTHER');
    expect($members[2]->familyInformation())->toBe([])->and(GepEnrollment::count())->toBe(0);
    $export=$transfer->export('families',$this->user);
    expect($export)->toHaveCount(1)->and($export[0]['family_number'])->toBe('GEP-F26190001')->and(array_key_exists('student_identifier',$export[0]))->toBeFalse();
    $parents=$members[1]->familyInformation();$parents['mother']['name_en']='CORRECTED MOTHER';
    DB::transaction(fn()=>$members[1]->saveFamilyInformation($parents,$this->user));
    expect($members[0]->fresh()->familyInformation()['mother']['name_en'])->toBe('CORRECTED MOTHER');
    expect(fn()=>DB::transaction(fn()=>$transfer->import('families',[$mother,$mother],$this->user)))->toThrow(ValidationException::class);
    expect($members[0]->fresh()->familyInformation()['mother']['name_en'])->toBe('CORRECTED MOTHER');
    expect(fn()=>DB::transaction(fn()=>$transfer->import('families',[[...$mother,'family_number'=>'UNKNOWN']],$this->user)))->toThrow(ValidationException::class);
});

it('migrates sibling family details into one record while retaining the original profile snapshots',function(){
    GepStudent::create(['source'=>'new','student_identifier'=>'26190001','profile'=>['family_number'=>'GEP-FSHARED','full_name_en'=>'FIRST','parent_information'=>['mother'=>['name_en'=>'EARLIER MOTHER','phone'=>'+85512345678']]]]);
    GepStudent::create(['source'=>'new','student_identifier'=>'26190002','profile'=>['family_number'=>'GEP-FSHARED','full_name_en'=>'SECOND','parent_information'=>['mother'=>['name_en'=>'LATEST MOTHER']]]]);
    $before=DB::table('tb_gep_student')->orderBy('id')->get()->toJson();
    (require database_path('migrations/2026_11_26_000004_create_gep_families.php'))->up();
    expect(\App\Models\GepFamily::count())->toBe(1)
        ->and(GepStudent::first()->familyInformation()['mother']['name_en'])->toBe('LATEST MOTHER')
        ->and(GepStudent::first()->familyInformation()['mother']['phone'])->toBe('+85512345678')
        ->and(DB::table('tb_gep_student')->orderBy('id')->get()->toJson())->toBe($before);
});

it('previews and applies Family Number CSV uploads without Student ID or term columns',function(){
    $transfer=app(\App\Services\GepDataTransfer::class);
    DB::transaction(fn()=>$transfer->import('students',[['student_identifier'=>'26190001','full_name_en'=>'STUDENT']],$this->user));
    $controller=app(\App\Http\Controllers\GepDataTransferController::class);
    $make=function(bool $apply=false){$r=($this->request)(['apply'=>$apply?'1':'0']);$r->files->set('file',\Illuminate\Http\UploadedFile::fake()->createWithContent('families.csv',"family_number,relationship_type,full_name_en\nGEP-F26190001,mother,MOTHER\n"));$r->setLaravelSession(app('session')->driver());return $r;};
    $controller->upload($make(),'families',$transfer);
    expect(GepStudent::first()->familyInformation())->toBe([]);
    $controller->upload($make(true),'families',$transfer);
    expect(GepStudent::first()->familyInformation()['mother']['name_en'])->toBe('MOTHER');
});

it('blocks changes to a shared family when a sibling is outside permitted campuses',function(){
    $this->controller->save(($this->request)([...$this->payload,'family_number'=>'GEP-FSHARED']));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>2,'family_number'=>'GEP-FSHARED']));
    ($this->campusUser)();
    $row=['family_number'=>'GEP-FSHARED','relationship_type'=>'mother','full_name_en'=>'UNAUTHORIZED'];
    expect(fn()=>DB::transaction(fn()=>app(\App\Services\GepDataTransfer::class)->import('families',[$row],$this->user)))->toThrow(HttpException::class);
    expect(fn()=>$this->controller->save(($this->request)([...$this->payload,'mother_name_en'=>'UNAUTHORIZED']),GepEnrollment::orderBy('id')->first()))->toThrow(HttpException::class);
    expect(GepStudent::first()->familyInformation())->toBe([]);
});

it('rejects duplicate upload records and rolls back the entire GEP import',function(){
    $transfer=app(\App\Services\GepDataTransfer::class);
    $rows=[['student_identifier'=>'26193510','full_name_en'=>'FIRST'],['student_identifier'=>'26193510','full_name_en'=>'SECOND']];
    expect(fn()=>DB::transaction(fn()=>$transfer->import('students',$rows,$this->user)))->toThrow(ValidationException::class);
    expect(GepStudent::count())->toBe(0)->and(DB::table('tb_gep_student_id_sequence')->value('last_number'))->toBe(190000);
});

it('transfers full location names in both languages without any internal ID columns',function(){
    $transfer=app(\App\Services\GepDataTransfer::class);
    foreach(['students','enrollments','families'] as $type)
        expect(collect($transfer->columns($type))->contains(fn($field)=>str_ends_with($field,'_id')))->toBeFalse();
    DB::table('tb_village')->where('id',1)->update(['village_name_en'=>'123','village_name_kh'=>'ភូមិមួយ']);
    $row=['student_identifier'=>'26193510','full_name_en'=>'NAMED LOCATIONS','nationality_en'=>'Cambodian','birth_country_en'=>' cambodia ','birth_province_en'=>'Province One','birth_district_en'=>'District One','birth_commune_en'=>'Commune One','birth_village_en'=>'123','birth_village_kh'=>'ភូមិមួយ','address_house_no_en'=>'168B','address_house_no_kh'=>'១៦៨ប','address_street_en'=>'Group 1','current_address_en'=>'Original complete address'];
    $result=DB::transaction(fn()=>$transfer->import('students',[$row],$this->user));
    $profile=GepStudent::first()->profile;
    expect($profile['nationality_country_id'])->toBe(1)->and($profile['birth_village_id'])->toBe(1)->and($result['unresolved_names'])->toBe(0);
    $export=$transfer->export('students',$this->user)[0];
    foreach($row as $field=>$value)expect($export[$field])->toBe($value);
    expect(array_key_exists('birth_village_id',$export))->toBeFalse();
    DB::transaction(fn()=>$transfer->import('students',[$export],$this->user));
    expect(GepStudent::first()->profile['birth_village_id'])->toBe(1);
});

it('retains misspelled and ambiguous addresses without guessing a location or losing text',function(){
    $transfer=app(\App\Services\GepDataTransfer::class);
    DB::table('tb_commune')->insert(['id'=>2,'district_id'=>1,'commune_name_en'=>'Commune One']);
    $row=['student_identifier'=>'26193510','full_name_en'=>'HISTORICAL ADDRESS','address_country_en'=>'Cambodia','address_province_en'=>'Province One','address_district_en'=>'District One','address_commune_en'=>'Commune One','address_village_en'=>'Old vilage spelling','birth_country_kh'=>'កម្ពុជា','birth_province_en'=>'Historical province spelling','birth_village_kh'=>'ភូមិចាស់','current_address_kh'=>'អាសយដ្ឋានដើម'];
    $result=DB::transaction(fn()=>$transfer->import('students',[$row],$this->user));
    $profile=GepStudent::first()->profile;
    expect($profile['address_district_id'])->toBe(1)->and($profile['address_commune_id'])->toBeNull()->and($profile['address_village_id'])->toBeNull()->and($result['unresolved_names'])->toBeGreaterThan(0);
    $export=$transfer->export('students',$this->user)[0];
    foreach($row as $field=>$value)expect($export[$field])->toBe($value);
    DB::transaction(fn()=>$transfer->import('students',[['student_identifier'=>$row['student_identifier'],'full_name_en'=>$row['full_name_en'],'address_village_en'=>'']],$this->user));
    expect($transfer->export('students',$this->user)[0]['address_village_en'])->toBe('Old vilage spelling');
});

it('clears stale location links when an imported parent name changes and preserves the old child text',function(){
    $transfer=app(\App\Services\GepDataTransfer::class);
    $row=['student_identifier'=>'26193510','full_name_en'=>'CHANGED ADDRESS','address_country_en'=>'Cambodia','address_province_en'=>'Province One','address_district_en'=>'District One','address_commune_en'=>'Commune One','address_village_en'=>'Village One'];
    DB::transaction(fn()=>$transfer->import('students',[$row],$this->user));
    DB::transaction(fn()=>$transfer->import('students',[['student_identifier'=>$row['student_identifier'],'full_name_en'=>$row['full_name_en'],'address_country_en'=>'Thailand']],$this->user));
    $profile=GepStudent::first()->profile;
    expect($profile['address_country_id'])->toBe(2)->and($profile['address_province_id'])->toBeNull()->and($profile['address_village_id'])->toBeNull();
    expect($transfer->export('students',$this->user)[0]['address_village_en'])->toBe('Village One');
});

it('imports and exports partial parents with blank English names without losing details',function(){
    $transfer=app(\App\Services\GepDataTransfer::class);
    DB::transaction(fn()=>$transfer->import('students',[['student_identifier'=>'26190001','full_name_en'=>'STUDENT']],$this->user));
    $rows=[['family_number'=>'GEP-F26190001','relationship_type'=>'mother','full_name_kh'=>'ម្តាយ','phone'=>'012345678'],
        ['family_number'=>'GEP-F26190001','relationship_type'=>'father','nationality'=>'Cambodian']];
    DB::transaction(fn()=>$transfer->import('families',$rows,$this->user));
    $export=$transfer->export('families',$this->user);
    expect($export)->toHaveCount(2)->and($export[0]['full_name_en'])->toBe('')->and($export[0]['full_name_kh'])->toBe('ម្តាយ')
        ->and($export[0]['phone'])->toBe('+85512345678')->and($export[1]['nationality'])->toBe('Cambodian');
    $update=DB::transaction(fn()=>$transfer->import('families',[['family_number'=>'GEP-F26190001','relationship_type'=>'mother','full_name_en'=>'','phone'=>'','workplace'=>'Test workplace']],$this->user));
    expect($update['updated'])->toBe(1)->and(GepStudent::first()->familyInformation()['mother']['phone'])->toBe('+85512345678');
    expect(fn()=>DB::transaction(fn()=>$transfer->import('families',[['family_number'=>'GEP-F26190001','relationship_type'=>'guardian','full_name_en'=>'']],$this->user)))->toThrow(ValidationException::class);
});

it('retains imported family spellings and unmatched profile names when editing the enrollment',function(){
    $this->controller->save(($this->request)([...$this->payload,'source'=>'new','student_id'=>null,'full_name_en'=>'IMPORTED FAMILY']));
    $member=GepStudent::first();$transfer=app(\App\Services\GepDataTransfer::class);
    DB::table('tb_gep_term_assignment')->where('id',2)->delete();
    DB::transaction(fn()=>$transfer->import('students',[['student_identifier'=>$member->student_identifier,'full_name_en'=>'IMPORTED FAMILY','address_country_en'=>'Cambodia','address_province_en'=>'Old provinc spelling','address_village_en'=>'Historic vilage']],$this->user));
    $row=['student_identifier'=>$member->student_identifier,'academic_year'=>'2026','term'=>'Term 1','relationship_type'=>'mother','full_name_en'=>'MOTHER NAME','nationality'=>'Historical nationality','occupation'=>'Historical occupaton'];
    $result=DB::transaction(fn()=>$transfer->import('families',[$row],$this->user));
    expect($result['unresolved_names'])->toBe(2);
    $enrollment=GepEnrollment::first();
    $this->controller->save(($this->request)([...$this->payload,'full_name_en'=>'IMPORTED FAMILY','mother_name_en'=>'MOTHER NAME','mother_occupation_id'=>null,'mother_nationality_country_id'=>null,'address_country_id'=>1,'address_province_id'=>null]),$enrollment);
    $export=$transfer->export('families',$this->user)[0];
    expect($export['occupation'])->toBe($row['occupation'])->and($export['nationality'])->toBe($row['nationality'])
        ->and($transfer->export('students',$this->user)[0]['address_village_en'])->toBe('Historic vilage');
    $before=$member->fresh()->profile;$after=\App\Support\GepTransferNames::clearChanged($before,array_replace($before,['address_province_id'=>1]));
    expect(isset($after['transfer_names']['address_village_en']))->toBeFalse();
});

it('writes true Excel workbooks with literal ID phone and formula-like values',function(){
    $path=tempnam(sys_get_temp_dir(),'gep-xlsx');
    try{
        \App\Support\GepTransferWorkbook::write($path,['student_identifier','name','phone'],[['student_identifier'=>'00190001','name'=>'=1+1','phone'=>'+85512345678']]);
        $zip=new ZipArchive;expect($zip->open($path))->toBeTrue();
        $xml=$zip->getFromName('xl/worksheets/sheet1.xml');$zip->close();
        expect($xml)->toContain('00190001')->toContain('+85512345678')->toContain('=1+1')->not->toContain('<f>');
        expect(simplexml_load_string($xml))->not->toBeFalse();
    }finally{@unlink($path);}
});

it('requires a preview of the same CSV before applying a GEP upload',function(){
    \Illuminate\Support\Facades\Storage::fake('local');
    $controller=app(\App\Http\Controllers\GepDataTransferController::class);$transfer=app(\App\Services\GepDataTransfer::class);
    $make=function(string $content,bool $apply=false){
        $r=($this->request)(['apply'=>$apply?'1':'0']);
        $r->files->set('file',\Illuminate\Http\UploadedFile::fake()->createWithContent('students.csv',$content));
        $r->setLaravelSession(app('session')->driver());return $r;
    };
    $csv="student_identifier,full_name_en\n26193510,IMPORTED STUDENT\n";
    expect(fn()=>$controller->upload($make($csv,true),'students',$transfer))->toThrow(ValidationException::class);
    $controller->upload($make($csv),'students',$transfer);
    expect(GepStudent::count())->toBe(0);
    $path=session('gep-transfer-preview-details');
    expect(\Illuminate\Support\Facades\Storage::disk('local')->exists($path))->toBeTrue();
    session()->forget('gep_transfer_result');
    $preview=$controller->index($make($csv))->getData()['preview'];
    expect($preview['result']['applied'])->toBeFalse()
        ->and($preview['rows'][0]['full_name_en'])->toBe('IMPORTED STUDENT');
    $html=view('gep._transfer-preview',['preview'=>$preview])->render();
    expect($html)->toContain('IMPORTED STUDENT','26193510','All 1 rows passed validation.','Apply previewed file');
    expect($controller->index($make($csv))->getData()['preview']['rows'])->toBe($preview['rows']);
    expect(fn()=>$controller->upload($make(str_replace('26193510','26193511',$csv),true),'students',$transfer))->toThrow(ValidationException::class);
    $controller->upload($make($csv,true),'students',$transfer);
    expect(GepStudent::count())->toBe(1)->and(GepEnrollment::count())->toBe(0);
    expect(session('gep-transfer-preview-details'))->toBeNull()
        ->and(\Illuminate\Support\Facades\Storage::disk('local')->exists($path))->toBeFalse();
});

it('shows enrollment preview rows with student names without saving enrollments',function(){
    \Illuminate\Support\Facades\Storage::fake('local');
    DB::table('tb_gep_term_assignment')->where('id',2)->delete();
    $student=GepStudent::create(['source'=>'new','student_identifier'=>'26190001','profile'=>['full_name_en'=>'<TEST STUDENT>']]);
    $csv="student_identifier,academic_year,term,campus,level,class,class_type,group,student_type,enrollment_status,enrolled_on,notes\n26190001,2026,Term 1,BKK,Level 1,A,Full-Time,M,new,active,2026-11-24,Review note\n";
    $request=($this->request)(['apply'=>'0']);$request->setLaravelSession(app('session')->driver());
    $request->files->set('file',\Illuminate\Http\UploadedFile::fake()->createWithContent('enrollments.csv',$csv));
    $controller=app(\App\Http\Controllers\GepDataTransferController::class);
    $response=$controller->upload($request,'enrollments',app(\App\Services\GepDataTransfer::class));
    expect($response->getTargetUrl())->toBe(route('gep.students.section',['studentSection'=>'import-export']));
    $preview=$controller->index($request)->getData()['preview'];
    expect($preview['rows'][0]['student_name'])->toBe('<TEST STUDENT>')
        ->and($preview['result']['created'])->toBe(1)
        ->and(GepEnrollment::count())->toBe(0)->and(DB::table('tb_gep_enrollment_history')->count())->toBe(0);
    $html=view('gep._transfer-preview',['preview'=>$preview])->render();
    expect($html)->toContain('Student ID','Student Name','&lt;TEST STUDENT&gt;','Level 1','2026-11-24','Review note')->not->toContain('<TEST STUDENT>');
    $apply=function(string $token){$r=($this->request)(['use_preview'=>'1','preview_token'=>$token]);$r->setLaravelSession(app('session')->driver());return $r;};
    expect(fn()=>$controller->upload($apply(str_repeat('0',32)),'enrollments',app(\App\Services\GepDataTransfer::class)))->toThrow(ValidationException::class);
    expect(fn()=>$controller->upload($apply($preview['preview_token']),'families',app(\App\Services\GepDataTransfer::class)))->toThrow(ValidationException::class);
    expect(GepEnrollment::count())->toBe(0);
    $controller->upload($apply($preview['preview_token']),'enrollments',app(\App\Services\GepDataTransfer::class));
    expect(GepEnrollment::count())->toBe(1)->and(GepEnrollment::first()->gep_student_id)->toBe($student->id);
    expect(fn()=>$controller->upload($apply($preview['preview_token']),'enrollments',app(\App\Services\GepDataTransfer::class)))->toThrow(ValidationException::class);
});

it('applies every saved CSV row without reuploading when the preview display is limited',function(){
    \Illuminate\Support\Facades\Storage::fake('local');
    $csv="student_identifier,full_name_en\n";foreach(range(1,201) as $i)$csv.=(26190000+$i).",STUDENT {$i}\n";
    $request=($this->request)(['apply'=>'0']);$request->setLaravelSession(app('session')->driver());
    $request->files->set('file',\Illuminate\Http\UploadedFile::fake()->createWithContent('students.csv',$csv));
    $controller=app(\App\Http\Controllers\GepDataTransferController::class);$transfer=app(\App\Services\GepDataTransfer::class);
    $controller->upload($request,'students',$transfer);$preview=$controller->index($request)->getData()['preview'];
    expect($preview['rows'])->toHaveCount(200)->and($preview['all_rows'])->toHaveCount(201)->and(GepStudent::count())->toBe(0);
    $apply=($this->request)(['use_preview'=>'1','preview_token'=>$preview['preview_token']]);$apply->setLaravelSession(app('session')->driver());
    $controller->upload($apply,'students',$transfer);
    expect(GepStudent::count())->toBe(201)->and(GepStudent::where('student_identifier','26190201')->exists())->toBeTrue()
        ->and(session('gep-transfer-preview-details'))->toBeNull();
});

it('streams row progress and confirms only completed preview and apply transactions',function(){
    \Illuminate\Support\Facades\Storage::fake('local');
    $controller=app(\App\Http\Controllers\GepDataTransferController::class);$transfer=app(\App\Services\GepDataTransfer::class);
    $make=function(array $data){$r=($this->request)($data);$r->setLaravelSession(app('session')->driver());$r->headers->set('X-GEP-Progress','1');return $r;};
    $stream=function($response){$content='';ob_start(function($chunk)use(&$content){$content.=$chunk;return '';});try{$response->sendContent();}finally{ob_end_flush();}return array_map(fn($line)=>json_decode($line,true,512,JSON_THROW_ON_ERROR),array_filter(explode("\n",trim($content))));};
    $request=$make(['apply'=>'0']);$request->files->set('file',\Illuminate\Http\UploadedFile::fake()->createWithContent('students.csv',"student_identifier,full_name_en\n26190001,TEST ONE\n26190002,TEST TWO\n"));
    $messages=$stream($controller->upload($request,'students',$transfer));
    expect($messages[0])->toMatchArray(['event'=>'progress','processed'=>0,'total'=>2,'percent'=>0])
        ->and($messages[2])->toMatchArray(['processed'=>2,'percent'=>100])->and(end($messages)['event'])->toBe('complete')
        ->and(end($messages)['result']['applied'])->toBeFalse()->and(GepStudent::count())->toBe(0);
    $preview=$controller->index($request)->getData()['preview'];
    $apply=$make(['use_preview'=>'1','preview_token'=>$preview['preview_token']]);
    $messages=$stream($controller->upload($apply,'students',$transfer));
    expect(end($messages)['result']['applied'])->toBeTrue()->and(GepStudent::count())->toBe(2);
    $invalid=$make(['apply'=>'0']);$invalid->files->set('file',\Illuminate\Http\UploadedFile::fake()->createWithContent('students.csv',"student_identifier,full_name_en\n26190003,VALID\n26190004,\n"));
    $messages=$stream($controller->upload($invalid,'students',$transfer));
    expect(end($messages)['event'])->toBe('error')->and(GepStudent::count())->toBe(2)
        ->and(collect($messages)->where('event','complete'))->toHaveCount(0);
});

it('adds every selected term to GEP dashboard cards and charts',function(){
    $this->controller->save(($this->request)($this->payload));
    $first=GepEnrollment::first();$first->update(['enrollment_status'=>'completed']);
    DB::table('tb_gep_term_assignment')->where('id',1)->update(['lifecycle_status'=>'finished']);
    DB::table('tb_gep_term_assignment')->where('id',2)->update(['lifecycle_status'=>'started']);
    $return=$first->replicate();$return->term_assignment_id=2;$return->enrollment_status='active';$return->student_type='old';$return->save();
    $service=app(\App\Services\GepDashboard::class);
    $data=$service->data(($this->request)(['academic_year_id'=>1,'term_assignment_id'=>''],'GET'));
    expect($data['metrics'])->toMatchArray(['enrollments'=>2,'students'=>2,'male'=>2,'female'=>0,'active'=>1,'completed'=>1,'new'=>1])
        ->and($data['statistics']['grandTotal'])->toBe(2)->and($data['statistics']['grandNewTotal'])->toBe(1)
        ->and($data['metrics']['students'])->toBe($data['metrics']['active']+$data['metrics']['completed']+$data['metrics']['withdrawn'])
        ->and($data['genderMetrics']['students'])->toBe(2)->and($data['genderMetrics']['male'])->toBe(2)
        ->and($data['levelRows']->sum('total'))->toBe(2)->and($data['campusRows']->sum('total'))->toBe(2)
        ->and($data['trend']->pluck('total')->all())->toBe([1,1]);
    $data=$service->data(($this->request)([],'GET'));
    expect($data['termId'])->toBe(2)->and($data['metrics']['enrollments'])->toBe(1)->and($data['metrics']['new'])->toBe(0);
    $completed=$service->data(($this->request)(['academic_year_id'=>1,'term_assignment_id'=>1],'GET'));
    expect($completed['metrics']['completed'])->toBe(1)->and($completed['campusRows'][0]['completed'])->toBe(1);
    $html=view('gep._dashboard-content',$completed)->render();
    expect($html)->toContain('Completed students','Students by term','Gender overview','EXISTING STUDENT','Student Statistics Summary','Grand Total','New: 1','By level','By campus','data-gep-statistics-graph','1 total students, 1 new students');
    if(getenv('GEP_DASHBOARD_QA')){
        preg_match('/<section class="gep-dash-panel gep-dash-statistics".*?<\/section>/s',$html,$section);
        $manifest=json_decode(file_get_contents(public_path('build/manifest.json')),true);
        $css=$manifest['resources/css/pages/gep-dashboard.css']['file'];$js=$manifest['resources/js/gepDashboard.js']['file'];
        file_put_contents(storage_path('app/private/gep-dashboard-graph-qa.html'),'<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="/public/build/'.$css.'"><style>body{margin:0;padding:24px;background:#f2f5fa;font-family:Arial,sans-serif;color:#182b47}.table-responsive{overflow:auto}*{box-sizing:border-box}h1,h2,h3{line-height:1.3}button{cursor:pointer}.mt-3{margin-top:1rem}.mb-0{margin-bottom:0}</style></head><body><main class="gep-dashboard">'.$section[0].'</main><script type="module" src="/public/build/'.$js.'"></script></body></html>');
    }
});

it('excludes withdrawn enrollments from dashboard charts while preserving summary cards',function(){
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2]));
    GepEnrollment::where('gep_student_id',2)->update(['enrollment_status'=>'withdrawn']);
    $data=app(\App\Services\GepDashboard::class)->data(($this->request)([],'GET'));
    expect($data['metrics'])->toMatchArray(['students'=>2,'withdrawn'=>1,'male'=>1,'female'=>1])
        ->and($data['statistics']['grandTotal'])->toBe(1)
        ->and($data['genderMetrics'])->toBe(['students'=>1,'male'=>1,'female'=>0,'unknown_gender'=>0])
        ->and($data['levelRows']->sum('total'))->toBe(1)->and($data['trend']->sum('total'))->toBe(1);
    $html=view('gep._dashboard-content',$data)->render();
    expect($html)->toContain('Male 1, female 0, unspecified 0','Excludes withdrawn enrollments.');
});

it('keeps GEP dashboard new student cards genders and campus counts consistent with the statistics chart',function(string $status,bool $enabled,int $expected){
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2]));
    GepEnrollment::query()->update(['student_type'=>'new']);
    $second=GepEnrollment::orderByDesc('id')->first();$second->update(['enrollment_status'=>$status]);
    if(!$enabled){
        DB::table('tb_gep_level')->insert(['id'=>2,'level_name'=>'Disabled Level','sort_order'=>2,'status'=>0]);
        $second->update(['level_id'=>2]);
    }
    foreach([['academic_year_id'=>1,'term_assignment_id'=>1],['academic_year_id'=>1,'term_assignment_id'=>'']] as $scope){
        $data=app(\App\Services\GepDashboard::class)->data(($this->request)($scope,'GET'));
        expect($data['metrics']['new'])->toBe($expected)->toBe($data['statistics']['grandNewTotal'])
            ->and($data['metrics']['new_male'])->toBe(1)->and($data['metrics']['new_female'])->toBe($expected-1)
            ->and($data['summaryGenders']['new'])->toBe(['male'=>1,'female'=>$expected-1])
            ->and($data['summaryGenders']['students'])->toBe(['male'=>1,'female'=>$expected-1])
            ->and($data['campusRows']->sum('new'))->toBe($expected);
    }
})->with([
    'withdrawn new student'=>['withdrawn',true,1],
    'pending new student'=>['pending',true,1],
    'completed new student'=>['completed',true,2],
    'graduated new student'=>['graduated',true,2],
    'disabled level'=>['active',false,1],
]);

it('renders an empty GEP dashboard without inventing enrollment data and rejects mismatched terms',function(){
    $service=app(\App\Services\GepDashboard::class);
    $data=$service->data(($this->request)([],'GET'));
    expect($data['metrics'])->toMatchArray(['students'=>0,'enrollments'=>0,'new'=>0,'active'=>0,'male'=>0,'female'=>0])
        ->and($data['statistics']['grandTotal'])->toBe(0)->and($data['statistics']['rows'])->toBe([])
        ->and($data['recent'])->toHaveCount(0);
    expect(view('gep._dashboard-content',$data)->render())->toContain('No enrollment data for this selection.','No campus enrollments to display.','No students to chart');
    DB::table('tb_gep_academic_year')->insert(['id'=>2,'academic_year'=>'2025']);
    expect(fn()=>$service->data(($this->request)(['academic_year_id'=>2,'term_assignment_id'=>1],'GET')))->toThrow(HttpException::class);
});

it('scopes GEP dashboard charts and recent students to permitted campuses',function(){
    $this->controller->save(($this->request)($this->payload));
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'campus_id'=>2]));
    ($this->campusUser)();$service=app(\App\Services\GepDashboard::class);
    $data=$service->data(($this->request)([],'GET'));
    expect($data['metrics']['students'])->toBe(1)->and($data['campusRows']->pluck('label')->all())->toBe(['BKK'])
        ->and(array_column($data['statistics']['rows'],'campus'))->toBe(['BKK'])->and($data['statistics']['grandTotal'])->toBe(1)
        ->and($data['recent']->pluck('campus_id')->all())->toBe([1]);
    expect(fn()=>$service->data(($this->request)(['campus_id'=>2],'GET')))->toThrow(HttpException::class);
    ($this->campusUser)(['gep-students.enrollment.view']);
    expect($service->data(($this->request)([],'GET')))->toBe(['canView'=>false]);
});

it('provides two-row CSV templates and a usable GEP transfer page',function(){
    $controller=app(\App\Http\Controllers\GepDataTransferController::class);$transfer=app(\App\Services\GepDataTransfer::class);
    $request=($this->request)([],'GET');$request->setLaravelSession(app('session')->driver());
    $view=$controller->index($request);expect($view->name())->toBe('gep.data-transfer');
    foreach(['students','enrollments','families'] as $type){
        $response=$controller->download($request,$type,'template',$transfer);
        ob_start();$response->sendContent();$content=ob_get_clean();
        $file=fopen('php://temp','w+');fwrite($file,$content);rewind($file);$rows=[];while(($row=fgetcsv($file,escape:''))!==false)$rows[]=$row;fclose($file);
        expect($rows)->toHaveCount(3)->and($rows[1][0])->toBe($type==='families'?'GEP-F26190001':'26190001')->and($rows[2][0])->toBe($type==='families'?'GEP-F26190001':'26190002');
    }
});

it('restricts GEP transfer exports and imports to permitted campuses',function(){
    $this->controller->save(($this->request)($this->payload));
    $row=GepEnrollment::first();$row->campus_id=2;$row->save();
    $user=($this->campusUser)();$transfer=app(\App\Services\GepDataTransfer::class);
    expect($transfer->export('students',$user))->toBe([])->and($transfer->export('enrollments',$user))->toBe([]);
    expect(fn()=>DB::transaction(fn()=>$transfer->import('students',[['student_identifier'=>$row->gepStudent->student_identifier,'full_name_en'=>'REPLACE']],$user)))->toThrow(HttpException::class);
    expect(GepStudent::first()->profile['full_name_en'])->toBe('EXISTING STUDENT');
});

it('keeps a generated GEP ID when the same student enrolls in the next academic year',function(){
    $this->controller->save(($this->request)($this->payload));$member=GepStudent::first();
    DB::table('tb_gep_academic_year')->insert(['id'=>2,'academic_year'=>'2027','status'=>true]);
    DB::table('tb_gep_term_assignment')->insert(['id'=>3,'academic_year_id'=>2,'term_id'=>1,'sort_order'=>1,'lifecycle_status'=>'started']);
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>null,'gep_student_id'=>$member->id,'term_assignment_id'=>3]));
    expect($member->fresh()->student_identifier)->toBe('26195718')->and(GepStudent::count())->toBe(1)->and(GepEnrollment::count())->toBe(2);
});

it('backfills legacy GEP profiles without changing WIS and normalizes gender for the form',function(){
    DB::table('tb_student')->where('id',1)->update(['gender'=>'Male']);
    $this->controller->save(($this->request)($this->payload));
    $wis=DB::table('tb_student')->get()->toJson();
    $migration=require database_path('migrations/2026_11_24_000003_separate_gep_student_profiles.php');
    $migration->down();$migration->up();
    $member=GepStudent::firstOrFail();
    expect($member->profile['full_name_en'])->toBe('EXISTING STUDENT')->and($member->profile['gender'])->toBe('M')
        ->and($member->profile['date_of_birth'])->toBe('2010-01-01')->and($member->student_identifier)->toBe('GEP-000001')
        ->and(DB::table('tb_student')->get()->toJson())->toBe($wis);
});

it('retains international GEP contact numbers and reserves automatic GEP IDs',function(){
    $this->controller->save(($this->request)([...$this->payload,'home_phone'=>'+66 81 234 5678','mother_phone'=>'0066 89 123 4567','mother_name_en'=>'MOTHER']));
    expect(GepStudent::firstOrFail()->profile['home_phone'])->toBe('+66812345678')
        ->and(GepEnrollment::firstOrFail()->parent_information['mother']['phone'])->toBe('+66891234567');
    expect(fn()=>$this->controller->save(($this->request)([...$this->payload,'source'=>'new','student_id'=>null,'full_name_en'=>'SECOND GEP STUDENT','student_identifier'=>'GEP-000020'])))->toThrow(ValidationException::class);
});

it('limits Western lookup to regular years and uses enrollment year and campus for grade options',function(){
    DB::table('tb_academic_year')->insert(['id'=>3,'academic_year'=>'Summer 2026','period_type'=>'summer']);
    DB::table('tb_class')->where('id',1)->update(['academic_year_id'=>2]);
    DB::table('tb_class')->insert(['id'=>3,'academic_year_id'=>3,'grade_id'=>1,'class_name'=>'SUMMER']);
    DB::table('tb_student_enrollment')->where('student_id',2)->update(['academic_year_id'=>3,'class_id'=>3]);
    $options=$this->controller->index(($this->request)([],'GET'))->getData()['options'];
    expect($options['lookupYears']->pluck('id')->all())->toBe([1]);
    expect($options['lookupClasses']->count())->toBe(1)
        ->and($options['lookupClasses'][0]->academic_year_id)->toBe(1)
        ->and($options['lookupClasses'][0]->campus_id)->toBe(1)
        ->and($options['lookupClasses'][0]->id)->toBe(1);
    $matches=$this->controller->students(($this->request)(['academic_year_id'=>1,'campus_id'=>1,'grade_id'=>1,'class_id'=>1],'GET'))->getData(true)['data'];
    expect(array_column($matches,'id'))->toBe([1]);
    expect($this->controller->students(($this->request)(['campus_id'=>2],'GET'))->getData(true)['data'])->toBe([]);
    expect(fn()=>$this->controller->students(($this->request)(['academic_year_id'=>3],'GET')))->toThrow(ValidationException::class);
});

it('distinguishes grades sharing a class and returns only the selected campus enrollments',function(){
    DB::table('tb_grade')->insert(['id'=>2,'grade'=>'2','grade_order'=>2]);
    DB::table('tb_student_enrollment')->where('student_id',2)->update(['grade_id'=>2]);
    $options=$this->controller->index(($this->request)([],'GET'))->getData()['options'];
    expect($options['lookupClasses']->where('campus_id',1)->pluck('grade_id')->all())->toBe([1])
        ->and($options['lookupClasses']->where('campus_id',2)->pluck('grade_id')->all())->toBe([2]);
    expect($this->controller->students(($this->request)(['academic_year_id'=>1,'campus_id'=>2,'grade_id'=>1,'class_id'=>1],'GET'))->getData(true)['data'])->toBe([]);
    expect(array_column($this->controller->students(($this->request)(['academic_year_id'=>1,'campus_id'=>2,'grade_id'=>2,'class_id'=>1],'GET'))->getData(true)['data'],'id'))->toBe([2]);
});

it('transfers GEP students in place and preserves identity family status and original enrollment date',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();
    $profile=$row->gepStudent->toArray();$wis=DB::table('tb_student_enrollment')->get()->toJson();
    $data=['source_term'=>1,'enrollments'=>[$row->id],'versions'=>[$row->id=>hash('sha256',json_encode($row->getAttributes()))],
        'campus_id'=>2,'level_id'=>1,'class_id'=>1,'class_type_id'=>1,'group_id'=>1,'effective_on'=>'2026-11-24','reason'=>'Family moved','notes'=>'Transfer note'];
    app(App\Http\Controllers\GepStudentTransferController::class)->store(($this->request)($data));
    expect(GepEnrollment::count())->toBe(1)->and($row->fresh()->campus_id)->toBe(2)->and($row->fresh()->enrollment_status)->toBe('active')
        ->and($row->fresh()->enrolled_on->format('Y-m-d'))->toBe('2026-11-24')->and($row->gepStudent->fresh()->toArray())->toBe($profile)
        ->and(DB::table('tb_student_enrollment')->get()->toJson())->toBe($wis);
    $event=DB::table('tb_gep_enrollment_history')->where('action','transferred')->first();
    expect(json_decode($event->before_values,true)['display']['campus'])->toBe('BKK')
        ->and(json_decode($event->after_values,true)['display']['campus'])->toBe('STD')
        ->and(json_decode($event->after_values,true)['reason'])->toBe('Family moved');
});

it('rejects a stale or repeated transfer and rolls back a batch when any student is ineligible',function(){
    foreach([1,2] as $id)$this->controller->save(($this->request)([...$this->payload,'student_id'=>$id]));
    $rows=GepEnrollment::orderBy('id')->get();$versions=$rows->mapWithKeys(fn($r)=>[$r->id=>hash('sha256',json_encode($r->getAttributes()))])->all();
    $data=['source_term'=>1,'enrollments'=>$rows->pluck('id')->all(),'versions'=>$versions,'campus_id'=>2,'level_id'=>1,'class_id'=>1,'class_type_id'=>1,'group_id'=>1,'effective_on'=>'2026-11-24','reason'=>'Moved'];
    $rows->last()->update(['enrollment_status'=>'withdrawn']);
    $controller=app(App\Http\Controllers\GepStudentTransferController::class);
    expect(fn()=>$controller->store(($this->request)($data)))->toThrow(ValidationException::class);
    expect(GepEnrollment::where('campus_id',2)->count())->toBe(0)->and(DB::table('tb_gep_enrollment_history')->where('action','transferred')->count())->toBe(0);
    $data['enrollments']=[$rows->first()->id];$controller->store(($this->request)($data));
    expect(fn()=>$controller->store(($this->request)($data)))->toThrow(ValidationException::class);
    expect(DB::table('tb_gep_enrollment_history')->where('action','transferred')->count())->toBe(1);
});

it('requires the dedicated transfer grant on both campuses and rejects unauthorized students',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();
    $data=['source_term'=>1,'enrollments'=>[$row->id],'versions'=>[$row->id=>hash('sha256',json_encode($row->getAttributes()))],'campus_id'=>2,'level_id'=>1,'class_id'=>1,'class_type_id'=>1,'group_id'=>1,'effective_on'=>'2026-11-24','reason'=>'Moved'];
    $controller=app(App\Http\Controllers\GepStudentTransferController::class);
    ($this->campusUser)();expect(fn()=>$controller->store(($this->request)($data)))->toThrow(HttpException::class);
    ($this->campusUser)(['gep-students.transfer.transfer']);$data['campus_id']=1;
    expect(fn()=>$controller->store(($this->request)($data)))->toThrow(HttpException::class);
    expect(GepEnrollment::first()->campus_id)->toBe(1);
});

it('keeps transfer history snapshots after subsequent transfers and scopes history to either endpoint',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();$controller=app(App\Http\Controllers\GepStudentTransferController::class);
    foreach([2,1] as $campus){$row->refresh();$controller->store(($this->request)(['source_term'=>1,'enrollments'=>[$row->id],'versions'=>[$row->id=>hash('sha256',json_encode($row->getAttributes()))],'campus_id'=>$campus,'level_id'=>1,'class_id'=>1,'class_type_id'=>1,'group_id'=>1,'effective_on'=>'2026-11-24','reason'=>'Moved']));}
    ($this->campusUser)();$data=$controller->index(($this->request)(['open_transfer'=>1,'source_term'=>1],'GET'))->getData();
    expect($data['history']->total())->toBe(2)->and($data['openTransfer'])->toBeTrue();
    $old=$data['history']->last();expect($old->before['display']['campus'])->toBe('BKK')->and($old->after['display']['campus'])->toBe('STD');
    $html=view('gep._student-transfer-content',$data)->with('errors',new Illuminate\Support\ViewErrorBag)->render();
    expect($html)->toContain('TRANSFER HISTORY','New Transfer','Transfer From','Transfer To','data-student-transfer-form','open_transfer','family')->not->toContain('Destination year / term');
    DB::table('tb_school_info')->insert(['id'=>3,'campus_name_en'=>'THIRD']);
    DB::table('tb_gep_enrollment_history')->where('action','transferred')->update(['before_values'=>json_encode(['campus_id'=>2]),'after_values'=>json_encode(['campus_id'=>3])]);
    expect($controller->index(($this->request)([],'GET'))->getData()['history']->total())->toBe(0);
});

it('rejects unchanged settings disabled targets and closed source terms for transfers',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();
    $data=['source_term'=>1,'enrollments'=>[$row->id],'versions'=>[$row->id=>hash('sha256',json_encode($row->getAttributes()))],'campus_id'=>1,'level_id'=>1,'class_id'=>1,'class_type_id'=>1,'group_id'=>1,'effective_on'=>'2026-11-24','reason'=>'Moved'];
    $controller=app(App\Http\Controllers\GepStudentTransferController::class);
    expect(fn()=>$controller->store(($this->request)($data)))->toThrow(ValidationException::class);
    $data['campus_id']=2;DB::table('tb_gep_level')->update(['status'=>0]);
    expect(fn()=>$controller->store(($this->request)($data)))->toThrow(ValidationException::class);
    DB::table('tb_gep_level')->update(['status'=>1]);DB::table('tb_gep_term_assignment')->where('id',1)->update(['lifecycle_status'=>'finished']);
    expect(fn()=>$controller->store(($this->request)($data)))->toThrow(ValidationException::class);
    expect($controller->index(($this->request)(['source_term'=>1],'GET'))->getData()['records']->total())->toBe(0);
});

it('registers transfer permission without granting it to campus roles automatically',function(){
    $migration=require database_path('migrations/2026_11_29_000001_add_gep_student_transfer_permission.php');$migration->up();$migration->up();
    $id=DB::table('access_permissions')->where('code','gep-students.transfer.transfer')->value('id');
    expect($id)->not->toBeNull()->and(DB::table('access_role_permissions')->where('permission_id',$id)->where('role_id',1)->count())->toBe(1)
        ->and(DB::table('access_role_permissions')->where('permission_id',$id)->where('role_id',2)->count())->toBe(0);
});

it('filters transfer history by destination class type and cascades the available groups',function(){
    DB::table('tb_gep_class_type')->insert(['id'=>2,'type_name'=>'Part-Time']);
    DB::table('tb_gep_group')->insert(['id'=>2,'session_name'=>'Evening','group_code'=>'E']);
    $controller=app(App\Http\Controllers\GepStudentTransferController::class);
    foreach([1,2] as $id){
        $this->controller->save(($this->request)([...$this->payload,'student_id'=>$id]));
        $row=GepEnrollment::orderByDesc('id')->first();
        $controller->store(($this->request)(['source_term'=>1,'enrollments'=>[$row->id],'versions'=>[$row->id=>hash('sha256',json_encode($row->getAttributes()))],
            'campus_id'=>2,'level_id'=>1,'class_id'=>1,'class_type_id'=>$id,'group_id'=>$id,'effective_on'=>'2026-11-24','reason'=>'Moved']));
    }
    DB::table('tb_school_info')->insert(['id'=>3,'campus_name_en'=>'No transfers']);
    $available=$controller->index(($this->request)(['history_term'=>1],'GET'))->getData();
    expect($available['historyOptions']['campuses']->pluck('id')->all())->toBe([1,2]);
    $empty=$controller->index(($this->request)(['history_term'=>2,'history_campus'=>1,'history_level'=>1,'history_class'=>1,'history_class_type'=>1,'history_group'=>1],'GET'))->getData();
    expect($empty['historyOptions']['campuses'])->toHaveCount(0)->and($empty['history']->total())->toBe(0)
        ->and($empty['historyFilters'])->not->toHaveKey('history_campus')->not->toHaveKey('history_level')->not->toHaveKey('history_class')->not->toHaveKey('history_class_type')->not->toHaveKey('history_group');
    ($this->campusUser)();
    $scoped=$controller->index(($this->request)(['history_term'=>1],'GET'))->getData();
    expect($scoped['historyOptions']['campuses']->pluck('id')->all())->toBe([1]);
    $this->user=Mockery::mock(User::class)->makePartial();$this->user->id=1;$this->user->shouldReceive('isSuperAdmin')->andReturn(true);
    $filters=['history_term'=>1,'history_campus'=>2,'history_level'=>1,'history_class'=>1,'history_class_type'=>2];
    $data=$controller->index(($this->request)($filters,'GET'))->getData();
    expect($data['history']->total())->toBe(1)->and($data['history']->first()->after['class_type_id'])->toBe(2)
        ->and($data['historyOptions']['types']->pluck('id')->all())->toBe([1,2])
        ->and($data['historyOptions']['groups']->pluck('id')->all())->toBe([2]);
    $html=view('gep._student-transfer-history',$data)->render();
    expect(strpos($html,'name="history_class"'))->toBeLessThan(strpos($html,'name="history_class_type"'));
    expect(strpos($html,'name="history_class_type"'))->toBeLessThan(strpos($html,'name="history_group"'));
    $data=$controller->index(($this->request)([...$filters,'history_group'=>1],'GET'))->getData();
    expect($data['historyFilters'])->not->toHaveKey('history_group')->and($data['history']->total())->toBe(1);
    $data=$controller->index(($this->request)([...$filters,'history_class_type'=>999,'history_group'=>2],'GET'))->getData();
    expect($data['historyFilters'])->not->toHaveKey('history_class_type')->not->toHaveKey('history_group')->and($data['history']->total())->toBe(2);
});

it('scopes the transfer student name dropdown to source filters and filters the student list by its selection',function(){
    foreach([1,2] as $id)$this->controller->save(($this->request)([...$this->payload,'student_id'=>$id,'campus_id'=>$id]));
    $rows=GepEnrollment::orderBy('id')->get();$controller=app(App\Http\Controllers\GepStudentTransferController::class);
    $multiple=$controller->index(($this->request)(['source_term'=>1,'student_ids'=>$rows->pluck('gep_student_id')->all()],'GET'))->getData();
    $selectedHtml=view('gep._student-transfer-content',$multiple)->with('errors',new Illuminate\Support\ViewErrorBag)->render();
    expect($selectedHtml)->toContain('Selected students','data-remove-student=','type="hidden" name="enrollments[]"')->not->toContain('data-select-all aria-label');
    expect(substr_count($selectedHtml,'data-remove-student='))->toBe(2);
    expect($multiple['records']->total())->toBe(2)->and($multiple['filters']['student_ids'])->toHaveCount(2);
    $request=($this->request)(['source_term'=>1,'campus_id'=>1,'student_ids'=>[$rows->first()->gep_student_id,$rows->last()->gep_student_id]],'GET');
    $request->headers->set('Accept','application/json');$json=$controller->index($request)->getData(true);
    expect($json['filters']['campus_id'])->toBe(1)->and($json['selected_ids'])->toBe([$rows->first()->gep_student_id])
        ->and(array_column($json['source_options']['campus_id'],'id'))->toBe([1,2])
        ->and($json['source_options']['level_id'][0])->toHaveKeys(['id','label'])
        ->and(array_column($json['student_options'],'id'))->toBe([$rows->first()->gep_student_id])
        ->and($json['total'])->toBe(1)->and($json['rows'])->toContain('EXISTING STUDENT')->not->toContain('OTHER CAMPUS STUDENT');
    expect(fn()=>$controller->index(($this->request)(['source_term'=>1,'student_ids'=>range(1,51)],'GET')))->toThrow(ValidationException::class);
    $data=$controller->index(($this->request)(['source_term'=>1,'student_ids'=>[$rows->last()->gep_student_id]],'GET'))->getData();
    expect($data['sourceOptions']['students'])->toHaveCount(2)->and($data['records']->total())->toBe(1)
        ->and($data['records']->first()->gep_student_id)->toBe($rows->last()->gep_student_id);
    $data=$controller->index(($this->request)(['source_term'=>1,'campus_id'=>1,'student_id'=>$rows->last()->gep_student_id],'GET'))->getData();
    expect($data['sourceOptions']['students']->pluck('id')->all())->toBe([$rows->first()->gep_student_id])
        ->and($data['filters'])->not->toHaveKey('student_ids')->and($data['records']->total())->toBe(1);
    ($this->campusUser)();
    $data=$controller->index(($this->request)(['source_term'=>1],'GET'))->getData();
    expect($data['sourceOptions']['students']->pluck('id')->all())->toBe([$rows->first()->gep_student_id]);
    $html=view('gep._student-transfer-content',$data)->with('errors',new Illuminate\Support\ViewErrorBag)->render();
    $modal=substr($html,strpos($html,'id="gep-student-transfer-modal"'));
    expect($modal)->toContain('Student Name','name="student_ids[]"')->not->toContain('name="search"','>Reset</a>');
    expect(strpos($modal,'name="group_id"'))->toBeLessThan(strpos($modal,'name="student_ids[]"'));
});

it('loads promotion student names only after every source filter is selected',function(){
    foreach([1,2] as $id)$this->controller->save(($this->request)([...$this->payload,'student_id'=>$id,'campus_id'=>1]));
    $rows=GepEnrollment::orderBy('id')->get();$controller=app(App\Http\Controllers\GepPromotionController::class);
    $ids=$rows->pluck('gep_student_id')->all();
    $parents=['source_term'=>1,'campus_id'=>1,'level_id'=>1,'class_id'=>1,'group_id'=>1];
    foreach(array_keys($parents) as $missing){
        $params=$parents;unset($params[$missing]);
        $data=$controller->index(($this->request)([...$params,'student_ids'=>$ids],'GET'))->getData();
        expect($data['studentFilterReady'])->toBeFalse()->and($data['sourceOptions']['students'])->toHaveCount(0)
            ->and($data['filters'])->not->toHaveKey('student_ids');
    }
    $data=$controller->index(($this->request)([...$parents,'student_ids'=>$ids],'GET'))->getData();
    expect($data['studentFilterReady'])->toBeTrue()->and($data['records']->total())->toBe(2)->and($data['sourceOptions']['students'])->toHaveCount(2);
    $html=view('gep._promotion-rows',$data)->render();expect(substr_count($html,'checked'))->toBe(2);
    $rows->last()->update(['campus_id'=>2]);
    $data=$controller->index(($this->request)([...$parents,'student_ids'=>$ids],'GET'))->getData();
    expect($data['filters']['student_ids'])->toBe([$ids[0]])->and($data['records']->total())->toBe(1);
    ($this->campusUser)();
    $request=($this->request)([...$parents,'student_ids'=>[$ids[1]]],'GET');$request->headers->set('Accept','application/json');
    $json=$controller->index($request)->getData(true);
    expect($json['rows'])->not->toContain('OTHER CAMPUS STUDENT')->and($json['total'])->toBe(1);
    expect(fn()=>$controller->index(($this->request)(['student_ids'=>range(1,51)],'GET')))->toThrow(ValidationException::class);
});

it('excludes students already enrolled in the next or selected promotion destination term',function(){
    foreach([1,2] as $id)$this->controller->save(($this->request)([...$this->payload,'student_id'=>$id]));
    $rows=GepEnrollment::orderBy('id')->get();$controller=app(App\Http\Controllers\GepPromotionController::class);
    $controller->store(($this->request)([...$this->payload,'source_term'=>1,'term_assignment_id'=>2,'enrollments'=>[$rows->first()->id]]));
    $parents=['source_term'=>1,'campus_id'=>1,'level_id'=>1,'class_id'=>1,'group_id'=>1];
    $data=$controller->index(($this->request)($parents,'GET'))->getData();
    expect($data['sourceOptions']['students']->pluck('id')->all())->toBe([$rows->last()->gep_student_id]);
    $request=($this->request)([...$parents,'student_ids'=>[$rows->first()->gep_student_id]],'GET');$request->headers->set('Accept','application/json');
    $json=$controller->index($request)->getData(true);
    expect($json['selected_ids'])->toBe([])->and(array_column($json['student_options'],'id'))->toBe([$rows->last()->gep_student_id])
        ->and($json['rows'])->not->toContain('EXISTING STUDENT');
    DB::table('tb_gep_term_assignment')->insert(['id'=>3,'academic_year_id'=>1,'term_id'=>1,'sort_order'=>3,'lifecycle_status'=>'pending']);
    $data=$controller->index(($this->request)([...$parents,'destination_term'=>3],'GET'))->getData();
    expect($data['sourceOptions']['students'])->toHaveCount(2);
    $controller->store(($this->request)([...$this->payload,'source_term'=>1,'term_assignment_id'=>3,'enrollments'=>[$rows->last()->id]]));
    $data=$controller->index(($this->request)([...$parents,'destination_term'=>3],'GET'))->getData();
    expect($data['sourceOptions']['students']->pluck('id')->all())->toBe([$rows->first()->gep_student_id]);
    $data=$controller->index(($this->request)([...$parents,'destination_term'=>999],'GET'))->getData();
    expect($data['sourceOptions']['students']->pluck('id')->all())->toBe([$rows->last()->gep_student_id]);
    $target=GepEnrollment::where('gep_student_id',$rows->first()->gep_student_id)->where('term_assignment_id',2)->first();$target->active_slot=null;$target->save();$target->delete();
    expect($controller->index(($this->request)($parents,'GET'))->getData()['sourceOptions']['students'])->toHaveCount(2);
});

it('corrects imported withdrawal details with an audit and rejects stale or unauthorized edits',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::first();$row->update(['enrollment_status'=>'withdrawn']);
    $controller=app(App\Http\Controllers\GepWithdrawalDetailsController::class);
    $data=['version'=>$controller::version($row),'withdrawn_on'=>'2026-11-27','reason'=>'Family moved','notes'=>'Confirmed with parent'];
    ($this->campusUser)(['gep-students.withdrawal.edit']);
    expect(fn()=>$controller->save(($this->request)($data),'enrollment',$row->id))->toThrow(HttpException::class);
    ($this->campusUser)();
    $controller->save(($this->request)($data),'enrollment',$row->id);
    expect($row->fresh()->withdrawn_on->toDateString())->toBe('2026-11-27')->and($row->fresh()->withdrawal_reason)->toBe('Family moved');
    $event=DB::table('tb_gep_enrollment_history')->where('action','withdrawn')->first();
    expect(json_decode($event->after_values,true)['display']['campus'])->toBe('BKK');
    expect(DB::table('tb_gep_enrollment_history')->where('action','withdrawal_details_corrected')->count())->toBe(1);
    $version=hash('sha256',$event->after_values);
    $controller->save(($this->request)([...$data,'version'=>$version,'reason'=>'Corrected reason']),'history',$event->id);
    expect(fn()=>$controller->save(($this->request)([...$data,'version'=>$version]),'history',$event->id))->toThrow(HttpException::class);
    expect($row->fresh()->withdrawal_reason)->toBe('Corrected reason');
});

it('corrects a historical withdrawal without overwriting a later reentry or another campus enrollment',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::first();
    $snapshot=[...$row->getAttributes(),'enrollment_status'=>'withdrawn','withdrawn_on'=>'2026-11-27','withdrawal_reason'=>'Original'];
    $id=DB::table('tb_gep_enrollment_history')->insertGetId(['enrollment_id'=>$row->id,'action'=>'withdrawn','after_values'=>json_encode($snapshot)]);
    $row->update(['enrollment_status'=>'active','campus_id'=>2]);$before=$row->fresh()->getAttributes();
    ($this->campusUser)();$event=DB::table('tb_gep_enrollment_history')->find($id);
    $controller=app(App\Http\Controllers\GepWithdrawalDetailsController::class);
    $controller->save(($this->request)(['version'=>hash('sha256',$event->after_values),'withdrawn_on'=>'2026-11-28','reason'=>'Historical correction']),'history',$id);
    expect($row->fresh()->getAttributes())->toBe($before);
    expect(json_decode(DB::table('tb_gep_enrollment_history')->find($id)->after_values,true)['withdrawn_on'])->toBe('2026-11-28');
    expect(json_decode(DB::table('tb_gep_enrollment_history')->where('action','withdrawal_details_corrected')->first()->after_values,true)['current_enrollment_updated'])->toBeFalse();
});

it('validates withdrawal corrections and lists imported withdrawals for permitted campuses',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::first();$row->update(['enrollment_status'=>'withdrawn']);
    $controller=app(App\Http\Controllers\GepWithdrawalDetailsController::class);
    $data=['version'=>$controller::version($row),'withdrawn_on'=>'2026-11-23','reason'=>'Reason'];
    expect(fn()=>$controller->save(($this->request)([...$data,'withdrawn_on'=>'invalid']),'enrollment',$row->id))->toThrow(ValidationException::class);
    expect(fn()=>$controller->save(($this->request)([...$data,'withdrawn_on'=>'2099-01-01']),'enrollment',$row->id))->toThrow(ValidationException::class);
    expect(fn()=>$controller->save(($this->request)([...$data,'withdrawn_on'=>'2026-11-27','reason'=>' ']),'enrollment',$row->id))->toThrow(ValidationException::class);
    ($this->campusUser)();$this->actingAs($this->user);$this->withoutVite();
    $view=app(App\Http\Controllers\GepWithdrawalController::class)->index(($this->request)([],'GET'));
    expect($view->getData()['legacyWithdrawals']->total())->toBe(1);
    $html=view('gep._withdrawal-content',$view->getData()+['errors'=>new Illuminate\Support\ViewErrorBag])->render();
    expect($html)->toContain('IMPORTED WITHDRAWALS','Edit Withdrawal Details','withdrawal-edit-date','data-withdrawal-edit-form');
    $row->update(['campus_id'=>2]);
    expect(app(App\Http\Controllers\GepWithdrawalController::class)->index(($this->request)([],'GET'))->getData()['legacyWithdrawals']->total())->toBe(0);
    expect(fn()=>$controller->save(($this->request)([...$data,'withdrawn_on'=>'2026-11-27']),'enrollment',$row->id))->toThrow(HttpException::class);
});

it('allows actual historical withdrawal dates before inaccurate enrollment dates without altering the enrollment date',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::first();
    $row->update(['enrollment_status'=>'withdrawn','enrolled_on'=>'2026-10-08']);
    ($this->campusUser)();$controller=app(App\Http\Controllers\GepWithdrawalDetailsController::class);
    $controller->save(($this->request)(['version'=>$controller::version($row),'withdrawn_on'=>'2026-10-07','reason'=>'Go to study in Korea']),'enrollment',$row->id);
    expect($row->fresh()->withdrawn_on->toDateString())->toBe('2026-10-07')->and($row->fresh()->enrolled_on->toDateString())->toBe('2026-10-08');
    $event=DB::table('tb_gep_enrollment_history')->where('action','withdrawn')->first();
    $controller->save(($this->request)(['version'=>hash('sha256',$event->after_values),'withdrawn_on'=>'2026-10-06','reason'=>'Correct actual date']),'history',$event->id);
    expect($row->fresh()->withdrawn_on->toDateString())->toBe('2026-10-06')->and($row->fresh()->enrolled_on->toDateString())->toBe('2026-10-08');
    expect(DB::table('tb_gep_enrollment_history')->where('action','withdrawal_details_corrected')->count())->toBe(2);
});

it('withdraws GEP enrollments with date reason and history while preserving profiles families other terms and WIS',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();
    $this->controller->save(($this->request)([...$this->payload,'term_assignment_id'=>2,'enrollment_status'=>'pending']));
    $profile=$row->gepStudent->toArray();$wis=DB::table('tb_student_enrollment')->get()->toJson();
    $payload=['source_term'=>1,'enrollments'=>[$row->id],'versions'=>[$row->id=>hash('sha256',json_encode($row->getAttributes()))],
        'withdrawn_on'=>'2026-11-24','reason'=>'Family moved','notes'=>'Follow-up complete','requested_by'=>'Parent','contact_phone'=>'+85512345678','new_school'=>'Other school'];
    $controller=app(App\Http\Controllers\GepWithdrawalController::class);$controller->store(($this->request)($payload));
    expect($row->fresh()->enrollment_status)->toBe('active');
    $requestEvent=DB::table('tb_gep_enrollment_history')->where('action','withdrawal_request')->first();
    $controller->review(($this->request)(['action'=>'approve','version'=>hash('sha256',$requestEvent->after_values)]),$requestEvent->id);
    expect($row->fresh()->enrollment_status)->toBe('withdrawn')->and($row->fresh()->withdrawn_on->format('Y-m-d'))->toBe('2026-11-24')
        ->and($row->fresh()->withdrawal_reason)->toBe('Family moved')->and($row->fresh()->withdrawal_notes)->toBe('Follow-up complete')
        ->and($row->gepStudent->fresh()->toArray())->toBe($profile)->and(DB::table('tb_student_enrollment')->get()->toJson())->toBe($wis)
        ->and(GepEnrollment::where('term_assignment_id',2)->value('enrollment_status'))->toBe('pending');
    $event=DB::table('tb_gep_enrollment_history')->where('action','withdrawn')->first();
    expect(json_decode($event->before_values,true)['enrollment_status'])->toBe('active')
        ->and(json_decode($event->after_values,true)['requested_by'])->toBe('Parent');
    expect(fn()=>$controller->store(($this->request)($payload)))->toThrow(ValidationException::class);
    expect(DB::table('tb_gep_enrollment_history')->where('action','withdrawn')->count())->toBe(1);
    $legacy=json_decode($event->after_values,true);unset($legacy['withdrawal_status']);
    DB::table('tb_gep_enrollment_history')->where('id',$event->id)->update(['after_values'=>json_encode($legacy)]);
    $data=$controller->index(($this->request)(['history_term'=>1],'GET'))->getData();
    expect($data['history']->total())->toBe(1);
    $html=view('gep._withdrawal-content',$data)->with('errors',new Illuminate\Support\ViewErrorBag)->render();
    expect($html)->toContain('WITHDRAWAL HISTORY','New Withdrawal','Family moved','GEP Registrar','data-premium-date-today','Withdrawal details')->not->toContain('placeholder=');
});

it('reviews GEP withdrawal requests with status filters rejection reasons and duplicate protection',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::first();
    $controller=app(App\Http\Controllers\GepWithdrawalController::class);
    $payload=['source_term'=>1,'enrollments'=>[$row->id],'versions'=>[$row->id=>hash('sha256',json_encode($row->getAttributes()))],'withdrawn_on'=>'2026-11-24','reason'=>'Family moved'];
    $controller->store(($this->request)($payload));
    $event=DB::table('tb_gep_enrollment_history')->where('action','withdrawal_request')->first();
    $version=hash('sha256',$event->after_values);
    expect($row->fresh()->enrollment_status)->toBe('active');
    expect(fn()=>$controller->store(($this->request)($payload)))->toThrow(ValidationException::class);
    $scope=['source_term'=>1,'campus_id'=>1,'level_id'=>1,'class_id'=>1,'group_id'=>1,'history_status'=>'pending'];
    $pending=$controller->index(($this->request)($scope,'GET'))->getData();
    expect($pending['sourceOptions']['students'])->toHaveCount(0)->and($pending['history']->total())->toBe(1);
    $html=view('gep._withdrawal-history',$pending)->render();
    expect($html)->toContain('name="history_status"','data-gep-withdrawal-review','Review request');
    expect(fn()=>$controller->review(($this->request)(['action'=>'reject','version'=>$version,'reason'=>' ']),$event->id))->toThrow(ValidationException::class);
    $controller->review(($this->request)(['action'=>'reject','version'=>$version,'reason'=>'Parent withdrew the request']),$event->id);
    expect($row->fresh()->enrollment_status)->toBe('active')->and(DB::table('tb_gep_enrollment_history')->where('action','withdrawal_reviewed')->count())->toBe(1);
    expect($controller->index(($this->request)(['history_status'=>'pending'],'GET'))->getData()['history']->total())->toBe(0)
        ->and($controller->index(($this->request)(['history_status'=>'rejected'],'GET'))->getData()['history']->total())->toBe(1);
    expect(fn()=>$controller->review(($this->request)(['action'=>'approve','version'=>$version]),$event->id))->toThrow(HttpException::class);
    $controller->store(($this->request)($payload));
    $event=DB::table('tb_gep_enrollment_history')->where('action','withdrawal_request')->orderByDesc('id')->first();
    $controller->review(($this->request)(['action'=>'approve','version'=>hash('sha256',$event->after_values)]),$event->id);
    expect($row->fresh()->enrollment_status)->toBe('withdrawn')
        ->and($controller->index(($this->request)(['history_status'=>'approved'],'GET'))->getData()['history']->total())->toBe(1)
        ->and($controller->index(($this->request)([],'GET'))->getData()['history']->total())->toBe(2);
});

it('protects GEP withdrawal review against cross campus access stale enrollments closed terms and duplicate decisions',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::first();
    $controller=app(App\Http\Controllers\GepWithdrawalController::class);
    $payload=['source_term'=>1,'enrollments'=>[$row->id],'versions'=>[$row->id=>hash('sha256',json_encode($row->getAttributes()))],'withdrawn_on'=>'2026-11-24','reason'=>'Moved'];
    $controller->store(($this->request)($payload));$event=DB::table('tb_gep_enrollment_history')->where('action','withdrawal_request')->first();
    $decision=['action'=>'approve','version'=>hash('sha256',$event->after_values)];
    ($this->campusUser)(['gep-students.withdrawal.withdraw']);
    expect(fn()=>$controller->review(($this->request)($decision),$event->id))->toThrow(HttpException::class);
    ($this->campusUser)();
    expect(fn()=>$controller->review(($this->request)([...$decision,'version'=>str_repeat('0',64)]),$event->id))->toThrow(HttpException::class);
    DB::table('tb_gep_term_assignment')->where('id',1)->update(['lifecycle_status'=>'completed']);
    expect(fn()=>$controller->review(($this->request)($decision),$event->id))->toThrow(HttpException::class);
    DB::table('tb_gep_term_assignment')->where('id',1)->update(['lifecycle_status'=>'started']);
    $row->update(['notes'=>'Changed after submission']);
    expect(fn()=>$controller->review(($this->request)($decision),$event->id))->toThrow(HttpException::class);
    $row->update(['campus_id'=>2]);
    expect(fn()=>$controller->review(($this->request)($decision),$event->id))->toThrow(HttpException::class);
    expect($row->fresh()->enrollment_status)->toBe('active')->and(DB::table('tb_gep_enrollment_history')->where('action','withdrawn')->count())->toBe(0);
    expect(json_decode(DB::table('tb_gep_enrollment_history')->where('id',$event->id)->value('after_values'),true)['withdrawal_status'])->toBe('pending');
});

it('rejects withdrawal dates before enrollment future dates and stale or ineligible batches atomically',function(){
    foreach([1,2] as $id)$this->controller->save(($this->request)([...$this->payload,'student_id'=>$id]));
    $rows=GepEnrollment::orderBy('id')->get();
    $data=['source_term'=>1,'enrollments'=>$rows->pluck('id')->all(),'versions'=>$rows->mapWithKeys(fn($r)=>[$r->id=>hash('sha256',json_encode($r->getAttributes()))])->all(),'withdrawn_on'=>'2026-11-23','reason'=>'Moved'];
    $controller=app(App\Http\Controllers\GepWithdrawalController::class);
    expect(fn()=>$controller->store(($this->request)($data)))->toThrow(ValidationException::class);
    $data['withdrawn_on']='2099-01-01';expect(fn()=>$controller->store(($this->request)($data)))->toThrow(ValidationException::class);
    $data['withdrawn_on']='2026-11-24';$rows->last()->update(['enrollment_status'=>'completed']);
    expect(fn()=>$controller->store(($this->request)($data)))->toThrow(ValidationException::class);
    expect($rows->first()->fresh()->enrollment_status)->toBe('active')->and(DB::table('tb_gep_enrollment_history')->where('action','withdrawn')->count())->toBe(0);
    $rows->last()->update(['enrollment_status'=>'active','notes'=>'Changed']);
    expect(fn()=>$controller->store(($this->request)($data)))->toThrow(ValidationException::class);
});

it('restricts withdrawal action and history to the authorized campus and requires a dedicated grant',function(){
    $this->controller->save(($this->request)([...$this->payload,'campus_id'=>2]));$row=GepEnrollment::firstOrFail();
    $data=['source_term'=>1,'enrollments'=>[$row->id],'versions'=>[$row->id=>hash('sha256',json_encode($row->getAttributes()))],'withdrawn_on'=>'2026-11-24','reason'=>'Moved'];
    $controller=app(App\Http\Controllers\GepWithdrawalController::class);
    ($this->campusUser)();expect(fn()=>$controller->store(($this->request)($data)))->toThrow(HttpException::class);
    $row->update(['campus_id'=>1]);$data['versions'][$row->id]=hash('sha256',json_encode($row->fresh()->getAttributes()));
    ($this->campusUser)(['gep-students.withdrawal.withdraw']);expect(fn()=>$controller->store(($this->request)($data)))->toThrow(HttpException::class);
    expect($controller->index(($this->request)([],'GET'))->getData()['canWithdraw'])->toBeFalse();
    ($this->campusUser)();$controller->store(($this->request)($data));
    expect($controller->index(($this->request)([],'GET'))->getData()['history']->total())->toBe(1);
    DB::table('tb_gep_enrollment_history')->where('action','withdrawal_request')->update(['before_values'=>json_encode(['campus_id'=>2]),'after_values'=>json_encode(['campus_id'=>2,'withdrawal_status'=>'pending'])]);
    expect($controller->index(($this->request)([],'GET'))->getData()['history']->total())->toBe(0);
});

it('lists only active withdrawal candidates after all source filters and excludes withdrawn students',function(){
    foreach([1,2] as $id)$this->controller->save(($this->request)([...$this->payload,'student_id'=>$id]));
    $rows=GepEnrollment::orderBy('id')->get();$rows->last()->update(['enrollment_status'=>'withdrawn']);
    $controller=app(App\Http\Controllers\GepWithdrawalController::class);
    $params=['source_term'=>1,'campus_id'=>1,'level_id'=>1,'class_id'=>1,'group_id'=>1];
    $data=$controller->index(($this->request)($params,'GET'))->getData();
    expect($data['sourceOptions']['students']->pluck('id')->all())->toBe([$rows->first()->gep_student_id]);
    $request=($this->request)([...$params,'student_ids'=>$rows->pluck('gep_student_id')->all()],'GET');$request->headers->set('Accept','application/json');
    $json=$controller->index($request)->getData(true);
    expect($json['student_filter_ready'])->toBeTrue()->and($json['selected_ids'])->toBe([$rows->first()->gep_student_id])
        ->and($json['filters']['group_id'])->toBe(1)->and($json['total'])->toBe(1)
        ->and($json['source_options']['level_id'][0])->toHaveKeys(['id','label'])
        ->and(array_column($json['student_options'],'id'))->toBe([$rows->first()->gep_student_id]);
    unset($params['group_id']);expect($controller->index(($this->request)($params,'GET'))->getData()['sourceOptions']['students'])->toHaveCount(0);
    $request=($this->request)($params,'GET');$request->headers->set('Accept','application/json');$json=$controller->index($request)->getData(true);
    expect($json['student_filter_ready'])->toBeFalse()->and($json['student_options'])->toBe([])->and($json['selected_ids'])->toBe([]);
    $permission=DB::table('access_permissions')->where('code','gep-students.withdrawal.withdraw')->value('id');
    expect(DB::table('access_role_permissions')->where('permission_id',$permission)->where('role_id',2)->count())->toBe(0);
});

it('filters withdrawal history by student with names scoped to the selected parents and permitted campus',function(){
    foreach([1,2] as $id)$this->controller->save(($this->request)([...$this->payload,'student_id'=>$id,'campus_id'=>$id]));
    $rows=GepEnrollment::orderBy('id')->get();$controller=app(App\Http\Controllers\GepWithdrawalController::class);
    $controller->store(($this->request)(['source_term'=>1,'enrollments'=>$rows->pluck('id')->all(),
        'versions'=>$rows->mapWithKeys(fn($row)=>[$row->id=>hash('sha256',json_encode($row->getAttributes()))])->all(),
        'withdrawn_on'=>'2026-11-24','reason'=>'Moved']));
    $studentId=$rows->last()->gep_student_id;
    $data=$controller->index(($this->request)(['history_term'=>1,'history_student'=>$studentId],'GET'))->getData();
    expect($data['historyOptions']['students'])->toHaveCount(2)->and($data['history']->total())->toBe(1)
        ->and($data['history']->first()->student->id)->toBe($studentId);
    $html=view('gep._withdrawal-history',$data)->render();
    expect($html)->toContain('name="history_student"','Student Name')->not->toContain('name="history_search"','>Reset</a>');
    expect(strpos($html,'name="history_group"'))->toBeLessThan(strpos($html,'name="history_student"'));
    $data=$controller->index(($this->request)(['history_term'=>1,'history_campus'=>1,'history_student'=>$studentId],'GET'))->getData();
    expect($data['historyOptions']['students']->pluck('id')->all())->toBe([$rows->first()->gep_student_id])
        ->and($data['historyFilters'])->not->toHaveKey('history_student')->and($data['history']->total())->toBe(1);
    ($this->campusUser)();
    $data=$controller->index(($this->request)(['history_student'=>$studentId],'GET'))->getData();
    expect($data['historyOptions']['students']->pluck('id')->all())->toBe([$rows->first()->gep_student_id])
        ->and($data['historyFilters'])->not->toHaveKey('history_student');
    $data=$controller->index(($this->request)(['history_term'=>2],'GET'))->getData();
    expect($data['historyOptions']['students'])->toHaveCount(0)->and($data['history']->total())->toBe(0);
});

it('reenters a withdrawn GEP student in the same term preserving identity family withdrawal and WIS records',function(){
    $this->controller->save(($this->request)($this->payload));$source=GepEnrollment::firstOrFail();
    $source->update(['enrollment_status'=>'withdrawn','withdrawn_on'=>'2026-11-25','withdrawal_reason'=>'Moved']);
    $profile=$source->gepStudent->toArray();$wis=DB::table('tb_student_enrollment')->get()->toJson();
    $controller=app(App\Http\Controllers\GepReentryController::class);
    $data=$controller->index(($this->request)(['target_term'=>1],'GET'))->getData();
    expect($data['candidates'])->toHaveCount(1);
    $html=view('gep._reentry-content',$data)->with('errors',new Illuminate\Support\ViewErrorBag)->render();
    expect($html)->toContain('RETURNING STUDENTS','Create Student Re-Entry','RE-ENTRY HISTORY','data-premium-date-today')->not->toContain('placeholder=');
    $payload=[...$this->payload,'source_enrollment_id'=>$source->id,'version'=>hash('sha256',json_encode($source->getAttributes())),'enrolled_on'=>'2026-11-26','notes'=>'Returned'];
    $controller->store(($this->request)($payload));$new=GepEnrollment::orderByDesc('id')->first();
    expect($new->id)->not->toBe($source->id)->and($new->gep_student_id)->toBe($source->gep_student_id)
        ->and($new->enrollment_status)->toBe('active')->and($new->student_type)->toBe('old')
        ->and($source->fresh()->enrollment_status)->toBe('withdrawn')->and($source->fresh()->withdrawal_reason)->toBe('Moved')
        ->and($source->fresh()->active_slot)->toBeNull()->and($new->active_slot)->toBe(1)
        ->and($source->gepStudent->fresh()->toArray())->toBe($profile)->and(DB::table('tb_student_enrollment')->get()->toJson())->toBe($wis);
    $event=DB::table('tb_gep_enrollment_history')->where('action','reentered')->first();
    expect(json_decode($event->after_values,true)['source_enrollment_id'])->toBe($source->id)
        ->and(json_decode($event->before_values,true)['enrollment_status'])->toBe('withdrawn')
        ->and($controller->index(($this->request)(['target_term'=>1],'GET'))->getData()['candidates'])->toHaveCount(0);
    expect(fn()=>$controller->store(($this->request)($payload)))->toThrow(ValidationException::class);
    expect(GepEnrollment::count())->toBe(2);
});

it('creates pending GEP reentries and rejects stale dates disabled settings or closed targets without partial changes',function(){
    $this->controller->save(($this->request)($this->payload));$source=GepEnrollment::firstOrFail();
    $source->update(['enrollment_status'=>'withdrawn','withdrawn_on'=>'2026-11-25']);
    $controller=app(App\Http\Controllers\GepReentryController::class);
    $payload=[...$this->payload,'source_enrollment_id'=>$source->id,'version'=>hash('sha256',json_encode($source->getAttributes())),'term_assignment_id'=>2,'enrolled_on'=>'2026-11-24'];
    expect(fn()=>$controller->store(($this->request)($payload)))->toThrow(ValidationException::class);
    $payload['enrolled_on']='2026-11-26';$payload['version']=str_repeat('a',64);
    expect(fn()=>$controller->store(($this->request)($payload)))->toThrow(ValidationException::class);
    $payload['version']=hash('sha256',json_encode($source->getAttributes()));
    DB::table('tb_gep_group')->where('id',1)->update(['status'=>0]);
    expect(fn()=>$controller->store(($this->request)($payload)))->toThrow(ValidationException::class);
    DB::table('tb_gep_group')->where('id',1)->update(['status'=>1]);
    DB::table('tb_gep_term_assignment')->where('id',2)->update(['lifecycle_status'=>'completed']);
    expect(fn()=>$controller->store(($this->request)($payload)))->toThrow(ValidationException::class);
    expect(GepEnrollment::count())->toBe(1)->and(DB::table('tb_gep_enrollment_history')->where('action','reentered')->count())->toBe(0);
    DB::table('tb_gep_term_assignment')->where('id',2)->update(['lifecycle_status'=>'pending']);
    $controller->store(($this->request)($payload));
    expect(GepEnrollment::orderByDesc('id')->first()->enrollment_status)->toBe('pending')->and($source->fresh()->active_slot)->toBe(1);
});

it('offers study gap returns only after a missed term and excludes a later or live enrollment across all campuses',function(){
    $this->controller->save(($this->request)($this->payload));$source=GepEnrollment::firstOrFail();$source->update(['enrollment_status'=>'completed']);
    DB::table('tb_gep_term_assignment')->insert(['id'=>3,'academic_year_id'=>1,'term_id'=>1,'sort_order'=>3,'lifecycle_status'=>'pending']);
    $controller=app(App\Http\Controllers\GepReentryController::class);
    expect($controller->index(($this->request)(['target_term'=>2],'GET'))->getData()['candidates'])->toHaveCount(0)
        ->and($controller->index(($this->request)(['target_term'=>3],'GET'))->getData()['candidates'])->toHaveCount(1);
    $this->controller->save(($this->request)([...$this->payload,'term_assignment_id'=>2,'campus_id'=>2,'enrollment_status'=>'pending']));
    ($this->campusUser)();
    expect($controller->index(($this->request)(['target_term'=>3],'GET'))->getData()['candidates'])->toHaveCount(0);
    GepEnrollment::where('term_assignment_id',2)->update(['enrollment_status'=>'withdrawn']);
    expect($controller->index(($this->request)(['target_term'=>3],'GET'))->getData()['candidates'])->toHaveCount(0);
});

it('requires dedicated GEP reentry grants on both campuses and scopes candidate and history access',function(){
    $this->controller->save(($this->request)($this->payload));$source=GepEnrollment::firstOrFail();$source->update(['enrollment_status'=>'withdrawn']);
    $controller=app(App\Http\Controllers\GepReentryController::class);
    $payload=[...$this->payload,'source_enrollment_id'=>$source->id,'version'=>hash('sha256',json_encode($source->getAttributes())),'term_assignment_id'=>2];
    ($this->campusUser)(['gep-students.reentry.reenter']);
    expect($controller->index(($this->request)([],'GET'))->getData()['canReenter'])->toBeFalse();
    expect(fn()=>$controller->store(($this->request)($payload)))->toThrow(HttpException::class);
    ($this->campusUser)();
    expect(fn()=>$controller->store(($this->request)([...$payload,'campus_id'=>2])))->toThrow(HttpException::class);
    $source->update(['campus_id'=>2]);$payload['version']=hash('sha256',json_encode($source->fresh()->getAttributes()));
    expect(fn()=>$controller->store(($this->request)($payload)))->toThrow(HttpException::class);
    $scoped=$controller->index(($this->request)([],'GET'))->getData();
    expect($scoped['candidates'])->toHaveCount(0)->and($scoped['searchStudents'])->toHaveCount(0);
    $source->update(['campus_id'=>1]);$payload['version']=hash('sha256',json_encode($source->fresh()->getAttributes()));
    $controller->store(($this->request)($payload));
    expect($controller->index(($this->request)(['target_term'=>2],'GET'))->getData()['history']->total())->toBe(1);
    $id=DB::table('access_permissions')->where('code','gep-students.reentry.reenter')->value('id');
    expect(DB::table('access_role_permissions')->where('permission_id',$id)->where('role_id',2)->count())->toBe(0);
});

it('reenters a completed student after a term gap across academic years and searches by identifier or name',function(){
    $this->controller->save(($this->request)($this->payload));$source=GepEnrollment::firstOrFail();$source->update(['enrollment_status'=>'completed']);
    DB::table('tb_gep_academic_year')->insert(['id'=>2,'academic_year'=>'2027']);
    DB::table('tb_gep_term_assignment')->insert(['id'=>3,'academic_year_id'=>2,'term_id'=>1,'sort_order'=>1,'lifecycle_status'=>'pending']);
    $controller=app(App\Http\Controllers\GepReentryController::class);
    foreach([$source->gepStudent->student_identifier,'existing student'] as $search){
        $data=$controller->index(($this->request)(['target_term'=>3,'search'=>$search],'GET'))->getData();
        expect($data['records']->total())->toBe(1);
    }
    expect($controller->index(($this->request)(['target_term'=>3,'search'=>'NO MATCH'],'GET'))->getData()['records']->total())->toBe(0);
    $controller->store(($this->request)([...$this->payload,'source_enrollment_id'=>$source->id,'version'=>hash('sha256',json_encode($source->getAttributes())),
        'term_assignment_id'=>3,'enrolled_on'=>'2027-01-01']));
    expect(GepEnrollment::orderByDesc('id')->first()->enrollment_status)->toBe('pending')->and($source->fresh()->enrollment_status)->toBe('completed')
        ->and(json_decode(DB::table('tb_gep_enrollment_history')->where('action','reentered')->value('after_values'),true)['return_reason'])->toBe('Returned after a study gap');
});

it('paginates returning GEP students and reentry history with fifteen by default and all supported sizes',function(){
    $this->controller->save(($this->request)($this->payload));$source=GepEnrollment::firstOrFail();$source->update(['enrollment_status'=>'withdrawn']);
    for($i=1;$i<=30;$i++){
        $student=$source->gepStudent->replicate();$student->student_id=null;$student->student_identifier='PAGE'.str_pad((string)$i,5,'0',STR_PAD_LEFT);$student->save();
        $row=$source->replicate();$row->gep_student_id=$student->id;$row->save();
    }
    for($i=0;$i<31;$i++)DB::table('tb_gep_enrollment_history')->insert(['enrollment_id'=>$source->id,'action'=>'reentered',
        'before_values'=>json_encode(['campus_id'=>1]),'after_values'=>json_encode(['campus_id'=>1,'term_assignment_id'=>1]),'changed_by'=>1,'created_at'=>now(),'updated_at'=>now()]);
    $controller=app(App\Http\Controllers\GepReentryController::class);
    $data=$controller->index(($this->request)(['target_term'=>1],'GET'))->getData();
    expect($data['records']->total())->toBe(31)->and($data['records']->count())->toBe(15)->and($data['records']->lastPage())->toBe(3)
        ->and($data['history']->perPage())->toBe(15)->and($data['pageSize'])->toBe(15);
    $data=$controller->index(($this->request)(['target_term'=>1,'page'=>3],'GET'))->getData();
    expect($data['records']->count())->toBe(1)->and($data['records']->firstItem())->toBe(31);
    foreach(['all',15,25,50,75,100] as $size){
        $data=$controller->index(($this->request)(['target_term'=>1,'perPage'=>$size,'historyPerPage'=>$size],'GET'))->getData();
        expect($data['records']->count())->toBe($size==='all'?31:min(31,$size))->and($data['history']->count())->toBe($size==='all'?31:min(31,$size));
    }
    $data=$controller->index(($this->request)(['target_term'=>1,'perPage'=>'all','page'=>99],'GET'))->getData();
    expect($data['records']->currentPage())->toBe(1)->and($data['records']->count())->toBe(31);
    $data=$controller->index(($this->request)(['target_term'=>1,'search'=>'NO MATCH','perPage'=>'all'],'GET'))->getData();
    expect($data['records']->count())->toBe(0)->and($data['records']->lastPage())->toBe(1);
    expect(fn()=>$controller->index(($this->request)(['perPage'=>100000],'GET')))->toThrow(ValidationException::class);
});

it('cascades GEP ID card filters from permitted enrollments and requires a complete class selection',function(){
    foreach([1,2] as $id)$this->controller->save(($this->request)([...$this->payload,'student_id'=>$id,'campus_id'=>$id]));
    $rows=GepEnrollment::orderBy('id')->get();$controller=app(App\Http\Controllers\GepIdCardController::class);
    $data=$controller->index(($this->request)([],'GET'))->getData();expect($data['rows'])->toHaveCount(0)->and($data['ready'])->toBeFalse();
    $params=['term_assignment_id'=>1,'campus_id'=>1,'level_id'=>1,'class_id'=>1];
    $data=$controller->index(($this->request)($params,'GET'))->getData();
    expect($data['rows'])->toHaveCount(1)->and($data['selected']->id)->toBe($rows->first()->id)->and($data['options']['group_id']->pluck('id')->all())->toBe([1]);
    $html=view('gep._id-card-content',$data)->with('errors',new Illuminate\Support\ViewErrorBag)->render();
    expect($html)->toContain('CARD PREVIEW','Full Preview','Generate QR','GEP CARD TEMPLATE','data-id-template-editor')->not->toContain('placeholder=');
    expect(fn()=>$controller->index(($this->request)([...$params,'enrollment_id'=>$rows->last()->id],'GET')))->toThrow(HttpException::class);
    ($this->campusUser)();
    expect(fn()=>$controller->index(($this->request)([...$params,'campus_id'=>2],'GET')))->toThrow(HttpException::class);
    $data=$controller->index(($this->request)($params,'GET'))->getData();expect($data['options']['campus_id']->pluck('id')->all())->toBe([1]);
});

it('generates stable separate GEP QR tokens for a student or exact class without changing WIS or profiles',function(){
    foreach([1,2] as $id)$this->controller->save(($this->request)([...$this->payload,'student_id'=>$id,'campus_id'=>1]));
    DB::table('tb_gep_student')->update(['id_card_qr_code'=>null]); // Legacy profiles created before automatic QR generation.
    $rows=GepEnrollment::orderBy('id')->get();$controller=app(App\Http\Controllers\GepIdCardController::class);
    $profile=$rows->first()->gepStudent->profile;$wis=DB::table('tb_student')->get()->toJson();
    $controller->generate(($this->request)(['enrollment_id'=>$rows->first()->id]));$token=$rows->first()->gepStudent->fresh()->id_card_qr_code;
    expect(strlen($token))->toBe(48)->and($rows->last()->gepStudent->fresh()->id_card_qr_code)->toBeNull();
    $controller->generate(($this->request)(['enrollment_id'=>$rows->first()->id,'print_scope'=>'class']));
    expect($rows->first()->gepStudent->fresh()->id_card_qr_code)->toBe($token)
        ->and($rows->last()->gepStudent->fresh()->id_card_qr_code)->not->toBe($token)->not->toBeNull()
        ->and($rows->first()->gepStudent->fresh()->profile)->toBe($profile)->and(DB::table('tb_student')->get()->toJson())->toBe($wis)
        ->and($rows->first()->gepStudent->fresh()->toArray())->not->toHaveKey('id_card_qr_code');
    expect($controller->qr(($this->request)([],'GET'),$rows->first()->id)->headers->get('Content-Type'))->toBe('image/svg+xml');
    expect($controller->qr(($this->request)([],'GET'),$rows->first()->id)->getContent())->toContain('<svg');
    ($this->campusUser)(['gep-students.id-card.generate-qr']);
    expect(fn()=>$controller->generate(($this->request)(['enrollment_id'=>$rows->first()->id])))->toThrow(HttpException::class);
    $rows->last()->update(['campus_id'=>2]);($this->campusUser)();
    expect(fn()=>$controller->generate(($this->request)(['enrollment_id'=>$rows->last()->id])))->toThrow(HttpException::class);
    expect(fn()=>$controller->qr(($this->request)([],'GET'),$rows->last()->id))->toThrow(HttpException::class);
});

it('prints only the scoped GEP class with prepared QR codes and the matching print permission',function(){
    foreach([1,2] as $id)$this->controller->save(($this->request)([...$this->payload,'student_id'=>$id,'campus_id'=>1]));
    DB::table('tb_gep_student')->update(['id_card_qr_code'=>null]);
    $rows=GepEnrollment::orderBy('id')->get();$controller=app(App\Http\Controllers\GepIdCardController::class);
    $params=['term_assignment_id'=>1,'campus_id'=>1,'level_id'=>1,'class_id'=>1,'enrollment_id'=>$rows->first()->id];
    expect(fn()=>$controller->printCards(($this->request)($params,'GET')))->toThrow(ValidationException::class);
    $controller->generate(($this->request)(['enrollment_id'=>$rows->first()->id,'print_scope'=>'class']));
    $view=$controller->printCards(($this->request)($params,'GET'));expect($view->getData()['printRows'])->toHaveCount(1);
    expect($view->render())->toContain('Print GEP ID Cards','student-id-print-card-page');
    expect($controller->printCards(($this->request)([...$params,'print_scope'=>'class'],'GET'))->getData()['printRows'])->toHaveCount(2);
    ($this->campusUser)(['gep-students.id-card.print-class']);
    expect(fn()=>$controller->printCards(($this->request)([...$params,'print_scope'=>'class'],'GET')))->toThrow(HttpException::class);
    expect($controller->printCards(($this->request)($params,'GET'))->getData()['printRows'])->toHaveCount(1);
});

it('saves a separate validated versioned GEP card layout without changing the WIS template',function(){
    Schema::create('tb_student_id_card_template',function(Blueprint $t){$t->id();$t->json('layout');});
    DB::table('tb_student_id_card_template')->insert(['id'=>1,'layout'=>'{"wis":"unchanged"}']);
    $controller=app(App\Http\Controllers\GepIdCardController::class);$layout=App\Support\GepIdCardLayout::defaults();
    $layout['fields']['program']['text']='{{program}} / {{term}}';
    $payload=['template_version'=>1,'template_data'=>json_encode($layout)];$controller->saveTemplate(($this->request)($payload));
    expect(DB::table('tb_gep_id_card_template')->value('version'))->toBe(2)->and(DB::table('tb_student_id_card_template')->value('layout'))->toBe('{"wis":"unchanged"}');
    expect(fn()=>$controller->saveTemplate(($this->request)($payload)))->toThrow(ValidationException::class);
    $layout['fields']['program']['text']='{{not_a_valid_field}}';
    expect(fn()=>$controller->saveTemplate(($this->request)(['template_version'=>2,'template_data'=>json_encode($layout)])))->toThrow(ValidationException::class);
    expect(fn()=>$controller->saveTemplate(($this->request)(['template_version'=>2,'template_data'=>'5'])))->toThrow(ValidationException::class);
    ($this->campusUser)(['gep-students.id-card.edit-template']);
    expect(fn()=>$controller->saveTemplate(($this->request)($payload)))->toThrow(HttpException::class);
});

it('verifies opaque GEP QR links with current enrollment status and no private contact or family information',function(){
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();$controller=app(App\Http\Controllers\GepIdCardController::class);
    $student=$row->gepStudent;$student->profile=[...$student->profile,'home_phone'=>'PRIVATE-PHONE','current_address_en'=>'PRIVATE-ADDRESS','family_number'=>'PRIVATE-FAMILY'];$student->save();
    $controller->generate(($this->request)(['enrollment_id'=>$row->id]));$token=$student->fresh()->id_card_qr_code;
    $response=$controller->publicCard($token);$html=$response->getContent();
    expect($html)->toContain('GEP Student Card Verification','EXISTING STUDENT','Active')->not->toContain('PRIVATE-PHONE','PRIVATE-ADDRESS','PRIVATE-FAMILY','2010-01-01');
    expect($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');
    DB::table('tb_gep_term')->insert(['id'=>2,'term_name'=>'Future Term']);
    DB::table('tb_gep_term_assignment')->where('id',2)->update(['term_id'=>2]);
    $this->controller->save(($this->request)([...$this->payload,'term_assignment_id'=>2,'enrollment_status'=>'pending']));
    expect($controller->publicCard($token)->getContent())->toContain('Active')->not->toContain('Future Term');
    GepEnrollment::where('term_assignment_id',2)->delete();
    $row->update(['enrollment_status'=>'withdrawn']);expect($controller->publicCard($token)->getContent())->toContain('Withdrawn');
    $row->update(['enrollment_status'=>'completed']);expect($controller->publicCard($token)->getContent())->toContain('Inactive');
    expect(fn()=>$controller->publicCard(str_repeat('x',48)))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    config(['services.verification_url'=>'https://verify.example.test']);
    expect(App\Http\Controllers\GepIdCardController::verificationUrl($token))->toBe('https://verify.example.test/gep-student-card/'.$token);
});

it('keeps GEP card actions session-backed and returns QR generation to the selected card with its filters',function(){
    app(Illuminate\Contracts\Http\Kernel::class);
    $router=app('router');
    foreach(['gep.id-cards.generate','gep.id-cards.generate-all','gep.id-cards.template','gep.id-cards.print','gep.id-cards.qr'] as $name){
        $middleware=$router->gatherRouteMiddleware($router->getRoutes()->getByName($name));
        expect($middleware)->toContain(Illuminate\Session\Middleware\StartSession::class,Illuminate\Cookie\Middleware\EncryptCookies::class,Illuminate\Auth\Middleware\Authenticate::class);
    }
    $publicMiddleware=$router->gatherRouteMiddleware($router->getRoutes()->getByName('gep.id-cards.public'));
    expect($publicMiddleware)->not->toContain(Illuminate\Session\Middleware\StartSession::class,Illuminate\Auth\Middleware\Authenticate::class);
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();
    $params=['term_assignment_id'=>1,'campus_id'=>1,'level_id'=>1,'class_id'=>1,'class_type_id'=>1,'group_id'=>1,'enrollment_id'=>$row->id,'print_scope'=>'student'];
    $this->withoutMiddleware(App\Http\Middleware\TrackUserPresence::class);
    $this->actingAs($this->user)->withSession(['selected_program'=>'gep'])->post(route('gep.id-cards.generate'),$params)
        ->assertRedirect(route('gep.students.section',['studentSection'=>'id-card',...$params]))->assertSessionHas('id_card_success');
    expect($row->gepStudent->fresh()->id_card_qr_code)->not->toBeNull();
});

it('automatically gives new GEP students QR codes and repairs legacy profiles when creating an enrollment without rotating saved QR codes',function(){
    $this->controller->save(($this->request)($this->payload));$source=GepEnrollment::firstOrFail();
    $student=$source->gepStudent;$token=$student->id_card_qr_code;
    expect(strlen($token))->toBe(48);
    $this->controller->save(($this->request)([...$this->payload,'term_assignment_id'=>2,'enrollment_status'=>'pending']));
    expect($student->fresh()->id_card_qr_code)->toBe($token);
    DB::table('tb_gep_term_assignment')->insert(['id'=>3,'academic_year_id'=>1,'term_id'=>1,'sort_order'=>3,'lifecycle_status'=>'pending']);
    DB::table('tb_gep_student')->where('id',$student->id)->update(['id_card_qr_code'=>null]);
    $profile=$student->profile;
    $this->controller->save(($this->request)([...$this->payload,'term_assignment_id'=>3,'enrollment_status'=>'pending']));
    expect(strlen($student->fresh()->id_card_qr_code))->toBe(48)->and($student->fresh()->profile)->toBe($profile);
    $independent=GepStudent::create(['source'=>'new','student_identifier'=>'26199999','profile'=>['full_name_en'=>'NEW IMPORT PROFILE']]);
    expect(strlen($independent->id_card_qr_code))->toBe(48)->and($independent->id_card_qr_code)->not->toBe($student->fresh()->id_card_qr_code);
});

it('generates all missing QR codes across permitted campuses independent of filters while keeping existing codes and student information',function(){
    foreach([1,2] as $id)$this->controller->save(($this->request)([...$this->payload,'student_id'=>$id,'campus_id'=>$id]));
    $rows=GepEnrollment::orderBy('id')->get();
    $unassigned=GepStudent::create(['source'=>'new','student_identifier'=>'26199998','profile'=>['full_name_en'=>'AWAITING ENROLLMENT']]);
    DB::table('tb_gep_student')->update(['id_card_qr_code'=>null]);
    $controller=app(App\Http\Controllers\GepIdCardController::class);$wis=DB::table('tb_student')->get()->toJson();
    ($this->campusUser)(['gep-students.id-card.generate-qr']);
    expect(fn()=>$controller->generateAll(($this->request)([])))->toThrow(HttpException::class);
    ($this->campusUser)();
    expect($controller->index(($this->request)([],'GET'))->getData()['missingQrCount'])->toBe(1);
    $response=$controller->generateAll(($this->request)(['campus_id'=>2]));
    $savedToken=$rows->first()->gepStudent->fresh()->id_card_qr_code;
    expect(strlen($savedToken))->toBe(48)->and($rows->last()->gepStudent->fresh()->id_card_qr_code)->toBeNull()->and($unassigned->fresh()->id_card_qr_code)->toBeNull();
    $this->user=Mockery::mock(User::class)->makePartial();$this->user->id=1;$this->user->shouldReceive('isSuperAdmin')->andReturn(true);
    $controller->generateAll(($this->request)(['campus_id'=>1]));
    expect($rows->first()->gepStudent->fresh()->id_card_qr_code)->toBe($savedToken)
        ->and(strlen($rows->last()->gepStudent->fresh()->id_card_qr_code))->toBe(48)->and(strlen($unassigned->fresh()->id_card_qr_code))->toBe(48)
        ->and($controller->index(($this->request)([],'GET'))->getData()['missingQrCount'])->toBe(0)
        ->and(DB::table('tb_student')->get()->toJson())->toBe($wis);
    $tokens=DB::table('tb_gep_student')->pluck('id_card_qr_code')->all();$controller->generateAll(($this->request)([]));
    expect(DB::table('tb_gep_student')->pluck('id_card_qr_code')->all())->toBe($tokens);
});

it('confirms all matching pending L12 graduations atomically and audits every student',function(){
    DB::table('tb_gep_level')->where('id',1)->update(['level_name'=>'L12']);
    foreach([1,2] as $id)$this->controller->save(($this->request)([...$this->payload,'student_id'=>$id]));
    $rows=GepEnrollment::orderBy('id')->get();$controller=app(App\Http\Controllers\GepGraduationController::class);
    $controller->apply(($this->request)(['source_term'=>1,'enrollments'=>$rows->pluck('id')->all(),'versions'=>$rows->mapWithKeys(fn($row)=>[$row->id=>hash('sha256',json_encode($row->getAttributes()))])->all(),'graduation_date'=>'2026-11-30']));
    $view=$controller->index(($this->request)(['history_term'=>1],'GET'))->getData();
    expect($view['confirmAllCount'])->toBe(2)->and(view('gep._graduation-content',$view)->with('errors',new Illuminate\Support\ViewErrorBag)->render())->toContain('Confirm All (2)');
    $last=App\Models\GepGraduation::latest('id')->first();$last->increment('version');
    expect(fn()=>$controller->confirmAll(($this->request)(['selection'=>$view['confirmAllToken']])))->toThrow(ValidationException::class);
    expect(App\Models\GepGraduation::where('status','completed')->count())->toBe(0)
        ->and(GepEnrollment::where('enrollment_status','graduated')->count())->toBe(0)
        ->and(DB::table('tb_gep_enrollment_history')->where('action','graduation_confirmed')->count())->toBe(0);
    $view=$controller->index(($this->request)(['history_term'=>1],'GET'))->getData();
    $controller->confirmAll(($this->request)(['selection'=>$view['confirmAllToken']]));
    expect(App\Models\GepGraduation::where('status','completed')->count())->toBe(2)
        ->and(GepEnrollment::where('enrollment_status','graduated')->count())->toBe(2)
        ->and(App\Models\GepGraduation::whereNotNull('certificate_number')->count())->toBe(0)
        ->and(DB::table('tb_gep_enrollment_history')->where('action','graduation_confirmed')->count())->toBe(2);
    expect(fn()=>$controller->confirmAll(($this->request)(['selection'=>$view['confirmAllToken']])))->toThrow(ValidationException::class);
});

it('scopes confirm all to filters and permitted campuses and rejects changed access invalid or expired selections',function(){
    DB::table('tb_gep_level')->where('id',1)->update(['level_name'=>'Level 12']);
    foreach([1,2] as $id)$this->controller->save(($this->request)([...$this->payload,'student_id'=>$id,'campus_id'=>$id]));
    $rows=GepEnrollment::orderBy('id')->get();$controller=app(App\Http\Controllers\GepGraduationController::class);
    $controller->apply(($this->request)(['source_term'=>1,'enrollments'=>$rows->pluck('id')->all(),'versions'=>$rows->mapWithKeys(fn($row)=>[$row->id=>hash('sha256',json_encode($row->getAttributes()))])->all(),'graduation_date'=>'2026-11-30']));
    $all=$controller->index(($this->request)(['history_term'=>1],'GET'))->getData();
    expect($all['confirmAllCount'])->toBe(2);
    $filtered=$controller->index(($this->request)(['history_term'=>1,'history_campus_id'=>1],'GET'))->getData();
    expect($filtered['confirmAllCount'])->toBe(1)
        ->and($controller->index(($this->request)(['history_status'=>'cancelled'],'GET'))->getData()['confirmAllCount'])->toBe(0);
    expect(fn()=>$controller->confirmAll(($this->request)(['selection'=>'tampered'])))->toThrow(ValidationException::class);
    ($this->campusUser)();
    $scoped=$controller->index(($this->request)(['history_term'=>1],'GET'))->getData();expect($scoped['confirmAllCount'])->toBe(1);
    expect(fn()=>$controller->confirmAll(($this->request)(['selection'=>$all['confirmAllToken']])))->toThrow(HttpException::class);
    expect(App\Models\GepGraduation::where('status','completed')->count())->toBe(0);
    ($this->campusUser)(['gep-students.graduation.confirm']);
    expect(fn()=>$controller->confirmAll(($this->request)(['selection'=>$scoped['confirmAllToken']])))->toThrow(HttpException::class);
    ($this->campusUser)();$this->travel(3)->hours();
    expect(fn()=>$controller->confirmAll(($this->request)(['selection'=>$scoped['confirmAllToken']])))->toThrow(ValidationException::class);
});

it('limits graduation options applications and confirmation to L12 while retaining earlier history',function(){
    DB::table('tb_gep_level')->insert(['id'=>12,'level_name'=>'Level 12']);
    $this->controller->save(($this->request)($this->payload));
    $lower=GepEnrollment::firstOrFail();
    $this->controller->save(($this->request)([...$this->payload,'student_id'=>2,'level_id'=>12]));
    $graduate=GepEnrollment::latest('id')->first();
    $controller=app(App\Http\Controllers\GepGraduationController::class);
    $parents=['source_term'=>1,'campus_id'=>1,'level_id'=>12,'class_id'=>1,'class_type_id'=>1,'group_id'=>1];
    $request=($this->request)($parents,'GET');$request->headers->set('Accept','application/json');
    $data=$controller->index($request)->getData(true);
    expect($data['source_options']['level_id'])->toBe([['id'=>12,'label'=>'L12']])
        ->and(array_column($data['student_options'],'id'))->toBe([$graduate->gep_student_id]);
    $payload=['source_term'=>1,'enrollments'=>[$lower->id],'versions'=>[$lower->id=>hash('sha256',json_encode($lower->getAttributes()))],'graduation_date'=>'2026-11-30'];
    expect(fn()=>$controller->apply(($this->request)($payload)))->toThrow(ValidationException::class);
    expect(App\Models\GepGraduation::count())->toBe(0);
    $controller->apply(($this->request)([...$payload,'enrollments'=>[$graduate->id],'versions'=>[$graduate->id=>hash('sha256',json_encode($graduate->getAttributes()))]]));
    $record=App\Models\GepGraduation::sole();
    DB::table('tb_gep_level')->where('id',12)->update(['level_name'=>'Level 11']);
    expect(fn()=>$controller->change(($this->request)(['version'=>1]),$record->id,'confirm'))->toThrow(ValidationException::class);
    expect($record->fresh()->status)->toBe('pending_result')
        ->and($controller->index(($this->request)(['history_term'=>1],'GET'))->getData()['history']->total())->toBe(1);
});

it('returns graduation filter options and validated student selection for updates without reloading',function(){
    DB::table('tb_gep_level')->where('id',1)->update(['level_name'=>'L12']);
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();
    $controller=app(App\Http\Controllers\GepGraduationController::class);
    $query=function(array $params)use($controller){$request=($this->request)($params,'GET');$request->headers->set('Accept','application/json');return $controller->index($request)->getData(true);};
    $data=$query(['source_term'=>1]);
    expect($data['student_filter_ready'])->toBeFalse()->and($data['student_options'])->toBe([])
        ->and(array_column($data['source_options']['campus_id'],'id'))->toBe([1]);
    $parents=['source_term'=>1,'campus_id'=>1,'level_id'=>1,'class_id'=>1,'class_type_id'=>1,'group_id'=>1];
    $data=$query([...$parents,'student_ids'=>[$row->gep_student_id]]);
    expect($data['student_filter_ready'])->toBeTrue()->and($data['selected_ids'])->toBe([$row->gep_student_id])
        ->and($data['student_options'][0]['id'])->toBe($row->gep_student_id)
        ->and($data['source_options']['class_type_id'][0])->toHaveKeys(['id','label'])
        ->and($data['rows'])->toContain('name="enrollments[]"','EXISTING STUDENT');
    $data=$query([...$parents,'level_id'=>999,'student_ids'=>[$row->gep_student_id]]);
    expect($data['student_filter_ready'])->toBeFalse()->and($data['selected_ids'])->toBe([])->and($data['student_options'])->toBe([]);
});

it('applies GEP graduation as pending result without a certificate or enrollment changes and excludes duplicate applications',function(){
    DB::table('tb_gep_level')->where('id',1)->update(['level_name'=>'Level 12']);
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();$before=$row->getAttributes();$profile=$row->gepStudent->toArray();$wis=DB::table('tb_student_enrollment')->get()->toJson();
    $controller=app(App\Http\Controllers\GepGraduationController::class);
    $params=['source_term'=>1,'campus_id'=>1,'level_id'=>1,'class_id'=>1,'class_type_id'=>1,'group_id'=>1,'student_ids'=>[$row->gep_student_id]];
    $view=$controller->index(($this->request)($params,'GET'))->getData();expect($view['students'])->toHaveCount(1)->and($view['selected'])->toHaveCount(1);
    $html=view('gep._graduation-content',$view)->with('errors',new Illuminate\Support\ViewErrorBag)->render();
    expect($html)->toContain('GRADUATION HISTORY','Student Graduation','Pending Result','data-premium-date-today')->not->toContain('name="certificate_number"','placeholder=');
    $payload=['source_term'=>1,'enrollments'=>[$row->id],'versions'=>[$row->id=>hash('sha256',json_encode($row->getAttributes()))],'graduation_date'=>'2026-11-30','notes'=>'Awaiting term results'];
    $controller->apply(($this->request)($payload));$graduation=App\Models\GepGraduation::firstOrFail();
    expect($graduation->status)->toBe('pending_result')->and($graduation->certificate_number)->toBeNull()->and($row->fresh()->getAttributes())->toBe($before)
        ->and($row->gepStudent->fresh()->toArray())->toBe($profile)->and(DB::table('tb_student_enrollment')->get()->toJson())->toBe($wis);
    expect($controller->index(($this->request)($params,'GET'))->getData()['students'])->toHaveCount(0);
    expect(fn()=>$controller->apply(($this->request)($payload)))->toThrow(ValidationException::class);
    $data=$controller->index(($this->request)(['history_term'=>1],'GET'))->getData();
    expect($data['history']->total())->toBe(1)->and($data['stats']['pending_result'])->toBe(1);
    expect(view('gep._graduation-content',$data)->with('errors',new Illuminate\Support\ViewErrorBag)->render())->toContain('Confirm Pass','Cancel Graduation','Not issued');
});

it('confirms term pass without a certificate and cancels failed GEP graduation while preserving both audit events',function(){
    DB::table('tb_gep_level')->where('id',1)->update(['level_name'=>'Level 12']);
    $this->controller->save(($this->request)($this->payload));$row=GepEnrollment::firstOrFail();$controller=app(App\Http\Controllers\GepGraduationController::class);
    $payload=['source_term'=>1,'enrollments'=>[$row->id],'versions'=>[$row->id=>hash('sha256',json_encode($row->getAttributes()))],'graduation_date'=>'2026-11-30'];
    $controller->apply(($this->request)($payload));$record=App\Models\GepGraduation::firstOrFail();
    $controller->change(($this->request)(['version'=>1]),$record->id,'confirm');
    expect($record->fresh()->status)->toBe('completed')->and($record->fresh()->certificate_number)->toBeNull()->and($row->fresh()->enrollment_status)->toBe('graduated');
    $row->update(['notes'=>'Updated contact follow-up after confirmation']);
    expect(fn()=>$controller->change(($this->request)(['version'=>1,'cancellation_type'=>'failed','cancellation_reason'=>'Failed term result']),$record->id,'cancel'))->toThrow(ValidationException::class);
    $controller->change(($this->request)(['version'=>2,'cancellation_type'=>'failed','cancellation_reason'=>'Failed term result']),$record->id,'cancel');
    expect($record->fresh()->status)->toBe('cancelled')->and($record->fresh()->certificate_number)->toBeNull()->and($record->fresh()->cancellation_reason)->toBe('Failed term result')
        ->and($row->fresh()->enrollment_status)->toBe('active')->and($row->fresh()->notes)->toBe('Updated contact follow-up after confirmation')->and($record->fresh()->active_slot)->toBeNull();
    expect(DB::table('tb_gep_enrollment_history')->whereIn('action',['graduation_pending','graduation_confirmed','graduation_cancelled'])->count())->toBe(3);
    expect(fn()=>$controller->change(($this->request)(['version'=>3]),$record->id,'confirm'))->toThrow(ValidationException::class);
    $payload['versions'][$row->id]=hash('sha256',json_encode($row->fresh()->getAttributes()));$controller->apply(($this->request)($payload));
    expect(App\Models\GepGraduation::count())->toBe(2)->and($record->fresh()->status)->toBe('cancelled');
});

it('cancels pending graduation without overwriting a withdrawn enrollment and rejects changes to confirmed enrollments',function(){
    DB::table('tb_gep_level')->where('id',1)->update(['level_name'=>'Level 12']);
    foreach([1,2] as $id)$this->controller->save(($this->request)([...$this->payload,'student_id'=>$id]));$rows=GepEnrollment::orderBy('id')->get();
    $controller=app(App\Http\Controllers\GepGraduationController::class);
    $controller->apply(($this->request)(['source_term'=>1,'enrollments'=>$rows->pluck('id')->all(),'versions'=>$rows->mapWithKeys(fn($row)=>[$row->id=>hash('sha256',json_encode($row->getAttributes()))])->all(),'graduation_date'=>'2026-11-30']));
    $records=App\Models\GepGraduation::orderBy('id')->get();$rows->first()->update(['enrollment_status'=>'withdrawn']);
    expect(fn()=>$controller->change(($this->request)(['version'=>1]),$records->first()->id,'confirm'))->toThrow(ValidationException::class);
    $controller->change(($this->request)(['version'=>1,'cancellation_type'=>'failed','cancellation_reason'=>'Failed term result']),$records->first()->id,'cancel');
    expect($rows->first()->fresh()->enrollment_status)->toBe('withdrawn');
    $controller->change(($this->request)(['version'=>1]),$records->last()->id,'confirm');$rows->last()->update(['enrollment_status'=>'withdrawn','notes'=>'Changed after confirmation']);
    expect(fn()=>$controller->change(($this->request)(['version'=>2,'cancellation_type'=>'other','cancellation_reason'=>'Review result']),$records->last()->id,'cancel'))->toThrow(ValidationException::class);
    expect($records->last()->fresh()->status)->toBe('completed')->and($rows->last()->fresh()->notes)->toBe('Changed after confirmation');
});

it('restricts graduation actions and history to granted campuses and rejects stale incomplete or ineligible batches atomically',function(){
    DB::table('tb_gep_level')->where('id',1)->update(['level_name'=>'Level 12']);
    foreach([1,2] as $id)$this->controller->save(($this->request)([...$this->payload,'student_id'=>$id,'campus_id'=>$id]));$rows=GepEnrollment::orderBy('id')->get();
    $controller=app(App\Http\Controllers\GepGraduationController::class);
    $data=['source_term'=>1,'enrollments'=>$rows->pluck('id')->all(),'versions'=>$rows->mapWithKeys(fn($row)=>[$row->id=>hash('sha256',json_encode($row->getAttributes()))])->all(),'graduation_date'=>'2026-11-30'];
    ($this->campusUser)();expect(fn()=>$controller->apply(($this->request)($data)))->toThrow(HttpException::class);
    expect(App\Models\GepGraduation::count())->toBe(0);
    $data['enrollments']=[$rows->first()->id];
    ($this->campusUser)(['gep-students.graduation.apply']);expect(fn()=>$controller->apply(($this->request)($data)))->toThrow(HttpException::class);
    ($this->campusUser)();$data['certificate_number']='NOT-ALLOWED';expect(fn()=>$controller->apply(($this->request)($data)))->toThrow(ValidationException::class);unset($data['certificate_number']);
    $data['versions'][$rows->first()->id]=str_repeat('a',64);expect(fn()=>$controller->apply(($this->request)($data)))->toThrow(ValidationException::class);
    $data['versions'][$rows->first()->id]=hash('sha256',json_encode($rows->first()->getAttributes()));$controller->apply(($this->request)($data));
    $record=App\Models\GepGraduation::firstOrFail();
    ($this->campusUser)(['gep-students.graduation.confirm']);expect(fn()=>$controller->change(($this->request)(['version'=>1]),$record->id,'confirm'))->toThrow(HttpException::class);
    ($this->campusUser)(['gep-students.graduation.cancel']);expect(fn()=>$controller->change(($this->request)(['version'=>1,'cancellation_type'=>'failed','cancellation_reason'=>'Failed']),$record->id,'cancel'))->toThrow(HttpException::class);
    $view=$controller->index(($this->request)(['history_term'=>1],'GET'))->getData();expect($view['historyOptions']['campus_id']->pluck('id')->all())->toBe([1])->and($view['history']->total())->toBe(1);
    expect(fn()=>$controller->index(($this->request)(['history_campus_id'=>2],'GET')))->toThrow(HttpException::class);
    $id=DB::table('access_permissions')->where('code','gep-students.graduation.apply')->value('id');expect(DB::table('access_role_permissions')->where('permission_id',$id)->where('role_id',2)->count())->toBe(0);
});

it('imports previews and exports optional GEP enrollment withdrawal details without clearing blanks',function(){
    $transfer=app(\App\Services\GepDataTransfer::class);
    $this->controller->save(($this->request)($this->payload));
    DB::table('tb_gep_term_assignment')->where('id',2)->delete();
    $row=['student_identifier'=>GepStudent::first()->student_identifier,'academic_year'=>'2026','term'=>'Term 1','campus'=>'BKK','level'=>'Level 1','class'=>'A','class_type'=>'Full-Time','group'=>'M','enrollment_status'=>'withdrawn','enrolled_on'=>'2026-01-01',
        'withdrawn_on'=>'2026-11-20','withdrawal_reason'=>'Moved to another school','withdrawal_notes'=>'Parent confirmed.'];
    DB::beginTransaction();$transfer->import('enrollments',[[...$row,'withdrawn_on'=>'']],$this->user);
    expect(GepEnrollment::first()->enrollment_status)->toBe('withdrawn')->and(GepEnrollment::first()->withdrawn_on)->toBeNull()
        ->and(GepEnrollment::first()->withdrawal_reason)->toBe('Moved to another school');
    DB::rollBack();
    DB::beginTransaction();$transfer->import('enrollments',[$row],$this->user);DB::rollBack();
    expect(GepEnrollment::first()->enrollment_status)->toBe('active')->and(GepEnrollment::first()->withdrawn_on)->toBeNull();
    DB::transaction(fn()=>$transfer->import('enrollments',[$row],$this->user));
    $saved=GepEnrollment::first();expect($saved->withdrawn_on->format('Y-m-d'))->toBe('2026-11-20')->and($saved->withdrawal_reason)->toBe($row['withdrawal_reason']);
    DB::transaction(fn()=>$transfer->import('enrollments',[[...$row,'withdrawn_on'=>'','withdrawal_reason'=>'','withdrawal_notes'=>'']],$this->user));
    $export=$transfer->export('enrollments',$this->user)[0];
    foreach(['withdrawn_on','withdrawal_reason','withdrawal_notes'] as $field)expect($export[$field])->toBe($row[$field]);
    $legacy=array_diff_key($row,array_flip(['withdrawn_on','withdrawal_reason','withdrawal_notes']));
    DB::transaction(fn()=>$transfer->import('enrollments',[$legacy],$this->user));expect(GepEnrollment::first()->withdrawal_notes)->toBe('Parent confirmed.');
    expect($transfer->columns('enrollments'))->toContain('withdrawn_on','withdrawal_reason','withdrawal_notes');
    expect($transfer->samples('enrollments')[1]['enrollment_status'])->toBe('withdrawn')->and($transfer->samples('enrollments')[1]['withdrawal_reason'])->not->toBeEmpty();
    foreach([[...$row,'withdrawn_on'=>'2025-12-31'],[...$row,'withdrawn_on'=>now()->addDay()->format('Y-m-d')],[...$row,'enrollment_status'=>'active'],[...$row,'withdrawal_reason'=>str_repeat('x',501)]] as $invalid){
        expect(fn()=>DB::transaction(fn()=>$transfer->import('enrollments',[$invalid],$this->user)))->toThrow(ValidationException::class);
    }
    expect(GepEnrollment::first()->withdrawal_reason)->toBe('Moved to another school');
});


it('uses the student list layout for GEP contact reports with current family phone numbers',function(){
    $this->controller->save(($this->request)($this->payload));
    $enrollment=GepEnrollment::first();$student=$enrollment->gepStudent;
    $profile=$student->profile;$profile['home_phone']='011 989 898';
    $profile['parent_information']=['mother'=>['phone'=>'OLD-MOTHER'],'father'=>['phone'=>'OLD-FATHER']];
    $student->update(['profile'=>$profile]);
    App\Models\GepFamily::where('family_number',$student->profile['family_number'])->update(['parent_information'=>['mother'=>['phone'=>'012 111 222'],'father'=>['phone'=>'097 898 8987']]]);
    $report=app(App\Http\Controllers\GepStudentContactListReportController::class);
    $scope=['term_assignment_id'=>1,'campus_id'=>1];
    $data=$report->payload(($this->request)($scope,'GET'));
    expect($data['contactList'])->toBeTrue()->and($data['total'])->toBe(1);
    expect($data['records']->first()->contact_phones)->toBe(['home'=>'011 989 898','mother'=>'012 111 222','father'=>'097 898 8987']);
    $this->withoutVite();
    $table=view('gep._student-list-report-table',$data)->render();
    expect($table)->toContain('Photo','Student Information','Contact Information','Gender:','Group: M','Mother Phone:','Father Phone:','012 111 222','gep-contact-number','gep-contact-photo')->not->toContain('OLD-MOTHER','OLD-FATHER');
    $print=$report->download(($this->request)($scope,'GET'),'print')->getContent();
    expect($print)->toContain('Student Contact List of','size:A4 portrait','Home Phone','011 989 898','097 898 8987');
    if(getenv('GEP_CONTACT_QA'))file_put_contents(storage_path('app/private/gep-contact-list-qa.html'),str_replace('</head>','<style>'.file_get_contents(resource_path('css/pages/gep-attendance-report-print.css')).'</style></head>',$print));
    $xlsx=$report->download(($this->request)($scope,'GET'),'xlsx');$file=tempnam(sys_get_temp_dir(),'gep-contact');file_put_contents($file,$xlsx->getContent());
    try{$zip=new ZipArchive;$zip->open($file);expect($zip->getFromName('xl/worksheets/sheet1.xml'))->toContain('Mother Phone','012 111 222','GEP Student Contact List');$zip->close();}finally{unlink($file);}
    ($this->campusUser)(['gep-reports.student-list.view']);
    expect($report->payload(($this->request)($scope,'GET'))['total'])->toBe(1);
    expect(fn()=>$report->payload(($this->request)(['term_assignment_id'=>1,'campus_id'=>2],'GET')))->toThrow(HttpException::class);
    ($this->campusUser)(['gep-reports.student-contact-list.view']);
    expect(fn()=>$report->payload(($this->request)($scope,'GET')))->toThrow(HttpException::class);
});


it('shows the approved GEP withdrawal once after a reimport replaced its enrollment with a blank withdrawn record',function(){
    $this->controller->save(($this->request)($this->payload));$original=GepEnrollment::first();
    $original->update(['enrollment_status'=>'withdrawn','active_slot'=>null,'withdrawn_on'=>'2026-11-27','withdrawal_reason'=>'Grade 12 exam']);
    $snapshot=[...$original->getAttributes(),'withdrawal_status'=>'approved','requested_by'=>'Parent'];
    $eventId=DB::table('tb_gep_enrollment_history')->insertGetId(['enrollment_id'=>$original->id,'action'=>'withdrawn','after_values'=>json_encode($snapshot),'changed_by'=>1,'created_at'=>now(),'updated_at'=>now()]);
    $original->delete();
    $replacement=$original->replicate();$replacement->forceFill(['deleted_at'=>null,'withdrawn_on'=>null,'withdrawal_reason'=>null,'withdrawal_notes'=>null]);$replacement->save();
    expect(GepEnrollment::withoutRecordedWithdrawalDuplicates()->whereKey($replacement->id)->exists())->toBeFalse();
    $report=app(App\Http\Controllers\GepWithdrawalReportController::class);
    $data=$report->payload(($this->request)(['term_assignment_id'=>1,'campus_id'=>1],'GET'),true);
    expect($data['total'])->toBe(1)->and($data['withdrawals']->first()->key)->toBe('event:'.$eventId)
        ->and($data['withdrawals']->first()->effective_on->toDateString())->toBe('2026-11-27')
        ->and($data['withdrawals']->first()->reason)->toBe('Grade 12 exam');
    $page=app(App\Http\Controllers\GepWithdrawalController::class)->index(($this->request)([],'GET'))->getData();
    expect($page['legacyWithdrawals']->total())->toBe(0);
    expect($replacement->fresh()->enrollment_status)->toBe('withdrawn')
        ->and(GepEnrollment::withTrashed()->whereKey($original->id)->first()->trashed())->toBeTrue()
        ->and(DB::table('tb_gep_enrollment_history')->where('id',$eventId)->value('after_values'))->toBe(json_encode($snapshot));
});

it('retains distinct GEP withdrawals when a historical placement differs or the current withdrawal has details',function(string $difference){
    $this->controller->save(($this->request)($this->payload));$original=GepEnrollment::first();
    $original->update(['enrollment_status'=>'withdrawn','active_slot'=>null,'withdrawn_on'=>'2026-11-27','withdrawal_reason'=>'First withdrawal']);
    $snapshot=$original->getAttributes();$original->delete();
    $replacement=$original->replicate();$replacement->forceFill(['deleted_at'=>null,'withdrawn_on'=>null,'withdrawal_reason'=>null,'withdrawal_notes'=>null]);
    if($difference==='enrolled_on')$replacement->enrolled_on='2026-11-28';
    elseif($difference==='reason')$replacement->withdrawal_reason='Another withdrawal';
    elseif($difference==='date')$replacement->withdrawn_on='2026-11-29';
    else $snapshot[$difference]=987654;
    $replacement->save();
    DB::table('tb_gep_enrollment_history')->insert(['enrollment_id'=>$original->id,'action'=>'withdrawn','after_values'=>json_encode($snapshot),'changed_by'=>1,'created_at'=>now(),'updated_at'=>now()]);
    expect(GepEnrollment::withoutRecordedWithdrawalDuplicates()->whereKey($replacement->id)->exists())->toBeTrue();
})->with(['enrolled_on','reason','date','campus_id','term_assignment_id','class_id','group_id']);

it('reports GEP withdrawal history with WIS-style columns and supports all report formats',function(){
    $this->controller->save(($this->request)($this->payload));$enrollment=GepEnrollment::first();
    $snapshot=array_replace($enrollment->getAttributes(),['display'=>['term'=>'2026 / Term 1','level'=>'Level 1','class'=>'A','group'=>'Morning'],
        'withdrawn_on'=>'2026-11-27','withdrawal_reason'=>'Moving away','requested_by'=>'Parent Name','contact_phone'=>'012 345 678','new_school'=>'Other School','withdrawal_status'=>'approved']);
    foreach([['withdrawal_request','approved'],['withdrawn','approved'],['withdrawal_request','pending'],['withdrawal_request','rejected']] as [$action,$status]){
        DB::table('tb_gep_enrollment_history')->insert(['enrollment_id'=>$enrollment->id,'action'=>$action,'before_values'=>json_encode($snapshot),
            'after_values'=>json_encode(array_replace($snapshot,['withdrawal_status'=>$status])),'changed_by'=>1,'created_at'=>now(),'updated_at'=>now()]);
    }
    $report=app(App\Http\Controllers\GepWithdrawalReportController::class);$filters=['term_assignment_id'=>1,'campus_id'=>1];
    $data=$report->payload(($this->request)($filters,'GET'));
    expect($data['total'])->toBe(1)->and($data['withdrawals']->first()->requested_by_name)->toBe('Parent Name');
    expect($enrollment->fresh()->enrollment_status)->toBe('active'); // Re-entry does not erase the historical withdrawal.
    expect($report->payload(($this->request)([...$filters,'withdrawal_status'=>'all'],'GET'))['total'])->toBe(3);
    expect($report->payload(($this->request)([...$filters,'withdrawal_status'=>'pending'],'GET'))['total'])->toBe(1);
    $this->withoutVite();
    $view=$report->index(($this->request)($filters,'GET'))->getContent();
    expect($view)->toContain('Withdrawal Status','Requested By','Level / Class','Moving away','Parent Name','Total Students');
    $print=$report->download(($this->request)($filters,'GET'),'print')->getContent();
    expect($print)->toContain('List of Withdrawn Students','A4 landscape','Other School','012 345 678');
    if(getenv('GEP_WITHDRAWAL_REPORT_QA')){
        file_put_contents(storage_path('app/private/gep-withdrawal-report-qa.html'),str_replace('<script>document.fonts.ready.then(()=>window.print());</script>','',$print));
        file_put_contents(storage_path('app/private/gep-withdrawal-report-qa.pdf'),$report->download(($this->request)($filters,'GET'),'pdf')->getContent());
    }
    expect($report->download(($this->request)($filters,'GET'),'xlsx')->getContent())->toStartWith('PK');
    $pdf=$report->download(($this->request)($filters,'GET'),'pdf')->getContent();
    expect($pdf)->toStartWith('%PDF-');
    expect(preg_match_all('/\/Type\s*\/Page\b/',$pdf))->toBe(1);
    ($this->campusUser)();
    expect(fn()=>$report->payload(($this->request)(['campus_id'=>2],'GET')))->toThrow(HttpException::class);
    ($this->campusUser)(['gep-reports.withdrawn-students.view']);
    expect(fn()=>$report->payload(($this->request)($filters,'GET')))->toThrow(HttpException::class);
});


it('shows one current term enrollment after reentry and prevents payment edits on its historical withdrawal',function(){
    $this->controller->save(($this->request)($this->payload));$source=GepEnrollment::firstOrFail();
    $source->update(['enrollment_status'=>'withdrawn','withdrawn_on'=>'2026-11-25','withdrawal_reason'=>'Moved']);
    $payload=[...$this->payload,'source_enrollment_id'=>$source->id,'version'=>hash('sha256',json_encode($source->getAttributes())),'enrolled_on'=>'2026-12-04'];
    app(App\Http\Controllers\GepReentryController::class)->store(($this->request)($payload));
    $current=GepEnrollment::latest('id')->first();
    $list=$this->controller->fetch(($this->request)(['term_assignment_id'=>1],'GET'))->getData(true);
    expect($list['records']['total'])->toBe(1)->and($list['records']['data'][0]['id'])->toBe($current->id)
        ->and($list['summary']['total'])->toBe(1)->and($list['summary']['active'])->toBe(1)->and($list['summary']['withdrawn'])->toBe(0);
    $withdrawn=$this->controller->fetch(($this->request)(['term_assignment_id'=>1,'enrollment_status'=>'withdrawn'],'GET'))->getData(true);
    expect($withdrawn['records']['total'])->toBe(0)->and(GepEnrollment::count())->toBe(2);
    $dashboard=app(App\Services\GepDashboard::class)->data(($this->request)(['term_assignment_id'=>1],'GET'));
    expect($dashboard['metrics']['active'])->toBe(1)->and($dashboard['metrics']['withdrawn'])->toBe(0)->and($dashboard['metrics']['enrollments'])->toBe(1);
    expect(fn()=>$this->controller->updatePayment(($this->request)(['payment_status'=>'paid']),$source))->toThrow(ValidationException::class);
    $this->controller->updatePayment(($this->request)(['payment_status'=>'paid']),$current);
    expect($current->fresh()->payment_status)->toBe('paid')->and($source->fresh()->payment_status)->toBe('unpaid');
    expect(GepEnrollment::withoutSupersededWithdrawals('2026-11-30')->whereKey($source->id)->exists())->toBeTrue()
        ->and(GepEnrollment::withoutSupersededWithdrawals('2026-12-31')->whereKey($source->id)->exists())->toBeFalse();
    $report=app(App\Http\Controllers\GepStudentStatisticsDetailController::class);
    $november=$report->payload(($this->request)(['term_assignment_id'=>1,'month'=>'2026-11'],'GET'));
    $december=$report->payload(($this->request)(['term_assignment_id'=>1,'month'=>'2026-12'],'GET'));
    expect($november['grand']['cumulative'])->toBe(1)->and($december['grand']['total'])->toBe(1)
        ->and($december['grand']['cumulative'])->toBe(0)->and($december['grand']['paid'])->toBe(1);
});

function gepBlankWithdrawalPair($controller,$request,$payload): array
{
    $controller->save($request($payload));$original=GepEnrollment::first();
    $original->update(['enrollment_status'=>'withdrawn','active_slot'=>null,'withdrawn_on'=>'2026-11-27','withdrawal_reason'=>'Grade 12 exam']);
    $snapshot=[...$original->getAttributes(),'withdrawal_status'=>'approved','requested_by'=>'Parent'];
    $event=DB::table('tb_gep_enrollment_history')->insertGetId(['enrollment_id'=>$original->id,'action'=>'withdrawn','after_values'=>json_encode($snapshot),'changed_by'=>1,'created_at'=>now(),'updated_at'=>now()]);
    $original->delete();$duplicate=$original->replicate();$duplicate->forceFill(['deleted_at'=>null,'withdrawn_on'=>null,'withdrawal_reason'=>null,'withdrawal_notes'=>null]);$duplicate->save();
    return [$original,$duplicate,$event,json_encode($snapshot)];
}

it('previews and removes a blank duplicate withdrawal while retaining one dated enrollment and one report withdrawal',function(){
    Illuminate\Support\Facades\Storage::fake('local');
    [$original,$duplicate,$event,$snapshot]=gepBlankWithdrawalPair($this->controller,$this->request,$this->payload);
    $student=$original->gepStudent->student_identifier;$cleanup=app(App\Services\GepDuplicateWithdrawalCleanup::class);
    $preview=$cleanup->run($duplicate->id,$original->id,$student);
    expect($preview['restore'])->toBeTrue()->and(GepEnrollment::find($duplicate->id))->not->toBeNull()->and($original->fresh()->trashed())->toBeTrue();
    $result=$cleanup->run($duplicate->id,$original->id,$student,true,$this->user);
    expect(GepEnrollment::find($duplicate->id))->toBeNull()->and(GepEnrollment::find($original->id)->withdrawn_on->toDateString())->toBe('2026-11-27')
        ->and(GepEnrollment::withoutSupersededWithdrawals()->where('enrollment_status','withdrawn')->count())->toBe(1)
        ->and(DB::table('tb_gep_enrollment_history')->where('id',$event)->value('after_values'))->toBe($snapshot);
    Illuminate\Support\Facades\Storage::disk('local')->assertExists($result['backup']);
    $data=app(App\Http\Controllers\GepWithdrawalReportController::class)->payload(($this->request)(['term_assignment_id'=>1,'campus_id'=>1],'GET'),true);
    expect($data['total'])->toBe(1)->and($data['withdrawals']->first()->effective_on->toDateString())->toBe('2026-11-27');
    $detail=app(App\Http\Controllers\GepStudentStatisticsDetailController::class)->payload(($this->request)(['term_assignment_id'=>1,'campus_id'=>1,'month'=>'2026-11'],'GET'),false,true);
    expect($detail['undatedWithdrawals'])->toBe(0)->and($detail['dropRecords']->count())->toBe(1);
    expect(fn()=>$cleanup->run($duplicate->id,$original->id,$student,true,$this->user))->toThrow(RuntimeException::class);
});

it('blocks duplicate withdrawal cleanup when records differ or carry activity',function(string $blocker){
    [$original,$duplicate]=gepBlankWithdrawalPair($this->controller,$this->request,$this->payload);
    if($blocker==='payment')DB::table('tb_gep_enrollment')->where('id',$duplicate->id)->update(['payment_status'=>'paid']);
    elseif($blocker==='placement')DB::table('tb_gep_enrollment')->where('id',$duplicate->id)->update(['campus_id'=>2]);
    elseif($blocker==='details')DB::table('tb_gep_enrollment')->where('id',$duplicate->id)->update(['withdrawal_notes'=>'Staff note']);
    elseif($blocker==='attendance'){
        Schema::create('tb_gep_cleanup_dependency',function(Blueprint $t){$t->id();$t->integer('enrollment_id');});
        DB::table('tb_gep_cleanup_dependency')->insert(['enrollment_id'=>$duplicate->id]);
    }else DB::table('tb_gep_enrollment_history')->insert(['enrollment_id'=>$duplicate->id,'action'=>'payment_updated','changed_by'=>1,'created_at'=>now(),'updated_at'=>now()]);
    expect(fn()=>app(App\Services\GepDuplicateWithdrawalCleanup::class)->run($duplicate->id,$original->id,$original->gepStudent->student_identifier,true,$this->user))->toThrow(RuntimeException::class);
    expect(GepEnrollment::find($duplicate->id))->not->toBeNull()->and($original->fresh()->trashed())->toBeTrue();
})->with(['payment','placement','details','attendance','history']);

it('requires the expected student identifier and campus deletion permission for withdrawal cleanup',function(){
    [$original,$duplicate]=gepBlankWithdrawalPair($this->controller,$this->request,$this->payload);
    $cleanup=app(App\Services\GepDuplicateWithdrawalCleanup::class);
    expect(fn()=>$cleanup->run($duplicate->id,$original->id,'WRONG-STUDENT',true,$this->user))->toThrow(RuntimeException::class);
    ($this->campusUser)(['gep-students.enrollment.delete']);
    expect(fn()=>$cleanup->run($duplicate->id,$original->id,$original->gepStudent->student_identifier,true,$this->user))->toThrow(RuntimeException::class);
    expect(GepEnrollment::find($duplicate->id))->not->toBeNull()->and($original->fresh()->trashed())->toBeTrue();
});
