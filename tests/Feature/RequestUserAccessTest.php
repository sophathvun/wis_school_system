<?php

use App\Models\User;
use App\Http\Middleware\TrackUserPresence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Database\Schema\Blueprint;

require_once __DIR__.'/../Fixtures/UserPermissionInheritance.php';

beforeEach(function(){
    $this->ids=createUserPermissionInheritanceFixture();
    Schema::table('users',fn(Blueprint $table)=>$table->timestamp('last_seen_at')->nullable());
    DB::table('users')->update(['last_seen_at'=>now()]);
    DB::table('tb_school_info')->insert([
        ['id'=>1,'campus_name_en'=>'A','status'=>1],['id'=>2,'campus_name_en'=>'B','status'=>1],['id'=>3,'campus_name_en'=>'Inactive','status'=>0],
    ]);
    DB::table('access_user_campuses')->insert(['user_id'=>1,'campus_id'=>1]);
});

it('preserves existing authorization outcomes when grants are loaded once per request',function($scenario){
    DB::table('users')->update(['is_global'=>false]);
    DB::table('access_user_roles')->update(['campus_id'=>1]);
    match($scenario){
        'campus'=>null,
        'global-user'=>DB::table('users')->update(['is_global'=>true]),
        'unscoped'=>DB::table('access_user_roles')->update(['campus_id'=>null]),
        'global-unscoped'=>[DB::table('users')->update(['is_global'=>true]),DB::table('access_user_roles')->update(['campus_id'=>null])],
        'global-scoped'=>DB::table('access_roles')->update(['is_global'=>true]),
        'inactive-role'=>DB::table('access_roles')->update(['status'=>0]),
        'inactive-global-role'=>DB::table('access_roles')->update(['status'=>0,'is_global'=>true]),
        'super-admin'=>DB::table('access_roles')->update(['code'=>'super-admin']),
        'inactive-super-admin'=>DB::table('access_roles')->update(['code'=>'super-admin','status'=>0]),
        'no-department'=>DB::table('users')->update(['department_id'=>null]),
        'false-override'=>DB::table('access_user_permission_overrides')->insert(['user_id'=>1,'permission_id'=>$this->ids['students.view'],'allowed'=>false]),
        'duplicate-role'=>DB::table('access_user_roles')->insert(['user_id'=>1,'role_id'=>1,'campus_id'=>2]),
    };
    $user=User::find(1);
    $evaluate=function()use($user){
        $result=[$user->isSuperAdmin(),$user->canUsePhotoEditor(),$user->accessibleCampuses()->pluck('id')->all()];
        foreach([null,0,1,2,3,999] as $campus){
            foreach(['students.view','dashboard.customize','dashboard.reset','photo-editor.view','unknown.permission'] as $permission)$result[]=$user->hasPermission($permission,$campus);
            if($campus!==null)$result[]=$user->canAccessCampus($campus);
        }
        return $result;
    };
    $expected=$evaluate();$user->beginAccessRequest();expect($evaluate())->toBe($expected);$user->endAccessRequest();
})->with(['campus','global-user','unscoped','global-unscoped','global-scoped','inactive-role','inactive-global-role','super-admin','inactive-super-admin','no-department','false-override','duplicate-role']);

it('bounds permission queries independently of the number of menu checks',function(){
    DB::table('users')->update(['is_global'=>false]);DB::table('access_user_roles')->update(['campus_id'=>1]);
    $user=User::find(1);
    DB::enableQueryLog();DB::flushQueryLog();
    for($i=0;$i<20;$i++)$user->hasPermission('students.view',1);
    $before=count(DB::getQueryLog());DB::flushQueryLog();$user->beginAccessRequest();
    for($i=0;$i<20;$i++){$user->hasPermission('students.view',1);$user->hasPermission('missing.'.$i,2);$user->hasPermission('dashboard.customize',1);$user->canUsePhotoEditor();}
    $after=count(DB::getQueryLog());DB::disableQueryLog();$user->endAccessRequest();
    expect($before)->toBeGreaterThanOrEqual(60)->and($after)->toBeLessThanOrEqual(6);
});

it('discards grants after each HTTP request including failed requests and reloads revocations',function(){
    $user=User::find(1);$request=Request::create('/dashboard');$request->setUserResolver(fn()=>$user);
    $middleware=new TrackUserPresence;
    $middleware->handle($request,function()use($user){expect($user->hasPermission('students.view'))->toBeTrue();return response('ok');});
    DB::table('access_role_permissions')->where('permission_id',$this->ids['students.view'])->delete();
    $middleware->handle($request,function()use($user){expect($user->hasPermission('students.view'))->toBeFalse();return response('ok');});
    expect(fn()=>$middleware->handle($request,function()use($user){$user->hasPermission('dashboard.reset');throw new RuntimeException('fixture');}))->toThrow(RuntimeException::class);
    DB::table('access_user_permission_overrides')->delete();expect($user->hasPermission('dashboard.reset'))->toBeFalse();
});
