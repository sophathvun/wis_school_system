<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tb_gep_enrollment',function(Blueprint $table){
            $table->date('withdrawn_on')->nullable();
            $table->string('withdrawal_reason',500)->nullable();
            $table->text('withdrawal_notes')->nullable();
        });
        \App\Support\GepStudentPermissions::registerMissing();
        $id=DB::table('access_permissions')->where('code','gep-students.withdrawal.withdraw')->value('id');
        foreach(DB::table('access_roles')->whereIn('code',['super-admin','central-office-admin'])->pluck('id') as $role)
            DB::table('access_role_permissions')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
    }

    public function down(): void
    {
        Schema::table('tb_gep_enrollment',fn(Blueprint $table)=>$table->dropColumn(['withdrawn_on','withdrawal_reason','withdrawal_notes']));
        $ids=DB::table('access_permissions')->where('code','gep-students.withdrawal.withdraw')->pluck('id');
        foreach(['access_role_permissions','access_department_permissions','access_user_permission_overrides'] as $table)DB::table($table)->whereIn('permission_id',$ids)->delete();
        DB::table('access_permissions')->whereIn('id',$ids)->delete();
    }
};
