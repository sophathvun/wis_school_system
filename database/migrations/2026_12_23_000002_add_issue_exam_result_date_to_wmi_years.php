<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('wmi_years', fn (Blueprint $table) => $table->date('issue_exam_result_date')->nullable());
    }

    public function down(): void
    {
        Schema::table('wmi_years', fn (Blueprint $table) => $table->dropColumn('issue_exam_result_date'));
    }
};
