@extends('layouts.app')
@section('title','GEP Student Statistics (Detail)')
@section('content')
@vite(['resources/css/pages/gep-promotion.css','resources/js/gepStatisticsDetail.js'])
<style>{!! file_get_contents(resource_path('css/pages/gep-statistics-detail.css')) !!}</style>
<style>.gep-detail-header{background:#23395d;color:#fff;border-bottom:0;border-radius:var(--tblr-card-border-radius,12px) var(--tblr-card-border-radius,12px) 0 0}.gep-detail-header .card-title{color:#fff}.gep-detail-header .btn-outline-primary{color:#fff;border-color:#dbe5f6}.gep-detail-header .btn-outline-primary:hover{background:#fff;color:#23395d}</style>
<div class="d-grid gap-3">
<section class="card"><div class="card-header gep-detail-header"><h2 class="card-title">Student Statistics (Detail) - Data Filters</h2><a class="btn btn-outline-primary ms-auto" href="{{ route('help.show','gep-reports-student-statistics-detail') }}">Help &amp; guides</a></div><div class="card-body">
<form method="get" class="row g-3 align-items-end gep-promotion" data-gep-statistics-filters>
    <div class="col-md-4 scholarship-field"><label class="form-label" for="statistics-term">Academic Year / Term</label><select id="statistics-term" name="term_assignment_id" class="form-select">@foreach($terms as $choice)<option value="{{ $choice->id }}" @selected($filters['term_assignment_id']==$choice->id)>{{ $choice->academicYear->academic_year }} / {{ $choice->term->term_name }}</option>@endforeach</select></div>
    <div class="col-md-4 scholarship-field"><label class="form-label" for="statistics-campus">Campus</label><select id="statistics-campus" name="campus_id" class="form-select"><option value="">All campuses</option>@foreach($campuses as $choice)<option value="{{ $choice->id }}" @selected(($filters['campus_id']??'')==$choice->id)>{{ $choice->campus_name_en }}</option>@endforeach</select></div>
    <div class="col-md-4"><label class="form-label" for="statistics-month">Report Month</label><input id="statistics-month" type="month" name="month" class="form-control" value="{{ $filters['month'] }}" required></div>
</form></div></section>
<section class="card"><div class="card-header gep-detail-header flex-wrap gap-2"><h2 class="card-title">REPORT PREVIEW</h2><div class="ms-auto d-flex gap-2"><a class="btn btn-outline-primary" href="{{ route('gep.reports.student-statistics-detail.download',[...$filters,'format'=>'print']) }}" target="_blank" rel="noopener"><i class="ti ti-printer me-1"></i>Print</a><a class="btn btn-outline-primary" href="{{ route('gep.reports.student-statistics-detail.download',[...$filters,'format'=>'xlsx']) }}"><i class="ti ti-file-spreadsheet me-1"></i>Excel</a><a class="btn btn-outline-primary" href="{{ route('gep.reports.student-statistics-detail.download',[...$filters,'format'=>'pdf']) }}"><i class="ti ti-file-type-pdf me-1"></i>PDF</a></div></div>
<div class="card-body"><header class="gep-statistics-header">@if($logo)<img src="{{ $logo }}" alt="GEP Report Logo">@endif<h1>{{ $title }}</h1><p>{{ $termLabel }}</p></header><div class="table-responsive"><div style="min-width:1150px">@include('gep._student-statistics-detail-table')</div></div>
<p class="text-secondary small mt-3 mb-0">Student totals are based on enrollment and withdrawal dates through the end of the selected month. Monthly dropouts are approved withdrawals in that month; cumulative dropouts cover the selected term through that month. Payment figures use the current term enrollment payment status. Not Recorded enrollments are excluded from Paid and Unpaid counts.</p></div></section>
</div>
@endsection
