<?php

use App\Http\Controllers\StudentWithdrawalController;
use App\Models\StudentEnrollmentHistory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

require_once __DIR__.'/../Fixtures/UserPermissionInheritance.php';
beforeEach(function () {
    createUserPermissionInheritanceFixture();
    DB::table('access_roles')->where('id',1)->update(['code'=>'super-admin']);
    $this->actingAs(App\Models\User::find(1));
    Schema::create('tb_academic_year',function(Blueprint $t){$t->id();$t->string('academic_year');$t->string('lifecycle_status');$t->string('period_type')->default('regular');$t->softDeletes();});
    DB::table('tb_academic_year')->insert([['id'=>1,'academic_year'=>'2026-2027','lifecycle_status'=>'started'],['id'=>2,'academic_year'=>'2025-2026','lifecycle_status'=>'finished']]);
    Schema::create('tb_student_enrollment_history', function (Blueprint $table) {
        $table->id();
        foreach ((new StudentEnrollmentHistory)->getFillable() as $column) $table->string($column)->nullable();
        $table->timestamps();
    });
    DB::table('tb_school_info')->insert([['id'=>1,'campus_name_en'=>'BKK'],['id'=>2,'campus_name_en'=>'STD']]);
    foreach (['pending','principal_approved','approved','rejected','cancelled',null,''] as $index=>$status) {
        DB::table('tb_student_enrollment_history')->insert(['action_type'=>'withdrawal','withdrawal_status'=>$status,
            'academic_year_id'=>1,'campus_id'=>1,'enrollment_status'=>$index===5?'withdrawn':'active','effective_on'=>'2026-11-30']);
    }
    DB::table('tb_student_enrollment_history')->insert(['action_type'=>'withdrawal','withdrawal_status'=>'pending','campus_id'=>2,'academic_year_id'=>1]);
    DB::table('tb_student_enrollment_history')->insert(['action_type'=>'promotion','withdrawal_status'=>'pending','campus_id'=>1]);
});

it('filters withdrawal history by every displayed status including legacy statuses', function () {
    $controller=app(StudentWithdrawalController::class);
    foreach (['pending'=>3,'principal_approved'=>1,'approved'=>2,'rejected'=>1,'cancelled'=>1] as $status=>$count) {
        $result=$controller->fetch(withdrawalTestRequest('/', 'GET', ['withdrawal_status'=>$status]))->getData(true);
        expect($result['total'])->toBe($count);
    }
    expect($controller->fetch(withdrawalTestRequest('/', 'GET'))->getData(true)['total'])->toBe(8);
    $request=withdrawalTestRequest('/', 'GET', ['withdrawal_status'=>'pending','campus_id'=>1,'perPage'=>1,'page'=>2]);
    app()->instance('request',$request);
    $combined=$controller->fetch($request)->getData(true);
    expect($combined['total'])->toBe(2)->and($combined['current_page'])->toBe(2)->and($combined['data'])->toHaveCount(1);
});

it('rejects unsupported withdrawal status values', function () {
    expect(fn()=>app(StudentWithdrawalController::class)->fetch(withdrawalTestRequest('/', 'GET', ['withdrawal_status'=>'unknown'])))
        ->toThrow(ValidationException::class);
});

it('defaults to the active year and limits withdrawal history and approvals to assigned campuses',function(){
    foreach(['view','manage','approve'] as $action){
        $id=DB::table('access_permissions')->insertGetId(['code'=>'student-withdrawals.'.$action,'module'=>'student-withdrawals','action'=>$action,'name'=>$action]);
        DB::table('access_user_permission_overrides')->insert(['user_id'=>1,'permission_id'=>$id,'allowed'=>true]);
    }
    DB::table('access_roles')->where('id',1)->update(['code'=>'campus-officer']);
    DB::table('users')->where('id',1)->update(['is_global'=>false,'active_campus_id'=>1]);
    DB::table('access_user_campuses')->insert(['user_id'=>1,'campus_id'=>1]);
    $this->actingAs(App\Models\User::find(1));
    StudentEnrollmentHistory::create(['action_type'=>'withdrawal','academic_year_id'=>2,'campus_id'=>1,'withdrawal_status'=>'pending']);
    $controller=app(StudentWithdrawalController::class);
    expect($controller->fetch(withdrawalTestRequest('/'))->getData(true)['total'])->toBe(7);
    expect($controller->fetch(withdrawalTestRequest('/','GET',['academic_year_id'=>'']))->getData(true)['total'])->toBe(8);
    expect(App\Support\StudentWithdrawalPermissions::campuses(auth()->user()))->toBe([1]);
    Schema::create('tb_student_enrollment',function(Blueprint $t){$t->id();$t->integer('campus_id');$t->integer('student_id');$t->integer('academic_year_id');$t->integer('academic_track_id')->nullable();$t->boolean('status')->default(true);$t->string('enrollment_status')->default('active');$t->timestamps();});
    DB::table('tb_student_enrollment')->insert([['id'=>1,'campus_id'=>1,'student_id'=>1,'academic_year_id'=>1],['id'=>2,'campus_id'=>2,'student_id'=>2,'academic_year_id'=>1]]);
    $payload=['enrollment_id'=>2,'withdrawal_date'=>'2026-12-31','reason'=>'Transfer','dropout_type'=>'official_leave','requested_by_type'=>'mother','requested_by_name'=>'Parent','requested_by_phone'=>'+855978988987'];
    expect(fn()=>$controller->withdraw(withdrawalTestRequest('/','POST',$payload)))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    StudentEnrollmentHistory::where('campus_id',1)->update(['withdrawal_status'=>'cancelled']);
    $controller->withdraw(withdrawalTestRequest('/','POST',array_replace($payload,['enrollment_id'=>1])));
    expect(StudentEnrollmentHistory::where('enrollment_id',1)->latest('id')->first()->withdrawal_status)->toBe('pending');
    expect(fn()=>$controller->fetch(withdrawalTestRequest('/','GET',['campus_id'=>2])))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    $foreign=StudentEnrollmentHistory::where('campus_id',2)->first();
    foreach(['show','approve','form'] as $method)expect(fn()=>$controller->$method($foreign))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(fn()=>$controller->markPrincipalApproved(withdrawalTestRequest('/','POST',['paper_signed'=>1]),$foreign))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    $own=StudentEnrollmentHistory::where('campus_id',1)->where('withdrawal_status','pending')->first();
    $controller->markPrincipalApproved(withdrawalTestRequest('/','POST',['paper_signed'=>1]),$own);
    expect($own->fresh()->withdrawal_status)->toBe('principal_approved');
    DB::table('access_user_permission_overrides')->where('permission_id',DB::table('access_permissions')->where('code','student-withdrawals.approve')->value('id'))->delete();
    $this->actingAs(App\Models\User::find(1));
    expect(fn()=>$controller->approve($own))->toThrow(Symfony\Component\HttpKernel\Exception\HttpException::class);
    DB::table('users')->where('id',1)->update(['is_global'=>true]);$this->actingAs(App\Models\User::find(1));
    expect(App\Support\StudentWithdrawalPermissions::campuses(auth()->user(),'manage'))->toBe([1,2])
        ->and(App\Support\StudentWithdrawalPermissions::campuses(auth()->user(),'approve'))->toBe([]);
});

function withdrawalTestRequest($url,$method='GET',$data=[]){$r=Request::create($url,$method,$data);$r->setUserResolver(fn()=>auth()->user());return $r;}
