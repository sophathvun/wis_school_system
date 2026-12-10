<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('g12_exam_date_settings',function(Blueprint $table){
            $table->id();$table->foreignId('academic_year_id')->unique()->constrained('tb_academic_year')->restrictOnDelete();
            $table->date('exam_date')->nullable();$table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('updated_by');$table->timestamps();
        });
        \App\Support\G12NationalExamPermissions::registerMissing();
        $permission=DB::table('access_permissions')->where('code','g12-national-exams.exam-date-settings')->value('id');
        foreach(DB::table('access_roles')->whereIn('code',['super-admin','central-office-admin'])->pluck('id') as $role)
            DB::table('access_role_permissions')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$permission,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function down(): void
    {
        Schema::dropIfExists('g12_exam_date_settings');
    }
};
