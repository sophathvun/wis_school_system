<?php

use App\Http\Controllers\GepReportSignatoryController;
use App\Models\{GepReportSignatory,User};
use App\Support\{GepReportPermissions,GepReportSignatoryPermissions,ProgramWorkspace};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/../Fixtures/G12NationalExam.php';

beforeEach(function(){
    createG12NationalSchema();$this->withoutVite();
    app('view')->getFinder()->prependLocation(base_path('tests/Fixtures/help-views'));
    Schema::create('access_positions',function(Blueprint $table){$table->id();$table->string('name');});
    Schema::create('hrm_staff',function(Blueprint $table){$table->id();$table->string('staff_code');$table->string('name_en');$table->string('name_kh')->nullable();$table->foreignId('position_id')->nullable();$table->foreignId('primary_campus_id')->nullable();$table->boolean('status')->default(true);$table->softDeletes();});
    Schema::create('hrm_staff_campuses',function(Blueprint $table){$table->integer('staff_id');$table->integer('campus_id');$table->boolean('status')->default(true);});
    DB::table('access_positions')->insert([['id'=>1,'name'=>'Campus Registrar'],['id'=>2,'name'=>'Campus Director']]);
    DB::table('hrm_staff')->insert([
        ['id'=>1,'staff_code'=>'HR001','name_en'=>'Prepared Staff','position_id'=>1,'primary_campus_id'=>1,'status'=>true],
        ['id'=>2,'staff_code'=>'HR002','name_en'=>'Approved Staff','position_id'=>2,'primary_campus_id'=>1,'status'=>true],
        ['id'=>3,'staff_code'=>'HR003','name_en'=>'Inactive Staff','position_id'=>1,'primary_campus_id'=>1,'status'=>false],
        ['id'=>4,'staff_code'=>'HR004','name_en'=>'Other Campus Staff','position_id'=>1,'primary_campus_id'=>2,'status'=>true],
        ['id'=>5,'staff_code'=>'HR005','name_en'=>'Shared Campus Staff','position_id'=>1,'primary_campus_id'=>2,'status'=>true],
        ['id'=>6,'staff_code'=>'HR006','name_en'=>'Inactive Campus Link','position_id'=>1,'primary_campus_id'=>2,'status'=>true],
    ]);
    DB::table('hrm_staff_campuses')->insert([['staff_id'=>5,'campus_id'=>1,'status'=>true],['staff_id'=>6,'campus_id'=>1,'status'=>false]]);
    ProgramWorkspace::registerMissing();
    (require database_path('migrations/2026_12_08_000020_create_gep_report_signatories.php'))->up();
    (require database_path('migrations/2026_12_08_000021_make_gep_signatory_dates_optional.php'))->up();
    $this->grant=function(array $actions=[]){
        $codes=['program-workspaces.view','program-workspaces.gep.view','gep-reports.view','gep-reports.assign-signatories.view',...array_map(fn($action)=>'gep-reports.assign-signatories.'.$action,$actions)];
        foreach(DB::table('access_permissions')->whereIn('code',$codes)->pluck('id') as $id)
            DB::table('access_user_permission_overrides')->updateOrInsert(['user_id'=>2,'permission_id'=>$id],['allowed'=>true]);
        return User::findOrFail(2);
    };
    $this->payload=['campus_id'=>1,'version'=>0,'prepared_by_staff_id'=>1,'approved_by_staff_id'=>2];
    $this->request=function($user,array $data=[],string $method='GET'){
        $request=g12Request($user,$data,'/gep/reports/assign-signatories',$method);$request->attributes->set('active_program','gep');return $request;
    };
});

it('registers signatory permissions below the custom list without granting campus roles',function(){
    $keys=array_keys(GepReportPermissions::SECTIONS);
    expect(array_search('assign-signatories',$keys))->toBe(array_search('customize-student-list',$keys)+1);
    expect(DB::table('access_permissions')->where('module','gep-reports.assign-signatories')->pluck('action')->sort()->values()->all())->toBe(['assign','edit','filter','view']);
    expect(DB::table('access_role_permissions')->whereIn('permission_id',DB::table('access_permissions')->where('module','gep-reports.assign-signatories')->pluck('id'))->count())->toBe(0);
    expect(app('router')->getRoutes()->getByName('gep.reports.section')->wheres['reportSection'])->toContain('assign-signatories');
});

it('limits viewing filtering and writes to the users assigned campus',function(){
    $user=($this->grant)(['filter','assign','edit']);$controller=app(GepReportSignatoryController::class);
    $view=$controller->index(($this->request)($user));
    expect($view->getData()['visible']->pluck('id')->all())->toBe([1]);
    expect(fn()=>$controller->index(($this->request)($user,['campus_id'=>2])))->toThrow(HttpException::class);
    expect(fn()=>$controller->save(($this->request)($user,[...$this->payload,'campus_id'=>2],'POST')))->toThrow(HttpException::class);
    expect(GepReportSignatory::count())->toBe(0);
});

it('requires filter permission separately from view permission',function(){
    $user=($this->grant)();$controller=app(GepReportSignatoryController::class);
    expect($controller->index(($this->request)($user))->getData()['filterCampuses'])->toBeEmpty();
    expect(fn()=>$controller->index(($this->request)($user,['campus_id'=>1])))->toThrow(HttpException::class);
    expect(fn()=>$controller->save(($this->request)($user,$this->payload,'POST')))->toThrow(HttpException::class);
    $user=($this->grant)(['filter']);
    expect($controller->index(($this->request)($user,['campus_id'=>1]))->getData()['visible']->pluck('id')->all())->toBe([1]);
});

