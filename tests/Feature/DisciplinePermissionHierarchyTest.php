<?php

use App\Models\Permission;
use App\Support\{PermissionHierarchy,StudentSupportPermissions};
use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../Fixtures/UserPermissionInheritance.php';

beforeEach(function(){
    createUserPermissionInheritanceFixture();
    foreach(StudentSupportPermissions::ACTIONS as $action=>$name) DB::table('access_permissions')->insert([
        'code'=>'student-discipline.'.$action,'module'=>'student-discipline','action'=>$action,'name'=>$name,
    ]);
    $this->withoutVite();
});

it('groups every discipline permission once by main menu submenu and tab for all permission editors',function(){
    $permissions=Permission::all();$tree=PermissionHierarchy::tree($permissions);
    foreach(['role','department','user'] as $prefix){
        $html=view('partials.permission-tree',[
            'permissionHierarchy'=>['student-discipline'=>$tree['student-discipline']],
            'permissionPrefix'=>$prefix,'assignedPermissions'=>$permissions->where('module','student-discipline'),
        ])->render();
        $dom=new DOMDocument;@$dom->loadHTML($html);$xp=new DOMXPath($dom);
        expect($xp->query('//*[@data-permission-module]')->length)->toBe(10)
            ->and($xp->query('//*[@data-permission-tab]')->length)->toBe(15);
        foreach(StudentSupportPermissions::ACTIONS as $action=>$label){
            expect($xp->query('//button[@data-permission-code="student-discipline.'.$action.'"]')->length)->toBe(1);
            $permission=$permissions->firstWhere('code','student-discipline.'.$action);
            expect($xp->query('//input[@name="permissions[]" and @value="'.$permission->id.'"]')->length)->toBe(1);
        }
        expect($html)->toContain('Case Statistics / Case by Student / Stu. Discipline List','New Referral','Specific Issues','data-requires-permission="student-discipline.discipline"');
        if($prefix==='user')file_put_contents(storage_path('app/private/discipline-permission-hierarchy.html'),'<html><head><meta name="viewport" content="width=device-width,initial-scale=1"></head><body><form data-permission-form>'.$html.'</form></body></html>');
    }
});

it('preserves visible discipline grants and their parent dependencies after regrouping',function(){
    $permissions=Permission::all();$discipline=$permissions->where('module','student-discipline');
    expect(PermissionHierarchy::visibleIds($permissions)->intersect($discipline->pluck('id'))->count())->toBe($discipline->count());
    expect(PermissionHierarchy::normalizeIds($discipline->pluck('id')->all(),$permissions))->toEqual($discipline->pluck('id')->all());
    $selected=$discipline->reject(fn($p)=>$p->action==='discipline')->pluck('id')->all();
    $normalized=PermissionHierarchy::normalizeIds($selected,$permissions);
    foreach(['discipline-all','discipline-manage','approve'] as $action)expect($normalized)->not->toContain($discipline->firstWhere('action',$action)->id);
});

