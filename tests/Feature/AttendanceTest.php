<?php

use App\Http\Controllers\AttendanceController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/../Fixtures/G12NationalExam.php';
it('converts legacy late marks to tardy without changing their historical details',function(){
    $old=['register_id'=>1,'academic_year_id'=>1,'student_id'=>1,'enrollment_id'=>1,'attendance_date'=>'2026-11-01','status'=>'L','missed_sessions'=>1,'remarks'=>'Late 40 mins','created_at'=>'2026-11-01 08:40:00','updated_at'=>'2026-11-01 08:40:00'];
    $id=DB::table('attendance_daily_marks')->insertGetId($old);
    $before=(array)DB::table('attendance_daily_marks')->where('id',$id)->first();
    $migration=require database_path('migrations/2026_11_12_000002_use_t_for_daily_tardy_attendance.php');$migration->up();$migration->up();
    expect((array)DB::table('attendance_daily_marks')->where('id',$id)->first())->toBe(array_replace($before,['status'=>'T']));
});

it('blocks manual daily attendance on weekends and configured public holidays without changing records',function(){
    $controller=app(\App\Http\Controllers\DailyAttendanceController::class);$admin=User::find(1);
    DB::table('attendance_calendars')->insert(['academic_year_id'=>1,'campus_id'=>1,'weekdays'=>json_encode([1,2,3,4,5]),'holidays'=>json_encode(['2026-11-02']),'holiday_descriptions'=>json_encode(['2026-11-02'=>'Public holiday test']),'version'=>0,'updated_by'=>1]);
    foreach(['2026-10-31'=>'Saturday','2026-11-01'=>'Sunday','2026-11-02'=>'Public holiday'] as $date=>$reason){
        $scope=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>$date];
        $data=$controller->show(g12Request($admin,$scope))->getData(true);
        expect($data['date_availability']['allowed'])->toBeFalse()->and($data['date_availability']['reason'])->toContain($reason);
        expect(fn()=>$controller->save(g12Request($admin,$scope+['edit_past'=>true,'version'=>0,'marks'=>[['student_id'=>1,'status'=>'P','missed_sessions'=>0]]])))->toThrow(ValidationException::class);
    }
    expect(DB::table('attendance_daily_marks')->count())->toBe(0)->and(DB::table('attendance_daily_registers')->count())->toBe(0);
    expect($controller->show(g12Request($admin,['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-03']))->getData(true)['date_availability']['allowed'])->toBeTrue();
});
it('allows configured Saturday and Sunday attendance but public holidays still take precedence',function(){
    $controller=app(\App\Http\Controllers\DailyAttendanceController::class);$admin=User::find(1);
    DB::table('attendance_calendars')->insert(['academic_year_id'=>1,'campus_id'=>1,'weekdays'=>json_encode([0,1,2,3,4,5,6]),'holidays'=>'[]','version'=>0,'updated_by'=>1]);
    foreach(['2026-10-31','2026-11-01'] as $date){
        $scope=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>$date];
        expect($controller->show(g12Request($admin,$scope))->getData(true)['date_availability']['allowed'])->toBeTrue();
        $controller->save(g12Request($admin,$scope+['edit_past'=>true,'version'=>0,'marks'=>[['student_id'=>1,'status'=>'P','missed_sessions'=>0]]]));
    }
    expect(DB::table('attendance_daily_marks')->count())->toBe(2);
    DB::table('attendance_calendars')->update(['holidays'=>json_encode(['2026-11-01'])]);
    $scope=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-01'];
    expect($controller->show(g12Request($admin,$scope))->getData(true)['date_availability']['allowed'])->toBeFalse();
    expect(fn()=>$controller->save(g12Request($admin,$scope+['edit_past'=>true,'version'=>1,'marks'=>[['student_id'=>1,'status'=>'UX','missed_sessions'=>1]]])))->toThrow(ValidationException::class);
    expect(DB::table('attendance_daily_marks')->where('attendance_date','2026-11-01')->value('status'))->toBe('P');
});
beforeEach(function(){
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-02 12:00:00','Asia/Bangkok'));
    createG12NationalSchema();
    Schema::table('users',fn(Blueprint $t)=>$t->unsignedBigInteger('position_id')->nullable());
    Schema::create('access_positions',function(Blueprint $t){$t->id();$t->string('name');});
    Schema::create('tb_family_member',function(Blueprint $t){$t->id();$t->string('full_name_en')->nullable();$t->string('full_name_kh')->nullable();$t->string('phone')->nullable();$t->string('relationship_type');$t->softDeletes();});
    Schema::create('tb_student_family_member',function(Blueprint $t){$t->integer('student_id');$t->integer('family_member_id');$t->string('relationship_type');$t->boolean('is_primary_contact')->default(false);$t->timestamps();});
    Schema::table('tb_student',fn(Blueprint $t)=>$t->string('family_number')->nullable());
    Schema::table('tb_family_member',function(Blueprint $t){$t->integer('family_id')->nullable();$t->integer('occupation_id')->nullable();});
    Schema::create('tb_family',function(Blueprint $t){$t->id();$t->string('family_number');$t->softDeletes();});
    Schema::create('tb_family_student',function(Blueprint $t){$t->integer('student_id');$t->integer('family_id');$t->string('relationship_type')->nullable();foreach(['is_primary_contact','has_pickup_authorization','has_portal_access'] as $column)$t->boolean($column)->default(false);$t->timestamps();});
    Schema::create('tb_session',function(Blueprint $t){$t->id();$t->string('session_short_name');$t->softDeletes();});
    Schema::create('tb_group',function(Blueprint $t){$t->id();$t->string('group_name');$t->softDeletes();});
    DB::table('tb_session')->insert(['id'=>1,'session_short_name'=>'III']);
    Schema::create('tb_academic_year',function(Blueprint $t){$t->id();$t->string('academic_year');$t->softDeletes();});
    Schema::create('tb_grade',function(Blueprint $t){$t->id();$t->string('grade');$t->string('grade_short_name')->nullable();$t->softDeletes();});
    Schema::create('tb_class',function(Blueprint $t){$t->id();$t->string('class_name');$t->integer('academic_year_id');$t->integer('grade_id')->nullable();$t->softDeletes();});
    Schema::table('tb_student',function(Blueprint $t){$t->string('full_name_kh')->nullable();});
    Schema::create('tb_student_enrollment',function(Blueprint $t){$t->id();$t->integer('student_id');$t->integer('campus_id');$t->integer('academic_year_id');$t->integer('class_id');$t->integer('grade_id')->nullable();$t->integer('session_id')->nullable()->default(1);$t->integer('group_id')->nullable();$t->string('enrollment_status');$t->date('enrolled_on')->nullable();$t->date('ended_on')->nullable();});
    (require database_path('migrations/2026_11_03_000002_create_student_attendance.php'))->up();
    (require database_path('migrations/2026_11_03_000003_create_daily_student_attendance.php'))->up();
    (require database_path('migrations/2026_11_03_000004_scope_daily_attendance_by_grade.php'))->up();
    (require database_path('migrations/2026_11_03_000005_add_daily_attendance_author.php'))->up();
    (require database_path('migrations/2026_11_03_000006_create_teaching_schedules.php'))->up();
    (require database_path('migrations/2026_11_03_000007_create_schedule_periods.php'))->up();
    (require database_path('migrations/2026_11_03_000008_add_daily_absent_periods.php'))->up();
    (require database_path('migrations/2026_11_03_000009_scope_periods_to_study_groups.php'))->up();
    (require database_path('migrations/2026_11_03_000010_configure_full_day_period_grades.php'))->up();
    (require database_path('migrations/2026_11_03_000011_create_attendance_leave.php'))->up();
    (require database_path('migrations/2026_11_03_000012_add_holiday_descriptions.php'))->up();
    DB::table('access_permissions')->insert(['code'=>'schedules.view','module'=>'schedules','action'=>'view','name'=>'Schedules']);
    foreach(['view','manage'] as $action)DB::table('access_permissions')->insert(['code'=>'attendance.'.$action,'module'=>'attendance','action'=>$action,'name'=>$action]);
    DB::table('tb_academic_year')->insert(['id'=>1,'academic_year'=>'2025-2026']);
    DB::table('tb_class')->insert(['id'=>1,'academic_year_id'=>1,'class_name'=>'12A']);
    DB::table('tb_student_enrollment')->insert(['id'=>1,'student_id'=>1,'campus_id'=>1,'academic_year_id'=>1,'class_id'=>1,'enrollment_status'=>'active','enrolled_on'=>'2025-01-01']);
    $ids=DB::table('access_permissions')->whereIn('code',['attendance.view','attendance.take'])->pluck('id');
    foreach($ids as $id)DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>$id,'allowed'=>true]);
    $this->assignment=DB::table('attendance_assignments')->insertGetId(['campus_id'=>1,'academic_year_id'=>1,'class_id'=>1,'teacher_id'=>2,'subject'=>'Mathematics','weekday'=>1,'starts_at'=>'08:00','ends_at'=>'09:00','active'=>true,'created_at'=>now(),'updated_at'=>now()]);
    $this->controller=app(AttendanceController::class);
});

it('lets all-campus Customer Service staff record daily attendance using their enabled role actions without Subject Attendance access',function(){
    foreach(App\Support\AttendancePermissions::catalog() as $action=>$name)DB::table('access_permissions')->insertOrIgnore(['code'=>'attendance.'.$action,'module'=>'attendance','action'=>$action,'name'=>$name]);
    DB::table('access_roles')->where('id',2)->update(['code'=>'customer-service','is_global'=>false]);
    DB::table('users')->where('id',2)->update(['is_global'=>true]);
    DB::table('access_user_roles')->insert(['user_id'=>2,'role_id'=>2,'campus_id'=>null]);
    DB::table('access_user_permission_overrides')->where('user_id',2)->delete();
    foreach(DB::table('access_permissions')->whereIn('code',['attendance.view','attendance.daily','attendance.create','attendance.edit'])->pluck('id') as $id)
        DB::table('access_role_permissions')->insert(['role_id'=>2,'permission_id'=>$id]);
    $staff=User::find(2);$controller=app(App\Http\Controllers\DailyAttendanceController::class);
    $scope=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-02'];
    $data=$controller->show(g12Request($staff,$scope))->getData(true);
    expect($data['permissions']['create'])->toBeTrue()->and($data['permissions']['edit'])->toBeTrue()
        ->and(App\Support\AttendancePermissions::allows($staff,'subject',1))->toBeFalse()
        ->and($data['permissions']['delete'])->toBeFalse();
    $controller->save(g12Request($staff,$scope+['version'=>0,'marks'=>[['student_id'=>1,'status'=>'P','missed_sessions'=>0]]]));
    expect(DB::table('attendance_daily_marks')->value('created_by'))->toBe(2);
    $controller->save(g12Request($staff,$scope+['version'=>1,'marks'=>[['student_id'=>1,'status'=>'T','missed_sessions'=>1]]]));
    expect(DB::table('attendance_daily_marks')->value('status'))->toBe('T');
});

