@extends('layouts.app')
@section('title','Skipping Grade Import/Export Data')
@section('page-header')
<div class="container-fluid"><div class="page-pretitle">Student Skipping Grade</div><h2 class="page-title">Import/Export Data</h2></div>
@endsection
@section('content')
@include('student-skipping-grade._workspace-start',['activeTab'=>'import-export'])
<div class="skipping-page" data-skipping-page data-success="{{ session('success') }}">
    @if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    <div class="card mb-3">
        <div class="card-header skipping-header"><h3 class="card-title">Skipping Grade History CSV</h3></div>
        <div class="card-body"><p>Download the sample, replace its two fictional records with actual student history, and save as CSV UTF-8.</p><a class="btn btn-outline-primary" href="{{ route('student-skipping-grade.history.csv',['sample'=>1]) }}"><i class="ti ti-download me-1"></i>Sample CSV (2 records)</a></div>
    </div>
    @if($permissions['approve'])
    <div class="card mb-3">
        <div class="card-header skipping-header"><h3 class="card-title">Import History CSV</h3></div>
        <form method="post" enctype="multipart/form-data" action="{{ route('student-skipping-grade.history.import') }}">@csrf
            <div class="card-body"><p>Import previously approved skipping-grade history. Student enrollments remain unchanged.</p><p class="text-secondary">Use existing Student IDs and placements in finished or archived regular academic years. Dates: YYYY-MM-DD. Maximum 500 records / 2 MB. Any invalid or duplicate row rejects the entire file.</p><label class="form-label" for="skippingHistoryCsv">CSV file</label><input class="form-control" type="file" id="skippingHistoryCsv" name="csv_file" accept=".csv,text/csv" required></div>
            <div class="card-footer text-end"><button class="btn btn-primary" type="submit"><i class="ti ti-upload me-1"></i>Import Approved History</button></div>
        </form>
    </div>
    @endif
    @if($permissions['print-reports'])
    <div class="card">
        <div class="card-header skipping-header"><h3 class="card-title">Export History CSV</h3></div>
        <form method="get" action="{{ route('student-skipping-grade.history.csv') }}">
            <div class="card-body"><p>Export approved historical records using the same columns as the import sample.</p><div class="skipping-form-grid">
                <div class="premium-form-field"><label class="form-label" for="historyExportYear">Academic Year</label><select class="form-select" name="academic_year_id" id="historyExportYear" data-skipping-searchable="Academic Year"><option value="">All Years</option>@foreach($academicYears as $year)<option value="{{ $year->id }}">{{ $year->academic_year }}</option>@endforeach</select></div>
                <div class="premium-form-field"><label class="form-label" for="historyExportCampus">Campus</label><select class="form-select" name="campus_id" id="historyExportCampus" data-skipping-searchable="Campus"><option value="">All Campuses</option>@foreach($campuses as $campus)<option value="{{ $campus->id }}">{{ $campus->campus_name_en }}</option>@endforeach</select></div>
            </div></div>
            <div class="card-footer text-end"><button class="btn btn-outline-primary" type="submit"><i class="ti ti-file-spreadsheet me-1"></i>Export History CSV</button></div>
        </form>
    </div>
    @endif
</div>
@include('student-skipping-grade._workspace-end')
@endsection
@push('styles') @vite(['resources/css/pages/student-skipping-grade.css','resources/css/pages/student-skipping-grade-report.css']) @endpush
@push('scripts') @vite('resources/js/studentSkippingGrade.js') @endpush
