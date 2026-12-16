<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::table('wmi_registrations',fn(Blueprint $table)=>$table->json('reference_documents')->nullable()); }
    public function down(): void { Schema::table('wmi_registrations',fn(Blueprint $table)=>$table->dropColumn('reference_documents')); }
};
