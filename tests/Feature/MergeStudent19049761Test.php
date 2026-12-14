<?php

use App\Services\MergeStudent19049761;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema,Storage};

beforeEach(function(){
    Storage::fake('local');
    Schema::create('tb_student',function(Blueprint $t){$t->id();$t->string('student_id')->unique();$t->string('full_name_en');$t->date('date_of_birth');$t->string('gender');$t->string('photo_path')->nullable();});
    Schema::create('tb_student_enrollment',function(Blueprint $t){$t->id();$t->foreignId('student_id')->constrained('tb_student');$t->integer('academic_year_id');$t->string('enrollment_status');$t->date('enrolled_on')->nullable();$t->unique(['student_id','academic_year_id']);});
    Schema::create('tb_student_enrollment_history',function(Blueprint $t){$t->id();$t->foreignId('student_id')->constrained('tb_student');$t->foreignId('enrollment_id')->constrained('tb_student_enrollment');$t->string('action_type');});
    Schema::create('tb_family_student',function(Blueprint $t){$t->foreignId('student_id')->constrained('tb_student');$t->integer('family_id');$t->primary(['student_id','family_id']);});
    Schema::create('tb_student_document',function(Blueprint $t){$t->id();$t->foreignId('student_id')->constrained('tb_student');$t->string('file_path');});
    Schema::create('tb_student_skipping_grade',function(Blueprint $t){$t->id();$t->foreignId('student_id')->constrained('tb_student');$t->foreignId('enrollment_id')->constrained('tb_student_enrollment');$t->json('student_snapshot');$t->json('approval_snapshot')->nullable();$t->string('status');$t->softDeletes();});
    Schema::create('tb_g9_exam_candidate',function(Blueprint $t){$t->id();$t->integer('academic_year_id');$t->string('student_code');$t->json('data');$t->integer('version')->default(1);$t->integer('updated_by')->nullable();$t->timestamps();$t->unique(['academic_year_id','student_code']);});
    Schema::create('tb_g9_exam_event',function(Blueprint $t){$t->id();$t->integer('candidate_id');$t->integer('user_id');$t->string('action');$t->json('details');$t->timestamps();});
    DB::table('tb_student')->insert([
        ['id'=>58150,'student_id'=>'19049761','full_name_en'=>'LENG SIVHENG','date_of_birth'=>'2015-02-05','gender'=>'Female','photo_path'=>'students/old-photo.jpg'],
        ['id'=>63646,'student_id'=>'2423321','full_name_en'=>'LENG SIVHENG','date_of_birth'=>'2015-02-05','gender'=>'Female','photo_path'=>'students/current-photo.jpg'],
    ]);
    foreach([80188=>4,71953=>5,60893=>6,56046=>7,48837=>8,116406=>19,114371=>20] as $id=>$year)DB::table('tb_student_enrollment')->insert(['id'=>$id,'student_id'=>58150,'academic_year_id'=>$year,'enrollment_status'=>'completed','enrolled_on'=>'2023-06-01']);
    DB::table('tb_student_enrollment')->insert(['id'=>108358,'student_id'=>63646,'academic_year_id'=>1,'enrollment_status'=>'active','enrolled_on'=>'2026-08-24']);
    foreach([99056=>2,90368=>3,120339=>11] as $id=>$year)DB::table('tb_student_enrollment')->insert(['id'=>$id,'student_id'=>63646,'academic_year_id'=>$year,'enrollment_status'=>$year===11?'active':'completed','enrolled_on'=>'2025-06-01']);
    DB::table('tb_student_skipping_grade')->insert(['id'=>1,'student_id'=>58150,'enrollment_id'=>114371,'student_snapshot'=>json_encode(['student_id'=>'19049761','source_grade'=>'Grade 3','historical'=>true,'existing_promotion'=>['target'=>['student_id'=>'58150','id'=>'114371']]]),'approval_snapshot'=>json_encode(['original'=>['student_id'=>58150],'reference_number'=>'ORIGINAL-1']),'status'=>'approved']);
    DB::table('tb_family_student')->insert([['student_id'=>58150,'family_id'=>1],['student_id'=>63646,'family_id'=>2]]);
    DB::table('tb_student_enrollment_history')->insert(['student_id'=>58150,'enrollment_id'=>114371,'action_type'=>'completed']);
    DB::table('tb_student_document')->insert(['student_id'=>58150,'file_path'=>'student-documents/school-record.jpg']);
    DB::table('tb_g9_exam_candidate')->insert(['id'=>1,'academic_year_id'=>20,'student_code'=>'19049761','data'=>json_encode(['sis_student_id'=>58150,'date_of_birth'=>'2015-02-05'])]);
    Storage::disk('local')->put('student-documents/school-record.jpg','Original document');
});

it('previews the reviewed LENG SIVHENG merge without changing records',function(){
    $this->artisan('students:merge-19049761-into-2423321')->expectsOutputToContain('Preview only. No data changed.')->assertSuccessful();
    expect(DB::table('tb_student')->count())->toBe(2)->and(DB::table('tb_student_enrollment')->where('student_id',58150)->count())->toBe(7);
    expect(Storage::disk('local')->allFiles())->toBe(['student-documents/school-record.jpg']);
});

