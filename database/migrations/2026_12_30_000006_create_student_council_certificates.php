<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('student_council_certificate_settings',function(Blueprint $table){
            $table->id();$table->unsignedBigInteger('academic_year_id')->unique();$table->date('given_date')->nullable();$table->string('number_prefix',20);
            $table->string('given_location',250);$table->unsignedInteger('version')->default(1);$table->timestamps();
        });
        Schema::create('student_council_certificate_templates',function(Blueprint $table){$table->id();$table->json('layout')->nullable();$table->unsignedInteger('version')->default(1);$table->timestamps();});
        DB::table('student_council_certificate_templates')->insert(['id'=>1,'version'=>1,'created_at'=>now(),'updated_at'=>now()]);
        Schema::create('student_council_certificates',function(Blueprint $table){
            $table->id();$table->unsignedBigInteger('member_id')->unique();$table->unsignedBigInteger('setting_id')->index();$table->unsignedInteger('sequence');
            $table->string('certificate_number',32)->unique();$table->timestamps();$table->unique(['setting_id','sequence']);
        });
        foreach(['certificates'=>'Manage Student Council Certificates','certificate-template'=>'Edit Student Council Certificate Template'] as $action=>$name)DB::table('access_permissions')->insertOrIgnore(['code'=>'student-council.'.$action,'module'=>'student-council','action'=>$action,'name'=>$name,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function down(): void { Schema::dropIfExists('student_council_certificates');Schema::dropIfExists('student_council_certificate_templates');Schema::dropIfExists('student_council_certificate_settings'); }
};
