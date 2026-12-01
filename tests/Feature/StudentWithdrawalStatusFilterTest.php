<?php

use App\Http\Controllers\StudentWithdrawalController;
use App\Models\StudentEnrollmentHistory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Schema::create('tb_student_enrollment_history', function (Blueprint $table) {
        $table->id();
        foreach ((new StudentEnrollmentHistory)->getFillable() as $column) $table->string($column)->nullable();
        $table->timestamps();
    });
    Schema::create('tb_school_info', function (Blueprint $table) {
        $table->id(); $table->string('campus_name_en'); $table->softDeletes();
    });
    DB::table('tb_school_info')->insert([['id'=>1,'campus_name_en'=>'BKK'],['id'=>2,'campus_name_en'=>'STD']]);
    foreach (['pending','principal_approved','approved','rejected','cancelled',null,''] as $index=>$status) {
        DB::table('tb_student_enrollment_history')->insert(['action_type'=>'withdrawal','withdrawal_status'=>$status,
            'campus_id'=>1,'enrollment_status'=>$index===5?'withdrawn':'active','effective_on'=>'2026-11-30']);
    }
    DB::table('tb_student_enrollment_history')->insert(['action_type'=>'withdrawal','withdrawal_status'=>'pending','campus_id'=>2]);
    DB::table('tb_student_enrollment_history')->insert(['action_type'=>'promotion','withdrawal_status'=>'pending','campus_id'=>1]);
});

it('filters withdrawal history by every displayed status including legacy statuses', function () {
    $controller=app(StudentWithdrawalController::class);
    foreach (['pending'=>3,'principal_approved'=>1,'approved'=>2,'rejected'=>1,'cancelled'=>1] as $status=>$count) {
        $result=$controller->fetch(Request::create('/', 'GET', ['withdrawal_status'=>$status]))->getData(true);
        expect($result['total'])->toBe($count);
    }
    expect($controller->fetch(Request::create('/', 'GET'))->getData(true)['total'])->toBe(8);
    $request=Request::create('/', 'GET', ['withdrawal_status'=>'pending','campus_id'=>1,'perPage'=>1,'page'=>2]);
    app()->instance('request',$request);
    $combined=$controller->fetch($request)->getData(true);
    expect($combined['total'])->toBe(2)->and($combined['current_page'])->toBe(2)->and($combined['data'])->toHaveCount(1);
});

it('rejects unsupported withdrawal status values', function () {
    expect(fn()=>app(StudentWithdrawalController::class)->fetch(Request::create('/', 'GET', ['withdrawal_status'=>'unknown'])))
        ->toThrow(ValidationException::class);
});
