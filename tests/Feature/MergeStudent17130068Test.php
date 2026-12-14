<?php

use App\Services\MergeStudent17130068;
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
        ['id'=>57272,'student_id'=>'17130068','full_name_en'=>'SON RITHY','date_of_birth'=>'2014-01-19','gender'=>'Male','photo_path'=>'students/old-photo.jpg'],
        ['id'=>66590,'student_id'=>'2607076','full_name_en'=>'SON RITHY','date_of_birth'=>'2014-01-19','gender'=>'Male','photo_path'=>'students/current-photo.jpg'],
    ]);
    foreach([77598=>4,68937=>5,62095=>6,53944=>7,113766=>20] as $id=>$year)DB::table('tb_student_enrollment')->insert(['id'=>$id,'student_id'=>57272,'academic_year_id'=>$year,'enrollment_status'=>'completed','enrolled_on'=>'2023-06-01']);
    DB::table('tb_student_enrollment')->insert(['id'=>104682,'student_id'=>66590,'academic_year_id'=>1,'enrollment_status'=>'active','enrolled_on'=>'2026-08-24']);
    DB::table('tb_student_skipping_grade')->insert(['id'=>1,'student_id'=>57272,'enrollment_id'=>113766,'student_snapshot'=>json_encode(['student_id'=>'17130068','source_grade'=>'Grade 3','existing_promotion'=>['target'=>['student_id'=>'57272','id'=>'113766']]]),'approval_snapshot'=>json_encode(['original'=>['student_id'=>57272],'reference_number'=>'ORIGINAL-1']),'status'=>'approved']);
    DB::table('tb_family_student')->insert([['student_id'=>57272,'family_id'=>1],['student_id'=>66590,'family_id'=>2]]);
    DB::table('tb_student_enrollment_history')->insert(['student_id'=>57272,'enrollment_id'=>113766,'action_type'=>'completed']);
    DB::table('tb_student_document')->insert(['student_id'=>57272,'file_path'=>'student-documents/school-record.jpg']);
    DB::table('tb_g9_exam_candidate')->insert(['id'=>1,'academic_year_id'=>20,'student_code'=>'17130068','data'=>json_encode(['sis_student_id'=>57272,'date_of_birth'=>'2014-01-19'])]);
    Storage::disk('local')->put('student-documents/school-record.jpg','Original document');
});

it('previews the reviewed SON RITHY merge without changing records',function(){
    $this->artisan('students:merge-17130068-into-2607076')->expectsOutputToContain('Preview only. No data changed.')->assertSuccessful();
    expect(DB::table('tb_student')->count())->toBe(2)->and(DB::table('tb_student_enrollment')->where('student_id',57272)->count())->toBe(5);
    expect(Storage::disk('local')->allFiles())->toBe(['student-documents/school-record.jpg']);
});

it('moves historical enrollments and related links atomically and preserves the retained profile and files',function(){
    $profile=(array)DB::table('tb_student')->where('id',66590)->first();
    $before=DB::table('tb_student_enrollment')->orderBy('id')->get()->map(fn($row)=>array_diff_key((array)$row,['student_id'=>true]))->all();
    $result=app(MergeStudent17130068::class)->run(true,7);
    expect(DB::table('tb_student')->count())->toBe(1)->and((array)DB::table('tb_student')->first())->toBe($profile);
    expect(DB::table('tb_student_enrollment')->where('student_id',66590)->count())->toBe(6)
        ->and(DB::table('tb_student_enrollment')->orderBy('id')->get()->map(fn($row)=>array_diff_key((array)$row,['student_id'=>true]))->all())->toBe($before);
    expect(DB::table('tb_student_enrollment_history')->value('student_id'))->toBe(66590)
        ->and(DB::table('tb_student_document')->value('student_id'))->toBe(66590)
        ->and(DB::table('tb_family_student')->where('student_id',66590)->count())->toBe(2)
        ->and(DB::table('tb_g9_exam_candidate')->value('student_code'))->toBe('2607076')
        ->and(json_decode(DB::table('tb_g9_exam_candidate')->value('data'),true)['sis_student_id'])->toBe(66590);
    Storage::disk('local')->assertExists('student-documents/school-record.jpg');
    $backup=json_decode(Storage::disk('local')->get($result['backup']),true);
    expect($backup['source_profile']['student_id'])->toBe('17130068')->and($backup['retained_profile'])->toBe($profile)
        ->and($backup['before']['tb_student_enrollment.student_id'])->toHaveCount(5)->and($backup['actor_id'])->toBe(7);
    expect(app(MergeStudent17130068::class)->run(true,7)['already_done'])->toBeTrue();
    $request=DB::table('tb_student_skipping_grade')->first();
    $snapshot=json_decode($request->student_snapshot,true);
    expect($request->student_id)->toBe(66590)->and($request->enrollment_id)->toBe(113766)
        ->and($snapshot['student_id'])->toBe('2607076')->and($snapshot['source_grade'])->toBe('Grade 3')
        ->and($snapshot['existing_promotion']['target']['student_id'])->toBe('66590')
        ->and(json_decode($request->approval_snapshot,true)['original']['student_id'])->toBe(57272)
        ->and($request->status)->toBe('approved');
    expect(json_decode($backup['before']['tb_student_skipping_grade.student_id'][0]['student_snapshot'],true)['student_id'])->toBe('17130068');
});

