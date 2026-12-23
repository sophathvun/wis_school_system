<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('wmi_scores',fn(Blueprint $table)=>$table->string('attendance',10)->default('present'));
    }
    public function down(): void
    {
        Schema::table('wmi_scores',fn(Blueprint $table)=>$table->dropColumn('attendance'));
    }
};
