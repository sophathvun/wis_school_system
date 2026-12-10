<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('student_g9_exam_histories',fn(Blueprint $table)=>$table->foreignId('province_id')->nullable()->constrained('tb_province')->restrictOnDelete());
    }
    public function down(): void
    {
        Schema::table('student_g9_exam_histories',fn(Blueprint $table)=>$table->dropConstrainedForeignId('province_id'));
    }
};
