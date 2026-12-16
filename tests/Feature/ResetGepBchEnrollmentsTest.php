<?php

use App\Services\ResetGepBchEnrollments;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema,Storage};

beforeEach(function(){
    Storage::fake('local');
    Schema::create('tb_school_info',function(Blueprint $t){$t->id();$t->string('campus_name_en');});
    Schema::create('tb_gep_student',function(Blueprint $t){$t->id();$t->string('student_identifier');});
    Schema::create('tb_gep_academic_year',function(Blueprint $t){$t->id();$t->string('academic_year');});
    Schema::create('tb_gep_term',function(Blueprint $t){$t->id();$t->string('term_name');});
    Schema::create('tb_gep_term_assignment',function(Blueprint $t){$t->id();$t->integer('academic_year_id');$t->integer('term_id');});
    Schema::create('tb_gep_enrollment',function(Blueprint $t){$t->id();$t->integer('gep_student_id');$t->integer('term_assignment_id');$t->integer('campus_id');$t->string('enrollment_status');$t->string('payment_status')->nullable();$t->integer('active_slot')->nullable();$t->integer('updated_by')->nullable();$t->timestamps();$t->softDeletes();$t->unique(['gep_student_id','term_assignment_id','active_slot']);});
    Schema::create('tb_gep_enrollment_history',function(Blueprint $t){$t->id();$t->foreignId('enrollment_id')->constrained('tb_gep_enrollment');$t->string('action');$t->json('before_values')->nullable();$t->json('after_values')->nullable();$t->integer('changed_by')->nullable();$t->timestamps();});
    DB::table('tb_school_info')->insert([['id'=>5,'campus_name_en'=>'BCH'],['id'=>1,'campus_name_en'=>'STD']]);
    DB::table('tb_gep_student')->insert([['id'=>1,'student_identifier'=>'GEP001'],['id'=>2,'student_identifier'=>'GEP002']]);
    DB::table('tb_gep_academic_year')->insert(['id'=>1,'academic_year'=>'2026']);
    DB::table('tb_gep_term')->insert([['id'=>1,'term_name'=>'Term 1'],['id'=>2,'term_name'=>'Term 2']]);
    DB::table('tb_gep_term_assignment')->insert([['id'=>6,'academic_year_id'=>1,'term_id'=>1],['id'=>7,'academic_year_id'=>1,'term_id'=>2]]);
    DB::table('tb_gep_enrollment')->insert([
        ['id'=>1,'gep_student_id'=>1,'term_assignment_id'=>6,'campus_id'=>5,'enrollment_status'=>'completed','payment_status'=>null,'active_slot'=>1,'deleted_at'=>null],
        ['id'=>2,'gep_student_id'=>1,'term_assignment_id'=>7,'campus_id'=>5,'enrollment_status'=>'active','payment_status'=>'unpaid','active_slot'=>1,'deleted_at'=>null],
        ['id'=>3,'gep_student_id'=>2,'term_assignment_id'=>6,'campus_id'=>1,'enrollment_status'=>'active','payment_status'=>'paid','active_slot'=>1,'deleted_at'=>null],
        ['id'=>4,'gep_student_id'=>1,'term_assignment_id'=>6,'campus_id'=>5,'enrollment_status'=>'withdrawn','payment_status'=>null,'active_slot'=>null,'deleted_at'=>'2026-01-01 00:00:00'],
    ]);
    DB::table('tb_gep_enrollment_history')->insert(['enrollment_id'=>1,'action'=>'imported','before_values'=>null,'after_values'=>'{"original":true}']);
});

