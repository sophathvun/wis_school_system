<?php
use Illuminate\Support\Facades\{DB,Schema,Storage};
use Illuminate\Database\Schema\Blueprint;
use App\Services\MergeStudent13141118;

beforeEach(function(){
    Storage::fake('local');
    Schema::create('tb_student',function(Blueprint $t){$t->id();$t->string('student_id')->unique();$t->string('full_name_en');$t->date('date_of_birth');$t->string('gender')->default('Male');});
    Schema::create('tb_student_enrollment',function(Blueprint $t){$t->id();$t->foreignId('student_id')->constrained('tb_student');$t->integer('academic_year_id');});
    Schema::create('tb_family_student',function(Blueprint $t){$t->foreignId('student_id')->constrained('tb_student');$t->integer('family_id');$t->primary(['student_id','family_id']);});
    Schema::create('tb_g9_exam_candidate',function(Blueprint $t){$t->id();$t->integer('academic_year_id');$t->string('student_code');$t->json('data');$t->integer('version')->default(1);$t->integer('updated_by')->nullable();$t->timestamps();$t->unique(['academic_year_id','student_code']);});
    Schema::create('tb_g9_exam_event',function(Blueprint $t){$t->id();$t->integer('candidate_id');$t->integer('user_id');$t->string('action');$t->json('details');$t->timestamps();});
    DB::table('tb_student')->insert([['id'=>55876,'student_id'=>'13141118','full_name_en'=>'OEUNG KHAN THARO','date_of_birth'=>'2008-07-26'],['id'=>64322,'student_id'=>'2523822','full_name_en'=>'OEUNG Khun Tharo','date_of_birth'=>'2008-07-26']]);
    DB::table('tb_student_enrollment')->insert([['id'=>75625,'student_id'=>55876,'academic_year_id'=>5],['id'=>81927,'student_id'=>55876,'academic_year_id'=>4],['id'=>100008,'student_id'=>64322,'academic_year_id'=>2],['id'=>110376,'student_id'=>64322,'academic_year_id'=>1],['id'=>52823,'student_id'=>55876,'academic_year_id'=>8],['id'=>59958,'student_id'=>55876,'academic_year_id'=>7],['id'=>63868,'student_id'=>55876,'academic_year_id'=>6],['id'=>114485,'student_id'=>55876,'academic_year_id'=>20],['id'=>122826,'student_id'=>55876,'academic_year_id'=>9]]);
    DB::table('tb_family_student')->insert([['student_id'=>55876,'family_id'=>25988],['student_id'=>64322,'family_id'=>25891]]);
    DB::table('tb_g9_exam_candidate')->insert(['id'=>1,'academic_year_id'=>5,'student_code'=>'13141118','data'=>json_encode(['sis_student_id'=>55876,'date_of_birth'=>'2008-07-26'])]);
});

