<?php

use App\Http\Controllers\ReportsController;
use App\Http\Middleware\EnsureAcademicReportPermission;
use App\Models\Permission;
use App\Models\User;
use App\Support\AcademicReportPermissions;
use App\Support\PermissionHierarchy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    Schema::create('users', function (Blueprint $t) {
        $t->id(); $t->string('name'); $t->integer('active_campus_id')->nullable(); $t->integer('department_id')->nullable(); $t->boolean('is_global')->default(false);
    });
    Schema::create('access_roles', function (Blueprint $t) {
        $t->id(); $t->string('code'); $t->string('name'); $t->integer('status')->default(1); $t->boolean('is_global')->default(false); $t->boolean('is_system')->default(false); $t->integer('department_id')->nullable(); $t->softDeletes(); $t->timestamps();
    });
    Schema::create('access_permissions', function (Blueprint $t) {
        $t->id(); $t->string('code')->unique(); $t->string('name'); $t->string('module'); $t->string('action'); $t->timestamps();
    });
    Schema::create('access_user_roles', function (Blueprint $t) {
        $t->integer('user_id'); $t->integer('role_id'); $t->integer('campus_id')->nullable(); $t->timestamps();
    });
    foreach (['access_role_permissions'=>'role_id','access_department_permissions'=>'department_id','access_user_permission_overrides'=>'user_id'] as $table=>$owner) {
        Schema::create($table, function (Blueprint $t) use ($owner) {
            $t->integer($owner); $t->integer('permission_id'); $t->unique([$owner,'permission_id']); $t->timestamps();
            if ($owner==='user_id') $t->boolean('allowed');
        });
    }
    Schema::create('access_departments', function (Blueprint $t) {
        $t->id(); $t->string('name'); $t->integer('status')->default(1); $t->softDeletes();
    });
    Schema::create('tb_school_info', function (Blueprint $t) {
        $t->id(); $t->string('campus_name_en'); $t->integer('status')->default(1); $t->softDeletes();
    });
    Schema::create('access_user_campuses', function (Blueprint $t) {
        $t->integer('user_id'); $t->integer('campus_id'); $t->boolean('is_primary')->default(true); $t->timestamp('assigned_at')->nullable(); $t->timestamps();
    });
    DB::table('tb_school_info')->insert(['id'=>2,'campus_name_en'=>'BCH']);
    DB::table('access_user_campuses')->insert(['user_id'=>1,'campus_id'=>2]);
    DB::table('users')->insert(['id'=>1,'name'=>'Registrar','active_campus_id'=>2]);
    DB::table('access_roles')->insert([
        ['id'=>1,'code'=>'registrar','name'=>'Registrar'],
        ['id'=>2,'code'=>'super-admin','name'=>'Super Administrator'],
    ]);
    DB::table('access_user_roles')->insert(['user_id'=>1,'role_id'=>1,'campus_id'=>2]);
    DB::table('access_permissions')->insert([
        ['code'=>'reports.view','module'=>'reports','action'=>'view','name'=>'View Reports'],
        ['code'=>'reports.export','module'=>'reports','action'=>'export','name'=>'Export Reports'],
        ['code'=>'reports.k3.edit-template','module'=>'reports.k3','action'=>'edit-template','name'=>'K3 Certificate: Edit Template'],
    ]);
    $this->migration=require database_path('migrations/2026_10_07_000002_add_academic_report_tab_permissions.php');
    $this->grant=function (array $codes, string $source='user') {
        foreach (DB::table('access_permissions')->whereIn('code',$codes)->pluck('id') as $id) {
            if ($source==='role') DB::table('access_role_permissions')->updateOrInsert(['role_id'=>1,'permission_id'=>$id],[]);
            elseif ($source==='department') DB::table('access_department_permissions')->updateOrInsert(['department_id'=>1,'permission_id'=>$id],[]);
            else DB::table('access_user_permission_overrides')->updateOrInsert(['user_id'=>1,'permission_id'=>$id],['allowed'=>true]);
        }
    };
    $this->checkRoute=function (string $url, string $method='GET') {
        $request=Request::create($url,$method);
        $route=app('router')->getRoutes()->match($request);
        $request->setRouteResolver(fn()=>$route);
        $request->setUserResolver(fn()=>User::findOrFail(1));
        expect($route->gatherMiddleware())->toContain(EnsureAcademicReportPermission::class);
        return (new EnsureAcademicReportPermission)->handle($request,fn()=>response('Allowed'));
    };
});

