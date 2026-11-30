<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tb_gep_graduation',function(Blueprint $t){
            $t->id();$t->foreignId('enrollment_id')->constrained('tb_gep_enrollment')->restrictOnDelete();
            $t->foreignId('gep_student_id')->constrained('tb_gep_student')->restrictOnDelete();
            $t->foreignId('term_assignment_id')->constrained('tb_gep_term_assignment')->restrictOnDelete();
            $t->foreignId('campus_id')->constrained('tb_school_info')->restrictOnDelete();
            foreach(['level_id','class_id','class_type_id','group_id'] as $key)$t->unsignedBigInteger($key);
            $t->date('graduation_date');$t->string('status',30)->default('pending_result');$t->string('certificate_number',100)->nullable();
            $t->text('notes')->nullable();$t->json('snapshot');$t->json('confirmed_enrollment')->nullable();
            $t->unsignedInteger('version')->default(1);$t->unsignedTinyInteger('active_slot')->nullable()->default(1);
            $t->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamp('confirmed_at')->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamp('cancelled_at')->nullable();
            $t->string('cancellation_type',30)->nullable();$t->string('cancellation_reason',500)->nullable();$t->timestamps();
            $t->unique(['gep_student_id','term_assignment_id','active_slot'],'gep_graduation_student_term_unique');
            $t->index(['campus_id','term_assignment_id','status'],'gep_graduation_scope');
        });
        \App\Support\GepStudentPermissions::registerMissing();
        $ids=DB::table('access_permissions')->where('module','gep-students.graduation')->pluck('id');
        foreach(DB::table('access_roles')->whereIn('code',['super-admin','central-office-admin'])->pluck('id') as $role)
            foreach($ids as $id)DB::table('access_role_permissions')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function down(): void
    {
        Schema::dropIfExists('tb_gep_graduation');
        $ids=DB::table('access_permissions')->where('module','gep-students.graduation')->where('action','!=','view')->pluck('id');
        foreach(['access_role_permissions','access_department_permissions','access_user_permission_overrides'] as $table)DB::table($table)->whereIn('permission_id',$ids)->delete();
        DB::table('access_permissions')->whereIn('id',$ids)->delete();
    }
};
