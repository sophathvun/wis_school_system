<?php

use App\Support\G12NationalExamPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasTable('tb_g12_exam_language_selection'))Schema::create('tb_g12_exam_language_selection',function(Blueprint $table){
            $table->id();$table->unsignedBigInteger('academic_year_id');$table->unsignedBigInteger('student_id');
            $table->string('exam_language',20);$table->string('exam_stream',20)->nullable();$table->text('reason')->nullable();
            $table->unsignedInteger('version')->default(1);$table->unsignedBigInteger('updated_by');$table->timestamps();
        });
        if(!Schema::hasIndex('tb_g12_exam_language_selection','g12_language_year_student_unique'))Schema::table('tb_g12_exam_language_selection',fn(Blueprint $table)=>$table->unique(['academic_year_id','student_id'],'g12_language_year_student_unique'));
        G12NationalExamPermissions::registerMissing();
    }
    public function down(): void { Schema::dropIfExists('tb_g12_exam_language_selection'); }
};