it('lists MoEYS code regeneration as a separate opt-in action under its report tab',function(){
    $this->migration->up();
    (require database_path('migrations/2026_12_01_000001_add_student_id_book_code_regeneration.php'))->up();
    (require database_path('migrations/2026_12_01_000002_add_id_book_generate_and_all_campus_permissions.php'))->up();
    $permissions=Permission::all();$code=\App\Support\StudentIdBookCodes::REGENERATE;
    $tree=PermissionHierarchy::tree($permissions);
    expect($tree['reports']['modules']['reports.student-id-books-moeys']['actions']->pluck('code')->all())->toContain($code,\App\Support\StudentIdBookCodes::GENERATE,\App\Support\StudentIdBookCodes::VIEW_ALL_CAMPUSES);
    $permission=$permissions->firstWhere('code',$code);
    expect(DB::table('access_role_permissions')->where('permission_id',$permission->id)->count())->toBe(0)
        ->and(DB::table('access_department_permissions')->where('permission_id',$permission->id)->count())->toBe(0)
        ->and(DB::table('access_user_permission_overrides')->where('permission_id',$permission->id)->count())->toBe(0);
    expect(PermissionHierarchy::normalizeIds([$permission->id],$permissions))->toBe([]);
    $actionIds=$permissions->whereIn('code',array_column(\App\Support\StudentIdBookCodes::catalog(),'code'))->modelKeys();
    expect($actionIds)->toHaveCount(3)
        ->and(DB::table('access_role_permissions')->whereIn('permission_id',$actionIds)->count())->toBe(0)
        ->and(DB::table('access_department_permissions')->whereIn('permission_id',$actionIds)->count())->toBe(0)
        ->and(DB::table('access_user_permission_overrides')->whereIn('permission_id',$actionIds)->count())->toBe(0);
});

it('lists every Student ID Card action on the permission page without replacing existing grants', function () {
    Permission::create(['code' => 'students.view', 'module' => 'students', 'action' => 'view', 'name' => 'View Students']);
    $edit = Permission::create([
        'code' => 'student-id-card-qr.edit-template', 'module' => 'student-id-card-qr', 'action' => 'edit-template', 'name' => 'Edit ID Card Template',
    ]);
    foreach (['access_role_permissions' => 'role_id', 'access_department_permissions' => 'department_id', 'access_user_permission_overrides' => 'user_id'] as $table => $owner) {
        $values = [$owner => 1, 'permission_id' => $edit->id];
        if ($owner === 'user_id') $values['allowed'] = false;
        DB::table($table)->insert($values);
    }
    $migration = require database_path('migrations/2026_10_09_000019_add_student_id_card_action_permissions.php');
    $migration->up();
    $migration->up();
    $permissions = Permission::all();
    $catalog = \App\Support\StudentIdCardPermissions::catalog();
    $tree = PermissionHierarchy::tree($permissions);
    $module = $tree['students']['modules']['student-id-card-qr'];
    expect($module['permission']->code)->toBe('student-id-card-qr.view')
        ->and($module['actions']->pluck('action')->sort()->values()->all())->toBe(collect(array_keys($catalog))->reject(fn ($action) => $action === 'view')->sort()->values()->all())
        ->and(Permission::where('module', 'student-id-card-qr')->count())->toBe(count($catalog))
        ->and(Permission::where('code', 'student-id-card-qr.edit-template')->value('id'))->toBe($edit->id);
    $ids = Permission::where('module', 'student-id-card-qr')->pluck('id');
    expect(DB::table('access_role_permissions')->where('role_id', 2)->whereIn('permission_id', $ids)->count())->toBe(count($catalog))
        ->and(DB::table('access_role_permissions')->where('role_id', 1)->whereIn('permission_id', $ids)->count())->toBe(1)
        ->and(DB::table('access_department_permissions')->where('department_id', 1)->where('permission_id', $edit->id)->count())->toBe(1)
        ->and((bool) DB::table('access_user_permission_overrides')->where('user_id', 1)->where('permission_id', $edit->id)->value('allowed'))->toBeFalse();
    $html = view('partials.permission-tree', [
        'permissionHierarchy' => $tree, 'permissionPrefix' => 'id-cards', 'assignedPermissions' => collect(),
    ])->render();
    foreach ($catalog as $action => $label) {
        if ($action === 'view') continue;
        expect($html)->toContain('student-id-card-qr.' . $action);
        expect($html)->toContain($label);
    }
    expect($html)->toContain('STU. ID CARD (QR)');
    expect(PermissionHierarchy::normalizeIds($ids->all(), $permissions))->toBeEmpty();
});

