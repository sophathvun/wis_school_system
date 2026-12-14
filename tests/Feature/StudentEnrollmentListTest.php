<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->withoutMiddleware();
    $this->actingAs(new class extends \App\Models\User {
        public function isSuperAdmin(): bool { return true; }
    });
    Schema::create('tb_academic_year', function (Blueprint $t) {
        $t->id(); $t->string('academic_year'); $t->string('period_type')->default('regular');
        $t->string('lifecycle_status')->default('ended'); $t->softDeletes();
        $t->unsignedBigInteger('parent_academic_year_id')->nullable();$t->date('start_date')->nullable();$t->date('end_date')->nullable();
    });
    Schema::create('tb_student', function (Blueprint $t) {
        $t->id(); foreach (['student_id','student_no','full_name_en','full_name_kh','family_number','gender'] as $c) $t->string($c)->nullable();
    });
    foreach (['school_info'=>['campus_name_en','campus_name_kh'], 'grade'=>['grade','grade_order'],
        'class'=>['class_name','class_order'], 'academic_track'=>['name_en'], 'session'=>['session_short_name','session_order'], 'group'=>[]] as $table=>$columns) {
        Schema::create('tb_'.$table, function (Blueprint $t) use ($columns) {
            $t->id(); foreach ($columns as $c) $t->string($c)->nullable(); $t->softDeletes();
        });
    }
    Schema::create('tb_family', function (Blueprint $t) { $t->id(); $t->softDeletes(); });
    Schema::create('tb_family_student', function (Blueprint $t) { $t->integer('family_id'); $t->integer('student_id'); $t->string('relationship_type')->nullable(); $t->boolean('is_primary_contact')->default(false); $t->boolean('has_pickup_authorization')->default(false); $t->boolean('has_portal_access')->default(false); $t->timestamps(); });
    Schema::create('tb_student_enrollment', function (Blueprint $t) {
        $t->id(); foreach (['student_id','academic_year_id','campus_id','grade_id','class_id','session_id','academic_track_id','group_id'] as $c) $t->integer($c)->nullable();
        $t->string('enrollment_status')->default('active'); $t->string('student_type')->default('old');
    });
    Schema::create('tb_student_enrollment_workflow', function (Blueprint $t) { $t->id(); $t->integer('target_enrollment_id'); $t->integer('from_campus_id'); $t->integer('to_campus_id'); $t->string('action_type'); });
    DB::table('tb_academic_year')->insert([
        ['id'=>1,'academic_year'=>'2022-2023','lifecycle_status'=>'ended'],
        ['id'=>2,'academic_year'=>'2023-2024','lifecycle_status'=>'ended'],
        ['id'=>3,'academic_year'=>'2024-2025','lifecycle_status'=>'ended'],
        ['id'=>4,'academic_year'=>'2025-2026','lifecycle_status'=>'started'],
        ['id'=>5,'academic_year'=>'2026-2027','lifecycle_status'=>'pending'],
    ]);
    DB::table('tb_school_info')->insert([['id'=>1,'campus_name_en'=>'BCH'],['id'=>2,'campus_name_en'=>'BKK']]);
    DB::table('tb_grade')->insert(['id'=>1,'grade'=>'Grade 1','grade_order'=>'1']);
    DB::table('tb_class')->insert(['id'=>1,'class_name'=>'A','class_order'=>'1']);
    DB::table('tb_session')->insert(['id'=>1,'session_short_name'=>'AM','session_order'=>'1']);
    foreach ([1=>'MATCH CURRENT',2=>'MATCH FORMER',3=>'OTHER CURRENT'] as $id=>$name) DB::table('tb_student')->insert(['id'=>$id,'student_id'=>'ID'.$id,'full_name_en'=>$name,'gender'=>'Female']);
    $this->addRow = fn ($id,$student,$year,$extra=[]) => DB::table('tb_student_enrollment')->insert(array_replace([
        'id'=>$id,'student_id'=>$student,'academic_year_id'=>$year,'campus_id'=>1,'grade_id'=>1,'class_id'=>1,'session_id'=>1,
    ],$extra));
    foreach ([1,2,3,4,5] as $year) ($this->addRow)($year,1,$year);
    ($this->addRow)(10,2,3);
    ($this->addRow)(11,2,1); // Imported later, but chronologically older.
    ($this->addRow)(12,3,4);
    (require database_path('migrations/2026_12_03_000001_create_student_grade_repetition_reviews.php'))->up();
    auth()->user()->setAttribute('id', 99);
});

