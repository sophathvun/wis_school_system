<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('student_grade_repetition_reviews')) Schema::create('student_grade_repetition_reviews',function(Blueprint $table){
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('academic_year_id');
            $table->unsignedBigInteger('grade_id');
            $table->boolean('is_repeating')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('reviewed_by');
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['student_id','academic_year_id','grade_id'],'student_repetition_scope');
        });
        if (!Schema::hasTable('student_grade_repetition_events')) Schema::create('student_grade_repetition_events',function(Blueprint $table){
            $table->id();
            $table->unsignedBigInteger('enrollment_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('academic_year_id');
            $table->unsignedBigInteger('grade_id');
            $table->string('decision',20);
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->unsignedBigInteger('changed_by');
            $table->timestamp('created_at');
        });
        if (!Schema::hasIndex('student_grade_repetition_events','repetition_events_student_year')) {
            Schema::table('student_grade_repetition_events',fn (Blueprint $table) =>
                $table->index(['student_id','academic_year_id'],'repetition_events_student_year'));
        }
    }
    public function down(): void
    {
        Schema::dropIfExists('student_grade_repetition_events');
        Schema::dropIfExists('student_grade_repetition_reviews');
    }
};