it('adds every tab to the permission hierarchy and nests certificate actions under their tab', function () {
    $this->migration->up();
    $permissions=Permission::all();
    $tree=PermissionHierarchy::tree($permissions);
    expect(array_keys($tree['reports']['modules']))->toBe(array_keys(AcademicReportPermissions::moduleLabels()))
        ->and($tree['reports']['modules_label'])->toBe('Report Types')
        ->and($tree['reports']['modules']['reports.k3']['actions']->pluck('code')->all())->toBe(['reports.k3.edit-template'])
        ->and(PermissionHierarchy::visibleIds($permissions))->toHaveCount(count(AcademicReportPermissions::REPORTS) + 3);
    $html=view('partials.permission-tree',[
        'permissionHierarchy'=>$tree,'permissionPrefix'=>'reports','assignedPermissions'=>collect(),
    ])->render();
    foreach (AcademicReportPermissions::labels() as $label) expect($html)->toContain(e(strtoupper($label)));
    expect($html)->toContain('Report Types','reports.k3.edit-template');
});

it('preserves legacy role department and user report grants without adding certificate edit rights', function () {
    foreach (['role','department','user'] as $source) ($this->grant)(['reports.view'],$source);
    $this->migration->up();
    $ids=DB::table('access_permissions')->whereIn('code',array_column(AcademicReportPermissions::catalog(),'code'))->pluck('id');
    foreach (['access_role_permissions'=>'role_id','access_department_permissions'=>'department_id','access_user_permission_overrides'=>'user_id'] as $table=>$owner) {
        expect(DB::table($table)->where($owner,1)->whereIn('permission_id',$ids)->count())->toBe(count(AcademicReportPermissions::REPORTS));
    }
    $editId=DB::table('access_permissions')->where('code','reports.k3.edit-template')->value('id');
    expect(DB::table('access_role_permissions')->where('role_id',1)->where('permission_id',$editId)->exists())->toBeFalse()
        ->and(DB::table('access_role_permissions')->where('role_id',2)->whereIn('permission_id',$ids)->count())->toBe(count(AcademicReportPermissions::REPORTS));
    DB::table('access_user_permission_overrides')->where('user_id',1)->where('permission_id',$ids->first())->update(['allowed'=>false]);
    $this->migration->up();
    expect(DB::table('access_user_permission_overrides')->where('user_id',1)->count())->toBe(count(AcademicReportPermissions::REPORTS) + 1)
        ->and(DB::table('access_user_permission_overrides')->where('user_id',1)->where('permission_id',$ids->first())->value('allowed'))->toBe(0);
});

it('does not grant tabs to users who did not have Reports access', function () {
    $this->migration->up();
    expect(AcademicReportPermissions::visibleTypes(User::findOrFail(1)))->toBe([])
        ->and(DB::table('access_role_permissions')->where('role_id',1)->count())->toBe(0)
        ->and(DB::table('access_user_permission_overrides')->count())->toBe(0);
});

it('requires the Reports parent and tab permissions when saving assignments', function () {
    $this->migration->up();
    $permissions=Permission::all();
    $codes=['reports.view','reports.k3.view','reports.k3.edit-template','reports.student-photo.view'];
    $ids=$permissions->whereIn('code',$codes)->modelKeys();
    expect(PermissionHierarchy::normalizeIds($ids,$permissions))->toHaveCount(4);
    $ids=$permissions->whereIn('code',['reports.view','reports.k3.edit-template'])->modelKeys();
    expect(PermissionHierarchy::normalizeIds($ids,$permissions))->toBe([$permissions->firstWhere('code','reports.view')->id]);
    $ids=$permissions->whereIn('code',['reports.k3.view','reports.k3.edit-template'])->modelKeys();
    expect(PermissionHierarchy::normalizeIds($ids,$permissions))->toBe([]);
});

