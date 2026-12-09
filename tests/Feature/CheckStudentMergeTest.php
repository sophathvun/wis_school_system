<?php
use Illuminate\Support\Facades\{Schema,DB};
use Illuminate\Database\Schema\Blueprint;

it('audits student keys and stored IDs without modifying records',function(){
    Schema::create('tb_student',function(Blueprint $t){$t->id();$t->string('student_id');$t->string('full_name_en');});
    Schema::create('tb_student_enrollment',function(Blueprint $t){$t->id();$t->foreignId('student_id')->constrained('tb_student');$t->integer('academic_year_id');$t->integer('campus_id');});
    Schema::create('g9_exam_candidates',function(Blueprint $t){$t->id();$t->string('student_code');});
    DB::statement("ATTACH DATABASE ':memory:' AS unrelated");
    DB::statement('CREATE TABLE unrelated.private_students (student_code TEXT)');
    DB::statement("INSERT INTO unrelated.private_students VALUES ('2219259')");
    DB::table('tb_student')->insert([['id'=>1,'student_id'=>'2219259','full_name_en'=>'STUDENT'],['id'=>2,'student_id'=>'2524513','full_name_en'=>'STUDENT']]);
    DB::table('tb_student_enrollment')->insert(['student_id'=>1,'academic_year_id'=>2023,'campus_id'=>1]);
    DB::table('g9_exam_candidates')->insert(['student_code'=>'2219259']);
    $this->artisan('students:check-merge',['old'=>'2219259','correct'=>'2524513'])->expectsOutputToContain('Database scope: main')->doesntExpectOutputToContain('private_students')->expectsOutputToContain('g9_exam_candidates')->expectsOutputToContain('Read only.')->assertSuccessful();
    expect(DB::table('tb_student')->count())->toBe(2)->and(DB::table('tb_student_enrollment')->value('student_id'))->toBe(1)->and(DB::table('g9_exam_candidates')->value('student_code'))->toBe('2219259');
    $this->artisan('students:check-merge',['old'=>'missing','correct'=>'2524513'])->expectsOutputToContain('Expected exactly one')->assertFailed();
});
