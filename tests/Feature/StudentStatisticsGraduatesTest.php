<?php

use App\Http\Controllers\ReportsController;
use App\Models\User;
use App\Services\StatisticsDetailWithdrawals;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Schema};

beforeEach(function(){
    Schema::create('tb_academic_year',function(Blueprint $t){$t->id();$t->string('academic_year');$t->string('period_type');$t->softDeletes();});
    Schema::create('tb_school_info',function(Blueprint $t){$t->id();$t->string('campus_name_en');$t->boolean('status')->default(1);$t->softDeletes();});
    Schema::create('tb_grade',function(Blueprint $t){$t->id();$t->string('grade');$t->string('grade_short_name');$t->integer('grade_order');$t->boolean('status')->default(1);$t->softDeletes();});
    Schema::create('tb_class',function(Blueprint $t){$t->id();$t->string('class_name');$t->integer('class_order');$t->softDeletes();});
    Schema::create('tb_session',function(Blueprint $t){$t->id();$t->string('session_short_name');$t->integer('session_order');$t->boolean('status')->default(1);$t->softDeletes();});
    Schema::create('tb_student',function(Blueprint $t){$t->id();$t->string('full_name_en');$t->string('gender');$t->boolean('status')->default(1);$t->softDeletes();});
    Schema::create('tb_student_enrollment',function(Blueprint $t){$t->id();foreach(['student_id','academic_year_id','campus_id','grade_id','class_id','session_id'] as $field)$t->integer($field);$t->string('student_type');$t->string('enrollment_status');$t->boolean('status')->default(1);$t->date('enrolled_on');$t->softDeletes();});
    DB::table('tb_academic_year')->insert([['id'=>1,'academic_year'=>'2025-2026','period_type'=>'regular'],['id'=>2,'academic_year'=>'2026-2027','period_type'=>'regular'],['id'=>3,'academic_year'=>'Summer 2026','period_type'=>'summer']]);
    DB::table('tb_school_info')->insert([['id'=>1,'campus_name_en'=>'STD'],['id'=>2,'campus_name_en'=>'BKK']]);
    DB::table('tb_grade')->insert(['id'=>12,'grade'=>'Grade 12','grade_short_name'=>'12','grade_order'=>12]);
    DB::table('tb_class')->insert(['id'=>1,'class_name'=>'A','class_order'=>1]);
    DB::table('tb_session')->insert(['id'=>1,'session_short_name'=>'M','session_order'=>1]);
    $this->make=function(string $status,string $gender='M',int $campus=1,int $year=1,string $type='old'){
        $student=DB::table('tb_student')->insertGetId(['full_name_en'=>'Statistics Student','gender'=>$gender]);
        return DB::table('tb_student_enrollment')->insertGetId(['student_id'=>$student,'academic_year_id'=>$year,'campus_id'=>$campus,'grade_id'=>12,'class_id'=>1,'session_id'=>1,'student_type'=>$type,'enrollment_status'=>$status,'enrolled_on'=>'2025-09-01']);
    };
    $user=Mockery::mock(User::class)->makePartial();$user->shouldReceive('isSuperAdmin')->andReturn(true);
    $this->request=Request::create('/reports');$this->request->setUserResolver(fn()=>$user);
    $this->invoke=fn($method,...$arguments)=>(new ReflectionMethod(ReportsController::class,$method))->invoke(new ReportsController,$this->request,...$arguments);
    $this->mock(StatisticsDetailWithdrawals::class)->shouldReceive('rows')->andReturn(collect());
});

it('retains Grade 12 graduates in both statistics totals with female and new student counts',function(){
    ($this->make)('graduated','F',1,1,'new');($this->make)('active');($this->make)('completed');
    foreach(['withdrawn','pending','cancelled','transferred'] as $status)($this->make)($status);
    ($this->make)('graduated','F',1,2);($this->make)('graduated','F',1,3);
    $filters=['academic_year_id'=>1,'period_type'=>'regular','month'=>'2026-06'];
    $summary=($this->invoke)('statistics',$filters);$detail=($this->invoke)('statisticsDetail',$filters);
    expect($summary['grandTotal'])->toBe(3)->and($summary['grandNewTotal'])->toBe(1)
        ->and($summary['columnTotals'])->toBe([3])->and($detail['totals']['total'])->toBe(3)
        ->and($detail['totals']['female'])->toBe(1)->and($detail['totals']['new'])->toBe(1)->and($detail['totals']['old'])->toBe(2);
});

it('keeps graduate only campuses available in statistics filters and respects campus permissions',function(){
    ($this->make)('graduated','F',2);($this->make)('active','M',1);
    $filters=['academic_year_id'=>1,'period_type'=>'regular','month'=>'2026-06'];
    foreach(['student-statistics','student-statistics-detail'] as $type)
        expect(($this->invoke)('campuses',$filters,$type)->pluck('id')->all())->toBe([2,1]);
    $filtered=($this->invoke)('statistics',[...$filters,'campus_id'=>2]);expect($filtered['grandTotal'])->toBe(1);
    $user=Mockery::mock(User::class)->makePartial();$user->shouldReceive('isSuperAdmin')->andReturn(false);
    $user->shouldReceive('accessibleCampuses')->andReturnUsing(fn()=>App\Models\SchoolInfo::where('id',1));
    $this->request->setUserResolver(fn()=>$user);
    expect(($this->invoke)('statistics',$filters)['grandTotal'])->toBe(1)
        ->and(($this->invoke)('statisticsDetail',$filters)['totals']['female'])->toBe(0)
        ->and(($this->invoke)('campuses',$filters,'student-statistics')->pluck('id')->all())->toBe([1]);
});

it('keeps graduated enrollments excluded from the ordinary student list query',function(){
    ($this->make)('graduated');($this->make)('active');
    expect(($this->invoke)('enrollments',['academic_year_id'=>1],'student-list')->withoutEagerLoads()->count())->toBe(1)
        ->and(($this->invoke)('enrollments',['academic_year_id'=>1],'student-statistics')->withoutEagerLoads()->count())->toBe(2);
});
