<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasTable('student_support_discipline_options'))Schema::create('student_support_discipline_options',function(Blueprint $t){
            $t->id();$t->string('program',3);$t->string('kind',20);$t->string('code',40);$t->unsignedBigInteger('parent_id')->nullable();
            $t->string('name_en');$t->string('name_kh')->nullable();$t->text('description')->nullable();$t->json('level_ids')->nullable();
            $t->boolean('requires_approval')->default(true);$t->boolean('requires_document')->default(false);$t->boolean('active')->default(true);$t->unsignedInteger('sort_order')->default(0);
            $t->unsignedInteger('version')->default(1);$t->timestamps();$t->unique(['program','code']);$t->index(['program','kind','active']);
        });
        foreach(['student_gender'=>20,'student_name_kh'=>255,'student_photo'=>255] as $column=>$length){
            if(!Schema::hasColumn('student_support_cases',$column))Schema::table('student_support_cases',fn(Blueprint $t)=>$t->string($column,$length)->nullable());
        }
        if(!Schema::hasTable('student_support_encounters'))Schema::create('student_support_encounters',function(Blueprint $t){
            $t->id();$t->foreignId('case_id')->constrained('student_support_cases')->restrictOnDelete();$t->date('met_on');$t->date('incident_on');
            $t->unsignedBigInteger('category_id');$t->unsignedBigInteger('consequence_id')->nullable();$t->json('data');
            $t->string('status',25)->default('recorded');$t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();$t->text('review_reason')->nullable();
            $t->date('applied_on')->nullable();$t->unsignedInteger('version')->default(1);$t->timestamps();$t->index(['case_id','met_on']);
        });
        if(!Schema::hasIndex('student_support_encounters','support_encounters_consequence_status_date'))Schema::table('student_support_encounters',fn(Blueprint $t)=>$t->index(['consequence_id','status','applied_on'],'support_encounters_consequence_status_date'));
        foreach(['wis','gep'] as $program){
            DB::transaction(function()use($program){
                if(!DB::table('student_support_discipline_options')->where('program',$program)->exists())\App\Services\StudentDiscipline::seed($program);
            });
        }
        DB::table('access_permissions')->updateOrInsert(['code'=>'student-discipline.policy'],['module'=>'student-discipline','action'=>'policy','name'=>'Manage school-wide discipline configuration (Central)','created_at'=>now(),'updated_at'=>now()]);
    }
    public function down(): void
    {
        Schema::dropIfExists('student_support_encounters');Schema::dropIfExists('student_support_discipline_options');
        Schema::table('student_support_cases',fn(Blueprint $t)=>$t->dropColumn(['student_gender','student_name_kh','student_photo']));
        $id=DB::table('access_permissions')->where('code','student-discipline.policy')->value('id');
        if($id){foreach(['access_role_permissions','access_department_permissions','access_user_permission_overrides'] as $table)DB::table($table)->where('permission_id',$id)->delete();DB::table('access_permissions')->where('id',$id)->delete();}
    }
};