it('keeps attendance role grants campus-scoped and respects disabled roles and user denials for all-campus staff',function(){
    foreach(App\Support\AttendancePermissions::catalog() as $action=>$name)if(!DB::table('access_permissions')->where('code','attendance.'.$action)->exists())
        DB::table('access_permissions')->insert(['code'=>'attendance.'.$action,'module'=>'attendance','action'=>$action,'name'=>$name]);
    DB::table('access_user_permission_overrides')->where('user_id',2)->delete();
    foreach(DB::table('access_permissions')->whereIn('code',['attendance.view','attendance.daily','attendance.create'])->pluck('id') as $id)
        DB::table('access_role_permissions')->insert(['role_id'=>2,'permission_id'=>$id]);
    DB::table('access_user_roles')->insert(['user_id'=>2,'role_id'=>2,'campus_id'=>1]);
    $staff=User::find(2);g12Request($staff);
    expect(App\Support\AttendancePermissions::allows($staff,'create',1))->toBeTrue()
        ->and(App\Support\AttendancePermissions::allows($staff,'create',2))->toBeFalse();
    DB::table('users')->where('id',2)->update(['is_global'=>true]);$staff=User::find(2);g12Request($staff);
    expect(App\Support\AttendancePermissions::allows($staff,'create',1))->toBeTrue()
        ->and(App\Support\AttendancePermissions::allows($staff,'create',2))->toBeFalse();
    DB::table('access_user_roles')->where('user_id',2)->update(['campus_id'=>null]);g12Request($staff);
    expect(App\Support\AttendancePermissions::allows($staff,'create',2))->toBeTrue();
    $permission=DB::table('access_permissions')->where('code','attendance.create')->value('id');
    DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>$permission,'allowed'=>false]);g12Request($staff);
    expect(App\Support\AttendancePermissions::allows($staff,'create',1))->toBeFalse();
    DB::table('access_user_permission_overrides')->where('user_id',2)->delete();
    DB::table('access_roles')->where('id',2)->update(['status'=>false]);g12Request($staff);
    expect(App\Support\AttendancePermissions::allows($staff,'create',1))->toBeFalse();
});

it('reports all statuses of a mixed attendance day and prevents a daily status from replacing its periods',function(){
    $admin=User::find(1);$daily=app(\App\Http\Controllers\DailyAttendanceController::class);
    $payload=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-02','version'=>0,
        'marks'=>[['student_id'=>1,'status'=>'EX','missed_sessions'=>2,'remarks'=>'Imported periods']]];
    $daily->save(g12Request($admin,$payload));
    $periods=[
        ['id'=>2,'name'=>'Period 1','session'=>'morning','starts_at'=>'08:00','ends_at'=>'08:50','attendance_status'=>'T','attendance_remarks'=>'Late first period'],
        ['id'=>3,'name'=>'Period 2','session'=>'morning','starts_at'=>'09:00','ends_at'=>'09:50','attendance_status'=>'EX','attendance_remarks'=>'Sick second period'],
    ];
    DB::table('attendance_daily_marks')->update(['absent_periods'=>json_encode($periods)]);
    $report=app(\App\Http\Controllers\AttendanceReportController::class);$filters=['academic_year_id'=>1,'campus_id'=>1,'student_id'=>1];
    $data=$report->details(g12Request($admin,$filters))->getData(true);
    expect($data['total'])->toBe(2)->and($data['totals'])->toBe(['P'=>0,'EX'=>1,'UX'=>0,'T'=>1])
        ->and(array_column($data['data'],'reason'))->toBe(['Late first period','Sick second period']);
    $statistics=$report->statistics(g12Request($admin,$filters))->getData(true)['data'][0];
    expect($statistics['EX'])->toBe(1)->and($statistics['T'])->toBe(1)->and($statistics['total_absent'])->toBe(1);
    $filtered=$report->details(g12Request($admin,$filters+['search'=>'Late']))->getData(true);
    expect($filtered['total'])->toBe(1)->and($filtered['data'][0]['status'])->toBe('T');
    $payload['version']=1;$payload['marks'][0]['status']='P';
    expect(fn()=>$daily->save(g12Request($admin,$payload)))->toThrow(ValidationException::class);
    expect(DB::table('attendance_daily_marks')->value('absent_periods'))->toBe(json_encode($periods));
    $periods[]=['id'=>4,'name'=>'Period 3','session'=>'morning','starts_at'=>'10:00','ends_at'=>'10:50','attendance_status'=>'T','attendance_remarks'=>'Late again'];
    DB::table('attendance_daily_marks')->update(['absent_periods'=>json_encode($periods),'missed_sessions'=>3]);
    $data=$report->details(g12Request($admin,$filters))->getData(true);
    expect($data['total'])->toBe(3)->and($data['totals']['T'])->toBe(2)->and($data['totals']['EX'])->toBe(1);
    $statistics=$report->statistics(g12Request($admin,$filters))->getData(true)['data'][0];
    expect($statistics['T'])->toBe(2)->and($statistics['EX'])->toBe(1);
});

function teachingScheduleInput(array $changes=[]): array {
    return array_replace(['campus_id'=>1,'academic_year_id'=>1,'class_id'=>1,'teacher_id'=>2,'subject'=>'Biology','weekday'=>1,'period_id'=>4,
        'starts_at'=>'10:00','ends_at'=>'11:00','effective_from'=>'2026-11-01','effective_until'=>'2027-06-30','version'=>0],$changes);
}

it('shares the default morning and afternoon periods and restricts their setup',function(){
    $controller=app(\App\Http\Controllers\SchedulePeriodController::class);
    $periods=$controller->listing(g12Request(User::find(1)))->getData(true)['periods'];
    expect($periods)->toHaveCount(8)
        ->and(collect($periods)->where('session','morning'))->toHaveCount(4)
        ->and(collect($periods)->where('session','afternoon'))->toHaveCount(4)
        ->and(substr($periods[0]['starts_at'],0,5))->toBe('08:00')
        ->and(substr($periods[7]['ends_at'],0,5))->toBe('16:50');
    expect(fn()=>$controller->listing(g12Request(User::find(2))))->toThrow(HttpException::class);
    expect(fn()=>$controller->save(g12Request(User::find(1),['version'=>0,'name'=>'Overlapping','session'=>'morning','starts_at'=>'08:20','ends_at'=>'08:40','display_order'=>1,'active'=>true,'applicable_groups'=>['M','III']])))->toThrow(ValidationException::class);
});

it('derives schedule times from shared periods and preserves published times when setup changes',function(){
    $controller=app(\App\Http\Controllers\TeachingScheduleController::class);$admin=User::find(1);
    $id=$controller->save(g12Request($admin,teachingScheduleInput(['starts_at'=>'01:00','ends_at'=>'02:00'])))->getData(true)['id'];
    expect(substr(DB::table('teaching_schedules')->where('id',$id)->value('starts_at'),0,5))->toBe('10:00');
    $controller->publish(g12Request($admin,['version'=>1]),$id);
    $draft=$controller->save(g12Request($admin,teachingScheduleInput(['weekday'=>2])))->getData(true)['id'];
    $setup=app(\App\Http\Controllers\SchedulePeriodController::class);
    $setup->save(g12Request($admin,['id'=>4,'version'=>1,'name'=>'Morning Period 4','session'=>'morning','starts_at'=>'10:00','ends_at'=>'10:45','display_order'=>4,'active'=>true,'applicable_groups'=>['M','III']]));
    expect(substr(DB::table('attendance_assignments')->where('schedule_id',$id)->value('ends_at'),0,5))->toBe('10:50');
    expect(fn()=>$controller->publish(g12Request($admin,['version'=>1]),$draft))->toThrow(HttpException::class);
    expect(fn()=>$setup->save(g12Request($admin,['id'=>4,'version'=>1,'name'=>'Stale','session'=>'morning','starts_at'=>'10:00','ends_at'=>'10:40','display_order'=>4,'active'=>true,'applicable_groups'=>['M','III']])))->toThrow(HttpException::class);
    DB::table('schedule_periods')->where('id',4)->update(['active'=>false]);
    expect(fn()=>$controller->save(g12Request($admin,teachingScheduleInput())))->toThrow(HttpException::class);
});

it('publishes scheduled teaching sessions automatically into attendance and hides drafts',function(){
    $controller=app(\App\Http\Controllers\TeachingScheduleController::class);
    $admin=User::find(1);$teacher=User::find(2);
    $permission=DB::table('access_permissions')->where('code','schedules.view')->value('id');
    DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>$permission,'allowed'=>true]);
    $id=$controller->save(g12Request($admin,teachingScheduleInput()))->getData(true)['id'];
    expect(DB::table('attendance_assignments')->where('schedule_id',$id)->exists())->toBeFalse();
    expect($controller->listing(g12Request($teacher,['academic_year_id'=>1]))->getData(true)['schedules'])->toBe([]);
    $controller->publish(g12Request($admin,['version'=>1]),$id);
    expect($controller->listing(g12Request($teacher,['academic_year_id'=>1]))->getData(true)['schedules'])->toHaveCount(1);
    $filters=['date'=>'2026-11-02','academic_year_id'=>1,'mode'=>'mine'];
    $sessions=$this->controller->list(g12Request($teacher,$filters))->getData(true)['sessions'];
    expect(collect($sessions)->where('subject','Biology'))->toHaveCount(1);
    $filters['date']='2026-10-26';
    expect(collect($this->controller->list(g12Request($teacher,$filters))->getData(true)['sessions'])->where('subject','Biology'))->toHaveCount(0);
    $assignment=DB::table('attendance_assignments')->where('schedule_id',$id)->value('id');
    expect(fn()=>$this->controller->show(g12Request($teacher,['date'=>'2026-10-26']),$assignment))->toThrow(HttpException::class);
    expect(fn()=>$controller->publish(g12Request($admin,['version'=>1]),$id))->toThrow(HttpException::class);
});

