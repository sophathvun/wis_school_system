<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_student_document', function (Blueprint $table) {
            $table->string('legacy_public_path', 500)->nullable();
            $table->timestamp('cloud_migrated_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('tb_student_document')->whereNotNull('legacy_public_path')->exists()) {
            throw new RuntimeException('Retain the original-path record for migrated documents.');
        }
        Schema::table('tb_student_document', fn (Blueprint $table) => $table->dropColumn(['legacy_public_path', 'cloud_migrated_at']));
    }
};