it('rejects unknown embedded snapshot identities without bypassing the merge guard',function(){
    DB::table('tb_student_skipping_grade')->where('id',1)->update(['student_snapshot'=>json_encode(['student_id'=>'17130068','unexpected'=>['student_id'=>57272]])]);
    expect(fn()=>app(MergeStudent17130068::class)->run(true,7))->toThrow(RuntimeException::class,'Embedded student identity requires review');
    expect(DB::table('tb_student')->count())->toBe(2)->and(DB::table('tb_student_skipping_grade')->value('student_id'))->toBe(57272);
});

it('refuses a grade-skipping snapshot that identifies a different student',function(){
    DB::table('tb_student_skipping_grade')->where('id',1)->update(['student_snapshot'=>json_encode(['student_id'=>'OTHER-STUDENT'])]);
    expect(fn()=>app(MergeStudent17130068::class)->run(true,7))->toThrow(RuntimeException::class,'third student');
    expect(DB::table('tb_student')->count())->toBe(2);
});

it('refuses conflicting families and unknown student references without writing a merge',function(){
    DB::table('tb_family_student')->insert(['student_id'=>66590,'family_id'=>1]);
    expect(fn()=>app(MergeStudent17130068::class)->run(true,7))->toThrow(RuntimeException::class,'Conflicting unique');
    DB::table('tb_family_student')->where('student_id',66590)->where('family_id',1)->delete();
    Schema::create('unexpected',function(Blueprint $t){$t->id();$t->string('student_code');});
    DB::table('unexpected')->insert(['student_code'=>'17130068']);
    expect(fn()=>app(MergeStudent17130068::class)->run(true,7))->toThrow(RuntimeException::class,'Unreviewed student reference');
    expect(DB::table('tb_student')->count())->toBe(2)->and(DB::table('tb_student_enrollment')->where('student_id',57272)->count())->toBe(5);
});

it('rejects stale audited profile details and overlapping academic years',function(){
    DB::table('tb_student')->where('id',66590)->update(['date_of_birth'=>'2014-01-20']);
    expect(fn()=>app(MergeStudent17130068::class)->run())->toThrow(RuntimeException::class,'Birth dates differ');
    DB::table('tb_student')->where('id',66590)->update(['date_of_birth'=>'2014-01-19']);
    DB::table('tb_student_enrollment')->where('id',104682)->update(['academic_year_id'=>20]);
    expect(fn()=>app(MergeStudent17130068::class)->run())->toThrow(RuntimeException::class,'Overlapping academic years');
});

it('rolls back related record updates when an exam audit event cannot be saved',function(){
    Schema::drop('tb_g9_exam_event');
    expect(fn()=>app(MergeStudent17130068::class)->run(true,7))->toThrow(\Illuminate\Database\QueryException::class);
    expect(DB::table('tb_student')->count())->toBe(2)->and(DB::table('tb_student_enrollment')->where('student_id',57272)->count())->toBe(5)
        ->and(DB::table('tb_g9_exam_candidate')->value('student_code'))->toBe('17130068');
    expect(DB::table('tb_student_skipping_grade')->value('student_id'))->toBe(57272)
        ->and(json_decode(DB::table('tb_student_skipping_grade')->value('student_snapshot'),true)['student_id'])->toBe('17130068');
});
