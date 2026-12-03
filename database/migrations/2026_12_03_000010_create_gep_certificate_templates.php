<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tb_gep_certificate_template',function(Blueprint $t){$t->id();$t->json('layout')->nullable();$t->unsignedInteger('version')->default(0);$t->timestamps();});
        DB::table('tb_gep_certificate_template')->insert(['id'=>1,'version'=>0,'created_at'=>now(),'updated_at'=>now()]);
        Schema::create('tb_gep_certificate_setting',function(Blueprint $t){$t->id();$t->foreignId('term_assignment_id')->unique()->constrained('tb_gep_term_assignment')->restrictOnDelete();$t->date('given_date')->nullable();$t->string('number_prefix',40)->default('');$t->unsignedInteger('next_sequence')->default(0);$t->json('courses')->nullable();$t->timestamps();});
        // Existing graduation records and numbers remain the source of issued certificates.
        \App\Support\GepReportPermissions::registerMissing();
        $ids=DB::table('access_permissions')->where('module','gep-reports.graduated-certificates')->pluck('id');
        foreach(DB::table('access_roles')->whereIn('code',['super-admin','central-office-admin'])->pluck('id') as $role)foreach($ids as $id)DB::table('access_role_permissions')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function down(): void
    {
        Schema::dropIfExists('tb_gep_certificate_setting');Schema::dropIfExists('tb_gep_certificate_template');
        $ids=DB::table('access_permissions')->where('module','gep-reports.graduated-certificates')->where('action','!=','view')->pluck('id');
        foreach(['access_role_permissions','access_department_permissions','access_user_permission_overrides'] as $table)DB::table($table)->whereIn('permission_id',$ids)->delete();
        DB::table('access_permissions')->whereIn('id',$ids)->delete();
    }
};
