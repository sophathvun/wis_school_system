<?php

use App\Http\Controllers\G9ExamLanguageController;
use App\Models\User;
use App\Services\G9ExamLanguageForms;
use App\Support\G9NationalExamPermissions as Access;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use Symfony\Component\HttpKernel\Exception\HttpException;

require_once __DIR__.'/G12NationalExam.php';

function createG9ExamLanguageSchema($test): void
{
    createG12NationalSchema();Access::register();
    (require database_path('migrations/2026_12_02_000004_create_exam_language_signoffs.php'))->up();
    (require database_path('migrations/2026_12_01_000005_create_g9_exam_language_selections.php'))->up();
    (require database_path('migrations/2026_12_02_000005_add_phone_to_g9_exam_language_selection.php'))->up();
    Schema::table('tb_student',function(Blueprint $t){$t->string('full_name_kh')->nullable();$t->boolean('status')->default(true);$t->date('date_of_birth')->nullable();});
    Schema::table('tb_student',fn(Blueprint $t)=>$t->integer('nationality_country_id')->nullable());
    Schema::table('tb_student',fn(Blueprint $t)=>$t->text('current_address_kh')->nullable());
    Schema::table('tb_student',fn(Blueprint $t)=>$t->string('birth_province_kh')->nullable());
    Schema::table('tb_student',fn(Blueprint $t)=>$t->string('gender')->nullable());
    Schema::table('tb_student',fn(Blueprint $t)=>$t->string('family_number')->nullable());
    Schema::create('tb_family',function(Blueprint $t){$t->id();$t->string('family_number');$t->softDeletes();});
    Schema::create('tb_family_student',function(Blueprint $t){$t->integer('student_id');$t->integer('family_id');$t->string('relationship_type')->nullable();foreach(['is_primary_contact','has_pickup_authorization','has_portal_access'] as $field)$t->boolean($field)->default(false);$t->timestamps();});
    Schema::create('tb_country',function(Blueprint $t){$t->id();foreach(['nationality_name_kh','nationality_name_en','country_name_kh','country_name_en'] as $field)$t->string($field)->nullable();});
    Schema::create('tb_academic_year',function(Blueprint $t){$t->id();$t->string('academic_year');$t->string('period_type')->default('regular');$t->string('lifecycle_status')->default('started');$t->softDeletes();});
    Schema::create('tb_grade',function(Blueprint $t){$t->id();$t->string('grade');$t->string('grade_short_name')->nullable();$t->softDeletes();});
    Schema::create('tb_class',function(Blueprint $t){$t->id();$t->string('class_name');$t->softDeletes();});
    Schema::create('tb_group',function(Blueprint $t){$t->id();$t->string('group_name');$t->softDeletes();});
    Schema::create('tb_session',function(Blueprint $t){$t->id();$t->string('session_short_name');$t->softDeletes();});
    Schema::create('tb_student_enrollment',function(Blueprint $t){$t->id();foreach(['student_id','campus_id','academic_year_id','grade_id','class_id','group_id'] as $field)$t->integer($field)->nullable();$t->boolean('status')->default(true);$t->string('enrollment_status')->default('active');});
    Schema::table('tb_student_enrollment',fn(Blueprint $t)=>$t->integer('session_id')->nullable());
    Schema::create('tb_family_member',function(Blueprint $t){$t->id();$t->string('relationship_type')->nullable();foreach(['full_name_kh','full_name_en','occupation_kh','occupation_en','occupation'] as $field)$t->string($field)->nullable();$t->integer('occupation_id')->nullable();$t->softDeletes();});
    Schema::table('tb_family_member',fn(Blueprint $t)=>$t->integer('family_id')->nullable());
    Schema::create('tb_occupation',function(Blueprint $t){$t->id();$t->string('occupation_name_kh')->nullable();$t->string('occupation_name_en')->nullable();$t->softDeletes();});
    Schema::create('tb_student_family_member',function(Blueprint $t){$t->integer('student_id');$t->integer('family_member_id');$t->string('relationship_type')->nullable();$t->boolean('is_primary_contact')->default(false);$t->timestamps();});
    Schema::create('tb_branding_setting',function(Blueprint $t){$t->id();$t->string('report_logo_1_path')->nullable();});
    DB::table('tb_academic_year')->insert([['id'=>1,'academic_year'=>'2026-2027'],['id'=>2,'academic_year'=>'2025-2026']]);
    DB::table('tb_grade')->insert([['id'=>1,'grade'=>'Grade 9','grade_short_name'=>'G9'],['id'=>2,'grade'=>'Grade 8','grade_short_name'=>'8']]);
    DB::table('tb_class')->insert(['id'=>1,'class_name'=>'A']);
    foreach([[1,1,1,1],[2,2,1,1],[3,1,2,1],[4,1,1,2]] as [$id,$campus,$grade,$year]){
        if($id!==1)DB::table('tb_student')->insert(['id'=>$id,'student_id'=>'S'.$id,'full_name_en'=>'Student '.$id]);
        DB::table('tb_student_enrollment')->insert(['id'=>$id,'student_id'=>$id,'campus_id'=>$campus,'grade_id'=>$grade,'academic_year_id'=>$year,'class_id'=>1]);
    }
    $test->forms=new G9ExamLanguageForms;$test->controller=new G9ExamLanguageController;$test->admin=User::find(1);
}

function examLanguageUser(array $actions): User
{
    foreach($actions as $action)DB::table('access_user_permission_overrides')->insert(['user_id'=>2,'permission_id'=>DB::table('access_permissions')->where('code','g9-national-exams.'.$action)->value('id'),'allowed'=>true]);
    return User::find(2);
}
