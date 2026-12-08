<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::table('wmi_online_settings',fn(Blueprint $table)=>$table->string('payment_qr_path')->nullable()); }
    public function down(): void { Schema::table('wmi_online_settings',fn(Blueprint $table)=>$table->dropColumn('payment_qr_path')); }
};