it('rejects overlapping publication and unauthorized schedule changes',function(){
    $controller=app(\App\Http\Controllers\TeachingScheduleController::class);
    expect(fn()=>$controller->save(g12Request(User::find(2),teachingScheduleInput())))->toThrow(HttpException::class);
    $id=$controller->save(g12Request(User::find(1),teachingScheduleInput(['period_id'=>2])))->getData(true)['id'];
    expect(fn()=>$controller->publish(g12Request(User::find(1),['version'=>1]),$id))->toThrow(ValidationException::class);
    expect(DB::table('teaching_schedules')->where('id',$id)->value('status'))->toBe('draft');
    expect(DB::table('attendance_assignments')->where('schedule_id',$id)->count())->toBe(0);
});

it('revises published schedules without changing historical attendance',function(){
    $controller=app(\App\Http\Controllers\TeachingScheduleController::class);$admin=User::find(1);
    $id=$controller->save(g12Request($admin,teachingScheduleInput()))->getData(true)['id'];
    $controller->publish(g12Request($admin,['version'=>1]),$id);
    $assignment=DB::table('attendance_assignments')->where('schedule_id',$id)->value('id');
    $this->controller->save(g12Request(User::find(2),['date'=>'2026-11-02','version'=>0,'submit'=>true,'marks'=>[['student_id'=>1,'status'=>'present','late_minutes'=>0]]]),$assignment);
    expect(fn()=>$controller->save(g12Request($admin,teachingScheduleInput(['id'=>$id,'version'=>2]))))->toThrow(HttpException::class);
    $revision=$controller->save(g12Request($admin,teachingScheduleInput(['replaces_id'=>$id,'effective_from'=>'2026-11-09','period_id'=>5])))->getData(true)['id'];
    $controller->publish(g12Request($admin,['version'=>1]),$revision);
    expect(DB::table('attendance_assignments')->where('id',$assignment)->value('effective_until'))->toBe('2026-11-08');
    expect($this->controller->show(g12Request(User::find(2),['date'=>'2026-11-02']),$assignment)->getData(true)['students'][0]['mark']['status'])->toBe('present');
    $filters=['date'=>'2026-11-09','academic_year_id'=>1,'mode'=>'mine'];
    $sessions=collect($this->controller->list(g12Request(User::find(2),$filters))->getData(true)['sessions'])->where('subject','Biology');
    expect($sessions)->toHaveCount(1)->and($sessions->first()['starts_at'])->toStartWith('11:00');
});

it('rejects a revision that would overwrite recorded attendance',function(){
    $controller=app(\App\Http\Controllers\TeachingScheduleController::class);$admin=User::find(1);
    $id=$controller->save(g12Request($admin,teachingScheduleInput()))->getData(true)['id'];
    $controller->publish(g12Request($admin,['version'=>1]),$id);
    $assignment=DB::table('attendance_assignments')->where('schedule_id',$id)->value('id');
    DB::table('attendance_sessions')->insert(['assignment_id'=>$assignment,'attendance_date'=>'2026-11-09','status'=>'draft','created_at'=>now(),'updated_at'=>now()]);
    $revision=$controller->save(g12Request($admin,teachingScheduleInput(['replaces_id'=>$id,'effective_from'=>'2026-11-09'])))->getData(true)['id'];
    expect(fn()=>$controller->publish(g12Request($admin,['version'=>1]),$revision))->toThrow(HttpException::class);
    expect(DB::table('attendance_assignments')->where('id',$assignment)->value('effective_until'))->toBe('2027-06-30');
    expect(DB::table('teaching_schedules')->where('id',$revision)->value('status'))->toBe('draft');
});

it('keeps grade-specific schedule rosters separate for shared class letters',function(){
    DB::table('tb_grade')->insert([['id'=>1,'grade'=>'Grade 1','grade_short_name'=>'1'],['id'=>2,'grade'=>'Grade 2','grade_short_name'=>'2']]);
    DB::table('tb_class')->where('id',1)->update(['class_name'=>'A']);
    DB::table('tb_student_enrollment')->where('student_id',1)->update(['grade_id'=>1]);
    DB::table('tb_student')->insert(['id'=>2,'student_id'=>'002','full_name_en'=>'GRADE TWO']);
    DB::table('tb_student_enrollment')->insert(['student_id'=>2,'campus_id'=>1,'academic_year_id'=>1,'class_id'=>1,'grade_id'=>2,'enrollment_status'=>'active']);
    $controller=app(\App\Http\Controllers\TeachingScheduleController::class);$admin=User::find(1);
    $id=$controller->save(g12Request($admin,teachingScheduleInput(['grade_id'=>1])))->getData(true)['id'];
    $controller->publish(g12Request($admin,['version'=>1]),$id);
    $assignment=DB::table('attendance_assignments')->where('schedule_id',$id)->value('id');
    $students=$this->controller->show(g12Request(User::find(2),['date'=>'2026-11-02']),$assignment)->getData(true)['students'];
    expect($students)->toHaveCount(1)->and($students[0]['student_id'])->toBe(1);
});

it('restricts teachers to their sessions and campus admins to accessible campuses',function(){
    $teacher=User::find(2);
    $meta=$this->controller->meta(g12Request($teacher,[]))->getData(true);
    expect($meta['campuses'])->toHaveCount(1)->and($meta['manage_campuses'])->toBe([]);
    $register=$this->controller->show(g12Request($teacher,['date'=>'2026-11-02']),$this->assignment)->getData(true);
    expect($register['students'])->toHaveCount(1)->and($register['students'][0]['mark'])->toBeNull();
    $sessions=$this->controller->list(g12Request($teacher,['date'=>'2026-11-02','academic_year_id'=>1,'mode'=>'mine']))->getData(true);
    expect($sessions['sessions'])->toHaveCount(1);
    $other=DB::table('attendance_assignments')->insertGetId(['campus_id'=>2,'academic_year_id'=>1,'class_id'=>1,'teacher_id'=>1,'subject'=>'English','weekday'=>1,'starts_at'=>'09:00','ends_at'=>'10:00','active'=>true]);
    expect(fn()=>$this->controller->show(g12Request($teacher,['date'=>'2026-11-02']),$other))->toThrow(\Illuminate\Database\RecordNotFoundException::class);
    expect($this->controller->list(g12Request($teacher,['date'=>'2026-11-02','academic_year_id'=>1,'mode'=>'campus']))->getData(true)['sessions'])->toBe([]);
});

it('displays grade and class together without duplicating an existing grade prefix',function(){
    DB::table('tb_grade')->insert(['id'=>1,'grade'=>'Grade 12','grade_short_name'=>'12']);
    DB::table('tb_class')->where('id',1)->update(['grade_id'=>1,'class_name'=>'A']);
    $request=g12Request(User::find(1),[]);
    expect($this->controller->meta($request)->getData(true)['classes'][0]['class_name'])->toBe('12A');
    DB::table('tb_class')->where('id',1)->update(['class_name'=>'12A']);
    expect($this->controller->meta($request)->getData(true)['classes'][0]['class_name'])->toBe('12A');
});

it('separates grades sharing the same letter class in the daily dropdown and register',function(){
    DB::table('tb_grade')->insert([['id'=>1,'grade'=>'Grade 1','grade_short_name'=>'1'],['id'=>2,'grade'=>'Grade 2','grade_short_name'=>'2']]);
    DB::table('tb_class')->where('id',1)->update(['class_name'=>'A','grade_id'=>null]);
    DB::table('tb_student_enrollment')->where('id',1)->update(['grade_id'=>1]);
    DB::table('tb_student')->insert(['id'=>2,'student_id'=>'S2','full_name_en'=>'GRADE TWO']);
    DB::table('tb_student_enrollment')->insert(['student_id'=>2,'campus_id'=>1,'academic_year_id'=>1,'class_id'=>1,'grade_id'=>2,'enrollment_status'=>'active','enrolled_on'=>'2025-01-01']);
    $admin=User::find(1);$meta=$this->controller->meta(g12Request($admin,[]))->getData(true);
    expect(array_column($meta['class_scopes'],'label'))->toBe(['1A','2A']);
    $controller=app(\App\Http\Controllers\DailyAttendanceController::class);
    $scope=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-02'];
    expect(fn()=>$controller->show(g12Request($admin,$scope)))->toThrow(ValidationException::class);
    expect($controller->show(g12Request($admin,$scope+['grade_id'=>1]))->getData(true)['students'])->toHaveCount(1)
        ->and($controller->show(g12Request($admin,$scope+['grade_id'=>2]))->getData(true)['students'][0]['name'])->toBe('GRADE TWO');
});

it('saves drafts once locks submissions and requires a reason for admin corrections',function(){
    $teacher=User::find(2);$input=['date'=>'2026-11-02','version'=>0,'submit'=>false,'marks'=>[['student_id'=>1,'status'=>'late','late_minutes'=>12,'note'=>'Bus delay']]];
    $this->controller->save(g12Request($teacher,$input),$this->assignment);
    expect(DB::table('attendance_sessions')->count())->toBe(1)->and(DB::table('attendance_marks')->value('late_minutes'))->toBe(12);
    expect(fn()=>$this->controller->save(g12Request($teacher,$input),$this->assignment))->toThrow(HttpException::class);
    $input['version']=1;$input['submit']=true;
    $this->controller->save(g12Request($teacher,$input),$this->assignment);
    expect(DB::table('attendance_sessions')->value('status'))->toBe('submitted');
    $input['version']=2;
    expect(fn()=>$this->controller->save(g12Request($teacher,$input),$this->assignment))->toThrow(HttpException::class);
    expect(fn()=>$this->controller->reopen(g12Request($teacher,['date'=>'2026-11-02','reason'=>'Correct status']),$this->assignment))->toThrow(HttpException::class);
    $this->controller->reopen(g12Request(User::find(1),['date'=>'2026-11-02','reason'=>'Parent confirmed medical leave']),$this->assignment);
    expect(DB::table('attendance_sessions')->value('status'))->toBe('draft')->and(DB::table('attendance_events')->count())->toBe(3);
});

