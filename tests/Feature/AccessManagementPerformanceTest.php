<?php

use App\Http\Controllers\AccessManagementController;
use App\Models\{Permission,User};
use App\Support\AccessPermissionCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Blade};

require_once __DIR__.'/../Fixtures/UserPermissionInheritance.php';

beforeEach(function(){
    $this->ids=createUserPermissionInheritanceFixture();$this->withoutVite();
});

it('repairs the catalog in bounded batches without rewriting unchanged definitions or access grants',function(){
    $before=DB::table('access_role_permissions')->get()->toJson();
    DB::enableQueryLog();DB::flushQueryLog();AccessPermissionCatalog::repair();
    expect(count(DB::getQueryLog()))->toBeLessThan(15);DB::flushQueryLog();AccessPermissionCatalog::repair();
    expect(DB::getQueryLog())->toHaveCount(1)->and(str_starts_with(strtolower(DB::getQueryLog()[0]['query']),'select'))->toBeTrue();
    DB::disableQueryLog();
    $permission=Permission::where('code','western-scholarship.answer-verify')->first();$permission->update(['name'=>'Custom label']);
    $g9=Permission::where('code','g9-national-exams.view')->first();$g9->update(['name'=>'Old G9 label']);
    Permission::where('code','gep-attendance.pdf')->delete();AccessPermissionCatalog::repair();
    expect($permission->fresh()->name)->toBe('Custom label')->and($g9->fresh()->name)->toBe(\App\Support\G9NationalExamPermissions::catalog()['view'])
        ->and(Permission::where('code','gep-attendance.pdf')->exists())->toBeTrue()->and(DB::table('access_role_permissions')->get()->toJson())->toBe($before);
});

it('renders only role and department trees while user editors load on demand',function(){
    foreach(range(2,10) as $id){DB::table('users')->insert(['id'=>$id,'name'=>'Staff '.$id,'username'=>'staff'.$id]);DB::table('access_user_roles')->insert(['user_id'=>$id,'role_id'=>1]);}
    AccessPermissionCatalog::repair();$this->actingAs(User::find(1));
    $data=app(AccessManagementController::class)->index(Request::create('/settings/access','GET',['role_id'=>1]))->getData();
    $source=str_replace("@extends('layouts.app')",'',file_get_contents(resource_path('views/access-management.blade.php')))."\n@yield('content')";
    $html=Blade::render($source,$data+['errors'=>new \Illuminate\Support\ViewErrorBag]);
    expect(substr_count($html,'data-user-permission-editor'))->toBe(10)
        ->and(substr_count($html,'data-permission-form'))->toBe(2)
        ->and($html)->toContain('accessRolePermissionsForm','data-premium-role-picker="Select Role"')->not->toContain('inline-user-');
});

it('restores the missing MoEYS regeneration action when opening Roles and Permissions without enabling it for anyone',function(){
    foreach (['reports.view'=>'reports','reports.student-id-books-moeys.view'=>'reports.student-id-books-moeys'] as $code=>$module) {
        DB::table('access_permissions')->insertOrIgnore(['code'=>$code,'module'=>$module,'action'=>'view','name'=>$code]);
    }
    $code=\App\Support\StudentIdBookCodes::REGENERATE;
    DB::table('access_permissions')->where('code',$code)->delete();
    $grants=DB::table('access_role_permissions')->get()->toJson();
    $this->actingAs(User::find(1));
    $data=app(AccessManagementController::class)->index(Request::create('/settings/access','GET',['role_id'=>1]))->getData();
    $module=$data['permissionHierarchy']['reports']['modules']['reports.student-id-books-moeys'];
    expect($module['actions']->pluck('code')->all())->toContain($code)
        ->and(DB::table('access_role_permissions')->get()->toJson())->toBe($grants);
    $permission=Permission::where('code',$code)->firstOrFail();
    expect(DB::table('access_role_permissions')->where('permission_id',$permission->id)->exists())->toBeFalse()
        ->and(DB::table('access_department_permissions')->where('permission_id',$permission->id)->exists())->toBeFalse()
        ->and(DB::table('access_user_permission_overrides')->where('permission_id',$permission->id)->exists())->toBeFalse();
    $html=view('partials.permission-tree',['permissionHierarchy'=>$data['permissionHierarchy'],'permissionPrefix'=>'regeneration','assignedPermissions'=>collect()])->render();
    expect($html)->toContain($code,'Re-Generate ID Book list code',\App\Support\StudentIdBookCodes::GENERATE,\App\Support\StudentIdBookCodes::VIEW_ALL_CAMPUSES);
});

it('loads one authorized user editor with inherited grants and campus controls and rejects unauthorized callers',function(){
    AccessPermissionCatalog::repair();$controller=app(AccessManagementController::class);$target=User::find(1);
    $target->update(['is_global'=>false]);
    $request=Request::create('/settings/access/users/1/permissions');$request->setUserResolver(fn()=>$target);
    expect(fn()=>$controller->userPermissionEditor($request,$target))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $id=Permission::create(['code'=>'settings.manage','module'=>'settings','action'=>'manage','name'=>'Manage Settings'])->id;
    DB::table('access_role_permissions')->insert(['role_id'=>1,'permission_id'=>$id]);
    $response=$controller->userPermissionEditor($request,$target);$html=$response->getContent();
    expect($html)->toContain('inline-user-1','data-permission-form','Role: Registrar Officer','data-campus-picker','data-permission-module-search')
        ->and($response->headers->get('Cache-Control'))->toContain('private','no-store');
});

it('keeps the same permission definitions as the previous individual registrations',function(){
    foreach([
        \App\Support\StudentEnrollmentPermissions::class,\App\Support\WmiPermissions::class,\App\Support\AdditionalMenuPermissions::class,
        \App\Support\ProgramWorkspace::class,\App\Support\GepSettingsPermissions::class,\App\Support\GepStudentPermissions::class,
        \App\Support\GepEnrollmentPermissions::class,\App\Support\GepReportPermissions::class,\App\Support\GepAcademicPermissions::class,
        \App\Support\ScholarshipPermissions::class,\App\Support\G12NationalExamPermissions::class,
    ] as $class)$class::registerMissing();
    \App\Support\G9NationalExamPermissions::register();
    foreach (\App\Support\StudentIdBookCodes::catalog() as $row) DB::table('access_permissions')->insertOrIgnore($row);
    $rows=fn()=>DB::table('access_permissions')->orderBy('code')->get(['code','module','action','name'])->toJson();
    $expected=$rows();DB::table('access_permissions')->delete();
    // Keep fixture-only definitions that aren't owned by these catalogs.
    foreach(json_decode($expected,true) as $row)if(!str_starts_with($row['code'],'gep-')&&!str_starts_with($row['code'],'g9-')&&!str_starts_with($row['code'],'g12-')){
        // Original fixture definitions retain their labels on both paths.
        if(array_key_exists($row['code'],$this->ids))DB::table('access_permissions')->insert($row);
    }
    AccessPermissionCatalog::repair();expect($rows())->toBe($expected);
});
