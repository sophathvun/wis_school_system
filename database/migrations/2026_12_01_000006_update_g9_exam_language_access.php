<?php

use App\Support\G9NationalExamPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        G9NationalExamPermissions::register();
        // Printing now belongs to workspace view access; retire the redundant toggle.
        $id=DB::table('access_permissions')->where('code','g9-national-exams.exam-language-print')->value('id');
        if($id){
            foreach(['access_role_permissions','access_department_permissions','access_user_permission_overrides'] as $table)DB::table($table)->where('permission_id',$id)->delete();
            DB::table('access_permissions')->where('id',$id)->delete();
        }
    }
    public function down(): void { /* Keep existing workspace and edit grants. */ }
};
