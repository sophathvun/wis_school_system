<?php

namespace App\Services;

use App\Models\{AcademicYear, EnrollmentWorkflowAction, SchoolInfo, StudentEnrollment};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class StatisticsListReportData
{
    public function build(Request $request, AcademicYear $year, Collection $campuses, string $date, ?string $dateFrom = null): array
    {
        $cutoff = CarbonImmutable::parse($date, 'Asia/Phnom_Penh');
        $periodStart = $dateFrom ?? $cutoff->startOfMonth()->toDateString();
        $ids = $campuses->pluck('id');
        // Select one current placement before campus filtering, including transfers and re-entry.
        $query = StudentEnrollment::with(['student', 'campus', 'grade', 'schoolClass', 'session'])
            ->where('academic_year_id', $year->id)->where('status', 1)
            ->where(fn ($q) => $q->whereIn('enrollment_status', ['active', 'completed', 'graduated'])
                ->orWhere(fn ($exited) => $exited->whereIn('enrollment_status', ['withdrawn', 'transferred'])->whereDate('ended_on', '>', $date)))
            ->where(fn ($q) => $q->whereNull('enrolled_on')->orWhereDate('enrolled_on', '<=', $date));
        app(StudentReentryPlacements::class)->excludeSuperseded($query, 'tb_student_enrollment', $date);
        $students = $query->orderByRaw("CASE WHEN enrollment_status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('enrolled_on')->orderByDesc('id')->get()->unique('student_id')->whereIn('campus_id', $ids)
            ->sortBy(fn ($e) => sprintf('%06d:%06d:%06d:%s', $e->campus_id, $e->grade?->grade_order, $e->schoolClass?->class_order, $e->student?->full_name_en))->values();
        $start = $year->start_date?->toDateString() ?? (substr($year->academic_year, 0, 4).'-09-01');
        $withdrawals = app(WithdrawalReportRows::class)->query($date)
            ->with(['student', 'campus', 'grade', 'schoolClass', 'session'])
            ->where('action_type', 'withdrawal')->where('withdrawal_status', 'approved')->where('enrollment_status', 'withdrawn')
            ->where('academic_year_id', $year->id)->whereIn('campus_id', $ids)
            ->whereBetween('effective_on', [$start, $date])->orderByDesc('effective_on')->get()
            ->unique(fn ($row) => $row->student_id.':'.$row->campus_id)->values();
        // Both movement lists use the same inclusive range selected on the form.
        $monthlyWithdrawals = $withdrawals->filter(function ($event) use ($periodStart, $date) {
            $withdrawnOn = $event->effective_on?->toDateString();
            return $withdrawnOn !== null && $withdrawnOn >= $periodStart && $withdrawnOn <= $date;
        })->values();
        $transfers = EnrollmentWorkflowAction::with(['student', 'fromCampus', 'toCampus', 'fromGrade', 'toGrade', 'fromClass', 'toClass', 'fromSession', 'toSession'])
            ->where('status', 'completed')->whereIn('action_type', ['transfer', 'class_transfer', 'selected_transfer'])
            ->where('from_academic_year_id', $year->id)->whereIn('from_campus_id', $ids)
            ->whereDate('effective_on', '>=', $periodStart)->whereDate('effective_on', '<=', $date)
            ->orderBy('effective_on')->get();
        $classes = $students->concat($withdrawals)->groupBy(fn ($e) => $e->campus_id.':'.$e->grade_id.':'.($e->class_id ?? 0))
            ->map(function ($rows, $key) use ($students, $withdrawals, $monthlyWithdrawals) {
                $placement = $rows->first();
                $matches = fn ($e) => $e->campus_id.':'.$e->grade_id.':'.($e->class_id ?? 0) === $key;
                $members = $students->filter($matches);
                return [
                    'campus_id' => $placement->campus_id, 'grade' => self::grade($placement->grade?->grade_short_name ?: $placement->grade?->grade),
                    'grade_order' => (int) $placement->grade?->grade_order, 'class_order' => (int) $placement->schoolClass?->class_order,
                    'label' => self::classLabel($placement),
                    'members' => $members, 'new' => $members->where('student_type', 'new')->count(),
                    'monthly' => $monthlyWithdrawals->filter($matches)->count(), 'cumulative' => $withdrawals->filter($matches)->count(),
                ];
            })->sortBy(fn ($c) => sprintf('%06d:%06d:%06d:%s', $c['campus_id'], $c['grade_order'], $c['class_order'], $c['label']))->values();
        return compact('year', 'campuses', 'date', 'students', 'withdrawals', 'monthlyWithdrawals', 'transfers', 'classes') + ['preparedBy' => $request->user()->name, 'dateFrom' => $dateFrom];
    }

    public static function grade(?string $value): string
    {
        $value = strtoupper(preg_replace('/[\s_-]/', '', $value ?? ''));
        if (in_array($value, ['N', 'NA', 'NURSERY'], true)) return 'N';
        if (preg_match('/K([123])/', $value, $m)) return 'K'.$m[1];
        if (preg_match('/(?:G|GRADE)?(\d+)/', $value, $m)) return (string) (int) $m[1];
        return $value ?: 'Other';
    }

    public static function female($student): bool
    {
        return in_array(strtolower(trim($student?->gender ?? '')), ['f', 'female'], true);
    }

    public static function classLabel($placement, string $gradeRelation = 'grade', string $classRelation = 'schoolClass'): string
    {
        $grade = self::grade($placement->$gradeRelation?->grade_short_name ?: $placement->$gradeRelation?->grade);
        $class = $placement->$classRelation?->class_name;
        if (!$class) return $grade;
        return preg_match('/^[A-Za-z]$/', $class) ? $grade.$class : $class;
    }

    public static function campusCode(SchoolInfo $campus): string
    {
        // Campus names are the application's authoritative display labels.
        $name = trim($campus->campus_name_en);
        if (preg_match('/\(([A-Z0-9]+)\)/i', $name, $m)) return strtoupper($m[1]);
        return $name;
    }
}
