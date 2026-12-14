<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

beforeEach(function () {
    Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('email'); });
    Schema::create('tb_student', function (Blueprint $t) { $t->id(); $t->string('student_id'); $t->string('full_name_en'); });
    Schema::create('tb_academic_year', function (Blueprint $t) { $t->id(); $t->string('academic_year'); });
    Schema::create('tb_school_info', function (Blueprint $t) { $t->id(); $t->string('campus_name_en'); });
    Schema::create('tb_grade', function (Blueprint $t) { $t->id(); $t->string('grade'); $t->string('grade_short_name'); $t->boolean('status')->default(false); $t->softDeletes(); });
    Schema::create('tb_class', function (Blueprint $t) { $t->id(); $t->string('class_name'); $t->integer('grade_id')->nullable(); $t->integer('academic_year_id')->nullable(); $t->integer('session_id')->nullable(); $t->softDeletes(); });
    Schema::create('tb_student_enrollment', function (Blueprint $t) {
        $t->id(); foreach (['student_id','campus_id','academic_year_id','grade_id','class_id'] as $key) $t->integer($key);
        foreach (['academic_track_id','group_id','session_id'] as $key) $t->integer($key)->nullable();
        $t->string('enrollment_status'); $t->string('student_type'); $t->date('enrolled_on'); $t->date('ended_on')->nullable(); $t->text('notes')->nullable(); $t->timestamps();
    });
    Schema::create('tb_student_enrollment_history', function (Blueprint $t) {
        $t->id(); foreach (['enrollment_id','student_id','campus_id','academic_year_id','grade_id','class_id','changed_by'] as $key) $t->integer($key);
        $t->integer('academic_track_id')->nullable(); $t->integer('session_id')->nullable(); $t->string('enrollment_status'); $t->string('student_type');
        $t->string('action_type'); $t->date('effective_on')->nullable(); $t->string('reason'); $t->text('notes'); $t->timestamps();
    });
    DB::table('users')->insert(['id'=>7,'email'=>'staff@example.test']);
    DB::table('tb_student')->insert(['id'=>63646,'student_id'=>'2423321','full_name_en'=>'LENG SIVHENG']);
    DB::table('tb_academic_year')->insert(['id'=>8,'academic_year'=>'2019-2020']);
    DB::table('tb_school_info')->insert(['id'=>6,'campus_name_en'=>'DNG']);
    DB::table('tb_grade')->insert([['id'=>2,'grade'=>'Grade 2','grade_short_name'=>'2'],['id'=>3,'grade'=>'Kindergarten 1','grade_short_name'=>'K1']]);
    DB::table('tb_class')->insert([['id'=>1,'class_name'=>'B'],['id'=>2,'class_name'=>'E']]);
    DB::table('tb_student_enrollment')->insert(['id'=>48837,'student_id'=>63646,'campus_id'=>6,'academic_year_id'=>8,'grade_id'=>2,'class_id'=>1,'session_id'=>3,
        'enrollment_status'=>'completed','student_type'=>'old','enrolled_on'=>'2019-09-01','ended_on'=>'2020-06-30','notes'=>'Original notes']);
    DB::table('tb_student_enrollment')->insert(['id'=>108358,'student_id'=>63646,'campus_id'=>6,'academic_year_id'=>1,'grade_id'=>2,'class_id'=>1,
        'enrollment_status'=>'active','student_type'=>'old','enrolled_on'=>'2026-07-27']);
});

it('previews without changing the historical or current enrollment', function () {
    $before=DB::table('tb_student_enrollment')->get()->all();
    $this->artisan('students:correct-2423321-grade')->expectsOutputToContain('Preview only. No data changed.')->assertSuccessful();
    expect(DB::table('tb_student_enrollment')->get()->all())->toEqual($before)->and(DB::table('tb_student_enrollment_history')->count())->toBe(0);
});

it('accepts the K1 trailing separator used by kindergarten grade abbreviations', function () {
    DB::table('tb_grade')->where('id',3)->update(['grade_short_name'=>'K1-']);
    $this->artisan('students:correct-2423321-grade')->expectsOutputToContain('Preview only. No data changed.')->assertSuccessful();
    $this->artisan('students:correct-2423321-grade --apply --by=staff@example.test')->assertSuccessful();
    expect(DB::table('tb_student_enrollment')->find(48837)->grade_id)->toBe(3)
        ->and(DB::table('tb_student_enrollment')->find(48837)->class_id)->toBe(2);
});

