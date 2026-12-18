<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        DB::table('access_permissions')->insertOrIgnore([
            'code' => 'reports.statistics-list-reports.view', 'module' => 'reports.statistics-list-reports',
            'action' => 'view', 'name' => 'View Statistics & List Reports', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $id = DB::table('access_permissions')->where('code', 'reports.statistics-list-reports.view')->value('id');
        $source = DB::table('access_permissions')->where('code', 'reports.student-statistics-detail.view')->value('id');
        foreach (['access_role_permissions' => 'role_id', 'access_department_permissions' => 'department_id', 'access_user_permission_overrides' => 'user_id'] as $table => $owner) {
            $query = DB::table($table)->where('permission_id', $source);
            if ($owner === 'user_id') $query->where('allowed', true);
            foreach ($query->pluck($owner) as $ownerId) DB::table($table)->insertOrIgnore([
                $owner => $ownerId, 'permission_id' => $id, 'created_at' => $now, 'updated_at' => $now,
            ] + ($owner === 'user_id' ? ['allowed' => true] : []));
        }
    }

    public function down(): void
    {
        $id = DB::table('access_permissions')->where('code', 'reports.statistics-list-reports.view')->value('id');
        foreach (['access_role_permissions', 'access_department_permissions', 'access_user_permission_overrides'] as $table) DB::table($table)->where('permission_id', $id)->delete();
        DB::table('access_permissions')->where('id', $id)->delete();
    }
};
