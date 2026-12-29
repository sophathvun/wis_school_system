<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tb_student_document', fn (Blueprint $table) => $table->json('previous_storage_locations')->nullable());
    }

    public function down(): void
    {
        if (DB::table('tb_student_document')->whereNotNull('previous_storage_locations')->exists()) throw new RuntimeException('Retain previous storage mappings for aligned documents.');
        Schema::table('tb_student_document', fn (Blueprint $table) => $table->dropColumn('previous_storage_locations'));
    }
};