it('rejects outsiders unmarked submissions and overlapping assignments',function(){
    $input=['date'=>'2026-11-02','version'=>0,'submit'=>true,'marks'=>[['student_id'=>1,'status'=>null,'late_minutes'=>0]]];
    expect(fn()=>$this->controller->save(g12Request(User::find(2),$input),$this->assignment))->toThrow(ValidationException::class);
    $input['marks'][0]['student_id']=999;$input['marks'][0]['status']='present';
    expect(fn()=>$this->controller->save(g12Request(User::find(2),$input),$this->assignment))->toThrow(ValidationException::class);
    $assignment=['campus_id'=>1,'academic_year_id'=>1,'class_id'=>1,'teacher_id'=>2,'subject'=>'Science','weekday'=>1,'starts_at'=>'08:30','ends_at'=>'09:30'];
    expect(fn()=>$this->controller->assign(g12Request(User::find(1),$assignment)))->toThrow(ValidationException::class);
});

it('reports session counts without leaking another campus and preserves history on deactivation',function(){
    $teacher=User::find(2);
    $this->controller->save(g12Request($teacher,['date'=>'2026-11-02','version'=>0,'submit'=>true,'marks'=>[['student_id'=>1,'status'=>'absent','late_minutes'=>0,'note'=>'Parent contacted']]]),$this->assignment);
    $filters=['academic_year_id'=>1,'from'=>'2026-11-01','to'=>'2026-11-03'];
    $report=$this->controller->history(g12Request($teacher,$filters))->getData(true);
    expect($report['history'])->toHaveCount(1)->and((int)$report['history'][0]['absent'])->toBe(1);
    $this->controller->assignmentStatus(g12Request(User::find(1),['active'=>false]),$this->assignment);
    expect($this->controller->list(g12Request($teacher,['academic_year_id'=>1,'date'=>'2026-11-02','mode'=>'mine']))->getData(true)['sessions'])->toBe([])
        ->and($this->controller->history(g12Request($teacher,$filters))->getData(true)['history'])->toHaveCount(1);
    $csv=$this->controller->history(g12Request($teacher,$filters+['format'=>'csv']));
    expect($csv->headers->get('Content-Type'))->toContain('text/csv');
});

it('records daily admin attendance without teacher sessions and counts multiple missed sessions once',function(){
    DB::table('attendance_assignments')->delete();
    $controller=app(\App\Http\Controllers\DailyAttendanceController::class);
    $scope=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-02'];
    $admin=User::find(1);
    expect($controller->show(g12Request($admin,$scope))->getData(true)['students'])->toHaveCount(1);
    $input=$scope+['version'=>0,'marks'=>[['student_id'=>1,'status'=>'EX','missed_sessions'=>3,'remarks'=>'Medical appointment; missed three sessions']]];
    $controller->save(g12Request($admin,$input));
    expect(DB::table('attendance_daily_marks')->count())->toBe(1)
        ->and(DB::table('attendance_daily_marks')->value('missed_sessions'))->toBe(3);
    expect(fn()=>$controller->save(g12Request($admin,$input)))->toThrow(HttpException::class);
    $input['version']=1;$input['marks'][0]['status']='P';
    $controller->save(g12Request($admin,$input));
    expect(DB::table('attendance_daily_marks')->count())->toBe(1)
        ->and(DB::table('attendance_daily_marks')->value('missed_sessions'))->toBe(0)
        ->and(DB::table('attendance_daily_events')->count())->toBe(2);
    DB::table('tb_class')->insert(['id'=>2,'class_name'=>'12B','academic_year_id'=>1]);
    DB::table('tb_student_enrollment')->insert(['student_id'=>1,'campus_id'=>1,'academic_year_id'=>1,'class_id'=>2,'enrollment_status'=>'active','enrolled_on'=>'2025-01-01']);
    $other=$scope;$other['class_id']=2;
    expect($controller->show(g12Request($admin,$other))->getData(true)['students'][0]['other_class'])->toBeTrue();
    $input['class_id']=2;$input['version']=0;
    expect(fn()=>$controller->save(g12Request($admin,$input)))->toThrow(ValidationException::class);
});

it('autosaves marked students without marking or overwriting the remaining students',function(){
    DB::table('tb_student')->insert(['id'=>2,'full_name_en'=>'SECOND STUDENT','student_id'=>'SECOND']);
    DB::table('tb_student_enrollment')->insert(['student_id'=>2,'campus_id'=>1,'academic_year_id'=>1,'class_id'=>1,'enrollment_status'=>'active','enrolled_on'=>'2025-01-01']);
    $controller=app(\App\Http\Controllers\DailyAttendanceController::class);
    $scope=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-02'];
    $input=$scope+['version'=>0,'partial'=>true,'marks'=>[['student_id'=>1,'status'=>'P','missed_sessions'=>0]]];
    $result=$controller->save(g12Request(User::find(1),$input))->getData(true);
    expect($result['version'])->toBe(1)->and(DB::table('attendance_daily_marks')->count())->toBe(1);
    $input['version']=1;$input['marks']=[['student_id'=>2,'status'=>'EX','missed_sessions'=>2]];
    $controller->save(g12Request(User::find(1),$input));
    expect(DB::table('attendance_daily_marks')->count())->toBe(2)
        ->and(DB::table('attendance_daily_marks')->where('student_id',1)->value('status'))->toBe('P');
    expect(fn()=>$controller->save(g12Request(User::find(1),$input)))->toThrow(HttpException::class);
});

it('displays family contacts and preserves the original attendance author and date',function(){
    DB::table('access_positions')->insert(['id'=>1,'name'=>'Campus Administrator']);
    DB::table('users')->where('id',1)->update(['position_id'=>1]);
    DB::table('tb_student')->where('id',1)->update(['photo_path'=>'students/photo.webp']);
    foreach(['mother','father'] as $index=>$relationship){
        DB::table('tb_family_member')->insert(['id'=>$index+1,'full_name_en'=>ucfirst($relationship),'phone'=>'012345678','relationship_type'=>$relationship]);
        DB::table('tb_student_family_member')->insert(['student_id'=>1,'family_member_id'=>$index+1,'relationship_type'=>$relationship]);
    }
    $controller=app(\App\Http\Controllers\DailyAttendanceController::class);
    $scope=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-02'];
    $input=$scope+['version'=>0,'marks'=>[['student_id'=>1,'status'=>'P','missed_sessions'=>0]]];
    $controller->save(g12Request(User::find(1),$input));
    DB::table('attendance_daily_marks')->update(['created_at'=>'2026-11-02 08:00:00']);
    $input['version']=1;$input['marks'][0]['status']='T';
    $controller->save(g12Request(User::find(1),$input));
    $student=$controller->show(g12Request(User::find(1),$scope))->getData(true)['students'][0];
    expect($student['photo_url'])->toEndWith('/storage/students/photo.webp')
        ->and($student['mother']['name'])->toBe('Mother')
        ->and($student['father']['phone'])->toBe('012345678')
        ->and($student['added_by']['name'])->toBe('National Exam Admin')
        ->and($student['added_by']['position'])->toBe('Campus Administrator')
        ->and($student['added_by']['date'])->toBe('02-Nov-2026 08:00');
    config(['student_photos.cloud_serve'=>true]);
    $cloudStudent=$controller->show(g12Request(User::find(1),$scope))->getData(true)['students'][0];
    expect($cloudStudent['photo_url'])->toContain('/student-photos/1/image','signature=')->not->toContain('/storage/');
});

it('reads current enrollment family contacts instead of stale direct parent links',function($linkType){
    DB::table('tb_family')->insert(['id'=>1,'family_number'=>'F001']);
    DB::table('tb_student')->where('id',1)->update(['family_number'=>'F001']);
    if($linkType==='family link')DB::table('tb_family_student')->insert(['student_id'=>1,'family_id'=>1]);
    DB::table('tb_family_member')->insert([
        ['id'=>1,'family_id'=>null,'relationship_type'=>'father','full_name_en'=>'Old Father','full_name_kh'=>null,'phone'=>'011111111'],
        ['id'=>2,'family_id'=>1,'relationship_type'=>'father','full_name_en'=>'Current Father','full_name_kh'=>'Father Khmer','phone'=>'022222222'],
        ['id'=>3,'family_id'=>1,'relationship_type'=>'mother','full_name_en'=>'Current Mother','full_name_kh'=>null,'phone'=>'033333333'],
    ]);
    DB::table('tb_student_family_member')->insert(['student_id'=>1,'family_member_id'=>1,'relationship_type'=>'father']);
    $controller=app(\App\Http\Controllers\DailyAttendanceController::class);
    $scope=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-02'];
    $read=fn()=>$controller->show(g12Request(User::find(1),$scope))->getData(true)['students'][0];
    $student=$read();
    expect($student['father'])->toBe(['name'=>'Father Khmer','phone'=>'022222222'])
        ->and($student['mother'])->toBe(['name'=>'Current Mother','phone'=>'033333333']);
    DB::table('tb_family_member')->where('id',2)->update(['full_name_kh'=>'Updated Father','phone'=>'044444444']);
    expect($read()['father'])->toBe(['name'=>'Updated Father','phone'=>'044444444'])
        ->and(DB::table('tb_student_family_member')->count())->toBe(1)
        ->and(DB::table('attendance_daily_marks')->count())->toBe(0);
})->with(['family link','family number only']);

