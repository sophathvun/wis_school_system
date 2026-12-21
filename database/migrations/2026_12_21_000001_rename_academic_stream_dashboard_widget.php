<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('dashboard_widgets')->where('code', 'students_by_track')->update([
            'name' => 'Students by Academic Stream',
            'description' => 'Student totals by academic stream.',
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('dashboard_widgets')->where('code', 'students_by_track')->update([
            'name' => 'Students by Track',
            'description' => 'Student totals by academic track.',
            'updated_at' => now(),
        ]);
    }
};
