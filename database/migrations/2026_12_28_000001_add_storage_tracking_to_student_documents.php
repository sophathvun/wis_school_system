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
            // NULL means an existing public-disk document. No legacy records are rewritten.
            $table->string('storage_disk', 40)->nullable();
            $table->string('local_mirror_path', 500)->nullable();
            $table->string('file_sha256', 64)->nullable();
            $table->boolean('storage_cleanup_pending')->default(false)->index();
        });
    }

    public function down(): void
    {
        if (DB::table('tb_student_document')->where('storage_disk', 'idrive_documents')->exists()) {
            throw new RuntimeException('Keep storage tracking while IDrive document records exist. Disable new cloud uploads instead.');
        }
        Schema::table('tb_student_document', function (Blueprint $table) {
            $table->dropIndex(['storage_cleanup_pending']);
            $table->dropColumn(['storage_disk', 'local_mirror_path', 'file_sha256', 'storage_cleanup_pending']);
        });
    }
};
