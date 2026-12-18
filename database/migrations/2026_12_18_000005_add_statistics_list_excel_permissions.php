<?php

use App\Support\AcademicReportPermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        foreach (AcademicReportPermissions::statisticsListExportCatalog() as $permission) {
            DB::table('access_permissions')->insertOrIgnore($permission + ['created_at' => $now, 'updated_at' => $now]);
        }
        $source = DB::table('access_permissions')->where('code', 'reports.statistics-list-reports.view')->value('id');
        if (!$source) return;
        $ids = DB::table('access_permissions')->whereIn('code', array_column(AcademicReportPermissions::statisticsListExportCatalog(), 'code'))->pluck('id', 'code');
        $rolesHaveDeletedAt = Schema::hasColumn('access_roles', 'deleted_at');
        foreach (['access_role_permissions' => 'role_id', 'access_department_permissions' => 'department_id', 'access_user_permission_overrides' => 'user_id'] as $table => $owner) {
            $query = DB::table($table)->where('permission_id', $source);
            if ($owner === 'user_id') $query->where('allowed', true);
            foreach ($query->pluck($owner) as $ownerId) {
                $central = $owner === 'role_id' && DB::table('access_roles')->where('id', $ownerId)->where('is_global', true)->where('status', 1)
                    ->when($rolesHaveDeletedAt, fn ($roles) => $roles->whereNull('deleted_at'))->exists();
                if ($owner === 'user_id') {
                    $central = DB::table('users')->where('id', $ownerId)->where('is_global', true)->exists()
                        || DB::table('access_user_roles as ur')->join('access_roles as r', 'r.id', '=', 'ur.role_id')
                            ->where('ur.user_id', $ownerId)->where('r.is_global', true)->where('r.status', 1)
                            ->when($rolesHaveDeletedAt, fn ($roles) => $roles->whereNull('r.deleted_at'))->exists();
                }
                foreach ($ids as $code => $id) {
                    if ($code === AcademicReportPermissions::STATISTICS_LIST_CENTRAL_EXPORT && !$central) continue;
                    DB::table($table)->insertOrIgnore([
                        $owner => $ownerId, 'permission_id' => $id, 'created_at' => $now, 'updated_at' => $now,
                    ] + ($owner === 'user_id' ? ['allowed' => true] : []));
                }
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('access_permissions')->whereIn('code', array_column(AcademicReportPermissions::statisticsListExportCatalog(), 'code'))->pluck('id');
        foreach (['access_role_permissions', 'access_department_permissions', 'access_user_permission_overrides'] as $table) DB::table($table)->whereIn('permission_id', $ids)->delete();
        DB::table('access_permissions')->whereIn('id', $ids)->delete();
    }
};