it('assigns HRM names and positions on the server and keeps one record per campus',function(){
    $user=($this->grant)(['assign']);$controller=app(GepReportSignatoryController::class);
    $controller->save(($this->request)($user,[...$this->payload,'prepared_by_name'=>'Forged','prepared_by_position'=>'Forged'],'POST'));
    $row=GepReportSignatory::first();
    expect($row->prepared_by_name)->toBe('Prepared Staff')->and($row->prepared_by_position)->toBe('Campus Registrar')
        ->and($row->approved_by_position)->toBe('Campus Director')->and($row->created_by)->toBe(2)->and($row->version)->toBe(1);
    expect(fn()=>$controller->save(($this->request)($user,[...$this->payload,'version'=>1],'POST')))->toThrow(HttpException::class);
    expect(GepReportSignatory::count())->toBe(1);
});

it('requires edit permission for existing records and rejects stale saves',function(){
    $user=($this->grant)(['assign']);$controller=app(GepReportSignatoryController::class);
    $controller->save(($this->request)($user,$this->payload,'POST'));
    $user=($this->grant)(['edit']);
    $controller->save(($this->request)($user,[...$this->payload,'version'=>1,'prepared_by_staff_id'=>2],'POST'));
    expect(GepReportSignatory::first()->prepared_by_name)->toBe('Approved Staff')->and(GepReportSignatory::first()->version)->toBe(2);
    expect(fn()=>$controller->save(($this->request)($user,[...$this->payload,'version'=>1],'POST')))->toThrow(ValidationException::class);
    expect(GepReportSignatory::first()->version)->toBe(2);
});

it('rejects inactive or missing HRM staff without saving partial assignments',function($staff){
    $user=($this->grant)(['assign']);
    expect(fn()=>app(GepReportSignatoryController::class)->save(($this->request)($user,[...$this->payload,'approved_by_staff_id'=>$staff],'POST')))->toThrow(ValidationException::class);
    expect(GepReportSignatory::count())->toBe(0);
})->with([3,999]);

it('saves without dates and preserves previously recorded dates when editing',function(){
    $user=($this->grant)(['assign','edit']);$controller=app(GepReportSignatoryController::class);
    $controller->save(($this->request)($user,$this->payload,'POST'));
    $row=GepReportSignatory::first();
    expect($row->prepared_on)->toBeNull()->and($row->approved_on)->toBeNull();
    $row->update(['prepared_on'=>'2026-12-08','approved_on'=>'2026-12-09']);
    $controller->save(($this->request)($user,[...$this->payload,'version'=>1],'POST'));
    $row->refresh();
    expect($row->prepared_on->format('Y-m-d'))->toBe('2026-12-08')->and($row->approved_on->format('Y-m-d'))->toBe('2026-12-09');
});

it('renders searchable HRM selectors automatic positions and permission-aware controls without date fields',function(){
    $user=($this->grant)(['assign','filter']);$this->actingAs($user);
    $controller=app(GepReportSignatoryController::class);
    $html=$controller->index(($this->request)($user))->render();
    expect($html)->toContain('Prepared By','Approved By','data-staff-position','Prepared Staff','Approved Staff','Assign Signatories')
        ->not->toContain('Inactive Staff','Prepared Date','Approval Date','data-premium-date-picker','name="prepared_on"','name="approved_on"');
    $controller->save(($this->request)($user,$this->payload,'POST'));
    $html=$controller->index(($this->request)($user))->render();
    expect($html)->toContain('View only','Campus Registrar','Campus Director')->not->toContain('data-signatory-save');
});

it('denies the module without the GEP workspace and report parent grants',function(){
    $user=User::find(2);
    expect(GepReportSignatoryPermissions::allows($user,'view',1))->toBeFalse();
    expect(fn()=>app(GepReportSignatoryController::class)->index(($this->request)($user)))->toThrow(HttpException::class);
});


it('offers only primary or actively assigned campus staff in both selectors',function(){
    $user=($this->grant)(['assign','filter']);$this->actingAs($user);
    $view=app(GepReportSignatoryController::class)->index(($this->request)($user,['campus_id'=>1]));
    expect($view->getData()['staffByCampus'][1]->pluck('id')->sort()->values()->all())->toBe([1,2,5]);
    expect($view->render())->toContain('Shared Campus Staff')->not->toContain('Other Campus Staff','Inactive Campus Link');
    $admin=User::findOrFail(1);
    $data=app(GepReportSignatoryController::class)->index(($this->request)($admin))->getData();
    expect($data['staffByCampus'][1]->pluck('id')->sort()->values()->all())->toBe([1,2,5])
        ->and($data['staffByCampus'][2]->pluck('id')->sort()->values()->all())->toBe([4,5,6]);
});

it('rejects staff from another campus for either signatory role',function($role,$staff){
    $user=($this->grant)(['assign']);
    expect(fn()=>app(GepReportSignatoryController::class)->save(($this->request)($user,[...$this->payload,$role.'_by_staff_id'=>$staff],'POST')))->toThrow(ValidationException::class);
    expect(GepReportSignatory::count())->toBe(0);
})->with([['prepared',4],['approved',4],['prepared',6],['approved',6]]);

it('allows an active additional campus assignment when saving',function(){
    $user=($this->grant)(['assign']);
    app(GepReportSignatoryController::class)->save(($this->request)($user,[...$this->payload,'approved_by_staff_id'=>5],'POST'));
    expect(GepReportSignatory::first()->approved_by_staff_id)->toBe(5);
});