it('limits visible tabs using user role or department grants and the active campus', function (string $source) {
    $this->migration->up();
    if ($source==='department') {
        DB::table('access_departments')->insert(['id'=>1,'name'=>'Registrar']);
        DB::table('users')->where('id',1)->update(['department_id'=>1]);
    }
    ($this->grant)(['reports.view','reports.student-photo.view'],$source);
    $user=User::findOrFail(1);
    expect(AcademicReportPermissions::visibleTypes($user))->toBe(['student-photo'=>'Print Stu. Photo']);
    $user->active_campus_id=3;
    expect(AcademicReportPermissions::visibleTypes($user))->toBe($source==='user'?['student-photo'=>'Print Stu. Photo']:[]);
})->with(['user','role','department']);

it('allows assigned campus report grants before an active campus has been selected',function(string $source){
    $this->migration->up();
    if($source==='department'){
        DB::table('access_departments')->insert(['id'=>1,'name'=>'Registrar']);
        DB::table('users')->where('id',1)->update(['department_id'=>1]);
    }
    ($this->grant)(['reports.view','reports.student-photo.view'],$source);
    DB::table('users')->where('id',1)->update(['active_campus_id'=>null]);
    $user=User::findOrFail(1);
    expect(AcademicReportPermissions::visibleTypes($user))->toBe(['student-photo'=>'Print Stu. Photo'])
        ->and(AcademicReportPermissions::canView($user,'student-photo'))->toBeTrue()
        ->and(AcademicReportPermissions::canView($user,'student-list'))->toBeFalse();
    expect(($this->checkRoute)('/reports')->getStatusCode())->toBe(200)
        ->and(($this->checkRoute)('/reports/student-photo')->getStatusCode())->toBe(200);
    Schema::create('tb_academic_year',function(Blueprint $t){$t->id();$t->string('academic_year');$t->string('period_type');$t->integer('parent_academic_year_id')->nullable();$t->softDeletes();});
    Schema::create('tb_grade',function(Blueprint $t){$t->id();$t->string('grade');$t->integer('grade_order');$t->integer('status')->default(1);$t->softDeletes();});
    $request=Request::create('/reports');$request->setUserResolver(fn()=>User::findOrFail(1));
    expect((new ReportsController)->index($request)->getData()['type'])->toBe('student-photo');
    // The fallback must not turn the role into access for an unassigned campus.
    $user->active_campus_id=3;
    expect(AcademicReportPermissions::visibleTypes($user))->toBe([]);
    expect(User::findOrFail(1)->accessibleCampuses()->pluck('tb_school_info.id')->all())->toBe([2]);
})->with(['role','department']);

it('does not use role grants at unassigned campuses or from inactive roles when no campus is selected',function(){
    $this->migration->up();($this->grant)(['reports.view','reports.student-photo.view'],'role');
    DB::table('users')->where('id',1)->update(['active_campus_id'=>null]);
    DB::table('access_user_roles')->where('user_id',1)->update(['campus_id'=>3]);
    expect(AcademicReportPermissions::visibleTypes(User::findOrFail(1)))->toBe([]);
    DB::table('access_user_roles')->where('user_id',1)->update(['campus_id'=>2]);
    DB::table('access_roles')->where('id',1)->update(['status'=>0]);
    expect(AcademicReportPermissions::canView(User::findOrFail(1),'student-photo'))->toBeFalse();
});

it('enforces every tab on direct preview print Excel and PDF routes', function () {
    $this->migration->up();
    ($this->grant)(['reports.view']);
    foreach (AcademicReportPermissions::REPORTS as $type=>$report) {
        $urls=['/reports?type='.$type,'/reports/'.$type,'/reports/'.$type.'/excel','/reports/'.$type.'/pdf'];
        foreach ($urls as $url) {
            try {
                ($this->checkRoute)($url);
                throw new RuntimeException('Denied report was allowed: '.$url);
            } catch (HttpException $exception) {
                expect($exception->getStatusCode())->toBe(403);
            }
        }
        ($this->grant)([$report['module'].'.view']);
        foreach ($urls as $url) expect(($this->checkRoute)($url)->getStatusCode())->toBe(200);
        DB::table('access_user_permission_overrides')->where('permission_id',Permission::where('code',$report['module'].'.view')->value('id'))->delete();
    }
});

