<?php

namespace App\Http\Controllers;

use App\Models\AcademicYear;
use App\Services\{StatisticsListReportData, StatisticsListWorkbook};
use App\Support\AcademicReportPermissions;
use Illuminate\Http\Request;

class StatisticsListReportController
{
    private function campuses(Request $request, ?string $exportPermission = null)
    {
        return $request->user()->accessibleCampuses()->orderBy('campus_name_en')->get()
            ->filter(fn ($campus) => $request->user()->hasPermission('reports.view', $campus->id)
                && $request->user()->hasPermission('reports.statistics-list-reports.view', $campus->id)
                && (!$exportPermission || $request->user()->hasPermission($exportPermission, $campus->id)))->values();
    }

    private function centralAllowed(Request $request): bool
    {
        $user = $request->user();
        $centralStaff = $user->isSuperAdmin() || $user->is_global || $user->roles()->where('is_global', true)->where('access_roles.status', 1)->exists();
        return $centralStaff && $this->campuses($request, AcademicReportPermissions::STATISTICS_LIST_CENTRAL_EXPORT)->isNotEmpty();
    }

    public function index(Request $request, array $reportTypes)
    {
        return view('reports.statistics-list', [
            'reportTypes' => $reportTypes, 'type' => 'statistics-list-reports',
            'academicYears' => AcademicYear::regular()->orderByDesc('academic_year')->get(),
            'campuses' => $campuses = $this->campuses($request, AcademicReportPermissions::STATISTICS_LIST_CAMPUS_EXPORT),
            'campusAllowed' => $campuses->isNotEmpty(), 'centralAllowed' => $this->centralAllowed($request),
            'defaultYearId' => AcademicYear::regular()->where('lifecycle_status', 'started')->orderByDesc('academic_year')->value('id'),
        ]);
    }

    public function download(Request $request)
    {
        abort_unless(AcademicReportPermissions::canView($request->user(), 'statistics-list-reports'), 403);
        // Retain compatibility with existing single-date download links.
        if (!$request->hasAny(['date_from', 'date_to']) && $request->filled('report_date')) {
            $legacy = $request->validate(['report_date' => ['required', 'date_format:Y-m-d']]);
            $request->merge(['date_from' => \Carbon\CarbonImmutable::parse($legacy['report_date'])->startOfMonth()->toDateString(), 'date_to' => $legacy['report_date']]);
        }
        $input = $request->validate([
            'mode' => ['required', 'in:campus,central'], 'academic_year_id' => ['required', 'integer', 'exists:tb_academic_year,id'],
            'campus_id' => ['required_if:mode,campus', 'nullable', 'integer'],
            'date_from' => ['required', 'date_format:Y-m-d', 'before_or_equal:date_to'],
            'date_to' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.now('Asia/Phnom_Penh')->toDateString()],
        ]);
        $year = AcademicYear::regular()->findOrFail($input['academic_year_id']);
        $yearDateRules = array_filter([
            $year->start_date ? 'after_or_equal:'.$year->start_date->toDateString() : null,
            $year->end_date ? 'before_or_equal:'.$year->end_date->toDateString() : null,
        ]);
        $request->validate(['date_from' => $yearDateRules, 'date_to' => $yearDateRules], [
            'date_from.after_or_equal' => 'The range must fall within the selected academic year.',
            'date_to.before_or_equal' => 'The range must fall within the selected academic year.',
        ]);
        $permission = $input['mode'] === 'central' ? AcademicReportPermissions::STATISTICS_LIST_CENTRAL_EXPORT : AcademicReportPermissions::STATISTICS_LIST_CAMPUS_EXPORT;
        $campuses = $this->campuses($request, $permission);
        if ($input['mode'] === 'central') {
            abort_unless($this->centralAllowed($request), 403);
        } else {
            abort_unless($campuses->contains('id', (int) $input['campus_id']), 403);
            $campuses = $campuses->where('id', (int) $input['campus_id'])->values();
        }
        abort_if($campuses->isEmpty(), 403);
        $data = app(StatisticsListReportData::class)->build($request, $year, $campuses, $input['date_to'], $input['date_from']);
        $path = app(StatisticsListWorkbook::class)->create($data, $input['mode']);
        $prefix = $input['mode'] === 'central' ? 'WIS' : StatisticsListReportData::campusCode($campuses->first());
        $filename = preg_replace('/[^\pL\pN _.-]/u', '', $prefix).'_Student_Statistics_List_'.$year->academic_year.'_'.$input['date_from'].'_to_'.$input['date_to'].'_Report.xlsx';
        return response()->download($path, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend(true);
    }
}