it('autosaves absent periods, counts them once per day and preserves their historical times',function(){
    DB::table('tb_grade')->insert(['id'=>1,'grade'=>'Grade 4','grade_short_name'=>'4']);
    DB::table('tb_student_enrollment')->where('student_id',1)->update(['grade_id'=>1]);
    $controller=app(\App\Http\Controllers\DailyAttendanceController::class);$admin=User::find(1);
    $scope=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-02'];
    $input=$scope+['version'=>0,'partial'=>true,'marks'=>[['student_id'=>1,'status'=>'EX','missed_sessions'=>99,'absent_period_ids'=>[2,3],'remarks'=>'Missed the first two periods']]];
    $controller->save(g12Request($admin,$input));
    $student=$controller->show(g12Request($admin,$scope))->getData(true)['students'][0];
    expect($student['mark']['missed_sessions'])->toBe(2)
        ->and($student['mark']['absent_periods'])->toHaveCount(2)
        ->and($student['mark']['absent_periods'][0]['starts_at'])->toBe('08:00')
        ->and(DB::table('attendance_daily_marks')->count())->toBe(1);
    DB::table('schedule_periods')->where('id',2)->update(['active'=>false,'starts_at'=>'08:10']);
    $input['version']=1;$controller->save(g12Request($admin,$input));
    $student=$controller->show(g12Request($admin,$scope))->getData(true)['students'][0];
    expect($student['mark']['absent_periods'][0]['starts_at'])->toBe('08:00');
    $input['version']=2;$input['marks'][0]['absent_period_ids']=[999];
    expect(fn()=>$controller->save(g12Request($admin,$input)))->toThrow(ValidationException::class);
    $input['marks'][0]['status']='P';$input['marks'][0]['absent_period_ids']=[];
    $controller->save(g12Request($admin,$input));
    $student=$controller->show(g12Request($admin,$scope))->getData(true)['students'][0];
    expect($student['mark']['missed_sessions'])->toBe(0)->and($student['mark']['absent_periods'])->toBe([]);
});

it('limits absent periods to each enrollment study group',function(){
    DB::table('tb_session')->insert([['id'=>2,'session_short_name'=>'M'],['id'=>3,'session_short_name'=>'A']]);
    $controller=app(\App\Http\Controllers\DailyAttendanceController::class);$admin=User::find(1);
    $scope=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-02'];
    foreach([2=>'M',3=>'A',1=>'III'] as $sessionId=>$group){
        DB::table('tb_student_enrollment')->where('student_id',1)->update(['session_id'=>$sessionId]);
        $student=$controller->show(g12Request($admin,$scope))->getData(true)['students'][0];
        expect($student['study_group'])->toBe($group);
        $allowed=DB::table('schedule_periods')->where('active',true)->whereNull('deleted_at')->get()->filter(fn($period)=>\App\Support\AttendanceStudyGroup::allows($period,$group));
        expect($allowed)->toHaveCount($group==='III'?7:4);
    }
    DB::table('tb_student_enrollment')->where('student_id',1)->update(['session_id'=>2]);
    $afternoon=DB::table('schedule_periods')->where('starts_at','16:00')->value('id');
    $input=$scope+['version'=>0,'partial'=>true,'marks'=>[['student_id'=>1,'status'=>'UX','missed_sessions'=>1,'absent_period_ids'=>[$afternoon]]]];
    expect(fn()=>$controller->save(g12Request($admin,$input)))->toThrow(ValidationException::class);
    expect(DB::table('attendance_daily_marks')->count())->toBe(0);
    DB::table('tb_student_enrollment')->where('student_id',1)->update(['session_id'=>null]);
    expect($controller->show(g12Request($admin,$scope))->getData(true)['students'][0]['study_group'])->toBeNull();
    expect(fn()=>$controller->save(g12Request($admin,$input)))->toThrow(ValidationException::class);
});

it('limits full-day nursery through grade three to six periods and retains seven for grades four through twelve',function(){
    $controller=app(\App\Http\Controllers\DailyAttendanceController::class);$admin=User::find(1);
    $scope=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-02'];
    foreach(['N','K1','K2','K3','1','2','3','4','12'] as $index=>$grade){
        DB::table('tb_grade')->insert(['id'=>$index+1,'grade'=>'Grade '.$grade,'grade_short_name'=>$grade]);
        DB::table('tb_student_enrollment')->where('student_id',1)->update(['grade_id'=>$index+1]);
        $student=$controller->show(g12Request($admin,$scope))->getData(true)['students'][0];
        expect($student['allowed_period_ids'])->toHaveCount(in_array($grade,['4','12'])?7:6);
        $eleven=DB::table('schedule_periods')->where('starts_at','11:00')->value('id');
        expect(in_array($eleven,$student['allowed_period_ids']))->toBe(in_array($grade,['4','12']));
    }
    DB::table('tb_student_enrollment')->where('student_id',1)->update(['grade_id'=>1]);
    $input=$scope+['version'=>0,'marks'=>[['student_id'=>1,'status'=>'UX','missed_sessions'=>1,'absent_period_ids'=>[$eleven]]]];
    expect(fn()=>$controller->save(g12Request($admin,$input)))->toThrow(ValidationException::class);
});

it('allows create-only staff to fill blank WIS attendance for yesterday and seven days ago but protects saved and older records',function(){
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-03 12:00:00','Asia/Bangkok'));
    (require database_path('migrations/2026_11_04_000001_add_attendance_permissions.php'))->up();
    attendanceGrant(2,['create']);
    $controller=app(\App\Http\Controllers\DailyAttendanceController::class);$user=User::find(2);
    $scope=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'version'=>0,'partial'=>true,'marks'=>[['student_id'=>1,'status'=>'P','missed_sessions'=>0]]];
    foreach(['2026-11-02','2026-10-27'] as $date){
        $input=$scope+['date'=>$date];
        expect($controller->show(g12Request($user,$input))->getData(true)['recent_entry'])->toBeTrue();
        $controller->save(g12Request($user,$input));
        expect(fn()=>$controller->save(g12Request($user,array_replace($input,['version'=>1]))))->toThrow(HttpException::class);
    }
    expect(DB::table('attendance_daily_marks')->count())->toBe(2);
    expect(fn()=>$controller->save(g12Request($user,$scope+['date'=>'2026-10-26'])))->toThrow(HttpException::class);
    expect(fn()=>$controller->save(g12Request($user,$scope+['date'=>'2026-11-04'])))->toThrow(HttpException::class);
    expect(fn()=>$controller->save(g12Request($user,array_replace($scope,['campus_id'=>2,'date'=>'2026-11-02']))))->toThrow(HttpException::class);
});

it('lets the remaining Nursery students save when one student is recorded in another class',function(){
    DB::table('tb_grade')->insert(['id'=>1,'grade'=>'Nursery','grade_short_name'=>'N-']);
    DB::table('tb_student_enrollment')->where('id',1)->update(['grade_id'=>1]);
    DB::table('tb_class')->insert(['id'=>2,'class_name'=>'B','academic_year_id'=>1]);
    $controller=app(\App\Http\Controllers\DailyAttendanceController::class);$admin=User::find(1);
    $scope=['academic_year_id'=>1,'campus_id'=>1,'grade_id'=>1,'class_id'=>1,'date'=>'2026-11-02'];
    $controller->save(g12Request($admin,$scope+['version'=>0,'partial'=>true,'marks'=>[['student_id'=>1,'status'=>'P','missed_sessions'=>0]]]));
    $original=(array)DB::table('attendance_daily_marks')->where('student_id',1)->first();
    DB::table('tb_student_enrollment')->where('id',1)->update(['class_id'=>2]);
    DB::table('tb_student')->insert(['id'=>2,'full_name_en'=>'SECOND NURSERY STUDENT','student_id'=>'N2']);
    DB::table('tb_student_enrollment')->insert(['student_id'=>2,'campus_id'=>1,'academic_year_id'=>1,'class_id'=>2,'grade_id'=>1,'enrollment_status'=>'active']);
    $scope['class_id']=2;
    $students=collect($controller->show(g12Request($admin,$scope))->getData(true)['students'])->keyBy('id');
    expect($students[1]['other_class'])->toBeTrue()->and($students[2]['other_class'])->toBeFalse();
    $controller->save(g12Request($admin,$scope+['version'=>0,'partial'=>true,'marks'=>[['student_id'=>2,'status'=>'T','missed_sessions'=>1]]]));
    expect(DB::table('attendance_daily_marks')->where('student_id',2)->value('status'))->toBe('T')
        ->and((array)DB::table('attendance_daily_marks')->where('student_id',1)->first())->toBe($original);
    expect(fn()=>$controller->save(g12Request($admin,$scope+['version'=>1,'partial'=>true,'marks'=>[['student_id'=>1,'status'=>'EX','missed_sessions'=>1]]])))->toThrow(ValidationException::class);
});

it('orders daily grade choices from Nursery through kindergarten and numbered grades',function(){
    Schema::table('tb_grade',fn(Blueprint $t)=>$t->integer('grade_order')->nullable());
    $labels=['N-','K1-','K2-','K3-','1','2','10'];
    foreach($labels as $index=>$label){
        DB::table('tb_grade')->insert(['id'=>$index+1,'grade'=>$label,'grade_short_name'=>$label,'grade_order'=>$index+1]);
        DB::table('tb_student_enrollment')->insert(['student_id'=>1,'campus_id'=>1,'academic_year_id'=>1,'class_id'=>1,'grade_id'=>$index+1,'enrollment_status'=>'active']);
    }
    DB::table('tb_student_enrollment')->whereNull('grade_id')->delete();
    DB::table('tb_class')->where('id',1)->update(['class_name'=>'A']);
    $meta=$this->controller->meta(g12Request(User::find(1),[]))->getData(true);
    expect(array_column($meta['class_scopes'],'label'))->toBe(['N-A','K1-A','K2-A','K3-A','1A','2A','10A']);
});

