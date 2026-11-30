<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tb_gep_attendance_leave',function(Blueprint $t){
            $t->id();$t->foreignId('enrollment_id')->constrained('tb_gep_enrollment')->restrictOnDelete();
            $t->foreignId('gep_student_id')->constrained('tb_gep_student')->restrictOnDelete();
            $t->foreignId('term_assignment_id')->constrained('tb_gep_term_assignment')->restrictOnDelete();
            $t->foreignId('campus_id')->constrained('tb_school_info')->restrictOnDelete();
            $t->date('start_date');$t->date('end_date');$t->string('reason',500);$t->unsignedTinyInteger('missed_sessions')->default(0);
            $t->string('status',20)->default('approved');$t->unsignedInteger('version')->default(1);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamp('cancelled_at')->nullable();$t->string('cancellation_reason',500)->nullable();$t->timestamps();
            $t->index(['campus_id','term_assignment_id','start_date'],'gep_leave_scope');
        });
        Schema::table('tb_gep_attendance',fn(Blueprint $t)=>$t->foreignId('leave_id')->nullable()->constrained('tb_gep_attendance_leave')->restrictOnDelete());
        \App\Support\GepAcademicPermissions::registerMissing();
        $ids=DB::table('access_permissions')->where('module','gep-attendance')->whereIn('action',['leave-create','leave-cancel'])->pluck('id');
        foreach(DB::table('access_roles')->whereIn('code',['super-admin','central-office-admin'])->pluck('id') as $role)
            foreach($ids as $id)DB::table('access_role_permissions')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function down(): void
    {
        Schema::table('tb_gep_attendance',fn(Blueprint $t)=>$t->dropConstrainedForeignId('leave_id'));
        Schema::dropIfExists('tb_gep_attendance_leave');
        $ids=DB::table('access_permissions')->where('module','gep-attendance')->whereIn('action',['leave-create','leave-cancel'])->pluck('id');
        foreach(['access_role_permissions','access_department_permissions','access_user_permission_overrides'] as $table)DB::table($table)->whereIn('permission_id',$ids)->delete();
        DB::table('access_permissions')->whereIn('id',$ids)->delete();
    }
};
