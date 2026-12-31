<?php

namespace App\Services;

use App\Models\{SchoolInfo, User};
use App\Support\StudentSupportPermissions as Access;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DisciplineDashboard
{
    /** Resolve one permission-scoped data set per dashboard request; no polling. */
    public function build(User $user, ?int $year, ?int $selectedCampus, array $codes): array
    {
        $support = app(StudentSupport::class);
        $r = Request::create('/dashboard', 'GET', ['academic_year_id' => $year]);
        $r->setUserResolver(fn () => $user);
        $campuses = SchoolInfo::whereIn('id', Access::campuses($user))->operatingInYear($year)
            ->when($selectedCampus, fn ($q) => $q->whereKey($selectedCampus))->orderBy('campus_name_en')->get();
        $ids = $campuses->modelKeys();
        $campus = $selectedCampus ?: ($ids[0] ?? 0);
        $program = 'wis';
        $dashboardWidget = true;
        $widgetAcademicYear = $year;
        $permissions = collect(Access::ACTIONS)->mapWithKeys(fn ($label, $action) => [$action => $campus && Access::allows($user, $action, $campus)])->all();
        $date = Carbon::now(StudentSupport::TIMEZONE)->toDateString();
        $meetingDate = $date;
        if (array_intersect($codes, ['discipline_open','discipline_today_cases','discipline_students','discipline_overdue'])) {
            $cases = $support->filterAcademicYear($support->cases($user, $program)->whereIn('campus_id', $ids), $r, $program);
        }
        if (array_intersect($codes, ['discipline_today','discipline_appointments','discipline_upcoming'])) {
            $meetings = $support->filterAcademicYear($support->appointments($user, $program)->whereIn('campus_id', $ids), $r, $program);
        }
        $stats = [];
        foreach (['open', 'today_cases'] as $key) {
            if (!in_array('discipline_'.$key, $codes, true)) continue;
            $query = (clone $cases)->where('kind', 'discipline');
            if ($key === 'open') $query->where('status', '!=', 'closed');
            else $query->whereDate('occurred_on', $date);
            $counts = (clone $query)->select('campus_id')->selectRaw('COUNT(*) as total')->groupBy('campus_id')->pluck('total', 'campus_id');
            $stats[$key] = (int) $counts->sum();
            $rows = $campuses->map(function ($item) use ($counts, $stats, $key, $year, $date, $user) {
                $total = (int) ($counts[$item->id] ?? 0);
                return ['id' => (int) $item->id, 'name' => $item->campus_name_en, 'total' => $total,
                    'percentage' => $stats[$key] ? round($total / $stats[$key] * 100, 1) : 0,
                    'url' => Access::allows($user, 'discipline', $item->id) ? route('student-discipline.index', [
                        'section' => 'discipline', 'academic_year_id' => $year, 'campus_id' => $item->id,
                    ] + ($key === 'open' ? ['status' => 'active'] : ['case_date' => $date])) : null];
            });
            $summary = app(StudentDisciplineOverview::class)->build($query, $rows, $program, $key === 'open');
            if ($key === 'open') { $openDisciplineSummary = $summary; $openCaseCampuses = $summary['campuses']; }
            else { $todayDisciplineSummary = $summary; $todayCaseCampuses = $summary['campuses']; }
        }
        if (in_array('discipline_students', $codes, true)) $stats['students'] = (clone $cases)->where('status', '!=', 'closed')->distinct()->count('student_key');
        if (in_array('discipline_overdue', $codes, true)) $stats['overdue'] = (clone $cases)->where('status', '!=', 'closed')->whereDate('review_on', '<', $date)->count();
        $dayStart = Carbon::parse($date, StudentSupport::TIMEZONE)->startOfDay()->utc();
        $dayEnd = Carbon::parse($date, StudentSupport::TIMEZONE)->endOfDay()->utc();
        if (in_array('discipline_today', $codes, true)) $stats['today'] = (clone $meetings)->whereBetween('starts_at', [$dayStart, $dayEnd])->count();
        if (in_array('discipline_appointments', $codes, true)) $appointments = (clone $meetings)->with('host')->whereBetween('starts_at', [$dayStart, $dayEnd])->orderBy('starts_at')->paginate(25, ['*'], 'discipline_appointments_page');
        if (in_array('discipline_upcoming', $codes, true)) {
            $upcomingQuery = (clone $meetings)->whereIn('status', StudentSupport::ACTIVE)->where('starts_at', '>=', now());
            $upcomingTotal = (clone $upcomingQuery)->count();
            $upcomingAppointments = $upcomingQuery->with('host')->orderBy('starts_at')->orderBy('id')->limit(6)->get();
        }
        if (array_intersect($codes, ['discipline_staff_total', 'discipline_staff_campuses', 'discipline_directory'])) {
            $directory = $support->directory()->filter(fn ($person) => in_array((int) $person->primary_campus_id, $ids, true)
                || $person->campuses->contains(fn ($item) => in_array((int) $item->id, $ids, true)))->values();
            $directory->each(function ($person) use ($ids) {
                if (!in_array((int) $person->primary_campus_id, $ids, true)) {
                    $person->directory_campus = $person->campuses->first(fn ($item) => in_array((int) $item->id, $ids, true))?->campus_name_en ?? 'Campus not assigned';
                }
            });
            $totals = fn ($people) => ['total' => $people->count(),
                'male' => $people->filter(fn ($p) => in_array(strtolower(trim($p->gender ?? '')), ['m','male']))->count(),
                'female' => $people->filter(fn ($p) => in_array(strtolower(trim($p->gender ?? '')), ['f','female']))->count()];
            $staffTotals = $totals($directory);
            $staffByCampus = $directory->groupBy('directory_campus')->map($totals);
        }
        return array_intersect_key(get_defined_vars(), array_flip([
            'program','campus','campuses','permissions','dashboardWidget','widgetAcademicYear','meetingDate','stats',
            'openDisciplineSummary','openCaseCampuses','todayDisciplineSummary','todayCaseCampuses',
            'appointments','upcomingTotal','upcomingAppointments','directory','staffTotals','staffByCampus',
        ]));
    }
}