it('detects repeated grades by chronological history and ignores section changes and summer', function () {
    DB::table('tb_student_enrollment')->where('id',4)->update(['class_id'=>2]);
    $this->getJson('/student-enrollments/fetch?repetition_status=possible')->assertOk()
        ->assertJsonPath('total',1)->assertJsonPath('data.0.id',4);
    DB::table('tb_student_enrollment')->where('id',3)->update(['grade_id'=>2]);
    // An older same-grade record must not override the latest earlier year.
    $this->getJson('/student-enrollments/fetch?repetition_status=possible')->assertOk()->assertJsonPath('total',0);
    DB::table('tb_academic_year')->where('id',3)->update(['period_type'=>'summer']);
    $this->getJson('/student-enrollments/fetch?repetition_status=possible')->assertOk()->assertJsonPath('total',1);
});

it('records reviewed repeat status per year and grade with counts and stale-write protection', function () {
    $url='/student-enrollments/4/repetition';
    $this->postJson($url,['decision'=>'confirmed','notes'=>'Verified previous school report','version'=>0])->assertOk();
    $this->getJson('/student-enrollments/fetch?repetition_status=confirmed')->assertOk()->assertJsonPath('total',1)
        ->assertJsonPath('data.0.repetition_version',1);
    $this->getJson('/student-enrollments/stats')->assertOk()->assertJsonPath('repeating.count',1)->assertJsonPath('repeating.female',1);
    $this->getJson('/student-enrollments/fetch?academic_year_id=5&repetition_status=confirmed')->assertOk()->assertJsonPath('total',0);
    $this->postJson($url,['decision'=>'not_repeating','version'=>0])->assertStatus(409);
    $this->postJson($url,['decision'=>'not_repeating','version'=>1])->assertOk();
    $this->getJson('/student-enrollments/fetch?repetition_status=not_repeating')->assertOk()->assertJsonPath('total',1);
    $this->postJson($url,['decision'=>'automatic','version'=>2])->assertOk();
    $this->getJson('/student-enrollments/fetch?repetition_status=possible')->assertOk()->assertJsonPath('total',1);
    expect(DB::table('student_grade_repetition_events')->count())->toBe(3);
    DB::table('tb_student_enrollment')->where('id',4)->update(['grade_id'=>2]);
    $this->getJson('/student-enrollments/fetch?repetition_status=confirmed')->assertOk()->assertJsonPath('total',0);
});

it('allows manual confirmation without prior school history and validates reviews', function () {
    $this->postJson('/student-enrollments/12/repetition',['decision'=>'confirmed','version'=>0])->assertOk();
    $this->getJson('/student-enrollments/stats?repetition_status=confirmed')->assertOk()->assertJsonPath('total.count',1)->assertJsonPath('repeating.count',1);
    $this->postJson('/student-enrollments/12/repetition',['decision'=>'invalid','version'=>1])->assertUnprocessable();
    DB::table('tb_academic_year')->where('id',4)->update(['period_type'=>'summer']);
    $this->postJson('/student-enrollments/12/repetition',['decision'=>'automatic','version'=>1])->assertUnprocessable();
});

it('opens with only the started regular academic year and one row per student', function () {
    $this->getJson('/student-enrollments/fetch')->assertOk()->assertJsonPath('total',2)
        ->assertJsonPath('data.0.id',4)->assertJsonPath('data.1.id',12);
    $this->getJson('/student-enrollments/stats')->assertOk()->assertJsonPath('total.count',2);
});

it('searches once per student using the active year then their latest academic year', function () {
    $response=$this->getJson('/student-enrollments/fetch?search=MATCH')->assertOk()->assertJsonPath('total',2);
    expect(collect($response->json('data'))->pluck('id')->sort()->values()->all())->toBe([4,10]);
    $this->getJson('/student-enrollments/stats?search=MATCH')->assertOk()->assertJsonPath('total.count',2);
    $this->getJson('/student-enrollments/fetch?search=ID2')->assertOk()->assertJsonPath('total',1)->assertJsonPath('data.0.id',10);
    $this->getJson('/student-enrollments/fetch?student_id=2')->assertOk()->assertJsonPath('total',1)->assertJsonPath('data.0.id',10);
});

