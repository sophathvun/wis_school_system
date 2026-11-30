<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tb_gep_attendance_calendar',function(Blueprint $t){
            $t->id();$t->foreignId('term_assignment_id')->constrained('tb_gep_term_assignment')->restrictOnDelete();
            $t->foreignId('campus_id')->constrained('tb_school_info')->restrictOnDelete();
            $t->json('weekdays');$t->json('holidays');$t->unsignedInteger('version')->default(1);
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();
            $t->unique(['term_assignment_id','campus_id'],'gep_attendance_calendar_scope');
        });
        Schema::create('tb_gep_attendance',function(Blueprint $t){
            $t->id();$t->foreignId('gep_student_id')->constrained('tb_gep_student')->restrictOnDelete();
            $t->foreignId('enrollment_id')->constrained('tb_gep_enrollment')->restrictOnDelete();
            $t->foreignId('term_assignment_id')->constrained('tb_gep_term_assignment')->restrictOnDelete();
            $t->foreignId('campus_id')->constrained('tb_school_info')->restrictOnDelete();
            foreach(['level_id','class_id','class_type_id','group_id'] as $key)$t->unsignedBigInteger($key);
            $t->date('attendance_date');$t->string('status',1);$t->unsignedTinyInteger('missed_sessions')->default(0);
            $t->string('remarks',500)->nullable();$t->unsignedInteger('version')->default(1);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();$t->softDeletes();
            $t->unique(['gep_student_id','attendance_date'],'gep_attendance_student_date');
            $t->index(['term_assignment_id','campus_id','attendance_date'],'gep_attendance_scope');
        });
        Schema::create('tb_gep_attendance_events',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('attendance_id')->nullable();$t->foreignId('campus_id')->constrained('tb_school_info')->restrictOnDelete();
            $t->unsignedBigInteger('gep_student_id')->nullable();$t->string('action',30);$t->json('before_values')->nullable();$t->json('after_values')->nullable();
            $t->string('reason',500)->nullable();$t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();
            $t->index(['attendance_id','campus_id']);
        });
        \App\Support\GepAcademicPermissions::registerMissing();
        $ids=DB::table('access_permissions')->where('module','gep-attendance')->pluck('id');
        foreach(DB::table('access_roles')->whereIn('code',['super-admin','central-office-admin'])->pluck('id') as $role)
            foreach($ids as $id)DB::table('access_role_permissions')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$id,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function down(): void
    {
        foreach(['tb_gep_attendance_events','tb_gep_attendance','tb_gep_attendance_calendar'] as $table)Schema::dropIfExists($table);
        $ids=DB::table('access_permissions')->where('module','gep-attendance')->where('action','!=','view')->pluck('id');
        foreach(['access_role_permissions','access_department_permissions','access_user_permission_overrides'] as $table)DB::table($table)->whereIn('permission_id',$ids)->delete();
        DB::table('access_permissions')->whereIn('id',$ids)->delete();
    }
};
