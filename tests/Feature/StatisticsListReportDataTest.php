<?php

use App\Models\{AcademicYear, SchoolInfo, User};
use App\Services\StatisticsListReportData;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};

beforeEach(function () {
    Schema::create('tb_academic_year', function (Blueprint $t) { $t->id(); $t->string('academic_year'); $t->string('period_type')->default('regular'); $t->date('start_date'); $t->softDeletes(); });
    Schema::create('tb_school_info', function (Blueprint $t) { $t->id(); $t->string('campus_name_en'); $t->softDeletes(); });
    Schema::create('tb_grade', function (Blueprint $t) { $t->id(); $t->string('grade'); $t->string('grade_short_name'); $t->integer('grade_order'); $t->softDeletes(); });
    Schema::create('tb_class', function (Blueprint $t) { $t->id(); $t->string('class_name'); $t->integer('class_order'); $t->softDeletes(); });
    Schema::create('tb_session', function (Blueprint $t) { $t->id(); $t->string('session_short_name'); $t->softDeletes(); });
    Schema::create('tb_student', function (Blueprint $t) { $t->id(); $t->string('full_name_en'); $t->string('student_id'); $t->string('gender'); });
    Schema::create('tb_student_enrollment', function (Blueprint $t) {
        $t->id(); foreach (['student_id', 'academic_year_id', 'campus_id', 'grade_id', 'class_id', 'session_id'] as $field) $t->integer($field);
        $t->string('student_type'); $t->string('enrollment_status'); $t->boolean('status')->default(1); $t->date('enrolled_on'); $t->date('ended_on')->nullable();
    });
    Schema::create('tb_student_enrollment_history', function (Blueprint $t) {
        $t->id(); foreach (['enrollment_id', 'source_enrollment_id', 'student_id', 'academic_year_id', 'campus_id', 'grade_id', 'class_id', 'session_id'] as $field) $t->integer($field)->nullable();
        foreach (['action_type', 'withdrawal_status', 'enrollment_status', 'student_type'] as $field) $t->string($field)->nullable();
        $t->date('effective_on')->nullable();
    });
    Schema::create('tb_student_enrollment_workflow', function (Blueprint $t) {
        $t->id(); $t->string('status'); $t->string('action_type'); $t->integer('from_academic_year_id'); $t->integer('from_campus_id'); $t->date('effective_on');
    });
    DB::table('tb_academic_year')->insert(['id' => 1, 'academic_year' => '2026-2027', 'start_date' => '2026-09-01']);
    DB::table('tb_school_info')->insert([['id' => 1, 'campus_name_en' => 'SSK'], ['id' => 2, 'campus_name_en' => 'BKK']]);
    DB::table('tb_grade')->insert(['id' => 1, 'grade' => 'Grade 1', 'grade_short_name' => 'G1', 'grade_order' => 1]);
    DB::table('tb_class')->insert(['id' => 1, 'class_name' => '1A', 'class_order' => 1]);
    DB::table('tb_session')->insert(['id' => 1, 'session_short_name' => 'III']);
    $this->make = function (int $student, string $status, int $campus = 1, string $date = '2026-09-01') {
        DB::table('tb_student')->insertOrIgnore(['id' => $student, 'full_name_en' => 'Student '.$student, 'student_id' => '001'.$student, 'gender' => 'Female']);
        return DB::table('tb_student_enrollment')->insertGetId(['student_id' => $student, 'academic_year_id' => 1, 'campus_id' => $campus, 'grade_id' => 1, 'class_id' => 1, 'session_id' => 1,
            'student_type' => 'new', 'enrollment_status' => $status, 'enrolled_on' => $date, 'ended_on' => $status === 'withdrawn' ? '2026-12-05' : null]);
    };
    $user = new User; $user->name = 'Test Registrar';
    $this->request = Request::create('/reports'); $this->request->setUserResolver(fn () => $user);
    $this->build = fn ($campus = 1) => app(StatisticsListReportData::class)->build($this->request, AcademicYear::find(1), SchoolInfo::where('id', $campus)->get(), '2026-12-18');
});

it('counts a re-entered student once and removes their superseded withdrawal from dropout totals', function () {
    $old = ($this->make)(1, 'withdrawn'); $new = ($this->make)(1, 'active', 1, '2026-12-10');
    DB::table('tb_student_enrollment_history')->insert(['student_id' => 1, 'academic_year_id' => 1, 'enrollment_id' => $new, 'source_enrollment_id' => $old, 'action_type' => 're_entry', 'effective_on' => '2026-12-10']);
    $result = ($this->build)();
    expect($result['students']->pluck('id')->all())->toBe([$new])->and($result['withdrawals'])->toHaveCount(0)
        ->and($result['classes'])->toHaveCount(1)->and($result['classes'][0]['new'])->toBe(1);
});

