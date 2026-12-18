<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_g9_exam_histories', function (Blueprint $table) {
            $table->string('source', 30)->nullable();
            $table->string('school_name')->nullable();
            $table->text('change_reason')->nullable();
        });
        Schema::create('student_g9_exam_history_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('tb_student')->restrictOnDelete();
            $table->json('before_values')->nullable();
            $table->json('after_values');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_g9_exam_history_changes');
        Schema::table('student_g9_exam_histories', fn (Blueprint $table) => $table->dropColumn(['source', 'school_name', 'change_reason']));
    }
};
