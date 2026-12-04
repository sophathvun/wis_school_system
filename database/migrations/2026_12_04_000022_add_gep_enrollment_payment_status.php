<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tb_gep_enrollment', function (Blueprint $table) {
            $table->string('payment_status', 20)->nullable()->index();
            $table->unsignedBigInteger('payment_updated_by')->nullable();
            $table->timestamp('payment_updated_at')->nullable();
        });
        \App\Support\GepEnrollmentPermissions::registerMissing();
    }

    public function down(): void
    {
        Schema::table('tb_gep_enrollment', function (Blueprint $table) {
            $table->dropIndex(['payment_status']);
            $table->dropColumn(['payment_status', 'payment_updated_by', 'payment_updated_at']);
        });
        DB::table('access_permissions')->where('code', 'gep-students.enrollment.payment')->delete();
    }
};
