@extends('layouts.app')
@section('title', 'Statistics & List Reports')
@push('styles')
    @vite('resources/css/reports.css')
@endpush
@push('scripts')
    @vite('resources/js/reportsIndex.js')
@endpush
@section('page-header')
<div class="container-fluid"><div class="page-pretitle">WIS Academic Reports</div><h2 class="page-title">Statistics &amp; List Reports</h2></div>
@endsection
@section('content')
@php
    $selectedYear = (string) old('academic_year_id', request('academic_year_id', $defaultYearId ?? $academicYears->first()?->id));
    $selectedCampus = (string) old('campus_id', request('campus_id', auth()->user()->active_campus_id));
    $rangeTo = old('date_to', request('date_to', now('Asia/Phnom_Penh')->toDateString()));
    $rangeFrom = old('date_from', request('date_from', now('Asia/Phnom_Penh')->startOfMonth()->toDateString()));
@endphp
<div class="row g-3 reports-workspace" data-report-type="statistics-list-reports">
    <div class="col-lg-2 report-tabs-column">
        <div class="card reports-tabs-card">
            <div class="card-header report-header-dark-blue"><h3 class="card-title">Report Types</h3></div>
            <div class="list-group list-group-flush reports-tabs-list">
                @foreach($reportTypes as $key => $label)
                <a href="{{ route('reports.index', ['type' => $key]) }}" class="list-group-item list-group-item-action {{ $type === $key ? 'active' : '' }}"><i class="ti ti-file-spreadsheet me-2" aria-hidden="true"></i><span class="report-tab-label">{{ $label }}</span></a>
                @endforeach
            </div>
        </div>
    </div>
    <div class="col-lg-10 report-content-column">
        <div class="card">
            <div class="card-header report-header-dark-blue"><h3 class="card-title">Statistics &amp; List Reports</h3></div>
            <form method="get" action="{{ route('reports.excel', ['type' => $type]) }}">
                <div class="card-body">
                    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
                    <div class="row g-3">
                        <div class="col-md-4 report-filter-field"><label class="form-label" id="statisticsListYearLabel">Academic Year</label>
                            <div class="report-filter-combobox" data-target="statisticsListYear">
                                <button type="button" class="report-filter-toggle" aria-labelledby="statisticsListYearLabel"><span>{{ $academicYears->firstWhere('id', (int)$selectedYear)?->academic_year }}</span><i class="ti ti-chevron-down" aria-hidden="true"></i></button>
                                <div class="report-filter-menu"><input type="search" class="form-control report-filter-search" placeholder="Search Academic Year" aria-label="Search Academic Year"><div class="report-filter-options">@foreach($academicYears as $year)<button type="button" data-value="{{ $year->id }}">{{ $year->academic_year }}</button>@endforeach</div></div>
                            </div>
                            <input type="hidden" id="statisticsListYear" name="academic_year_id" value="{{ $selectedYear }}">
                        </div>
                        <div class="col-md-4 report-filter-field"><label class="form-label" id="statisticsListCampusLabel">Campus</label>
                            <div class="report-filter-combobox" data-target="statisticsListCampus">
                                <button type="button" class="report-filter-toggle" aria-labelledby="statisticsListCampusLabel"><span>{{ $campuses->firstWhere('id', (int)$selectedCampus)?->campus_name_en ?: 'Select campus' }}</span><i class="ti ti-chevron-down" aria-hidden="true"></i></button>
                                <div class="report-filter-menu"><input type="search" class="form-control report-filter-search" placeholder="Search Campus" aria-label="Search Campus"><div class="report-filter-options"><button type="button" data-value="">Select campus</button>@foreach($campuses as $campus)<button type="button" data-value="{{ $campus->id }}">{{ $campus->campus_name_en }}</button>@endforeach</div></div>
                            </div>
                            <input type="hidden" id="statisticsListCampus" name="campus_id" value="{{ $selectedCampus }}">
                        </div>
                        <div class="col-md-4 report-filter-field statistics-list-date-range" data-statistics-date-range data-range-contained data-max-date="{{ now('Asia/Phnom_Penh')->toDateString() }}">
                            <label class="form-label" for="statisticsListDateRange">Report Date Range</label>
                            <input class="form-control" id="statisticsListDateRange" value="{{ $rangeFrom }} to {{ $rangeTo }}" autocomplete="off" placeholder="DD-MMM-YYYY to DD-MMM-YYYY" required>
                            <input type="hidden" name="date_from" value="{{ $rangeFrom }}"><input type="hidden" name="date_to" value="{{ $rangeTo }}">
                            <button type="button" class="date-picker-trigger date-picker-calendar-button" data-range-toggle aria-label="Open report date range calendar" aria-expanded="false" aria-controls="statisticsListRangePopup"><i class="ti ti-calendar" aria-hidden="true"></i></button>
                            <div class="date-picker-popup att-range-popup d-none" id="statisticsListRangePopup" role="dialog" aria-label="Select report date range"></div>
                        </div>
                    </div>
                    <div class="statistics-list-range-container" data-range-container hidden></div>
                    <p class="text-secondary small mt-3 mb-0">Student totals are shown as of the end date. Transfers and period withdrawals use the selected range; cumulative withdrawals cover the academic year.</p>
                    <p class="text-secondary mt-3 mb-0">Campus exports include statistics, transfers and withdrawals for the selected range, and the student list. Central exports include all permitted campuses and the template’s historical comparisons. Totals remain Excel formulas.</p>
                    @unless($centralAllowed)<p class="text-secondary small mt-2 mb-0">The Central export requires a central staff account and the Central Excel export permission.</p>@endunless
                </div>
                <div class="card-footer d-flex justify-content-end">
                    <div class="dropdown">
                        <button type="button" class="btn btn-primary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="ti ti-file-spreadsheet me-2" aria-hidden="true"></i>Excel Export</button>
                        <div class="dropdown-menu dropdown-menu-end">
                            <button class="dropdown-item" type="submit" name="mode" value="campus" @disabled(!$campusAllowed)>Statistics &amp; List Report (Campus)</button>
                            <button class="dropdown-item" type="submit" name="mode" value="central" @disabled(!$centralAllowed)>Statistics &amp; List Report (Central)</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
