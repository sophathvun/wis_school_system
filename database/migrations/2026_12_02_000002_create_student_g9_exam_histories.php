<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('student_g9_exam_histories',function(Blueprint $table){
            $table->id();$table->unsignedBigInteger('student_id')->unique();
            $table->string('exam_center')->nullable();$table->date('exam_date')->nullable();
            $table->string('room_number',80)->nullable();$table->string('seat_number',80)->nullable();
            $table->unsignedInteger('version')->default(1);$table->unsignedBigInteger('updated_by');$table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('student_g9_exam_histories'); }
};