it('protects certificate settings template routes and transcript assets with tab permissions', function () {
    $this->migration->up();
    ($this->grant)(['reports.view','reports.k3.edit-template']);
    foreach (['k3','g9','g12'] as $level) {
        foreach (['settings','template'] as $action) {
            try { ($this->checkRoute)('/reports/'.$level.'-certificate-wis/'.$action,'POST'); throw new RuntimeException('Denied certificate was allowed'); }
            catch (HttpException $exception) { expect($exception->getStatusCode())->toBe(403); }
        }
    }
    try { ($this->checkRoute)('/reports/transcript-templates/primary/page-1.jpg'); throw new RuntimeException('Denied transcript was allowed'); }
    catch (HttpException $exception) { expect($exception->getStatusCode())->toBe(403); }
    ($this->grant)(['reports.k3.view','reports.moeys-sikkhakarik-book.view']);
    expect(($this->checkRoute)('/reports/k3-certificate-wis/template','POST')->getStatusCode())->toBe(200)
        ->and(($this->checkRoute)('/reports/transcript-templates/primary/page-1.jpg')->getStatusCode())->toBe(200);
});

it('allows super administrators every tab and rejects unauthorized explicit report selection', function () {
    $this->migration->up();
    DB::table('access_user_roles')->where('user_id',1)->update(['role_id'=>2]);
    expect(AcademicReportPermissions::visibleTypes(User::findOrFail(1)))->toBe(AcademicReportPermissions::labels());
    DB::table('access_user_roles')->where('user_id',1)->update(['role_id'=>1]);
    ($this->grant)(['reports.view','reports.student-photo.view']);
    $request=Request::create('/reports','GET',['type'=>'student-list']);
    $request->setUserResolver(fn()=>User::findOrFail(1));
    try { (new ReportsController)->index($request); throw new RuntimeException('Denied report selected'); }
    catch (HttpException $exception) { expect($exception->getStatusCode())->toBe(403); }
    expect(($this->checkRoute)('/reports')->getStatusCode())->toBe(200);
});

it('opens the first permitted report when the default Student List tab is not allowed', function () {
    Schema::create('tb_academic_year', function (Blueprint $t) {
        $t->id(); $t->string('academic_year'); $t->string('period_type'); $t->integer('parent_academic_year_id')->nullable(); $t->softDeletes();
    });
    Schema::create('tb_grade', function (Blueprint $t) {
        $t->id(); $t->string('grade'); $t->integer('grade_order'); $t->integer('status')->default(1); $t->softDeletes();
    });
    $this->migration->up();
    ($this->grant)(['reports.view','reports.student-photo.view']);
    $request=Request::create('/reports');
    $request->setUserResolver(fn()=>User::findOrFail(1));
    $data=(new ReportsController)->index($request)->getData();
    expect($data['type'])->toBe('student-photo')
        ->and($data['reportTypes'])->toBe(['student-photo'=>'Print Stu. Photo'])
        ->and($data['photoStudents'])->toBeEmpty();
});

it('keeps selected report tabs when refreshing the permission catalog', function () {
    $this->migration->up();
    ($this->grant)(['reports.view','reports.student-photo.view'],'role');
    (new \Database\Seeders\AccessFoundationSeeder)->run();
    $tabCodes=array_column(AcademicReportPermissions::catalog(),'code');
    expect(DB::table('access_role_permissions')->join('access_permissions','access_permissions.id','=','permission_id')
        ->where('role_id',1)->whereIn('code',$tabCodes)->pluck('code')->all())->toBe(['reports.student-photo.view']);
    expect(DB::table('access_role_permissions')->join('access_permissions','access_permissions.id','=','permission_id')
        ->where('role_id',2)->whereIn('code',$tabCodes)->count())->toBe(count(AcademicReportPermissions::REPORTS));
});

