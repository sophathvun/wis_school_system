<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tb_gep_student',fn(Blueprint $table)=>$table->string('id_card_qr_code',64)->nullable()->unique());
        Schema::create('tb_gep_id_card_template',function(Blueprint $table){$table->id();$table->json('layout');$table->unsignedInteger('version')->default(1);$table->timestamps();});
        DB::table('tb_gep_id_card_template')->insert(['id'=>1,'layout'=>json_encode(\App\Support\GepIdCardLayout::defaults(),JSON_THROW_ON_ERROR),'version'=>1,'created_at'=>now(),'updated_at'=>now()]);
        \App\Support\GepStudentPermissions::registerMissing();
        $ids=DB::table('access_permissions')->where('module','gep-students.id-card')->pluck('id');
        foreach(DB::table('access_roles')->whereIn('code',['super-admin','central-office-admin'])->pluck('id') as $role)
            foreach($ids as $id)DB::table('access_role_permissions')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function down(): void
    {
        Schema::dropIfExists('tb_gep_id_card_template');
        Schema::table('tb_gep_student',function(Blueprint $table){$table->dropUnique(['id_card_qr_code']);$table->dropColumn('id_card_qr_code');});
        $ids=DB::table('access_permissions')->where('module','gep-students.id-card')->where('action','!=','view')->pluck('id');
        foreach(['access_role_permissions','access_department_permissions','access_user_permission_overrides'] as $table)DB::table($table)->whereIn('permission_id',$ids)->delete();
        DB::table('access_permissions')->whereIn('id',$ids)->delete();
    }
};