it('records Nursery N-A and N-B daily attendance with present tardy and absent statuses',function(){
    DB::table('tb_grade')->insert(['id'=>1,'grade'=>'Nursery','grade_short_name'=>'N-']);
    DB::table('tb_class')->where('id',1)->update(['class_name'=>'A']);
    DB::table('tb_class')->insert(['id'=>2,'academic_year_id'=>1,'class_name'=>'B']);
    DB::table('tb_student_enrollment')->where('id',1)->update(['grade_id'=>1]);
    $controller=app(\App\Http\Controllers\DailyAttendanceController::class);$admin=User::find(1);
    foreach([1,2] as $classId){
        DB::table('tb_student_enrollment')->where('id',1)->update(['class_id'=>$classId]);
        foreach(['P','T','EX','UX'] as $index=>$status){
            $date='2026-11-'.str_pad((string)(2+$index),2,'0',STR_PAD_LEFT);
            $scope=['academic_year_id'=>1,'campus_id'=>1,'grade_id'=>1,'class_id'=>$classId,'date'=>$date];
            $this->travelTo(\Carbon\CarbonImmutable::parse($date.' 12:00:00','Asia/Bangkok'));
            $student=$controller->show(g12Request($admin,$scope))->getData(true)['students'][0];
            expect($student['allowed_period_ids'])->toHaveCount(6);
            $controller->save(g12Request($admin,$scope+['version'=>0,'partial'=>true,'marks'=>[['student_id'=>1,'status'=>$status,'missed_sessions'=>$status==='P'?0:1,'absent_period_ids'=>$status==='P'?[]:[$student['allowed_period_ids'][0]]]]]));
            expect(DB::table('attendance_daily_marks')->where('attendance_date',$date)->value('status'))->toBe($status);
        }
        DB::table('attendance_daily_marks')->delete();DB::table('attendance_daily_events')->delete();DB::table('attendance_daily_registers')->delete();
    }
});

it('requires explicit edit mode for past dates and rejects future dates even in edit mode',function(){
    $controller=app(\App\Http\Controllers\DailyAttendanceController::class);$admin=User::find(1);
    $input=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-10-23','version'=>0,'partial'=>true,'marks'=>[['student_id'=>1,'status'=>'P','missed_sessions'=>0]]];
    expect(fn()=>$controller->save(g12Request($admin,$input)))->toThrow(HttpException::class);
    $input['edit_past']=true;$controller->save(g12Request($admin,$input));
    expect(DB::table('attendance_daily_marks')->value('status'))->toBe('P');
    $input['version']=1;$input['marks'][0]['status']='EX';unset($input['edit_past']);
    expect(fn()=>$controller->save(g12Request($admin,$input)))->toThrow(HttpException::class);
    $input['edit_past']=true;$controller->save(g12Request($admin,$input));
    expect(DB::table('attendance_daily_marks')->value('status'))->toBe('EX');
    $input['date']='2026-11-03';$input['version']=0;
    expect(fn()=>$controller->save(g12Request($admin,$input)))->toThrow(HttpException::class);
});

it('applies present only to blank students while preserving every recorded status',function(){
    for($id=2;$id<=5;$id++){
        DB::table('tb_student')->insert(['id'=>$id,'student_id'=>'S'.$id,'full_name_en'=>'Student '.$id]);
        DB::table('tb_student_enrollment')->insert(['student_id'=>$id,'campus_id'=>1,'academic_year_id'=>1,'class_id'=>1,'enrollment_status'=>'active']);
    }
    $controller=app(\App\Http\Controllers\DailyAttendanceController::class);$admin=User::find(1);
    $statuses=['P','EX','UX','T'];
    $input=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-02','version'=>0,'partial'=>true,
        'marks'=>array_map(fn($index)=>['student_id'=>$index+1,'status'=>$statuses[$index],'missed_sessions'=>0,'remarks'=>'Original note'],range(0,3))];
    $controller->save(g12Request($admin,$input));
    $input['version']=1;$input['only_blank']=true;
    $input['marks']=array_map(fn($id)=>['student_id'=>$id,'status'=>'P','missed_sessions'=>0],range(1,5));
    $controller->save(g12Request($admin,$input));
    expect(DB::table('attendance_daily_marks')->orderBy('student_id')->pluck('status')->all())->toBe(['P','EX','UX','T','P']);
    expect(DB::table('attendance_daily_marks')->where('student_id',2)->value('remarks'))->toBe('Original note');
});

it('restricts daily attendance to campus admins and rejects invalid daily statuses',function(){
    $controller=app(\App\Http\Controllers\DailyAttendanceController::class);
    $scope=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-02'];
    expect(fn()=>$controller->show(g12Request(User::find(2),$scope)))->toThrow(HttpException::class);
    $input=$scope+['version'=>0,'marks'=>[['student_id'=>1,'status'=>'absent','missed_sessions'=>1]]];
    expect(fn()=>$controller->save(g12Request(User::find(1),$input)))->toThrow(ValidationException::class);
    $input['marks'][0]['status']='UX';$input['marks'][0]['student_id']=999;
    expect(fn()=>$controller->save(g12Request(User::find(1),$input)))->toThrow(ValidationException::class);
});

it('reports daily exceptions with enrollment details and dependent options', function () {
    DB::table('tb_grade')->insert(['id'=>1,'grade'=>'Grade 1','grade_short_name'=>'1']);
    DB::table('tb_class')->where('id',1)->update(['class_name'=>'A','grade_id'=>1]);
    DB::table('tb_student_enrollment')->where('id',1)->update(['grade_id'=>1]);
    DB::table('tb_student')->where('id',1)->update(['photo_path'=>'students/test.webp','full_name_kh'=>"\u{179F}\u{17B7}\u{179F}\u{17D2}\u{179F}"]);
    $daily=app(\App\Http\Controllers\DailyAttendanceController::class);
    $admin=User::find(1);
    $daily->save(g12Request($admin,['academic_year_id'=>1,'campus_id'=>1,'grade_id'=>1,'class_id'=>1,'date'=>'2026-11-02','version'=>0,
        'marks'=>[['student_id'=>1,'status'=>'EX','missed_sessions'=>1,'remarks'=>'Medical leave']]]));
    $controller=app(\App\Http\Controllers\AttendanceReportController::class);
    $filters=['academic_year_id'=>1,'campus_id'=>1,'grade_class'=>'1:1','student_id'=>1];
    $options=$controller->options(g12Request($admin,$filters))->getData(true);
    expect(array_column($options['campuses'],'id'))->toBe([1])
        ->and($options['grades'][0]['label'])->toBe('1A')
        ->and($options['students'][0]['id'])->toBe(1);
    $result=$controller->details(g12Request($admin,$filters))->getData(true);
    expect($result['total'])->toBe(1)->and($result['per_page'])->toBe(15)
        ->and($result['data'][0]['reason'])->toBe('Medical leave')
        ->and($result['data'][0]['grade'])->toBe('BCH-1A-III')
        ->and($result['data'][0]['academic_year'])->toBe('2025-2026')
        ->and($result['data'][0]['photo_url'])->toContain('students/test.webp');
    expect($controller->details(g12Request($admin,$filters+['search'=>'unmatched']))->getData(true)['total'])->toBe(0);
    expect(fn()=>$controller->details(g12Request($admin,array_replace($filters,['campus_id'=>2]))))->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect($controller->details(g12Request($admin,$filters+['date_from'=>'2026-11-03','date_to'=>'2026-11-04']))->getData(true)['total'])->toBe(0);
    expect($controller->details(g12Request($admin,$filters+['date_from'=>'2026-11-02','date_to'=>'2026-11-02']))->getData(true)['total'])->toBe(1);
    expect(fn()=>$controller->details(g12Request($admin,$filters+['date_from'=>'2026-11-03','date_to'=>'2026-11-02'])))->toThrow(ValidationException::class);
    expect($controller->details(g12Request($admin,$filters+['date_to'=>'2026-11-02']))->getData(true)['total'])->toBe(1);
    expect($controller->details(g12Request($admin,$filters))->getData(true)['student']['student_code'])->toBe('00123');
    expect($controller->details(g12Request($admin,$filters))->getData(true)['totals'])->toBe(['P'=>0,'EX'=>1,'UX'=>0,'T'=>0]);
    expect($controller->details(g12Request($admin,$filters+['date_from'=>'2026-11-03']))->getData(true)['totals']['EX'])->toBe(0);
    DB::table('attendance_daily_marks')->update(['status'=>'P']);
    expect($controller->details(g12Request($admin,$filters))->getData(true)['totals']['P'])->toBe(1);
    expect($controller->details(g12Request($admin,$filters))->getData(true)['total'])->toBe(0);
});

it('protects daily attendance reports from unauthorized campus access', function () {
    $controller=app(\App\Http\Controllers\AttendanceReportController::class);
    $user=User::find(2);
    expect(fn()=>$controller->details(g12Request($user,['academic_year_id'=>1])))->toThrow(ValidationException::class);
    $permission=DB::table('access_permissions')->where('code','attendance.manage')->value('id');
    DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>$permission,'allowed'=>true]);
    $user=User::find(2);
    expect($controller->options(g12Request($user,['academic_year_id'=>1,'campus_id'=>2]))->getData(true)['campuses'])->toHaveCount(1);
    expect($controller->options(g12Request($user,['academic_year_id'=>1]))->getData(true)['campuses'])->toHaveCount(1);
});

it('exports the selected students complete absent record with School Logo 1', function () {
    $admin=User::find(1);
    app(\App\Http\Controllers\DailyAttendanceController::class)->save(g12Request($admin,[
        'academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-02','version'=>0,
        'marks'=>[['student_id'=>1,'status'=>'EX','missed_sessions'=>1,'remarks'=>'Medical leave']],
    ]));
    $mark=(array)DB::table('attendance_daily_marks')->first();unset($mark['id']);
    for($day=1;$day<=15;$day++)DB::table('attendance_daily_marks')->insert(array_replace($mark,['attendance_date'=>'2026-10-'.str_pad($day,2,'0',STR_PAD_LEFT)]));
    $image=imagecreatetruecolor(4,4);ob_start();imagepng($image);$png=ob_get_clean();imagedestroy($image);
    $logo='data:image/png;base64,'.base64_encode($png);
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->with(1)->andReturn($logo);
    $controller=app(\App\Http\Controllers\AttendanceReportController::class);
    $filters=['academic_year_id'=>1,'campus_id'=>1,'student_id'=>1,'page'=>2,'per_page'=>15];
    $print=$controller->export(g12Request($admin,$filters),'print');
    expect($print->getContent())->toContain('School Logo 1','Student Absent Record','02-Nov-2026','01-Oct-2026','Total Absent')->not->toContain('Total Present');
    $excel=$controller->export(g12Request($admin,$filters),'xlsx');
    $path=tempnam(sys_get_temp_dir(),'attendance-export-test-');file_put_contents($path,$excel->getContent());
    try {
        $zip=new \ZipArchive();$zip->open($path);
        $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
        expect($sheet)->toContain('01-Oct-2026','02-Nov-2026','Medical leave')
            ->and($zip->getFromName('xl/media/image1.png'))->not->toBeFalse();
        $dom=new \DOMDocument();expect($dom->loadXML($sheet))->toBeTrue();$zip->close();
    } finally {unlink($path);}
    $pdf=$controller->export(g12Request($admin,$filters),'pdf');
    expect($pdf->getContent())->toStartWith('%PDF-')->and($pdf->headers->get('Content-Type'))->toBe('application/pdf');
    $limited=$controller->export(g12Request($admin,$filters+['date_from'=>'2026-11-01']),'print');
    expect($limited->getContent())->not->toContain('01-Oct-2026');
    expect($controller->export(g12Request(User::find(2),$filters),'xlsx')->getStatusCode())->toBe(200);
});

