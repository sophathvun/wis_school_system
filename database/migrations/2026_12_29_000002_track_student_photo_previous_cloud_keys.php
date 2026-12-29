<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_photo_cloud_copies', function (Blueprint $table) {
            $table->json('previous_object_keys')->nullable();
            $table->string('object_key', 600)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('student_photo_cloud_copies')->whereNotNull('previous_object_keys')->exists()
            || DB::table('student_photo_cloud_copies')->whereRaw('LENGTH(object_key) > 200')->exists()) throw new RuntimeException('Retain previous cloud photo keys and folder paths for recovery.');
        Schema::table('student_photo_cloud_copies', function (Blueprint $table) {
            $table->dropColumn('previous_object_keys');
            $table->string('object_key', 200)->change();
        });
    }
};
