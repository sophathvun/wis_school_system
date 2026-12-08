<?php

namespace App\Http\Controllers;

use App\Support\GepReportPermissions;
use Illuminate\Http\Request;

class GepReportController
{
    public function index(Request $request, ?string $reportSection = null)
    {
        $sections = array_filter(GepReportPermissions::SECTIONS, fn ($key) => GepReportPermissions::allows($request->user(), $key), ARRAY_FILTER_USE_KEY);
        if ($reportSection === null) {
            abort_unless($sections, 403);
            return redirect()->route('gep.reports.section', ['reportSection' => array_key_first($sections)]);
        }
        abort_unless(isset(GepReportPermissions::SECTIONS[$reportSection]), 404);
        abort_unless(isset($sections[$reportSection]), 403);
        if ($reportSection === 'assign-signatories') return app(GepReportSignatoryController::class)->index($request);
        if ($reportSection === 'student-list') return app(GepStudentListReportController::class)->index($request);
        if ($reportSection === 'student-contact-list') return app(GepStudentContactListReportController::class)->index($request);
        if ($reportSection === 'attendance-list') return app(GepAttendanceListReportController::class)->index($request);
        if ($reportSection === 'withdrawn-students') return app(GepWithdrawalReportController::class)->index($request);
        if ($reportSection === 'student-statistics-detail') return app(GepStudentStatisticsDetailController::class)->index($request);
        if ($reportSection === 'student-statistics') return app(GepStudentStatisticsSummaryController::class)->index($request);
        if ($reportSection === 'student-photos') return app(GepStudentPhotoReportController::class)->index($request);
        if ($reportSection === 'customize-student-list') return app(GepCustomStudentListController::class)->index($request);
        if ($reportSection === 'graduated-certificates') return app(GepCertificateReportController::class)->index($request);
        return view('gep.reports', ['current' => GepReportPermissions::SECTIONS[$reportSection]]);
    }
}
