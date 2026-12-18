<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::transaction(function(){
            DB::table('access_permissions')->insertOrIgnore([
                'code'=>'photo-editor.view','module'=>'photo-editor','action'=>'view',
                'name'=>'Use Photo Editor (Crop, Adjust, Background and Download)',
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            $photo=DB::table('access_permissions')->where('code','photo-editor.view')->value('id');
            $gep=DB::table('access_permissions')->where('code','program-workspaces.gep.view')->value('id');
            if(!$gep)return;
            foreach(['access_role_permissions'=>'role_id','access_department_permissions'=>'department_id'] as $table=>$owner){
                foreach(DB::table($table)->where('permission_id',$gep)->pluck($owner) as $id){
                    DB::table($table)->insertOrIgnore([$owner=>$id,'permission_id'=>$photo,'created_at'=>now(),'updated_at'=>now()]);
                }
            }
            foreach(DB::table('access_user_permission_overrides')->where('permission_id',$gep)->where('allowed',true)->pluck('user_id') as $id){
                // Preserve any explicit Photo Editor override already assigned by an administrator.
                DB::table('access_user_permission_overrides')->insertOrIgnore(['user_id'=>$id,'permission_id'=>$photo,'allowed'=>true,'created_at'=>now(),'updated_at'=>now()]);
            }
        });
    }

    public function down(): void
    {
        // Do not revoke grants that administrators may have reviewed or subsequently changed.
    }
};