it('moves historical enrollments and related links atomically and preserves the retained profile and files',function(){
    $profile=(array)DB::table('tb_student')->where('id',63646)->first();
    $before=DB::table('tb_student_enrollment')->orderBy('id')->get()->map(fn($row)=>array_diff_key((array)$row,['student_id'=>true]))->all();
    $result=app(MergeStudent19049761::class)->run(true,7);
    expect(DB::table('tb_student')->count())->toBe(1)->and((array)DB::table('tb_student')->first())->toBe($profile);
    expect(DB::table('tb_student_enrollment')->where('student_id',63646)->count())->toBe(11)
        ->and(DB::table('tb_student_enrollment')->orderBy('id')->get()->map(fn($row)=>array_diff_key((array)$row,['student_id'=>true]))->all())->toBe($before);
    expect(DB::table('tb_student_enrollment_history')->value('student_id'))->toBe(63646)
        ->and(DB::table('tb_student_document')->value('student_id'))->toBe(63646)
        ->and(DB::table('tb_family_student')->where('student_id',63646)->count())->toBe(2)
        ->and(DB::table('tb_g9_exam_candidate')->value('student_code'))->toBe('2423321')
        ->and(json_decode(DB::table('tb_g9_exam_candidate')->value('data'),true)['sis_student_id'])->toBe(63646);
    Storage::disk('local')->assertExists('student-documents/school-record.jpg');
    $backup=json_decode(Storage::disk('local')->get($result['backup']),true);
    expect($backup['source_profile']['student_id'])->toBe('19049761')->and($backup['retained_profile'])->toBe($profile)
        ->and($backup['before']['tb_student_enrollment.student_id'])->toHaveCount(7)->and($backup['actor_id'])->toBe(7);
    expect(app(MergeStudent19049761::class)->run(true,7)['already_done'])->toBeTrue();
    $request=DB::table('tb_student_skipping_grade')->first();
    $snapshot=json_decode($request->student_snapshot,true);
    expect($request->student_id)->toBe(63646)->and($request->enrollment_id)->toBe(114371)
        ->and($snapshot['student_id'])->toBe('2423321')->and($snapshot['source_grade'])->toBe('Grade 3')
        ->and($snapshot['existing_promotion']['target']['student_id'])->toBe('63646')
        ->and(json_decode($request->approval_snapshot,true)['original']['student_id'])->toBe(58150)
        ->and($request->status)->toBe('approved');
    expect(json_decode($backup['before']['tb_student_skipping_grade.student_id'][0]['student_snapshot'],true)['student_id'])->toBe('19049761');
});

it('refuses unexpected embedded identities in grade-skipping snapshots',function(){
    DB::table('tb_student_skipping_grade')->where('id',1)->update(['student_snapshot'=>json_encode(['student_id'=>'19049761','unexpected'=>['student_code'=>'19049761']])]);
    expect(fn()=>app(MergeStudent19049761::class)->run(true,7))->toThrow(RuntimeException::class,'Embedded student identity requires review');
    expect(DB::table('tb_student')->count())->toBe(2)->and(DB::table('tb_student_skipping_grade')->value('student_id'))->toBe(58150);
});

it('refuses conflicting families and unknown student references without writing a merge',function(){
    DB::table('tb_family_student')->insert(['student_id'=>63646,'family_id'=>1]);
    expect(fn()=>app(MergeStudent19049761::class)->run(true,7))->toThrow(RuntimeException::class,'Conflicting unique');
    DB::table('tb_family_student')->where('student_id',63646)->where('family_id',1)->delete();
    Schema::create('unexpected',function(Blueprint $t){$t->id();$t->string('student_code');});
    DB::table('unexpected')->insert(['student_code'=>'19049761']);
    expect(fn()=>app(MergeStudent19049761::class)->run(true,7))->toThrow(RuntimeException::class,'Unreviewed student reference');
    expect(DB::table('tb_student')->count())->toBe(2)->and(DB::table('tb_student_enrollment')->where('student_id',58150)->count())->toBe(7);
});

it('rejects stale audited profile details and overlapping academic years',function(){
    DB::table('tb_student')->where('id',63646)->update(['date_of_birth'=>'2015-02-06']);
    expect(fn()=>app(MergeStudent19049761::class)->run())->toThrow(RuntimeException::class,'Birth dates differ');
    DB::table('tb_student')->where('id',63646)->update(['date_of_birth'=>'2015-02-05']);
    DB::table('tb_student_enrollment')->where('id',108358)->update(['academic_year_id'=>20]);
    expect(fn()=>app(MergeStudent19049761::class)->run())->toThrow(RuntimeException::class,'Overlapping academic years');
});

it('rolls back related record updates when an exam audit event cannot be saved',function(){
    Schema::drop('tb_g9_exam_event');
    expect(fn()=>app(MergeStudent19049761::class)->run(true,7))->toThrow(\Illuminate\Database\QueryException::class);
    expect(DB::table('tb_student')->count())->toBe(2)->and(DB::table('tb_student_enrollment')->where('student_id',58150)->count())->toBe(7)
        ->and(DB::table('tb_g9_exam_candidate')->value('student_code'))->toBe('19049761');
});