it('previews without writes and merges atomically while preserving history and recovery information',function(){
    $service=app(MergeStudent13141118::class);$preview=$service->run();
    expect($preview['rows'])->toHaveCount(3)->and(DB::table('tb_student')->count())->toBe(2)->and(Storage::disk('local')->allFiles())->toBeEmpty();
    $result=$service->run(true,7);
    expect(DB::table('tb_student')->count())->toBe(1)->and(DB::table('tb_student')->value('date_of_birth'))->toBe('2008-07-26');
    expect(DB::table('tb_student_enrollment')->where('student_id',64322)->count())->toBe(9)->and(DB::table('tb_family_student')->where('student_id',64322)->count())->toBe(2);
    $candidate=DB::table('tb_g9_exam_candidate')->first();$data=json_decode($candidate->data,true);
    expect($candidate->student_code)->toBe('2523822')->and($candidate->version)->toBe(2)->and($data['sis_student_id'])->toBe(64322)->and($data['date_of_birth'])->toBe('2008-07-26')->and(DB::table('tb_g9_exam_event')->count())->toBe(1);
    Storage::disk('local')->assertExists($result['backup']);$backup=json_decode(Storage::disk('local')->get($result['backup']),true);
    expect($backup['source_profile']['student_id'])->toBe('13141118')->and($backup['before']['tb_student_enrollment.student_id'])->toHaveCount(7);
    expect($service->run(true,7)['already_done'])->toBeTrue();
});
it('refuses conflicting family links without changing any records',function(){
    DB::table('tb_family_student')->insert(['student_id'=>64322,'family_id'=>25988]);
    expect(fn()=>app(MergeStudent13141118::class)->run(true,7))->toThrow(RuntimeException::class,'Conflicting unique');
    expect(DB::table('tb_student')->count())->toBe(2)->and(DB::table('tb_student_enrollment')->where('student_id',55876)->count())->toBe(7)->and(Storage::disk('local')->allFiles())->toBeEmpty();
});
it('refuses unknown live references and embedded identities',function(){
    Schema::create('unexpected',function(Blueprint $t){$t->id();$t->string('student_code');});DB::table('unexpected')->insert(['student_code'=>'13141118']);
    expect(fn()=>app(MergeStudent13141118::class)->run(true,7))->toThrow(RuntimeException::class,'Unreviewed student reference');
    Schema::drop('unexpected');Schema::create('embedded',function(Blueprint $t){$t->id();$t->json('information');});DB::table('embedded')->insert(['information'=>'{"student_code":"13141118"}']);
    expect(fn()=>app(MergeStudent13141118::class)->run(true,7))->toThrow(RuntimeException::class,'Embedded student identity');
    expect(DB::table('tb_student')->count())->toBe(2);
});
it('rolls back all changes if recording the G9 audit event fails',function(){
    Schema::drop('tb_g9_exam_event');
    expect(fn()=>app(MergeStudent13141118::class)->run(true,7))->toThrow(\Illuminate\Database\QueryException::class);
    expect(DB::table('tb_student')->count())->toBe(2)->and(DB::table('tb_student_enrollment')->where('student_id',55876)->count())->toBe(7)->and(DB::table('tb_g9_exam_candidate')->value('student_code'))->toBe('13141118');
});
it('rejects unexpected birth dates and overlapping enrollment years',function(){
    DB::table('tb_student')->where('id',64322)->update(['date_of_birth'=>'2008-07-27']);
    expect(fn()=>app(MergeStudent13141118::class)->run())->toThrow(RuntimeException::class,'Birth dates differ');
    DB::table('tb_student')->where('id',64322)->update(['date_of_birth'=>'2008-07-26']);DB::table('tb_student_enrollment')->where('id',100008)->update(['academic_year_id'=>5]);
    expect(fn()=>app(MergeStudent13141118::class)->run())->toThrow(RuntimeException::class,'Overlapping academic years');
});

it('touches only the current database and preserves unrelated students',function(){
    DB::statement("ATTACH DATABASE ':memory:' AS archived");DB::statement('CREATE TABLE archived.student_copies (student_code TEXT)');DB::statement("INSERT INTO archived.student_copies VALUES ('13141118')");
    DB::table('tb_student')->insert(['id'=>99999,'student_id'=>'UNRELATED','full_name_en'=>'OTHER STUDENT','date_of_birth'=>'2010-01-01']);
    app(MergeStudent13141118::class)->run(true,7);
    expect(DB::table('archived.student_copies')->value('student_code'))->toBe('13141118')->and(DB::table('tb_student')->where('id',99999)->value('student_id'))->toBe('UNRELATED');
});

