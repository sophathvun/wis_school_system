<?php
use Illuminate\Support\Facades\{DB,Schema,Storage};
use Illuminate\Database\Schema\Blueprint;
use App\Services\MergeStudent2219259;

beforeEach(function(){
    Storage::fake('local');
    Schema::create('tb_student',function(Blueprint $t){$t->id();$t->string('student_id')->unique();$t->string('full_name_en');$t->date('date_of_birth');});
    Schema::create('tb_student_enrollment',function(Blueprint $t){$t->id();$t->foreignId('student_id')->constrained('tb_student');$t->integer('academic_year_id');});
    Schema::create('tb_family_student',function(Blueprint $t){$t->foreignId('student_id')->constrained('tb_student');$t->integer('family_id');$t->primary(['student_id','family_id']);});
    Schema::create('tb_g9_exam_candidate',function(Blueprint $t){$t->id();$t->integer('academic_year_id');$t->string('student_code');$t->json('data');$t->integer('version')->default(1);$t->integer('updated_by')->nullable();$t->timestamps();$t->unique(['academic_year_id','student_code']);});
    Schema::create('tb_g9_exam_event',function(Blueprint $t){$t->id();$t->integer('candidate_id');$t->integer('user_id');$t->string('action');$t->json('details');$t->timestamps();});
    DB::table('tb_student')->insert([['id'=>61354,'student_id'=>'2219259','full_name_en'=>'SOEUNG ANLONG','date_of_birth'=>'2008-05-23'],['id'=>65058,'student_id'=>'2524513','full_name_en'=>'SEOUNG Anlong','date_of_birth'=>'2008-09-01']]);
    DB::table('tb_student_enrollment')->insert([['id'=>73496,'student_id'=>61354,'academic_year_id'=>5],['id'=>81400,'student_id'=>61354,'academic_year_id'=>4],['id'=>99908,'student_id'=>65058,'academic_year_id'=>2],['id'=>111175,'student_id'=>65058,'academic_year_id'=>1]]);
    DB::table('tb_family_student')->insert([['student_id'=>61354,'family_id'=>25988],['student_id'=>65058,'family_id'=>25891]]);
    DB::table('tb_g9_exam_candidate')->insert(['id'=>1,'academic_year_id'=>5,'student_code'=>'2219259','data'=>json_encode(['sis_student_id'=>61354,'date_of_birth'=>'2008-05-23'])]);
});

it('previews without writes and merges atomically while preserving history and recovery information',function(){
    $service=app(MergeStudent2219259::class);$preview=$service->run();
    expect($preview['rows'])->toHaveCount(3)->and(DB::table('tb_student')->count())->toBe(2)->and(Storage::disk('local')->allFiles())->toBeEmpty();
    $result=$service->run(true,7);
    expect(DB::table('tb_student')->count())->toBe(1)->and(DB::table('tb_student')->value('date_of_birth'))->toBe('2008-09-01');
    expect(DB::table('tb_student_enrollment')->where('student_id',65058)->count())->toBe(4)->and(DB::table('tb_family_student')->where('student_id',65058)->count())->toBe(2);
    $candidate=DB::table('tb_g9_exam_candidate')->first();$data=json_decode($candidate->data,true);
    expect($candidate->student_code)->toBe('2524513')->and($candidate->version)->toBe(2)->and($data['sis_student_id'])->toBe(65058)->and($data['date_of_birth'])->toBe('2008-05-23')->and(DB::table('tb_g9_exam_event')->count())->toBe(1);
    Storage::disk('local')->assertExists($result['backup']);$backup=json_decode(Storage::disk('local')->get($result['backup']),true);
    expect($backup['source_profile']['student_id'])->toBe('2219259')->and($backup['before']['tb_student_enrollment.student_id'])->toHaveCount(2);
    expect($service->run(true,7)['already_done'])->toBeTrue();
});
it('refuses conflicting family links without changing any records',function(){
    DB::table('tb_family_student')->insert(['student_id'=>65058,'family_id'=>25988]);
    expect(fn()=>app(MergeStudent2219259::class)->run(true,7))->toThrow(RuntimeException::class,'Conflicting unique');
    expect(DB::table('tb_student')->count())->toBe(2)->and(DB::table('tb_student_enrollment')->where('student_id',61354)->count())->toBe(2)->and(Storage::disk('local')->allFiles())->toBeEmpty();
});
it('refuses unknown live references and embedded identities',function(){
    Schema::create('unexpected',function(Blueprint $t){$t->id();$t->string('student_code');});DB::table('unexpected')->insert(['student_code'=>'2219259']);
    expect(fn()=>app(MergeStudent2219259::class)->run(true,7))->toThrow(RuntimeException::class,'Unreviewed student reference');
    Schema::drop('unexpected');Schema::create('embedded',function(Blueprint $t){$t->id();$t->json('information');});DB::table('embedded')->insert(['information'=>'{"student_code":"2219259"}']);
    expect(fn()=>app(MergeStudent2219259::class)->run(true,7))->toThrow(RuntimeException::class,'Embedded student identity');
    expect(DB::table('tb_student')->count())->toBe(2);
});
it('rolls back all changes if recording the G9 audit event fails',function(){
    Schema::drop('tb_g9_exam_event');
    expect(fn()=>app(MergeStudent2219259::class)->run(true,7))->toThrow(\Illuminate\Database\QueryException::class);
    expect(DB::table('tb_student')->count())->toBe(2)->and(DB::table('tb_student_enrollment')->where('student_id',61354)->count())->toBe(2)->and(DB::table('tb_g9_exam_candidate')->value('student_code'))->toBe('2219259');
});
it('rejects unexpected birth dates and overlapping enrollment years',function(){
    DB::table('tb_student')->where('id',65058)->update(['date_of_birth'=>'2008-09-02']);
    expect(fn()=>app(MergeStudent2219259::class)->run())->toThrow(RuntimeException::class,'Birth dates differ');
    DB::table('tb_student')->where('id',65058)->update(['date_of_birth'=>'2008-09-01']);DB::table('tb_student_enrollment')->where('id',99908)->update(['academic_year_id'=>5]);
    expect(fn()=>app(MergeStudent2219259::class)->run())->toThrow(RuntimeException::class,'Overlapping academic years');
});

it('touches only the current database and preserves unrelated students',function(){
    DB::statement("ATTACH DATABASE ':memory:' AS archived");DB::statement('CREATE TABLE archived.student_copies (student_code TEXT)');DB::statement("INSERT INTO archived.student_copies VALUES ('2219259')");
    DB::table('tb_student')->insert(['id'=>99999,'student_id'=>'UNRELATED','full_name_en'=>'OTHER STUDENT','date_of_birth'=>'2010-01-01']);
    app(MergeStudent2219259::class)->run(true,7);
    expect(DB::table('archived.student_copies')->value('student_code'))->toBe('2219259')->and(DB::table('tb_student')->where('id',99999)->value('student_id'))->toBe('UNRELATED');
});
