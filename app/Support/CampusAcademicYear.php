<?php

namespace App\Support;

use App\Models\SchoolInfo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Availability is separate from campus access: closing a year never revokes staff access. */
class CampusAcademicYear
{
    public const TABLE = 'campus_academic_year_availability';

    public static function apply($query, ?int $yearId, string $campusColumn = 'tb_school_info.id')
    {
        if (!$yearId || !Schema::hasTable(self::TABLE)) return $query;

        return $query->whereNotIn($campusColumn, DB::table(self::TABLE)
            ->where('academic_year_id', $yearId)->where('is_operating', false)->select('campus_id'));
    }

    public static function assertOperating(int $campusId, int $yearId): void
    {
        if (!self::apply(SchoolInfo::where('status', 1), $yearId)->whereKey($campusId)->exists()) {
            throw ValidationException::withMessages(['campus_id' => 'This campus is closed for the selected academic year. Choose an operating campus.']);
        }
    }

    public static function save(int $campusId, array $closedYearIds, ?int $userId): void
    {
        DB::transaction(function () use ($campusId, $closedYearIds, $userId) {
            SchoolInfo::whereKey($campusId)->lockForUpdate()->firstOrFail();
            DB::table(self::TABLE)->where('campus_id', $campusId)->whereNotIn('academic_year_id', $closedYearIds)->delete();
            foreach ($closedYearIds as $yearId) {
                DB::table(self::TABLE)->upsert([
                    'campus_id' => $campusId, 'academic_year_id' => $yearId,
                    'is_operating' => false, 'updated_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
                ], ['campus_id', 'academic_year_id'], ['is_operating', 'updated_by', 'updated_at']);
            }
        });
    }
}