it('adds the combined statistics export tab below Statistics Detail and migrates existing statistics access idempotently', function () {
    $this->migration->up();
    ($this->grant)(['reports.view', 'reports.student-statistics-detail.view'], 'role');
    $newId = DB::table('access_permissions')->where('code', 'reports.statistics-list-reports.view')->value('id');
    DB::table('access_role_permissions')->where('permission_id', $newId)->delete();
    $migration = require database_path('migrations/2026_12_18_000004_add_statistics_list_report_permission.php');
    $migration->up(); $migration->up();
    expect(DB::table('access_role_permissions')->where('role_id', 1)->where('permission_id', $newId)->count())->toBe(1);
    $keys = array_keys(AcademicReportPermissions::REPORTS);
    expect($keys[array_search('student-statistics-detail', $keys, true) + 1])->toBe('statistics-list-reports');
    expect(AcademicReportPermissions::visibleTypes(User::findOrFail(1)))->toHaveKey('statistics-list-reports');
});

it('lists separate Campus and Central Excel actions and preserves explicit assignments on catalog refresh', function (bool $rolesHaveDeletedAt) {
    if (!$rolesHaveDeletedAt) Schema::table('access_roles', fn (Blueprint $t) => $t->dropColumn('deleted_at'));
    $this->migration->up();
    ($this->grant)(['reports.view', 'reports.statistics-list-reports.view'], 'role');
    DB::table('access_roles')->insert(['id' => 3, 'code' => 'central-office-admin', 'name' => 'Central', 'is_global' => true]);
    $viewId = Permission::where('code', 'reports.statistics-list-reports.view')->value('id');
    DB::table('access_role_permissions')->insert(['role_id' => 3, 'permission_id' => $viewId]);
    DB::table('users')->insert(['id' => 2, 'name' => 'Central Registrar']);
    DB::table('access_user_roles')->insert(['user_id' => 2, 'role_id' => 3]);
    DB::table('access_user_permission_overrides')->insert(['user_id' => 2, 'permission_id' => $viewId, 'allowed' => true]);
    // A failed MySQL migration can leave its initial inserts committed.
    foreach (AcademicReportPermissions::statisticsListExportCatalog() as $permission) DB::table('access_permissions')->insert($permission + ['created_at' => now(), 'updated_at' => now()]);
    $migration = require database_path('migrations/2026_12_18_000005_add_statistics_list_excel_permissions.php');
    $migration->up(); $migration->up();
    $campus = Permission::where('code', AcademicReportPermissions::STATISTICS_LIST_CAMPUS_EXPORT)->firstOrFail();
    $central = Permission::where('code', AcademicReportPermissions::STATISTICS_LIST_CENTRAL_EXPORT)->firstOrFail();
    $tree = PermissionHierarchy::tree(Permission::all());
    expect($tree['reports']['modules']['reports.statistics-list-reports']['actions']->pluck('code')->all())
        ->toBe([AcademicReportPermissions::STATISTICS_LIST_CAMPUS_EXPORT, AcademicReportPermissions::STATISTICS_LIST_CENTRAL_EXPORT]);
    expect(DB::table('access_role_permissions')->where('role_id', 1)->where('permission_id', $campus->id)->count())->toBe(1)
        ->and(DB::table('access_role_permissions')->where('role_id', 1)->where('permission_id', $central->id)->exists())->toBeFalse()
        ->and(DB::table('access_role_permissions')->where('role_id', 3)->whereIn('permission_id', [$campus->id, $central->id])->count())->toBe(2);
    expect(DB::table('access_user_permission_overrides')->where('user_id', 2)->whereIn('permission_id', [$campus->id, $central->id])->where('allowed', true)->count())->toBe(2);
    expect(PermissionHierarchy::normalizeIds([$campus->id, $central->id], Permission::all()))->toBe([]);
    $html = view('partials.permission-tree', ['permissionHierarchy' => $tree, 'permissionPrefix' => 'reports', 'assignedPermissions' => collect()])->render();
    expect($html)->toContain('Excel: Statistics &amp; List Report (Campus)', 'Excel: Statistics &amp; List Report (Central)');
    DB::table('access_role_permissions')->where('role_id', 1)->where('permission_id', $campus->id)->delete();
    (new \Database\Seeders\AccessFoundationSeeder)->run();
    expect(DB::table('access_role_permissions')->where('role_id', 1)->whereIn('permission_id', [$campus->id, $central->id])->count())->toBe(0)
        ->and(DB::table('access_role_permissions')->where('role_id', 3)->whereIn('permission_id', [$campus->id, $central->id])->count())->toBe(2);
})->with(['roles with soft deletes' => [true], 'live roles without soft deletes' => [false]]);


