<?php

use App\Support\G9NationalExamPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tb_g9_exam_language_selection',function(Blueprint $table){
            $table->id();$table->unsignedBigInteger('academic_year_id');$table->unsignedBigInteger('student_id');
            $table->string('exam_language',20);$table->text('reason')->nullable();
            $table->unsignedInteger('version')->default(1);$table->unsignedBigInteger('updated_by');$table->timestamps();
            $table->unique(['academic_year_id','student_id']);
        });
        G9NationalExamPermissions::register();
    }
    public function down(): void { Schema::dropIfExists('tb_g9_exam_language_selection'); }
};