it('relinks G12 Scholarship WMI and other student foreign keys while retaining exam and file history',function(){
    Schema::create('tb_g12_exam_record',function(Blueprint $t){$t->id();$t->integer('student_id')->nullable();$t->string('student_code');$t->string('academic_year');$t->json('data');$t->string('document_folder');$t->unique(['academic_year','student_code']);});
    Schema::create('tb_scholarship_candidate',function(Blueprint $t){$t->id();$t->foreignId('student_id')->constrained('tb_student');$t->integer('student_enrollment_id');$t->integer('exam_id');$t->json('snapshot');$t->integer('seat');$t->integer('score');$t->unique(['exam_id','student_id']);});
    Schema::create('tb_scholarship_certificate',function(Blueprint $t){$t->id();$t->foreignId('student_id')->constrained('tb_student');$t->json('snapshot');});
    Schema::create('wmi_registrations',function(Blueprint $t){$t->id();$t->integer('enrollment_id');$t->string('student_source');$t->string('student_code');$t->integer('seat_no');});
    Schema::create('tb_student_document',function(Blueprint $t){$t->id();$t->foreignId('student_id')->constrained('tb_student');$t->string('file_path');});
    DB::table('tb_g12_exam_record')->insert(['id'=>1,'student_id'=>55876,'student_code'=>'13141118','academic_year'=>'2025-2026','data'=>'{"student_id":"13141118","date_of_birth":"2008-07-26","result":"A"}','document_folder'=>'original/13141118']);
    DB::table('tb_scholarship_candidate')->insert(['student_id'=>55876,'student_enrollment_id'=>75625,'exam_id'=>1,'snapshot'=>'{"student_code":"13141118","name_en":"OEUNG KHAN THARO"}','seat'=>12,'score'=>90]);
    DB::table('tb_scholarship_certificate')->insert(['student_id'=>55876,'snapshot'=>'{"student_code":"13141118","issued":true}']);
    DB::table('wmi_registrations')->insert(['enrollment_id'=>75625,'student_source'=>'western','student_code'=>'13141118','seat_no'=>100]);
    DB::table('tb_student_document')->insert(['student_id'=>55876,'file_path'=>'original/13141118.pdf']);
    $preview=app(MergeStudent13141118::class)->run();
    expect(array_column($preview['rows'],'table'))->toContain('tb_g12_exam_record','tb_scholarship_candidate','wmi_registrations','tb_student_document');
    app(MergeStudent13141118::class)->run(true,7);
    $g12=DB::table('tb_g12_exam_record')->first();
    expect($g12->student_id)->toBe(64322)->and($g12->student_code)->toBe('2523822')
        ->and(json_decode($g12->data,true)['student_id'])->toBe('2523822')
        ->and(json_decode($g12->data,true)['result'])->toBe('A')->and($g12->document_folder)->toBe('original/13141118');
    $candidate=DB::table('tb_scholarship_candidate')->first();
    expect($candidate->student_id)->toBe(64322)->and($candidate->student_enrollment_id)->toBe(75625)
        ->and(json_decode($candidate->snapshot,true)['student_code'])->toBe('2523822')->and($candidate->score)->toBe(90)->and($candidate->seat)->toBe(12);
    expect(DB::table('tb_scholarship_certificate')->value('student_id'))->toBe(64322)
        ->and(json_decode(DB::table('tb_scholarship_certificate')->value('snapshot'),true)['student_code'])->toBe('13141118');
    expect(DB::table('wmi_registrations')->value('student_code'))->toBe('2523822')->and(DB::table('wmi_registrations')->value('seat_no'))->toBe(100);
    expect(DB::table('tb_student_document')->value('student_id'))->toBe(64322)->and(DB::table('tb_student_document')->value('file_path'))->toBe('original/13141118.pdf');
});

it('refuses a G12 duplicate exam in the same year without partial writes',function(){
    Schema::create('tb_g12_exam_record',function(Blueprint $t){$t->id();$t->integer('student_id');$t->string('student_code');$t->string('academic_year');$t->json('data');$t->unique(['academic_year','student_code']);});
    foreach([[55876,'13141118'],[64322,'2523822']] as [$id,$code])DB::table('tb_g12_exam_record')->insert(['student_id'=>$id,'student_code'=>$code,'academic_year'=>'2025-2026','data'=>'{}']);
    expect(fn()=>app(MergeStudent13141118::class)->run(true,7))->toThrow(RuntimeException::class,'Conflicting unique');
    expect(DB::table('tb_student')->count())->toBe(2)->and(DB::table('tb_student_enrollment')->where('student_id',55876)->count())->toBe(7);
});

it('requires a responsible actor and rejects changed student identity',function(){
    expect(fn()=>app(MergeStudent13141118::class)->run(true))->toThrow(RuntimeException::class,'responsible user');
    DB::table('tb_student')->where('id',64322)->update(['full_name_en'=>'ANOTHER STUDENT']);
    expect(fn()=>app(MergeStudent13141118::class)->run())->toThrow(RuntimeException::class,'Student names differ');
    expect(DB::table('tb_student')->count())->toBe(2);
});

it('links a G12 import that only has the duplicate displayed Student ID',function(){
    Schema::create('tb_g12_exam_record',function(Blueprint $t){$t->id();$t->integer('student_id')->nullable();$t->string('student_code');$t->string('academic_year');$t->json('data');});
    DB::table('tb_g12_exam_record')->insert(['student_id'=>null,'student_code'=>'13141118','academic_year'=>'2025-2026','data'=>'{"student_id":"13141118"}']);
    app(MergeStudent13141118::class)->run(true,7);
    expect(DB::table('tb_g12_exam_record')->value('student_id'))->toBe(64322)
        ->and(DB::table('tb_g12_exam_record')->value('student_code'))->toBe('2523822');
});

it('requires the seventh live enrollment and refuses a changed academic year',function(){
    DB::table('tb_student_enrollment')->where('id',122826)->delete();
    expect(fn()=>app(MergeStudent13141118::class)->run(true,7))->toThrow(RuntimeException::class,'Historical enrollment records differ');
    DB::table('tb_student_enrollment')->insert(['id'=>122826,'student_id'=>55876,'academic_year_id'=>10]);
    expect(fn()=>app(MergeStudent13141118::class)->run(true,7))->toThrow(RuntimeException::class,'Historical enrollment records differ');
    expect(DB::table('tb_student')->count())->toBe(2)->and(Storage::disk('local')->allFiles())->toBeEmpty();
});
