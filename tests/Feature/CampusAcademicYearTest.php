<?php

use App\Models\SchoolInfo;
use App\Models\User;
use App\Support\CampusAcademicYear;
use App\Http\Controllers\ReportsController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Schema::create('tb_school_info', function (Blueprint $table) {
        $table->id(); $table->string('campus_name_en'); $table->integer('status')->default(1); $table->softDeletes();
        $table->string('campus_name_kh')->nullable(); $table->string('school_name_en')->nullable(); $table->string('school_name_kh')->nullable(); $table->timestamps();
    });
    Schema::create('tb_academic_year', function (Blueprint $table) { $table->id(); $table->softDeletes(); });
    DB::table('tb_academic_year')->insert([['id'=>2025],['id'=>2026],['id'=>2027]]);
    Schema::create('tb_student', function (Blueprint $table) {
        $table->id(); $table->string('full_name_en'); $table->integer('status')->default(1); $table->softDeletes();
    });
    Schema::create('tb_student_enrollment', function (Blueprint $table) {
        $table->id(); $table->integer('student_id'); $table->integer('campus_id'); $table->integer('academic_year_id');
        $table->integer('status')->default(1); $table->string('enrollment_status')->default('active'); $table->softDeletes();
    });
    (require database_path('migrations/2026_12_01_000003_create_campus_academic_year_availability.php'))->up();
    DB::table('tb_school_info')->insert([
        ['id'=>1,'campus_name_en'=>'Closed this year','status'=>1],
        ['id'=>2,'campus_name_en'=>'Operating','status'=>1],
        ['id'=>3,'campus_name_en'=>'Globally disabled','status'=>0],
    ]);
    foreach ([2025,2026] as $year) {
        foreach ([1,2] as $campus) {
            $student=DB::table('tb_student')->insertGetId(['full_name_en'=>"Student $year $campus"]);
            DB::table('tb_student_enrollment')->insert(['student_id'=>$student,'campus_id'=>$campus,'academic_year_id'=>$year]);
        }
    }
    CampusAcademicYear::save(1,[2026],7);
});

it('closes only the selected year while preserving campus status and historical records', function () {
    expect(SchoolInfo::where('status',1)->operatingInYear(2026)->pluck('id')->all())->toBe([2])
        ->and(SchoolInfo::where('status',1)->operatingInYear(2025)->pluck('id')->all())->toBe([1,2])
        ->and(SchoolInfo::where('status',1)->operatingInYear(null)->pluck('id')->all())->toBe([1,2])
        ->and(SchoolInfo::find(1)->status)->toBe(1)
        ->and(DB::table('tb_student_enrollment')->count())->toBe(4);
    expect(fn()=>CampusAcademicYear::assertOperating(1,2026))->toThrow(ValidationException::class);
    CampusAcademicYear::assertOperating(1,2025);
});

it('can reopen a year without changing any enrollment or another year closure', function () {
    CampusAcademicYear::save(1,[2026,2027],7);
    CampusAcademicYear::save(1,[2027],8);
    expect(SchoolInfo::where('status',1)->operatingInYear(2026)->pluck('id')->all())->toBe([1,2])
        ->and(SchoolInfo::where('status',1)->operatingInYear(2027)->pluck('id')->all())->toBe([2])
        ->and(DB::table(CampusAcademicYear::TABLE)->where('campus_id',1)->value('updated_by'))->toBe(8)
        ->and(DB::table('tb_student_enrollment')->count())->toBe(4);
    CampusAcademicYear::save(1,[],8);
    expect(DB::table(CampusAcademicYear::TABLE)->count())->toBe(0);
});

it('keeps global campus disabling separate from academic year availability', function () {
    expect(fn()=>CampusAcademicYear::assertOperating(3,2025))->toThrow(ValidationException::class);
    expect(SchoolInfo::where('status',1)->operatingInYear(2028)->pluck('id')->all())->toBe([1,2]);
});

it('uses year availability in the shared academic report query including direct campus filters', function () {
    $user=Mockery::mock(User::class)->makePartial();
    $user->shouldReceive('isSuperAdmin')->andReturn(true);
    $request=Request::create('/reports'); $request->setUserResolver(fn()=>$user);
    $method=new ReflectionMethod(ReportsController::class,'enrollments');
    $query=fn(array $filters)=>$method->invoke(new ReportsController,$request,$filters,'student-statistics')->withoutEagerLoads();
    expect($query(['academic_year_id'=>2026])->count())->toBe(1)
        ->and($query(['academic_year_id'=>2025])->count())->toBe(2)
        ->and($query(['academic_year_id'=>2026,'campus_id'=>1])->count())->toBe(0)
        ->and($query(['academic_year_id'=>2025,'campus_id'=>1])->count())->toBe(1)
        ->and($query([])->count())->toBe(4);
});

it('saves campus year settings through the school profile form and preserves them for older clients', function () {
    $user=Mockery::mock(User::class)->makePartial(); $user->id=7;
    $user->shouldReceive('isSuperAdmin')->andReturn(true);
    $data=['school_id'=>1,'school_name_en'=>'WIS','school_name_kh'=>'School','campus_name_en'=>'Closed this year','campus_name_kh'=>'Campus','status'=>1];
    $request=Request::create('/school-info/save','POST',[...$data,'availability_present'=>1,'closed_academic_year_ids'=>[2026,2027]]);
    $request->setUserResolver(fn()=>$user);
    expect((new \App\Http\Controllers\SchoolInfoController)->save($request)->getStatusCode())->toBe(200);
    expect(DB::table(CampusAcademicYear::TABLE)->where('campus_id',1)->orderBy('academic_year_id')->pluck('academic_year_id')->all())->toBe([2026,2027]);
    (new \App\Http\Controllers\SchoolInfoController)->save(Request::create('/school-info/save','POST',$data));
    expect(DB::table(CampusAcademicYear::TABLE)->count())->toBe(2);
    $request=Request::create('/school-info/save','POST',[...$data,'availability_present'=>1]);
    $request->setUserResolver(fn()=>$user);
    (new \App\Http\Controllers\SchoolInfoController)->save($request);
    expect(DB::table(CampusAcademicYear::TABLE)->count())->toBe(0);
});

it('requires school information management permission to change year availability', function () {
    $user=Mockery::mock(User::class)->makePartial();
    $user->shouldReceive('isSuperAdmin')->andReturn(false);
    $user->shouldReceive('hasPermission')->andReturn(false);
    $request=Request::create('/school-info/save','POST',['school_id'=>1,'availability_present'=>1]);
    $request->setUserResolver(fn()=>$user);
    expect(fn()=>(new \App\Http\Controllers\SchoolInfoController)->save($request))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(DB::table(CampusAcademicYear::TABLE)->count())->toBe(1);
});
