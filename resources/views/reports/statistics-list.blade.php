@extends('layouts.app')
@section('title', 'Statistics & List Reports')
@push('styles')
    @vite('resources/css/reports.css')
@endpush
@section('page-header')
<div class="container-fluid"><div class="page-pretitle">WIS Academic Reports</div><h2 class="page-title">Statistics &amp; List Reports</h2></div>
@endsection
@section('content')
<div class="row g-3 reports-workspace">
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
                        <div class="col-md-4"><label class="form-label" for="statisticsListYear">Academic Year</label>
                            <select class="form-select" id="statisticsListYear" name="academic_year_id" required>
                                @foreach($academicYears as $year)<option value="{{ $year->id }}" @selected((string)old('academic_year_id', request('academic_year_id', $defaultYearId ?? $academicYears->first()?->id)) === (string)$year->id)>{{ $year->academic_year }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-4"><label class="form-label" for="statisticsListCampus">Campus</label>
                            <select class="form-select" id="statisticsListCampus" name="campus_id">
                                <option value="">Select campus for Campus export</option>
                                @foreach($campuses as $campus)<option value="{{ $campus->id }}" @selected((string)old('campus_id', request('campus_id', auth()->user()->active_campus_id)) === (string)$campus->id)>{{ $campus->campus_name_en }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-4"><label class="form-label" for="statisticsListDate">Report Date</label><input type="date" class="form-control" id="statisticsListDate" name="report_date" value="{{ old('report_date', request('report_date', now('Asia/Phnom_Penh')->toDateString())) }}" max="{{ now('Asia/Phnom_Penh')->toDateString() }}" required></div>
                    </div>
                    <p class="text-secondary mt-3 mb-0">Campus exports include statistics, monthly transfers and withdrawals, and the student list. Central exports include all permitted campuses and the template’s historical comparisons. Totals remain Excel formulas.</p>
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
