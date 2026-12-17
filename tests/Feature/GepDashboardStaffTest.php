<?php

use App\Services\GepDashboardStaff;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

beforeEach(function(){
    // Contact fields are stored on the HRM staff profile.
    Schema::create('users',function(Blueprint $t){$t->id();$t->integer('staff_profile_id')->nullable();$t->string('photo_path')->nullable();});
    Schema::create('access_departments',function(Blueprint $t){$t->id();$t->string('code');$t->string('name');$t->integer('parent_id')->nullable();});
    Schema::create('access_positions',function(Blueprint $t){$t->id();$t->string('name');$t->integer('department_id');});
    Schema::create('tb_school_info',function(Blueprint $t){$t->id();$t->string('campus_name_en');$t->softDeletes();});
    Schema::create('hrm_staff',function(Blueprint $t){$t->id();foreach(['staff_code','name_en','name_kh','gender','photo_path'] as $field)$t->string($field)->nullable();$t->integer('department_id')->nullable();$t->integer('position_id')->nullable();$t->integer('primary_campus_id')->nullable();$t->string('employment_status')->default('active');$t->boolean('status')->default(true);$t->softDeletes();});
    Schema::create('hrm_staff_campuses',function(Blueprint $t){$t->integer('staff_id');$t->integer('campus_id');$t->boolean('status')->default(true);$t->boolean('is_primary')->default(false);$t->timestamp('assigned_at')->nullable();$t->timestamps();});
    Schema::table('hrm_staff',function(Blueprint $t){$t->string('phone')->nullable();$t->string('email')->nullable();$t->string('work_email')->nullable();});
    DB::table('access_departments')->insert([
        ['id'=>1,'code'=>'GEP','name'=>'General English Program','parent_id'=>null],
        ['id'=>2,'code'=>'TEACHERS','name'=>'Teaching','parent_id'=>1],
        ['id'=>3,'code'=>'WIS','name'=>'WIS','parent_id'=>null],
    ]);
    DB::table('access_positions')->insert(['id'=>1,'name'=>'English Teacher','department_id'=>2]);
    DB::table('tb_school_info')->insert([['id'=>1,'campus_name_en'=>'BCH'],['id'=>2,'campus_name_en'=>'STD']]);
    foreach([
        [1,'ALICE','Female',2,1,'active',true],
        [2,'BOB','M',1,2,'active',true],
        [3,'FORMER','Male',1,1,'resigned',true],
        [4,'WIS ONLY','Female',3,1,'active',true],
        [5,'DISABLED','Male',1,1,'active',false],
        [6,'DELETED','Male',1,1,'active',true],
        [7,'POSITION DEPARTMENT','Male',null,1,'active',true],
    ] as [$id,$name,$gender,$department,$campus,$employment,$status]){
        DB::table('hrm_staff')->insert(['id'=>$id,'staff_code'=>'S00'.$id,'name_en'=>$name,'name_kh'=>'គ្រូបង្រៀន','gender'=>$gender,'department_id'=>$department,'position_id'=>1,'primary_campus_id'=>$campus,'employment_status'=>$employment,'status'=>$status,'photo_path'=>$id===1?'staff/alice.webp':null,'deleted_at'=>$id===6?'2026-01-01 00:00:00':null]);
    }
    DB::table('hrm_staff_campuses')->insert([['staff_id'=>1,'campus_id'=>1,'status'=>true],['staff_id'=>1,'campus_id'=>2,'status'=>true],['staff_id'=>2,'campus_id'=>1,'status'=>false]]);
});

it('counts active GEP staff once and includes the requested profile details',function(){
    $data=app(GepDashboardStaff::class)->data([1,2]);
    expect($data['staffMetrics'])->toBe(['total'=>3,'male'=>2,'female'=>1])
        ->and($data['staffRows']->pluck('name_en')->all())->toBe(['POSITION DEPARTMENT','ALICE','BOB'])
        ->and($data['staffRows']->firstWhere('staff_code','S001'))->toMatchArray(['staff_code'=>'S001','name_kh'=>'គ្រូបង្រៀន','position'=>'English Teacher','department'=>'Teaching','campus'=>'BCH, STD']);
    $html=view('gep._dashboard-staff',$data+['campusLabel'=>'All permitted campuses'])->render();
    expect($html)->toContain('GEP Staff List','staff/alice.webp','S001','គ្រូបង្រៀន','No photo','BCH, STD');
    expect($html)->toContain('data-staff-directory-photo=', 'Click to view photo', 'gep-dash-staff-photo-trigger');
    if(getenv('GEP_STAFF_QA')){
        $html.=view('staff-management._photo-viewer')->render();
        $manifest=json_decode(file_get_contents(public_path('build/manifest.json')),true);
        $css=asset('build/'.$manifest['resources/css/pages/gep-dashboard.css']['file']);
        file_put_contents(storage_path('app/private/gep-staff-qa.html'),'<!doctype html><html><head><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="stylesheet" href="'.$css.'"><style>*{box-sizing:border-box}body{margin:0;padding:24px;background:var(--tblr-body-bg,#f2f5fa);color:var(--tblr-body-color,#182b47);font-family:Arial,sans-serif}.table{border-collapse:collapse}.table td{border-bottom:1px solid var(--tblr-border-color,#e4e9f1)}.visually-hidden{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0,0,0,0)}[data-bs-theme=dark]{--tblr-body-bg:#151f2c;--tblr-bg-surface:#1e293b;--tblr-bg-surface-secondary:#25344a;--tblr-border-color:#36465a;--tblr-body-color:#e4eaf3;--tblr-secondary-color:#aab8cc}</style></head><body><main class="gep-dashboard">'.$html.'</main></body></html>');
    }
});