it('deduplicates placements before campus filtering and excludes future enrollments', function () {
    ($this->make)(1, 'completed', 1); ($this->make)(1, 'active', 2, '2026-12-01');
    ($this->make)(2, 'active', 1, '2027-01-01'); ($this->make)(3, 'active', 1);
    $result = ($this->build)();
    expect($result['students']->pluck('student_id')->all())->toBe([3])->and($result['classes'][0]['members'])->toHaveCount(1);
});

it('keeps imported monthly withdrawals in the dropout list and includes graduates in statistics', function () {
    ($this->make)(1, 'withdrawn'); ($this->make)(2, 'graduated'); ($this->make)(3, 'cancelled');
    $result = ($this->build)();
    expect($result['students'])->toHaveCount(1)->and($result['monthlyWithdrawals'])->toHaveCount(1)
        ->and($result['classes'][0]['monthly'])->toBe(1)->and($result['classes'][0]['cumulative'])->toBe(1);
});

it('rejects a campus export outside the permitted campus list before querying report data', function () {
    $user = Mockery::mock(User::class)->makePartial();
    $user->shouldReceive('isSuperAdmin')->andReturn(true);
    $user->shouldReceive('hasPermission')->andReturn(true);
    $user->shouldReceive('accessibleCampuses')->andReturnUsing(fn () => SchoolInfo::where('id', 1));
    $request = Request::create('/reports/statistics-list-reports/excel', 'GET', ['mode' => 'campus', 'academic_year_id' => 1, 'campus_id' => 2, 'report_date' => '2026-12-18']);
    $request->setUserResolver(fn () => $user);
    try {
        app(App\Http\Controllers\StatisticsListReportController::class)->download($request);
        $this->fail('The unauthorized campus should be rejected.');
    } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { expect($e->getStatusCode())->toBe(403); }
});

it('requires the report tab permission for direct Excel downloads', function () {
    $user = Mockery::mock(User::class)->makePartial(); $user->active_campus_id = 1;
    $user->shouldReceive('isSuperAdmin')->andReturn(false);
    $user->shouldReceive('hasPermission')->andReturn(false);
    $request = Request::create('/reports/statistics-list-reports/excel'); $request->setUserResolver(fn () => $user);
    try {
        app(App\Http\Controllers\StatisticsListReportController::class)->download($request);
        $this->fail('The report permission should be required.');
    } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { expect($e->getStatusCode())->toBe(403); }
});

it('blocks Central exports for campus-only staff even when they can use the report tab', function () {
    Schema::create('access_roles', function (Blueprint $t) { $t->id(); $t->boolean('is_global'); $t->boolean('status'); $t->softDeletes(); });
    Schema::create('access_user_roles', function (Blueprint $t) { $t->integer('user_id'); $t->integer('role_id'); $t->integer('campus_id')->nullable(); });
    $user = Mockery::mock(User::class)->makePartial(); $user->active_campus_id = 1; $user->id = 1; $user->is_global = false;
    $user->shouldReceive('getForeignKey')->andReturn('user_id');
    $user->shouldReceive('isSuperAdmin')->andReturn(false);
    $user->shouldReceive('hasPermission')->andReturn(true);
    $user->shouldReceive('accessibleCampuses')->andReturnUsing(fn () => SchoolInfo::where('id', 1));
    $request = Request::create('/reports/statistics-list-reports/excel', 'GET', ['mode' => 'central', 'academic_year_id' => 1, 'report_date' => '2026-12-18']);
    $request->setUserResolver(fn () => $user);
    try {
        app(App\Http\Controllers\StatisticsListReportController::class)->download($request);
        $this->fail('Central historic data requires a global staff account.');
    } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { expect($e->getStatusCode())->toBe(403); }
});

it('requires the specific Excel action even when the report tab is allowed', function (string $mode) {
    $user = Mockery::mock(User::class)->makePartial(); $user->active_campus_id = 1; $user->is_global = true;
    $user->shouldReceive('isSuperAdmin')->andReturn(false);
    $user->shouldReceive('hasPermission')->andReturnUsing(fn ($code) => in_array($code, ['reports.view', 'reports.statistics-list-reports.view'], true));
    $user->shouldReceive('accessibleCampuses')->andReturnUsing(fn () => SchoolInfo::query());
    $request = Request::create('/reports/statistics-list-reports/excel', 'GET', ['mode' => $mode, 'academic_year_id' => 1, 'campus_id' => 1, 'report_date' => '2026-12-18']);
    $request->setUserResolver(fn () => $user);
    try {
        app(App\Http\Controllers\StatisticsListReportController::class)->download($request);
        $this->fail('The specific export action should be required.');
    } catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { expect($e->getStatusCode())->toBe(403); }
})->with(['campus', 'central']);

