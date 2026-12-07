<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

beforeEach(function(){
    Schema::create('tb_student',function(Blueprint $t){$t->id();$t->string('student_id');$t->softDeletes();});
    Schema::create('tb_academic_year',function(Blueprint $t){$t->id();$t->string('academic_year');$t->softDeletes();});
    Schema::create('tb_school_info',function(Blueprint $t){$t->id();$t->string('campus_name_en');$t->softDeletes();});
    Schema::create('tb_grade',function(Blueprint $t){$t->id();$t->string('grade');$t->softDeletes();});
    Schema::create('tb_class',function(Blueprint $t){$t->id();$t->string('class_name');$t->integer('grade_id')->nullable();$t->integer('academic_year_id')->nullable();$t->softDeletes();});
    Schema::create('users',function(Blueprint $t){$t->id();$t->string('email');});
    Schema::create('tb_student_enrollment',function(Blueprint $t){$t->id();foreach(['student_id','campus_id','academic_year_id','grade_id','class_id','session_id','academic_track_id','group_id'] as $field)$t->integer($field)->nullable();$t->string('enrollment_status');$t->string('student_type');$t->date('enrolled_on');$t->timestamps();});
    Schema::create('tb_student_enrollment_history',function(Blueprint $t){$t->id();foreach(['student_id','enrollment_id','campus_id','academic_year_id','grade_id','class_id','session_id','academic_track_id','changed_by'] as $field)$t->integer($field)->nullable();foreach(['enrollment_status','student_type','action_type','reason','notes'] as $field)$t->text($field)->nullable();$t->date('effective_on')->nullable();$t->timestamps();});
    DB::table('tb_student')->insert(['id'=>1,'student_id'=>'2215259']);
    DB::table('tb_academic_year')->insert([['id'=>1,'academic_year'=>'2022-2023'],['id'=>2,'academic_year'=>'2026-2027']]);
    DB::table('tb_school_info')->insert(['id'=>1,'campus_name_en'=>'BKK']);
    DB::table('tb_grade')->insert([['id'=>1,'grade'=>'Grade 1'],['id'=>10,'grade'=>'Grade 10']]);
    DB::table('tb_class')->insert(['id'=>1,'class_name'=>'A']);
    DB::table('users')->insert(['id'=>1,'email'=>'operator@example.test']);
    $this->row=['student_id'=>1,'campus_id'=>1,'academic_year_id'=>1,'grade_id'=>10,'class_id'=>1,'session_id'=>3,'academic_track_id'=>null,'group_id'=>null,'enrollment_status'=>'completed','student_type'=>'old','enrolled_on'=>'2022-09-01'];
    DB::table('tb_student_enrollment')->insert(['id'=>1,...$this->row]);
    DB::table('tb_student_enrollment')->insert(['id'=>2,...$this->row,'academic_year_id'=>2]);
});

it('previews the exact historical correction without writing',function(){
    $this->artisan('students:correct-2215259-grade')->assertSuccessful();
    expect(DB::table('tb_student_enrollment')->where('id',1)->value('grade_id'))->toBe(10)
        ->and(DB::table('tb_student_enrollment_history')->count())->toBe(0);
});

it('previews and corrects only student 12140192 historical campus with audit and safe reruns',function(){
    DB::table('tb_student')->where('id',1)->update(['student_id'=>'12140192']);
    DB::table('tb_school_info')->where('id',1)->update(['campus_name_en'=>'SUN']);
    DB::table('tb_school_info')->insert(['id'=>2,'campus_name_en'=>'STD']);
    $before=DB::table('tb_student_enrollment')->where('id',1)->first();
    $other=DB::table('tb_student_enrollment')->where('id',2)->first();
    $this->artisan('students:correct-12140192-campus')->assertSuccessful();
    expect(DB::table('tb_student_enrollment')->where('id',1)->first())->toEqual($before);
    $this->artisan('students:correct-12140192-campus',['--apply'=>true,'--by'=>'operator@example.test'])->assertSuccessful();
    $after=DB::table('tb_student_enrollment')->where('id',1)->first();
    expect($after->campus_id)->toBe(2)->and($after->grade_id)->toBe($before->grade_id)->and($after->class_id)->toBe($before->class_id)
        ->and($after->session_id)->toBe($before->session_id)->and($after->enrollment_status)->toBe('completed')
        ->and(DB::table('tb_student_enrollment')->where('id',2)->first())->toEqual($other)
        ->and(DB::table('tb_student_enrollment_history')->orderBy('id')->pluck('campus_id')->all())->toBe([1,2]);
    $this->artisan('students:correct-12140192-campus',['--apply'=>true,'--by'=>'operator@example.test'])->assertSuccessful();
    expect(DB::table('tb_student_enrollment_history')->count())->toBe(2);
});

it('refuses a campus correction when the actor or historical enrollment is ambiguous',function(){
    DB::table('tb_student')->where('id',1)->update(['student_id'=>'12140192']);
    DB::table('tb_school_info')->where('id',1)->update(['campus_name_en'=>'SUN']);
    DB::table('tb_school_info')->insert(['id'=>2,'campus_name_en'=>'STD']);
    $this->artisan('students:correct-12140192-campus',['--apply'=>true])->assertFailed();
    DB::table('tb_student_enrollment')->insert(['id'=>3,...$this->row]);
    $this->artisan('students:correct-12140192-campus',['--apply'=>true,'--by'=>'operator@example.test'])->assertFailed();
    expect(DB::table('tb_student_enrollment')->where('id',1)->value('campus_id'))->toBe(1)
        ->and(DB::table('tb_student_enrollment_history')->count())->toBe(0);
});

it('corrects only the requested historical grade with original and corrected audit snapshots and safe reruns',function(){
    $other=DB::table('tb_student_enrollment')->where('id',2)->first();
    $this->artisan('students:correct-2215259-grade',['--apply'=>true,'--by'=>'operator@example.test'])->assertSuccessful();
    expect(DB::table('tb_student_enrollment')->where('id',1)->value('grade_id'))->toBe(1)
        ->and(DB::table('tb_student_enrollment')->where('id',2)->first())->toEqual($other)
        ->and(DB::table('tb_student_enrollment_history')->orderBy('id')->pluck('grade_id')->all())->toBe([10,1]);
    $this->artisan('students:correct-2215259-grade',['--apply'=>true,'--by'=>'operator@example.test'])->assertSuccessful();
    expect(DB::table('tb_student_enrollment_history')->count())->toBe(2);
});

it('refuses ambiguous enrollments, changed assignments and an unidentified operator without writes',function(){
    $this->artisan('students:correct-2215259-grade',['--apply'=>true])->assertFailed();
    DB::table('tb_student_enrollment')->insert(['id'=>3,...$this->row]);
    $this->artisan('students:correct-2215259-grade',['--apply'=>true,'--by'=>'operator@example.test'])->assertFailed();
    DB::table('tb_student_enrollment')->where('id',3)->delete();
    DB::table('tb_student_enrollment')->where('id',1)->update(['enrollment_status'=>'withdrawn']);
    $this->artisan('students:correct-2215259-grade',['--apply'=>true,'--by'=>'operator@example.test'])->assertFailed();
    expect(DB::table('tb_student_enrollment')->where('id',1)->value('grade_id'))->toBe(10)
        ->and(DB::table('tb_student_enrollment_history')->count())->toBe(0);
});