it('limits staff and campus labels to the permitted or selected campuses',function(){
    $data=app(GepDashboardStaff::class)->data([1]);
    expect($data['staffMetrics'])->toBe(['total'=>2,'male'=>1,'female'=>1])
        ->and($data['staffRows']->pluck('name_en')->all())->toBe(['ALICE','POSITION DEPARTMENT'])
        ->and($data['staffRows']->pluck('campus')->unique()->all())->toBe(['BCH']);
    $std=app(GepDashboardStaff::class)->data([2]);
    expect($std['staffMetrics']['total'])->toBe(2)->and($std['staffRows']->pluck('campus')->unique()->all())->toBe(['STD']);
});

it('renders a zero count and empty state when no permitted GEP staff exist',function(){
    $data=app(GepDashboardStaff::class)->data([]);
    expect($data['staffMetrics'])->toBe(['total'=>0,'male'=>0,'female'=>0])->and($data['staffRows'])->toBeEmpty();
    expect(view('gep._dashboard-staff',$data+['campusLabel'=>'BCH'])->render())->toContain('No GEP staff for this campus selection.');
});

it('prefers the linked user profile photo and falls back to the staff photo or placeholder',function(){
    DB::table('users')->insert([
        ['id'=>1,'staff_profile_id'=>1,'photo_path'=>'users/alice.webp'],
        ['id'=>2,'staff_profile_id'=>2,'photo_path'=>null],
        ['id'=>3,'staff_profile_id'=>7,'photo_path'=>'users/teacher.webp'],
    ]);
    DB::table('hrm_staff')->where('id',2)->update(['photo_path'=>'staff/bob.webp']);
    $rows=app(GepDashboardStaff::class)->data([1,2])['staffRows']->keyBy('staff_code');
    expect($rows['S001']['photo_url'])->toBe(asset('storage/users/alice.webp'))
        ->and($rows['S002']['photo_url'])->toBe(asset('storage/staff/bob.webp'))
        ->and($rows['S007']['photo_url'])->toBe(asset('storage/users/teacher.webp'));
    DB::table('users')->where('id',3)->update(['photo_path'=>'']);
    $rows=app(GepDashboardStaff::class)->data([1,2])['staffRows']->keyBy('staff_code');
    expect($rows['S007']['photo_url'])->toBeNull();
});

it('orders by campus then English name ascending',function(){
    DB::table('hrm_staff_campuses')->where('staff_id',1)->where('campus_id',2)->delete();
    DB::table('hrm_staff')->where('id',1)->update(['name_en'=>'ZOE']);
    DB::table('hrm_staff')->where('id',2)->update(['name_en'=>'AARON']);
    DB::table('hrm_staff')->where('id',7)->update(['name_en'=>'alice']);
    $rows=app(GepDashboardStaff::class)->data([1,2])['staffRows'];
    expect($rows->pluck('name_en')->all())->toBe(['alice','ZOE','AARON'])
        ->and($rows->pluck('campus')->all())->toBe(['BCH','BCH','STD'])
        ->and($rows->keys()->all())->toBe([0,1,2]);
});

it('shows staff phone and preferred work email with contact icons and links',function(){
    DB::table('hrm_staff')->where('id',1)->update(['phone'=>'012345678','email'=>'personal@example.com','work_email'=>'alice@school.edu']);
    DB::table('hrm_staff')->where('id',2)->update(['email'=>'bob@example.com']);
    $data=app(GepDashboardStaff::class)->data([1,2]);$rows=$data['staffRows']->keyBy('staff_code');
    expect($rows['S001']['phone'])->toBe('012345678')->and($rows['S001']['email'])->toBe('alice@school.edu')
        ->and($rows['S002']['email'])->toBe('bob@example.com')->and($rows['S007']['phone'])->toBeNull();
    expect(view('gep._dashboard-staff',$data+['campusLabel'=>'All permitted campuses'])->render())
        ->toContain('Contact Number','ti ti-phone','ti ti-mail','tel:012345678','mailto:alice@school.edu','mailto:bob@example.com')
        ->not->toContain('personal@example.com');
});

it('summarizes campus staff and gender without double counting the overall total',function(){
    $data=app(GepDashboardStaff::class)->data([1,2]);
    expect($data['staffCampusRows']->all())->toBe([
        ['campus'=>'BCH','total'=>2,'male'=>1,'female'=>1],
        ['campus'=>'STD','total'=>2,'male'=>1,'female'=>1],
    ])->and($data['staffMetrics'])->toBe(['total'=>3,'male'=>2,'female'=>1]);
    $html=view('gep._dashboard-staff',$data+['campusLabel'=>'All permitted campuses'])->render();
    expect($html)->toContain('Staff by Campus','gep-dash-staff-gender-badge','the total counts each person once');
    $filtered=app(GepDashboardStaff::class)->data([1]);
    expect($filtered['staffCampusRows']->all())->toBe([['campus'=>'BCH','total'=>2,'male'=>1,'female'=>1]]);
});