it('loads repetition display history for the visible page rather than every search match', function () {
    foreach (range(20, 44) as $id) {
        DB::table('tb_student')->insert(['id'=>$id,'student_id'=>'MATCH'.$id,'full_name_en'=>'MATCH STUDENT '.$id]);
        ($this->addRow)(100+$id,$id,4);
    }
    DB::enableQueryLog();
    DB::flushQueryLog();
    try {
        $response=$this->getJson('/student-enrollments/fetch?search=MATCH&perPage=10')->assertOk()->assertJsonPath('total',27);
        $annotationQueries=collect(DB::getQueryLog())->filter(fn($query)=>str_contains($query['query'],'repetition_previous_grade_id'))->values();
        expect($annotationQueries)->toHaveCount(1);
        $visibleIds=collect($response->json('data'))->pluck('id')->sort()->values()->all();
        preg_match('/\bin\s*\(([\d,\s]+)\)/i',$annotationQueries[0]['query'],$selection);
        $annotatedIds=collect(explode(',',$selection[1]??''))->map(fn($id)=>(int)trim($id))->sort()->values()->all();
        expect($annotatedIds)->toBe($visibleIds)->toHaveCount(10);
        expect($response->json('data.0'))->toHaveKeys(['repetition_status','repetition_previous_grade_id']);
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
});

it('groups possible and confirmed repetition statistics with abbreviated and unknown genders', function () {
    DB::table('tb_student')->where('id',1)->update(['gender'=>'F']);
    DB::table('tb_student')->where('id',3)->update(['gender'=>'M']);
    $this->postJson('/student-enrollments/12/repetition',['decision'=>'confirmed','version'=>0])->assertOk();
    $this->getJson('/student-enrollments/stats?search=CURRENT')->assertOk()
        ->assertJsonPath('possible.count',1)->assertJsonPath('possible.female',1)->assertJsonPath('possible.male',0)
        ->assertJsonPath('repeating.count',1)->assertJsonPath('repeating.male',1)->assertJsonPath('repeating.female',0);
    DB::table('tb_student')->where('id',3)->update(['gender'=>null]);
    $this->getJson('/student-enrollments/stats?search=CURRENT')->assertOk()
        ->assertJsonPath('repeating.count',1)->assertJsonPath('repeating.male',0)->assertJsonPath('repeating.female',0);
});

it('keeps explicit historical year filters available without repeating students', function () {
    $this->getJson('/student-enrollments/fetch?academic_year_id=1&search=MATCH')->assertOk()->assertJsonPath('total',2);
    $this->getJson('/student-enrollments/fetch?academic_year_id=4&search=ID2')->assertOk()->assertJsonPath('total',0);
});

it('selects the active transfer placement before applying campus filters', function () {
    ($this->addRow)(13,1,4,['campus_id'=>2,'enrollment_status'=>'transferred']);
    $this->getJson('/student-enrollments/fetch?search=ID1')->assertOk()->assertJsonPath('total',1)->assertJsonPath('data.0.id',4);
    $this->getJson('/student-enrollments/fetch?search=ID1&campus_id=2')->assertOk()->assertJsonPath('total',0);
});

it('deduplicates before pagination and exposes former students in the student picker', function () {
    $a=$this->getJson('/student-enrollments/fetch?search=MATCH&perPage=1&page=1')->assertOk()->assertJsonPath('total',2);
    $b=$this->getJson('/student-enrollments/fetch?search=MATCH&perPage=1&page=2')->assertOk()->assertJsonPath('total',2);
    expect($a->json('data.0.student_id'))->not->toBe($b->json('data.0.student_id'));
    $options=$this->getJson('/student-enrollments/filter-options')->assertOk();
    expect(collect($options->json('students'))->pluck('student_record_id')->all())->toContain(2);
});
it('returns scoped list options without downloading or caching the full enrollment history',function(){
    $response=$this->getJson('/student-enrollments/list-options?academic_year_id=4&campus_id=1')->assertOk();
    expect($response->json())->not->toHaveKey('enrollmentFilterRows');
    expect(collect($response->json('allAcademicYears'))->pluck('id')->all())->toContain(1,4,5);
    expect(collect($response->json('students'))->pluck('student_record_id')->all())->toBe([1,3]);
    $this->getJson('/student-enrollments/list-options?search=ID2')->assertOk();
});

it('does not open a planning year when no academic year is active', function () {
    DB::table('tb_academic_year')->where('id',4)->update(['lifecycle_status'=>'ended']);
    $this->getJson('/student-enrollments/fetch')->assertOk()->assertJsonPath('total',0);
    $this->getJson('/student-enrollments/fetch?search=ID2')->assertOk()->assertJsonPath('total',1)->assertJsonPath('data.0.id',10);
});

it('keeps statistics consistent for campus searches and does not fall back to an older status', function () {
    $this->getJson('/student-enrollments/fetch?search=BCH')->assertOk()->assertJsonPath('total',3);
    $this->getJson('/student-enrollments/stats?search=BCH')->assertOk()->assertJsonPath('total.count',3);
    DB::table('tb_student_enrollment')->where('id',4)->update(['enrollment_status'=>'withdrawn']);
    $this->getJson('/student-enrollments/fetch?search=ID1&enrollment_status=active')->assertOk()->assertJsonPath('total',0);
    $this->getJson('/student-enrollments/fetch?search=ID1&enrollment_status=withdrawn')->assertOk()->assertJsonPath('total',1)->assertJsonPath('data.0.id',4);
});

it('ignores an active summer period when choosing the regular active year', function () {
    DB::table('tb_academic_year')->insert(['id'=>6,'academic_year'=>'2026 Summer','period_type'=>'summer','lifecycle_status'=>'started']);
    ($this->addRow)(20,1,6);
    $this->getJson('/student-enrollments/fetch')->assertOk()->assertJsonPath('total',2)->assertJsonPath('data.0.id',4);
});

it('shows completed year outcomes including graduates while preserving campus and gender filters', function () {
    DB::table('tb_academic_year')->where('id',3)->update(['lifecycle_status'=>'finished']);
    DB::table('tb_student_enrollment')->where('id',3)->update(['enrollment_status'=>'completed']);
    DB::table('tb_student_enrollment')->where('id',10)->update(['enrollment_status'=>'graduated','campus_id'=>2]);
    DB::table('tb_student')->where('id',2)->update(['gender'=>'Male']);
    ($this->addRow)(21,3,3,['enrollment_status'=>'withdrawn']);

    $this->getJson('/student-enrollments/stats?academic_year_id=3')->assertOk()
        ->assertJsonPath('total.count',3)->assertJsonPath('active.label','Completed the Year')
        ->assertJsonPath('active.count',2)->assertJsonPath('active.male',1)
        ->assertJsonPath('active.female',1)->assertJsonPath('withdrawn.count',1);
    $this->getJson('/student-enrollments/stats?academic_year_id=3&campus_id=1')->assertOk()
        ->assertJsonPath('active.count',1)->assertJsonPath('active.female',1)->assertJsonPath('active.male',0);
    $this->getJson('/student-enrollments/stats?academic_year_id=3&enrollment_status=withdrawn')->assertOk()
        ->assertJsonPath('active.count',0)->assertJsonPath('withdrawn.count',1);
    $this->getJson('/student-enrollments/stats?academic_year_id=4')->assertOk()
        ->assertJsonPath('active.label','Active Students')->assertJsonPath('active.count',2);
});

it('shows completed outcomes for archived Summer years', function () {
    DB::table('tb_academic_year')->insert(['id'=>6,'academic_year'=>'Summer 2023','period_type'=>'summer','lifecycle_status'=>'archived']);
    ($this->addRow)(20,1,6,['enrollment_status'=>'finished']);
    ($this->addRow)(21,2,6,['enrollment_status'=>'withdrawn']);
    $this->getJson('/student-enrollments/stats?academic_year_id=6')->assertOk()
        ->assertJsonPath('active.label','Completed the Year')->assertJsonPath('active.count',1)
        ->assertJsonPath('active.female',1)->assertJsonPath('withdrawn.count',1);
});

it('searches by Khmer name and family number and returns no rows for an unknown name', function () {
    DB::table('tb_student')->where('id',2)->update(['full_name_kh'=>'សុខ ដារ៉ា','family_number'=>'FAMILY002']);
    foreach (['សុខ ដារ៉ា','FAMILY002',' MATCH FORMER '] as $term) {
        $this->getJson('/student-enrollments/fetch?search='.urlencode($term))->assertOk()->assertJsonPath('total',1)->assertJsonPath('data.0.id',10);
        $this->getJson('/student-enrollments/stats?search='.urlencode($term))->assertOk()->assertJsonPath('total.count',1);
    }
    $this->getJson('/student-enrollments/fetch?search=NOT_FOUND_STUDENT')->assertOk()->assertJsonPath('total',0);
});
