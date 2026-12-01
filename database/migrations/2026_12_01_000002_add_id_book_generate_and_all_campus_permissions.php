<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        foreach(\App\Support\StudentIdBookCodes::catalog() as $permission) DB::table('access_permissions')->insertOrIgnore($permission+['created_at'=>now(),'updated_at'=>now()]);
        DB::table('access_permissions')->where('code',\App\Support\StudentIdBookCodes::REGENERATE)
            ->where('name','Regenerate MoEYS Student ID Book List Codes (Accessible Campuses Only)')
            ->update(['name'=>'Re-Generate ID Book list code (Accessible Campuses Only)','updated_at'=>now()]);
    }

    public function down(): void
    {
        $ids=DB::table('access_permissions')->whereIn('code',[\App\Support\StudentIdBookCodes::GENERATE,\App\Support\StudentIdBookCodes::VIEW_ALL_CAMPUSES])->pluck('id');
        foreach(['access_role_permissions','access_department_permissions','access_user_permission_overrides'] as $table) DB::table($table)->whereIn('permission_id',$ids)->delete();
        DB::table('access_permissions')->whereIn('id',$ids)->delete();
    }
};
