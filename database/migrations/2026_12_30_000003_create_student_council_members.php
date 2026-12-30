<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::create('student_council_members',function(Blueprint $table){
            $table->id();$table->unsignedBigInteger('enrollment_id')->index();$table->string('leadership_position',150);
            $table->date('service_from');$table->date('service_to');$table->string('status',20)->default('active');
            $table->unsignedInteger('version')->default(1);$table->unsignedBigInteger('created_by')->nullable();$table->timestamps();$table->softDeletes();
        });
        foreach(['create'=>'Add Student Council Members','update'=>'Edit Student Council Members','delete'=>'Delete Student Council Members'] as $action=>$name)DB::table('access_permissions')->insertOrIgnore(['code'=>'student-council.'.$action,'module'=>'student-council','action'=>$action,'name'=>$name,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function down(): void { Schema::dropIfExists('student_council_members'); }
};