it('uses the start of the selected range for period withdrawals while retaining cumulative totals', function () {
    ($this->make)(1, 'withdrawn'); ($this->make)(2, 'withdrawn'); ($this->make)(3, 'active');
    DB::table('tb_student_enrollment')->where('student_id', 1)->update(['ended_on' => '2026-11-20']);
    $data = app(StatisticsListReportData::class)->build($this->request, AcademicYear::find(1), SchoolInfo::where('id', 1)->get(), '2026-12-18', '2026-11-01');
    expect($data['monthlyWithdrawals'])->toHaveCount(2)->and($data['classes'][0]['monthly'])->toBe(2)->and($data['classes'][0]['cumulative'])->toBe(2);
    $data = app(StatisticsListReportData::class)->build($this->request, AcademicYear::find(1), SchoolInfo::where('id', 1)->get(), '2026-12-18', '2026-12-10');
    expect($data['monthlyWithdrawals'])->toHaveCount(0)->and($data['classes'][0]['cumulative'])->toBe(2)->and($data['students'])->toHaveCount(1);
});

it('rejects reversed date ranges on export', function () {
    $user = Mockery::mock(User::class)->makePartial(); $user->shouldReceive('isSuperAdmin')->andReturn(true);
    $request = Request::create('/reports/statistics-list-reports/excel', 'GET', ['mode' => 'campus', 'academic_year_id' => 1, 'campus_id' => 1, 'date_from' => '2026-12-18', 'date_to' => '2026-12-01']);
    $request->setUserResolver(fn () => $user);
    try {
        app(App\Http\Controllers\StatisticsListReportController::class)->download($request);
        $this->fail('The start date cannot be after the end date.');
    } catch (Illuminate\Validation\ValidationException $e) { expect($e->errors())->toHaveKey('date_from'); }
});

it('includes only Transfer and Drop records within the selected range including both boundaries', function () {
    foreach (['2026-11-20', '2026-11-21', '2026-12-18', '2026-12-19'] as $index => $date) {
        $student = $index + 1;
        ($this->make)($student, 'withdrawn');
        DB::table('tb_student_enrollment')->where('student_id', $student)->update(['ended_on' => $date]);
        DB::table('tb_student_enrollment_workflow')->insert(['id' => $student, 'status' => 'completed', 'action_type' => 'transfer',
            'from_academic_year_id' => 1, 'from_campus_id' => 1, 'effective_on' => $date]);
    }
    DB::table('tb_student_enrollment_workflow')->insert([
        ['status' => 'pending', 'action_type' => 'transfer', 'from_academic_year_id' => 1, 'from_campus_id' => 1, 'effective_on' => '2026-12-01'],
        ['status' => 'completed', 'action_type' => 'transfer', 'from_academic_year_id' => 1, 'from_campus_id' => 2, 'effective_on' => '2026-12-01'],
    ]);
    $data = app(StatisticsListReportData::class)->build($this->request, AcademicYear::find(1), SchoolInfo::where('id', 1)->get(), '2026-12-18', '2026-11-21');
    expect($data['transfers']->pluck('id')->all())->toBe([2, 3])
        ->and($data['monthlyWithdrawals']->pluck('student_id')->sort()->values()->all())->toBe([2, 3])
        ->and($data['withdrawals'])->toHaveCount(3)
        ->and($data['classes']->sum('monthly'))->toBe(2);
});

it('allows permitted Campus exports for campus staff and both exports for central staff', function (bool $central, string $mode, array $expectedCampuses) {
    $user = Mockery::mock(User::class)->makePartial(); $user->active_campus_id = 1; $user->is_global = $central;
    $user->shouldReceive('isSuperAdmin')->andReturn(false);
    $user->shouldReceive('hasPermission')->andReturnUsing(fn ($code) => $code !== App\Support\AcademicReportPermissions::STATISTICS_LIST_CENTRAL_EXPORT || $central);
    $user->shouldReceive('accessibleCampuses')->andReturnUsing(fn () => $central ? SchoolInfo::query() : SchoolInfo::where('id', 1));
    $request = Request::create('/reports/statistics-list-reports/excel', 'GET', ['mode' => $mode, 'academic_year_id' => 1, 'campus_id' => $central ? 2 : 1, 'date_from' => '2026-12-01', 'date_to' => '2026-12-18']);
    $request->setUserResolver(fn () => $user);
    $this->mock(StatisticsListReportData::class)->shouldReceive('build')->once()->withArgs(function ($request, $year, $campuses, $date, $dateFrom) use ($expectedCampuses) {
        expect($campuses->pluck('id')->sort()->values()->all())->toBe($expectedCampuses);
        expect($date)->toBe('2026-12-18')->and($dateFrom)->toBe('2026-12-01');
        return true;
    })->andReturn([]);
    $path = tempnam(sys_get_temp_dir(), 'statistics-permission-');
    $this->mock(App\Services\StatisticsListWorkbook::class)->shouldReceive('create')->once()->with([], $mode)->andReturn($path);
    try { expect(app(App\Http\Controllers\StatisticsListReportController::class)->download($request)->getStatusCode())->toBe(200); }
    finally { unlink($path); }
})->with([[false, 'campus', [1]], [true, 'campus', [2]], [true, 'central', [1, 2]]]);
