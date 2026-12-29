<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('idrive_upload_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 64);
            $table->string('path_hash', 64);
            $table->text('object_key');
            $table->string('sha256', 64);
            $table->unsignedBigInteger('size');
            $table->timestamp('verified_at');
            $table->unique(['scope', 'path_hash']);
        });
    }
    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('idrive_upload_receipts')->exists()) throw new RuntimeException('Retain upload receipts while cloud copies exist.');
        Schema::dropIfExists('idrive_upload_receipts');
    }
};
