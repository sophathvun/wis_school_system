<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StudentDisciplineOverview
{
    /** The caller supplies the permission, program, campus, year and month scoped cases. */
    public function build(Builder $cases, Collection $campuses, string $program, bool $openOnly = true): array
    {
        $open = (clone $cases)->where('kind', 'discipline');
        if ($openOnly) $open->where('status', '!=', 'closed');
        $students = (clone $open)->get(['id', 'campus_id', 'student_key', 'student_gender']);
        $counts = DB::table('student_support_encounters as encounters')
            ->join('student_support_cases as cases', 'cases.id', '=', 'encounters.case_id')
            ->whereIn('encounters.case_id', (clone $open)->select('id'))
            ->where('encounters.status', 'applied')->whereNotNull('encounters.consequence_id')
            ->select('cases.campus_id', 'encounters.consequence_id')
            ->selectRaw('COUNT(DISTINCT encounters.case_id) as total')
            ->groupBy('cases.campus_id', 'encounters.consequence_id')->get();
        $used = $counts->pluck('consequence_id')->all();
        $consequences = app(StudentDiscipline::class)->options($program)->where('kind', 'consequence')
            ->filter(fn ($option) => $option->active || in_array($option->id, $used))->values();
        $byCampus = $students->groupBy('campus_id');
        $campusRows = $campuses->map(function ($row) use ($byCampus, $counts) {
            $campusCounts = $counts->where('campus_id', $row['id']);
            return $row + $this->students($byCampus->get($row['id'], collect())) + [
                'consequences' => $campusCounts->mapWithKeys(fn ($count) => [(int) $count->consequence_id => (int) $count->total])->all(),
            ];
        });
        return ['campuses' => $campusRows, 'consequences' => $consequences,
            'totals' => $this->students($students) + ['cases' => $students->count(),
                'consequences' => $counts->groupBy('consequence_id')->map(fn ($rows) => (int) $rows->sum('total'))->all()]];
    }

    private function students(Collection $cases): array
    {
        // Use the latest case snapshot when a student has several open cases.
        $students = $cases->sortByDesc('id')->unique('student_key');
        $genders = $students->countBy(fn ($case) => match (mb_strtolower(trim((string) $case->student_gender))) {
            'm', 'male', 'ប្រុស' => 'M', 'f', 'female', 'ស្រី' => 'F', default => 'unknown',
        });
        $total = $students->count(); $male = (int) $genders->get('M', 0); $female = (int) $genders->get('F', 0);
        return ['students' => $total, 'male' => $male, 'female' => $female, 'unknown_gender' => $total - $male - $female,
            'male_percentage' => $total ? round($male / $total * 100, 1) : 0,
            'female_percentage' => $total ? round($female / $total * 100, 1) : 0];
    }
}