it('summarizes student absences once with late records separate and zero counts included', function () {
    $admin=User::find(1);
    app(\App\Http\Controllers\DailyAttendanceController::class)->save(g12Request($admin,[
        'academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-02','version'=>0,
        'marks'=>[['student_id'=>1,'status'=>'EX','missed_sessions'=>1,'remarks'=>'Leave']],
    ]));
    $mark=(array)DB::table('attendance_daily_marks')->first();unset($mark['id']);
    foreach(['2026-11-01'=>'UX','2026-10-31'=>'T','2026-10-30'=>'P'] as $date=>$status)
        DB::table('attendance_daily_marks')->insert(array_replace($mark,['attendance_date'=>$date,'status'=>$status]));
    DB::table('tb_student')->insert(['id'=>2,'student_id'=>'002','full_name_en'=>'No absences']);
    DB::table('tb_student_enrollment')->insert(['student_id'=>2,'campus_id'=>1,'academic_year_id'=>1,'class_id'=>1,'enrollment_status'=>'active']);
    $controller=app(\App\Http\Controllers\AttendanceReportController::class);
    $filters=['academic_year_id'=>1,'campus_id'=>1];
    $result=$controller->statistics(g12Request($admin,$filters))->getData(true);
    expect($result['total'])->toBe(2)->and($result['per_page'])->toBe(15)
        ->and($result['data'][0]['total_absent'])->toBe(2)
        ->and($result['data'][0]['EX'])->toBe(1)->and($result['data'][0]['UX'])->toBe(1)->and($result['data'][0]['T'])->toBe(1)
        ->and($result['data'][1]['total_absent'])->toBe(0)->and($result['data'][1]['T'])->toBe(0);
    expect($controller->statistics(g12Request($admin,$filters+['student_id'=>1]))->getData(true)['total'])->toBe(1);
    $ranged=$controller->statistics(g12Request($admin,$filters+['student_id'=>1,'date_from'=>'2026-11-02','date_to'=>'2026-11-02']))->getData(true);
    expect($ranged['data'][0]['total_absent'])->toBe(1)->and($ranged['data'][0]['EX'])->toBe(1)
        ->and($ranged['data'][0]['UX'])->toBe(0)->and($ranged['data'][0]['T'])->toBe(0);
    expect($controller->statistics(g12Request($admin,$filters+['date_from'=>'2026-11-03']))->getData(true)['data'][0]['total_absent'])->toBe(0);
    expect(fn()=>$controller->statistics(g12Request($admin,$filters+['date_from'=>'2026-11-03','date_to'=>'2026-11-02'])))->toThrow(ValidationException::class);
    expect($controller->statistics(g12Request($admin,$filters+['grade_class'=>'0:999']))->getData(true)['total'])->toBe(0);
    expect($controller->statistics(g12Request($admin,array_replace($filters,['campus_id'=>2])))->getData(true)['total'])->toBe(0);
    DB::table('tb_academic_year')->insert(['id'=>2,'academic_year'=>'2026-2027']);
    expect($controller->statistics(g12Request($admin,['academic_year_id'=>2]))->getData(true)['total'])->toBe(0);
    expect($controller->statistics(g12Request(User::find(2),$filters))->getData(true)['total'])->toBe(2);
});

it('exports filtered absence statistics as A4 print Excel and PDF across all pages', function () {
    DB::table('tb_grade')->insert(['id'=>2,'grade'=>'Grade 2','grade_short_name'=>'2']);
    DB::table('tb_class')->where('id',1)->update(['class_name'=>'B','grade_id'=>2]);
    DB::table('tb_student_enrollment')->where('id',1)->update(['grade_id'=>2]);
    for($id=2;$id<=16;$id++){
        DB::table('tb_student')->insert(['id'=>$id,'student_id'=>'TEST'.str_pad($id,3,'0',STR_PAD_LEFT),'full_name_en'=>'Report Student '.$id]);
        DB::table('tb_student_enrollment')->insert(['student_id'=>$id,'campus_id'=>1,'academic_year_id'=>1,'class_id'=>1,'grade_id'=>2,'enrollment_status'=>'active']);
    }
    $image=imagecreatetruecolor(4,4);ob_start();imagepng($image);$png=ob_get_clean();imagedestroy($image);
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->with(1)->andReturn('data:image/png;base64,'.base64_encode($png));
    $controller=app(\App\Http\Controllers\AttendanceReportController::class);$admin=User::find(1);
    $filters=['academic_year_id'=>1,'campus_id'=>1,'grade_class'=>'2:1','date_from'=>'2026-11-10','date_to'=>'2026-11-30','page'=>2,'per_page'=>15];
    $print=$controller->statisticsExport(g12Request($admin,$filters),'print');
    expect($print->getContent())->toContain('Student Absence Report - Grade 2B','School Logo 1','10-Nov-2026 to 30-Nov-2026','Academic Year:','Campus:','Report Student 2','Report Student 16','Total Tardy','Total Excused','Total Unexcused','Total Absent');
    $excel=$controller->statisticsExport(g12Request($admin,$filters),'xlsx');
    $path=tempnam(sys_get_temp_dir(),'attendance-statistics-test-');file_put_contents($path,$excel->getContent());
    try {
        $zip=new \ZipArchive();$zip->open($path);$sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
        expect($sheet)->toContain('Report Student 2','Report Student 16','orientation="landscape"','Total Tardy','10-Nov-2026 to 30-Nov-2026')
            ->and($zip->getFromName('xl/media/image1.png'))->not->toBeFalse();
        $dom=new \DOMDocument();expect($dom->loadXML($sheet))->toBeTrue();
        expect($zip->getFromName('xl/workbook.xml'))->toContain('8:$8');$zip->close();
    } finally {unlink($path);}
    expect($controller->statisticsExport(g12Request($admin,$filters),'pdf')->getContent())->toStartWith('%PDF-');
    $single=$controller->statisticsExport(g12Request($admin,$filters+['student_id'=>2]),'print')->getContent();
    expect($single)->toContain('Report Student 2')->not->toContain('Report Student 16');
    DB::table('tb_grade')->insert(['id'=>1,'grade'=>'Grade 1','grade_short_name'=>'1']);
    DB::table('tb_class')->insert(['id'=>2,'academic_year_id'=>1,'grade_id'=>1,'class_name'=>'A']);
    DB::table('tb_student_enrollment')->where('student_id',16)->update(['grade_id'=>1,'class_id'=>2]);
    $allGrades=$filters;unset($allGrades['grade_class']);
    $grouped=$controller->statisticsExport(g12Request($admin,$allGrades),'print')->getContent();
    expect($grouped)->toContain('Grade: All Grades','Grade: 1A','Grade: 2B','statistics-grade-header')
        ->and(strpos($grouped,'Grade: 1A'))->toBeLessThan(strpos($grouped,'Grade: 2B'));
    expect($print->getContent())->not->toContain('statistics-grade-header');
    expect($controller->statisticsExport(g12Request(User::find(2),$filters),'pdf')->getStatusCode())->toBe(200);
});

function attendanceGrant(int $userId, array $actions, bool $allowed=true): void {
    foreach($actions as $action)DB::table('access_user_permission_overrides')->updateOrInsert(
        ['user_id'=>$userId,'permission_id'=>DB::table('access_permissions')->where('code','attendance.'.$action)->value('id')],
        ['allowed'=>$allowed,'created_at'=>now(),'updated_at'=>now()]);
}

it('enforces separate daily create edit delete rights and retains deletion audit history', function () {
    (require database_path('migrations/2026_11_04_000001_add_attendance_permissions.php'))->up();
    $controller=app(\App\Http\Controllers\DailyAttendanceController::class);$user=User::find(2);
    $scope=['academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-02'];
    $input=$scope+['version'=>0,'partial'=>true,'marks'=>[['student_id'=>1,'status'=>'P','missed_sessions'=>0,'remarks'=>'']]];
    expect($controller->show(g12Request($user,$scope))->getData(true)['permissions']['create'])->toBeFalse();
    expect(fn()=>$controller->save(g12Request($user,$input)))->toThrow(HttpException::class);
    attendanceGrant(2,['create']);$controller->save(g12Request($user,$input));
    expect(DB::table('attendance_daily_marks')->value('status'))->toBe('P');
    $input['version']=1;$input['marks'][0]['status']='EX';
    expect(fn()=>$controller->save(g12Request($user,$input)))->toThrow(HttpException::class);
    attendanceGrant(2,['edit']);$controller->save(g12Request($user,$input));
    expect(DB::table('attendance_daily_marks')->value('status'))->toBe('EX');
    $delete=$scope+['student_id'=>1,'version'=>2,'reason'=>'Duplicate entry corrected'];
    expect(fn()=>$controller->delete(g12Request($user,$delete)))->toThrow(HttpException::class);
    attendanceGrant(2,['delete']);$controller->delete(g12Request($user,$delete));
    expect(DB::table('attendance_daily_marks')->count())->toBe(0)
        ->and(DB::table('attendance_daily_events')->count())->toBe(3)
        ->and(DB::table('attendance_daily_events')->orderByDesc('id')->value('details'))->toContain('Duplicate entry corrected','deleted');
    foreach(['show','save','delete'] as $action)expect(fn()=>$controller->$action(g12Request($user,array_replace($action==='delete'?$delete:($action==='save'?$input:$scope),['campus_id'=>2]))))->toThrow(HttpException::class);
});