it('refuses multiple K1 grades even when their abbreviations use different separators', function () {
    DB::table('tb_grade')->insert(['id'=>4,'grade'=>'Kindergarten 1 duplicate','grade_short_name'=>'K1-']);
    $this->artisan('students:correct-2423321-grade --apply --by=staff@example.test')->expectsOutputToContain('Expected exactly one K1 grade; found 2')->assertFailed();
    expect(DB::table('tb_student_enrollment')->find(48837)->grade_id)->toBe(2)
        ->and(DB::table('tb_student_enrollment_history')->count())->toBe(0);
});

it('corrects only the reviewed grade and class with full original history and no duplicate correction on rerun', function () {
    $before=(array)DB::table('tb_student_enrollment')->find(48837);
    $current=(array)DB::table('tb_student_enrollment')->find(108358);
    $this->artisan('students:correct-2423321-grade --apply --by=staff@example.test')->assertSuccessful();
    $after=(array)DB::table('tb_student_enrollment')->find(48837);
    expect($after['grade_id'])->toBe(3)->and($after['class_id'])->toBe(2)
        ->and(array_diff_key($after,array_flip(['grade_id','class_id','updated_at'])))->toBe(array_diff_key($before,array_flip(['grade_id','class_id','updated_at'])))
        ->and((array)DB::table('tb_student_enrollment')->find(108358))->toBe($current);
    $history=DB::table('tb_student_enrollment_history')->orderBy('id')->get();
    expect($history)->toHaveCount(2)->and($history[0]->grade_id)->toBe(2)->and($history[0]->class_id)->toBe(1)
        ->and(json_decode($history[0]->notes,true)['original_enrollment'])->toBe($before)
        ->and($history[1]->grade_id)->toBe(3)->and($history[1]->changed_by)->toBe(7);
    $this->artisan('students:correct-2423321-grade --apply --by=staff@example.test')->expectsOutputToContain('Already corrected')->assertSuccessful();
    expect(DB::table('tb_student_enrollment_history')->count())->toBe(2);
});

it('refuses ambiguous target classes and stale original assignments', function () {
    DB::table('tb_class')->insert(['id'=>3,'class_name'=>'E']);
    $this->artisan('students:correct-2423321-grade --apply --by=staff@example.test')->assertFailed();
    DB::table('tb_class')->where('id',3)->delete();
    DB::table('tb_class')->where('id',1)->update(['class_name'=>'C']);
    $this->artisan('students:correct-2423321-grade --apply --by=staff@example.test')->assertFailed();
    expect(DB::table('tb_student_enrollment')->find(48837)->grade_id)->toBe(2)->and(DB::table('tb_student_enrollment_history')->count())->toBe(0);
});

it('requires a valid responsible user and refuses grade-specific group links', function () {
    $this->artisan('students:correct-2423321-grade --apply --by=unknown@example.test')->assertFailed();
    DB::table('tb_student_enrollment')->where('id',48837)->update(['group_id'=>9]);
    $this->artisan('students:correct-2423321-grade --apply --by=staff@example.test')->assertFailed();
    expect(DB::table('tb_student_enrollment_history')->count())->toBe(0);
});

it('rolls back the enrollment and original history if the correction history cannot be saved', function () {
    DB::unprepared("CREATE TRIGGER fail_correction BEFORE INSERT ON tb_student_enrollment_history WHEN NEW.action_type = 'historical_correction' BEGIN SELECT RAISE(ABORT, 'test audit failure'); END");
    $this->artisan('students:correct-2423321-grade --apply --by=staff@example.test')->assertFailed();
    expect(DB::table('tb_student_enrollment')->find(48837)->grade_id)->toBe(2)
        ->and(DB::table('tb_student_enrollment')->find(48837)->class_id)->toBe(1)
        ->and(DB::table('tb_student_enrollment_history')->count())->toBe(0);
});