it('previews all BCH terms without writes then archives only BCH and allows clean reimport',function(){
    $service=app(ResetGepBchEnrollments::class);$preview=$service->run();
    expect($preview['count'])->toBe(2)->and($preview['terms'])->toHaveCount(2)->and($preview['blockers'])->toBe([])
        ->and(DB::table('tb_gep_enrollment')->whereNull('deleted_at')->count())->toBe(3)->and(Storage::disk('local')->allFiles())->toBe([]);
    $result=$service->run(true,9,2);
    expect(DB::table('tb_gep_enrollment')->count())->toBe(4)
        ->and(DB::table('tb_gep_enrollment')->where('campus_id',5)->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('tb_gep_enrollment')->where('id',1)->value('active_slot'))->toBeNull()
        ->and(DB::table('tb_gep_enrollment')->where('id',3)->value('deleted_at'))->toBeNull()
        ->and(DB::table('tb_gep_enrollment')->where('id',4)->value('deleted_at'))->toBe('2026-01-01 00:00:00')
        ->and(DB::table('tb_gep_student')->count())->toBe(2)
        ->and(DB::table('tb_gep_enrollment_history')->count())->toBe(3)
        ->and(DB::table('tb_gep_enrollment_history')->where('action','imported')->value('after_values'))->toBe('{"original":true}');
    Storage::disk('local')->assertExists($result['backup']);
    $backup=json_decode(Storage::disk('local')->get($result['backup']),true);
    expect($backup['before'])->toHaveCount(2)->and($backup['actor_id'])->toBe(9);
    expect(\App\Models\GepEnrollment::where('gep_student_id',1)->where('term_assignment_id',6)->first())->toBeNull();
    DB::table('tb_gep_enrollment')->insert(['gep_student_id'=>1,'term_assignment_id'=>6,'campus_id'=>5,'enrollment_status'=>'active','active_slot'=>1]);
    expect(DB::table('tb_gep_enrollment')->where('campus_id',5)->whereNull('deleted_at')->count())->toBe(1);
});

it('blocks reset if enrollments have attendance graduation or other dependencies',function(string $table){
    Schema::create($table,function(Blueprint $t){$t->id();$t->foreignId('enrollment_id')->constrained('tb_gep_enrollment');});
    DB::table($table)->insert(['enrollment_id'=>1]);
    expect(app(ResetGepBchEnrollments::class)->run()['blockers'])->not->toBeEmpty();
    expect(fn()=>app(ResetGepBchEnrollments::class)->run(true,9,2))->toThrow(RuntimeException::class,'Reset blocked');
    expect(DB::table('tb_gep_enrollment')->where('campus_id',5)->whereNull('deleted_at')->count())->toBe(2)->and(Storage::disk('local')->allFiles())->toBe([]);
})->with(['tb_gep_attendance','tb_gep_graduation','unknown_dependency']);

it('blocks paid enrollments count changes and missing actors',function(){
    $service=app(ResetGepBchEnrollments::class);
    expect(fn()=>$service->run(true,null,2))->toThrow(RuntimeException::class,'responsible staff')
        ->and(fn()=>$service->run(true,9,3))->toThrow(RuntimeException::class,'count differs');
    DB::table('tb_gep_enrollment')->where('id',1)->update(['payment_status'=>'paid']);
    expect(fn()=>$service->run(true,9,2))->toThrow(RuntimeException::class,'payment status');
    expect(DB::table('tb_gep_enrollment')->where('id',1)->value('deleted_at'))->toBeNull();
});

it('blocks a cross campus same term conflict that could affect reimport',function(){
    DB::table('tb_gep_enrollment')->insert(['gep_student_id'=>1,'term_assignment_id'=>6,'campus_id'=>1,'enrollment_status'=>'withdrawn','active_slot'=>null]);
    expect(fn()=>app(ResetGepBchEnrollments::class)->run(true,9,2))->toThrow(RuntimeException::class,'another campus');
});

it('rolls back the reset if history recording fails',function(){
    DB::statement("CREATE TRIGGER reject_reset_history BEFORE INSERT ON tb_gep_enrollment_history WHEN NEW.action = 'campus_reset' BEGIN SELECT RAISE(ABORT, 'test rollback'); END");
    expect(fn()=>app(ResetGepBchEnrollments::class)->run(true,9,2))->toThrow(\Illuminate\Database\QueryException::class);
    expect(DB::table('tb_gep_enrollment')->where('campus_id',5)->whereNull('deleted_at')->count())->toBe(2)
        ->and(DB::table('tb_gep_enrollment_history')->count())->toBe(1);
});