it('registers financial discipline and report menus without changing assignments and renders all permission pages', function () {
    $migration = require database_path('migrations/2026_11_18_000008_add_financial_discipline_report_permissions.php');
    $migration->up();
    ($this->grant)(['reports.hrm.view'], 'role');
    $migration->up();
    expect(Permission::whereIn('code', array_column(\App\Support\AdditionalMenuPermissions::catalog(), 'code'))->count())->toBe(8)
        ->and(DB::table('access_role_permissions')->count())->toBe(1);
    $permissions = Permission::all();
    $tree = PermissionHierarchy::tree($permissions);
    expect($tree['financial-management']['modules'])->toHaveCount(4)
        ->and($tree['student-discipline']['permission']->code)->toBe('student-discipline.view')
        ->and($tree['reports']['modules']['reports.hrm']['permission']->code)->toBe('reports.hrm.view')
        ->and($tree['reports']['modules']['reports.financial']['permission']->code)->toBe('reports.financial.view');
    foreach (['role', 'user', 'department'] as $prefix) {
        $html = view('partials.permission-tree', ['permissionHierarchy'=>$tree, 'permissionPrefix'=>$prefix, 'assignedPermissions'=>collect()])->render();
        expect($html)->toContain('FINANCIAL MANAGEMENT', 'STUDENT DISCIPLINE', 'HRM REPORTS', 'FINANCIAL REPORTS', 'SCHOOL FEE', 'INVOICES', 'PAYMENTS', 'EXPENSES');
    }
    $childIds = $permissions->whereIn('code', ['financial-management.payments.view', 'reports.hrm.view'])->modelKeys();
    expect(PermissionHierarchy::normalizeIds($childIds, $permissions))->toBe([]);
});

it('requires dedicated menu and parent grants for financial discipline and report routes', function () {
    \App\Support\AdditionalMenuPermissions::registerMissing();
    foreach (['student-discipline.index'=>'student-discipline.view', 'financial-management.school-fee'=>'financial-management.school-fee.view', 'financial-management.invoices'=>'financial-management.invoices.view', 'financial-management.payments'=>'financial-management.payments.view', 'financial-management.expenses'=>'financial-management.expenses.view', 'reports.hrm'=>'reports.hrm.view', 'reports.financial'=>'reports.financial.view'] as $routeName=>$code) {
        $route = app('router')->getRoutes()->getByName($routeName);
        expect($route->gatherMiddleware())->toContain('permission:'.$code);
        $request = Request::create('/');
        $request->setUserResolver(fn()=>User::find(1));
        expect(fn()=>(new \App\Http\Middleware\EnsurePermission)->handle($request, fn()=>response('Allowed'), $code))->toThrow(HttpException::class);
    }
    ($this->grant)(['financial-management.invoices.view', 'reports.hrm.view', 'student-discipline.view'], 'role');
    $user = User::find(1);
    expect(\App\Support\AdditionalMenuPermissions::allows($user, 'student-discipline.view'))->toBeTrue()
        ->and(\App\Support\AdditionalMenuPermissions::allows($user, 'financial-management.invoices.view'))->toBeFalse()
        ->and(\App\Support\AdditionalMenuPermissions::allows($user, 'reports.hrm.view'))->toBeFalse();
    ($this->grant)(['financial-management.view', 'reports.view'], 'role');
    DB::table('users')->where('id', 1)->update(['active_campus_id'=>null]);
    $user = User::find(1);
    expect(\App\Support\AdditionalMenuPermissions::allows($user, 'financial-management.invoices.view'))->toBeTrue()
        ->and(\App\Support\AdditionalMenuPermissions::allows($user, 'reports.hrm.view'))->toBeTrue()
        ->and(\App\Support\AdditionalMenuPermissions::allows($user, 'reports.financial.view'))->toBeFalse();
    $request = Request::create('/');
    $request->setUserResolver(fn()=>$user);
    expect((new \App\Http\Middleware\EnsurePermission)->handle($request, fn()=>response('Allowed'), 'reports.hrm.view')->status())->toBe(200);
});
