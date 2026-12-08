<?php
namespace App\Support;

use App\Models\AcademicYear;
use Illuminate\Database\Eloquent\Builder;

final class WmiStudentPlacement
{
    public static function latest(Builder $query): Builder
    {
        // Imported historical years can have larger IDs than the current year.
        return $query->orderByDesc(AcademicYear::selectRaw("CASE WHEN lifecycle_status = 'started' THEN 1 ELSE 0 END")
                ->whereColumn('tb_academic_year.id','tb_student_enrollment.academic_year_id')->limit(1))
            ->orderByDesc(AcademicYear::select('academic_year')->whereColumn('tb_academic_year.id','tb_student_enrollment.academic_year_id')->limit(1))
            ->orderByDesc('tb_student_enrollment.id');
    }
}