it('explicitly clears paid BCH enrollments and attendance with a recovery snapshot',function(){
    Schema::create('tb_gep_attendance',function(Blueprint $t){$t->id();$t->foreignId('enrollment_id')->constrained('tb_gep_enrollment');$t->string('status');});
    DB::table('tb_gep_attendance')->insert([['id'=>1,'enrollment_id'=>1,'status'=>'P'],['id'=>2,'enrollment_id'=>3,'status'=>'A']]);
    DB::table('tb_gep_enrollment')->where('id',1)->update(['payment_status'=>'paid']);
    $service=app(ResetGepBchEnrollments::class);
    $preview=$service->run(false,null,null,true);
    expect($preview['blockers'])->toBe([])->and(DB::table('tb_gep_attendance')->count())->toBe(2)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
    expect(fn()=>$service->run(true,9,3,true))->toThrow(RuntimeException::class,'count differs');
    $result=$service->run(true,9,2,true);
    $backup=json_decode(Storage::disk('local')->get($result['backup']),true);
    expect($backup['attendance_before'])->toBe([['id'=>1,'enrollment_id'=>1,'status'=>'P']])
        ->and($backup['before'][0]['payment_status'])->toBe('paid')
        ->and($backup['clear_paid_attendance'])->toBeTrue()
        ->and(DB::table('tb_gep_attendance')->pluck('id')->all())->toBe([2])
        ->and(DB::table('tb_gep_enrollment')->where('campus_id',5)->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('tb_gep_enrollment')->where('id',3)->value('deleted_at'))->toBeNull()
        ->and(DB::table('tb_gep_enrollment')->where('id',3)->value('payment_status'))->toBe('paid')
        ->and(DB::table('tb_gep_student')->count())->toBe(2);
});

it('rolls back attendance removal when enrollment archiving fails',function(){
    Schema::create('tb_gep_attendance',function(Blueprint $t){$t->id();$t->foreignId('enrollment_id')->constrained('tb_gep_enrollment');});
    DB::table('tb_gep_attendance')->insert(['id'=>1,'enrollment_id'=>1]);
    DB::statement("CREATE TRIGGER reject_reset_history BEFORE INSERT ON tb_gep_enrollment_history WHEN NEW.action = 'campus_reset' BEGIN SELECT RAISE(ABORT, 'test rollback'); END");
    expect(fn()=>app(ResetGepBchEnrollments::class)->run(true,9,2,true))->toThrow(\Illuminate\Database\QueryException::class);
    expect(DB::table('tb_gep_attendance')->count())->toBe(1)
        ->and(DB::table('tb_gep_enrollment')->where('campus_id',5)->whereNull('deleted_at')->count())->toBe(2);
});

it('does not bypass unknown dependencies with the paid attendance option',function(){
    Schema::create('unknown_dependency',function(Blueprint $t){$t->id();$t->foreignId('enrollment_id')->constrained('tb_gep_enrollment');});
    DB::table('unknown_dependency')->insert(['enrollment_id'=>1]);
    expect(fn()=>app(ResetGepBchEnrollments::class)->run(true,9,2,true))->toThrow(RuntimeException::class,'Reset blocked');
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('blocks attendance deletion when another table references it',function(){
    Schema::create('tb_gep_attendance',function(Blueprint $t){$t->id();$t->foreignId('enrollment_id')->constrained('tb_gep_enrollment');});
    Schema::create('attendance_dependency',function(Blueprint $t){$t->id();$t->foreignId('attendance_id')->constrained('tb_gep_attendance')->cascadeOnDelete();});
    DB::table('tb_gep_attendance')->insert(['id'=>1,'enrollment_id'=>1]);
    DB::table('attendance_dependency')->insert(['attendance_id'=>1]);
    expect(fn()=>app(ResetGepBchEnrollments::class)->run(true,9,2,true))->toThrow(RuntimeException::class,'linked attendance records require review');
    expect(DB::table('tb_gep_attendance')->count())->toBe(1)->and(DB::table('attendance_dependency')->count())->toBe(1);
});