it('filters attendance report options records totals and exports by the displayed study group', function () {
    $admin=User::find(1);$controller=app(\App\Http\Controllers\AttendanceReportController::class);
    DB::table('tb_session')->insert([['id'=>2,'session_short_name'=>' m '],['id'=>3,'session_short_name'=>'A']]);
    DB::table('tb_group')->insert([['id'=>1,'group_name'=>'Ⅲ'],['id'=>2,'group_name'=>'A']]);
    // The session takes precedence over the legacy group field.
    DB::table('tb_student_enrollment')->where('id',1)->update(['group_id'=>2]);
    foreach([2=>'AFTERNOON ONLY',3=>'LEGACY FULL DAY'] as $id=>$name){
        DB::table('tb_student')->insert(['id'=>$id,'student_id'=>'GROUP'.$id,'full_name_en'=>$name]);
        DB::table('tb_student_enrollment')->insert(['id'=>$id,'student_id'=>$id,'campus_id'=>1,'academic_year_id'=>1,'class_id'=>1,'session_id'=>$id===2?3:null,'group_id'=>$id===3?1:null,'enrollment_status'=>'active']);
    }
    // A student with attendance in two groups must only contribute marks from the selected group.
    app(\App\Http\Controllers\DailyAttendanceController::class)->save(g12Request($admin,[
        'academic_year_id'=>1,'campus_id'=>1,'class_id'=>1,'date'=>'2026-11-02','version'=>0,
        'marks'=>[['student_id'=>1,'status'=>'EX','missed_sessions'=>1,'remarks'=>'Full day absence'],['student_id'=>2,'status'=>'P','missed_sessions'=>0],['student_id'=>3,'status'=>'P','missed_sessions'=>0]],
    ]));
    DB::table('tb_student_enrollment')->insert(['id'=>4,'student_id'=>1,'campus_id'=>1,'academic_year_id'=>1,'class_id'=>1,'session_id'=>2,'enrollment_status'=>'active']);
    $mark=(array)DB::table('attendance_daily_marks')->where('student_id',1)->first();unset($mark['id']);
    DB::table('attendance_daily_marks')->insert(array_replace($mark,['enrollment_id'=>4,'attendance_date'=>'2026-11-01','status'=>'UX','remarks'=>'Morning absence']));
    $filters=['academic_year_id'=>1,'campus_id'=>1,'grade_class'=>'0:1'];
    foreach(['detail','statistics'] as $report){
        $options=$controller->options(g12Request($admin,$filters+['report'=>$report,'group'=>'III']))->getData(true);
        expect(array_column($options['groups'],'id'))->toBe(['M','A','III'])
            ->and(array_column($options['students'],'id'))->toBe([1,3]);
        expect($controller->options(g12Request($admin,$filters+['report'=>$report,'group'=>'M']))->getData(true)['students'])->toHaveCount(1);
    }
    $statistics=$controller->statistics(g12Request($admin,$filters+['group'=>'M']))->getData(true);
    expect($statistics['total'])->toBe(1)->and($statistics['data'][0]['group'])->toBe('M')
        ->and($statistics['data'][0]['EX'])->toBe(0)->and($statistics['data'][0]['UX'])->toBe(1);
    expect($controller->statistics(g12Request($admin,$filters+['group'=>'III']))->getData(true)['total'])->toBe(2);
    $detail=$controller->details(g12Request($admin,$filters+['student_id'=>1,'group'=>'III']))->getData(true);
    expect($detail['total'])->toBe(1)->and($detail['totals']['EX'])->toBe(1)->and($detail['totals']['UX'])->toBe(0);
    expect($controller->details(g12Request($admin,$filters+['student_id'=>1,'group'=>'M']))->getData(true)['data'][0]['reason'])->toBe('Morning absence');
    expect(fn()=>$controller->statistics(g12Request($admin,$filters+['group'=>'INVALID'])))->toThrow(ValidationException::class);
    $this->mock(\App\Support\ScholarshipExport::class)->shouldReceive('reportLogo')->with(1)->andReturn('');
    expect($controller->statisticsExport(g12Request($admin,$filters+['group'=>'III']),'print')->getContent())->toContain('LEGACY FULL DAY')->not->toContain('AFTERNOON ONLY');
    expect($controller->export(g12Request($admin,$filters+['student_id'=>1,'group'=>'M']),'print')->getContent())->toContain('Morning absence')->not->toContain('Full day absence');
});

it('permits campus report readers to see all campuses without granting cross campus changes', function () {
    (require database_path('migrations/2026_11_04_000001_add_attendance_permissions.php'))->up();
    DB::table('tb_student')->insert(['id'=>2,'student_id'=>'OTHER002','full_name_en'=>'Other Campus Student']);
    DB::table('tb_student_enrollment')->insert(['student_id'=>2,'campus_id'=>2,'academic_year_id'=>1,'class_id'=>1,'enrollment_status'=>'active']);
    $daily=app(\App\Http\Controllers\DailyAttendanceController::class);
    $scope=['academic_year_id'=>1,'campus_id'=>2,'class_id'=>1,'date'=>'2026-11-02'];
    $daily->save(g12Request(User::find(1),$scope+['version'=>0,'marks'=>[['student_id'=>2,'status'=>'UX','missed_sessions'=>1,'remarks'=>'Absent']]]));
    $user=User::find(2);$controller=app(\App\Http\Controllers\AttendanceReportController::class);
    expect($controller->options(g12Request($user,['academic_year_id'=>1]))->getData(true)['campuses'])->toHaveCount(2);
    $filters=['academic_year_id'=>1,'campus_id'=>2,'student_id'=>2];
    expect($controller->details(g12Request($user,$filters))->getData(true)['data'][0]['status'])->toBe('UX')
        ->and($controller->statistics(g12Request($user,$filters))->getData(true)['data'][0]['total_absent'])->toBe(1)
        ->and($controller->export(g12Request($user,$filters),'print')->getStatusCode())->toBe(200);
    attendanceGrant(2,['print'],false);
    expect(fn()=>$controller->export(g12Request($user,$filters),'print'))->toThrow(HttpException::class);
    expect(fn()=>$controller->statisticsExport(g12Request($user,$filters),'print'))->toThrow(HttpException::class);
    attendanceGrant(2,['detail'],false);
    expect(fn()=>$controller->details(g12Request($user,$filters)))->toThrow(HttpException::class);
    expect(fn()=>$controller->options(g12Request($user,$filters)))->toThrow(HttpException::class);
    expect($controller->options(g12Request($user,$filters+['report'=>'statistics']))->getData(true)['students'])->toHaveCount(1);
    attendanceGrant(2,['create','edit','delete']);
    expect(fn()=>$daily->save(g12Request($user,$scope+['version'=>1,'marks'=>[['student_id'=>2,'status'=>'P','missed_sessions'=>0]]])))->toThrow(HttpException::class);
    DB::table('users')->where('id',2)->update(['is_global'=>true]);$central=User::find(2);
    $daily->save(g12Request($central,$scope+['version'=>1,'marks'=>[['student_id'=>2,'status'=>'P','missed_sessions'=>0]]]));
    expect(DB::table('attendance_daily_marks')->value('status'))->toBe('P');
    attendanceGrant(2,['edit'],false);
    expect(fn()=>$daily->save(g12Request($central,$scope+['version'=>2,'marks'=>[['student_id'=>2,'status'=>'EX','missed_sessions'=>1]]])))->toThrow(HttpException::class);
});

it('requires parent menu permissions and exposes all attendance controls in the permission tree', function () {
    (require database_path('migrations/2026_11_04_000001_add_attendance_permissions.php'))->up();
    $permissions=\App\Models\Permission::all();
    $tree=\App\Support\PermissionHierarchy::tree($permissions)['attendance'];
    expect(array_keys($tree['modules']))->toBe(['attendance.subject','attendance.daily','attendance.reports','attendance.settings','attendance.transfer']);
    expect($tree['modules']['attendance.transfer']['actions']->pluck('code')->all())->toContain('attendance.import','attendance.export');
    expect($tree['modules']['attendance.daily']['actions']->pluck('code')->all())->toContain('attendance.create','attendance.edit','attendance.delete');
    attendanceGrant(2,['reports'],false);
    expect(\App\Support\AttendancePermissions::allows(User::find(2),'statistics'))->toBeFalse();
    $normalized=\App\Support\PermissionHierarchy::normalizeIds($permissions->whereIn('code',['attendance.view','attendance.statistics'])->pluck('id')->all(),$permissions);
    expect($normalized)->not->toContain($permissions->firstWhere('code','attendance.statistics')->id);
});

it('limits calendar changes to permitted campus and settings tabs', function () {
    (require database_path('migrations/2026_11_04_000001_add_attendance_permissions.php'))->up();
    attendanceGrant(2,['settings','weekdays','calendar-manage']);
    $user=User::find(2);$controller=app(\App\Http\Controllers\AttendanceLeaveController::class);$service=app(\App\Services\AttendanceLeave::class);
    $scope=['academic_year_id'=>1,'campus_id'=>1];
    $body=$scope+['weekdays'=>[1,2,3,4,5,6],'holidays'=>['2026-11-09'],'holiday_descriptions'=>['2026-11-09'=>'Not permitted'],'version'=>0];
    $controller->calendar(g12Request($user,$body,'/attendance/calendar','POST'),$service);
    expect($service->calendar(1,1)['weekdays'])->toBe([1,2,3,4,5,6])->and($service->calendar(1,1)['holidays'])->toBe([]);
    expect(fn()=>$controller->calendar(g12Request($user,array_replace($body,['campus_id'=>2]),'/attendance/calendar','POST'),$service))->toThrow(HttpException::class);
    attendanceGrant(2,['calendar-manage'],false);
    expect(fn()=>$controller->calendar(g12Request($user,array_replace($body,['version'=>1]),'/attendance/calendar','POST'),$service))->toThrow(HttpException::class);
});
