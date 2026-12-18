<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Schema,DB};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('student_support_cases',function(Blueprint $t){
            $t->id();$t->string('program',3);$t->unsignedBigInteger('campus_id');$t->unsignedBigInteger('student_key');$t->unsignedBigInteger('enrollment_id');
            $t->string('student_code',80);$t->string('student_name');$t->string('academic_label');$t->string('class_label')->nullable();
            $t->string('kind',20);$t->string('category',100);$t->string('title',180);$t->text('description');$t->string('priority',20)->default('normal');
            $t->string('status',20)->default('referred');$t->date('occurred_on');$t->date('review_on')->nullable();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();$t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->text('closure_summary')->nullable();$t->timestamp('closed_at')->nullable();$t->unsignedInteger('version')->default(1);$t->timestamps();
            $t->index(['program','campus_id','status']);$t->index(['program','student_key']);
        });
        Schema::create('student_support_appointments',function(Blueprint $t){
            $t->id();$t->string('program',3);$t->unsignedBigInteger('campus_id');$t->unsignedBigInteger('student_key');$t->unsignedBigInteger('enrollment_id');
            $t->string('student_code',80);$t->string('student_name');$t->foreignId('case_id')->nullable()->constrained('student_support_cases')->restrictOnDelete();
            $t->foreignId('host_id')->constrained('users')->restrictOnDelete();$t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->string('type',30);$t->string('title',180);$t->dateTime('starts_at');$t->dateTime('ends_at');$t->string('room',100);$t->unsignedSmallInteger('buffer_minutes')->default(0);
            $t->json('staff_ids');$t->json('attendees');$t->text('invitation')->nullable();$t->string('status',20)->default('scheduled');
            $t->json('attendance')->nullable();$t->text('outcome')->nullable();$t->text('change_reason')->nullable();$t->uuid('series_id')->nullable();
            $t->unsignedInteger('reminder_minutes')->default(60);$t->dateTime('reminder_at')->nullable();$t->dateTime('reminded_at')->nullable();
            $t->unsignedInteger('version')->default(1);$t->timestamps();$t->index(['program','campus_id','starts_at']);$t->index(['host_id','starts_at']);
        });
        Schema::create('student_support_notes',function(Blueprint $t){
            $t->id();$t->foreignId('case_id')->constrained('student_support_cases')->restrictOnDelete();$t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->string('type',20);$t->longText('body');$t->timestamps();
        });
        Schema::create('student_support_actions',function(Blueprint $t){
            $t->id();$t->foreignId('case_id')->constrained('student_support_cases')->restrictOnDelete();$t->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();$t->string('title',180);$t->text('goal');$t->date('due_on');
            $t->string('type',20);$t->string('status',20)->default('pending');$t->text('progress')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();$t->timestamp('approved_at')->nullable();$t->unsignedInteger('version')->default(1);$t->timestamps();
        });
        Schema::create('student_support_documents',function(Blueprint $t){
            $t->id();$t->foreignId('case_id')->constrained('student_support_cases')->restrictOnDelete();$t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->string('name');$t->string('path');$t->string('mime',100);$t->unsignedBigInteger('size');$t->timestamps();
        });
        Schema::create('student_support_events',function(Blueprint $t){
            $t->id();$t->string('program',3);$t->unsignedBigInteger('campus_id');$t->unsignedBigInteger('case_id')->nullable();$t->unsignedBigInteger('appointment_id')->nullable();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();$t->string('action',100);$t->json('metadata')->nullable();$t->timestamps();
        });
        Schema::create('student_support_settings',function(Blueprint $t){
            $t->id();$t->string('program',3);$t->unsignedBigInteger('campus_id');$t->json('data');$t->timestamps();$t->unique(['program','campus_id']);
        });
        Schema::create('student_support_availability',function(Blueprint $t){
            $t->id();$t->foreignId('user_id')->constrained('users')->restrictOnDelete();$t->json('data');$t->timestamps();$t->unique('user_id');
        });
        Schema::create('student_support_reminders',function(Blueprint $t){
            $t->id();$t->foreignId('appointment_id')->constrained('student_support_appointments')->restrictOnDelete();$t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->dateTime('starts_at');$t->timestamps();$t->unique(['appointment_id','user_id','starts_at'],'support_reminder_unique');
        });
        foreach(\App\Support\StudentSupportPermissions::ACTIONS as $action=>$name)DB::table('access_permissions')->updateOrInsert(
            ['code'=>'student-discipline.'.$action],['module'=>'student-discipline','action'=>$action,'name'=>$name,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function down(): void
    {
        foreach(['reminders','availability','settings','events','documents','actions','notes','appointments','cases'] as $name)Schema::dropIfExists('student_support_'.$name);
        $ids=DB::table('access_permissions')->where('module','student-discipline')->where('action','!=','view')->pluck('id');
        foreach(['access_role_permissions','access_department_permissions','access_user_permission_overrides'] as $table)DB::table($table)->whereIn('permission_id',$ids)->delete();
        DB::table('access_permissions')->whereIn('id',$ids)->delete();
    }
};
