<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void { \App\Support\GepReportPermissions::registerMissing(); }
    public function down(): void { DB::table('access_permissions')->where('code','gep-reports.attendance-list.view')->delete(); }
};
