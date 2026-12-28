<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_photo_cloud_copies', function (Blueprint $table) {
            $table->id();
            $table->string('source_path', 500);
            $table->string('source_path_hash', 64);
            $table->string('sha256', 64);
            $table->string('object_key', 200);
            $table->string('mime_type', 40);
            $table->unsignedInteger('size');
            $table->timestamps();
            $table->unique(['source_path_hash', 'sha256'], 'student_photo_cloud_version');
        });
    }

    public function down(): void
    {
        if (DB::table('student_photo_cloud_copies')->exists()) throw new RuntimeException('Retain photo cloud copy mappings while archived photos exist.');
        Schema::dropIfExists('student_photo_cloud_copies');
    }
};
