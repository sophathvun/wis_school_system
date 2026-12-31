<?php

use App\Support\DisciplineDashboardWidgets;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        foreach (DisciplineDashboardWidgets::definitions() as $widget) {
            DB::table('dashboard_widgets')->updateOrInsert(['code' => $widget['code']],
                $widget + ['created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('dashboard_widgets')->whereIn('code', array_column(DisciplineDashboardWidgets::definitions(), 'code'))->delete();
    }
};
