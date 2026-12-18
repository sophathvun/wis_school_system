<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('access_permissions')->updateOrInsert(['code'=>'g12-national-exams.exam-language-g9-edit'],[
            'module'=>'g12-national-exams', 'action'=>'exam-language-g9-edit',
            'name'=>'Edit G9 National Exam information and Other School details in permitted campuses',
            'created_at'=>now(), 'updated_at'=>now(),
        ]);
    }

    public function down(): void
    {
        $id=DB::table('access_permissions')->where('code','g12-national-exams.exam-language-g9-edit')->value('id');
        foreach (['access_role_permissions','access_department_permissions','access_user_permission_overrides'] as $table) {
            DB::table($table)->where('permission_id',$id)->delete();
        }
        DB::table('access_permissions')->where('id',$id)->delete();
    }
};
