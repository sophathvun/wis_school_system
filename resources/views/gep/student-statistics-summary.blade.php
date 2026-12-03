@extends('layouts.app')
@section('title','GEP Student Statistics (Summary)')
@section('content')
@vite(['resources/css/pages/gep-promotion.css','resources/js/gepStatisticsDetail.js'])
<style>{!! file_get_contents(resource_path('css/pages/gep-statistics-detail.css')) !!}{!! file_get_contents(resource_path('css/pages/gep-statistics-summary.css')) !!}</style>
<style>.gep-summary-header{background:#23395d;color:#fff;border-bottom:0;border-radius:var(--tblr-card-border-radius,12px) var(--tblr-card-border-radius,12px) 0 0}.gep-summary-header .card-title{color:#fff}.gep-summary-header .btn-outline-primary{color:#fff;border-color:#dbe5f6}.gep-summary-header .btn-outline-primary:hover{background:#fff;color:#23395d}</style>
<div class="d-grid gap-3">
<section class="card"><div class="card-header gep-summary-header"><h2 class="card-title">STUDENT STATISTICS (Summary)</h2><a class="btn btn-outline-primary ms-auto" href="{{ route('help.show','gep-reports-student-statistics') }}">Help &amp; guides</a></div><div class="card-body">
<form method="get" class="row g-3 gep-promotion" data-gep-statistics-filters>
<div class="col-md-6 scholarship-field"><label class="form-label" for="summary-term">Academic Year / Term</label><select class="form-select" id="summary-term" name="term_assignment_id">@foreach($terms as $choice)<option value="{{ $choice->id }}" @selected($filters['term_assignment_id']==$choice->id)>{{ $choice->academicYear->academic_year }} / {{ $choice->term->term_name }}</option>@endforeach</select></div>
<div class="col-md-6 scholarship-field"><label class="form-label" for="summary-campus">Campus</label><select class="form-select" id="summary-campus" name="campus_id"><option value="">All campuses</option>@foreach($campuses as $choice)<option value="{{ $choice->id }}" @selected(($filters['campus_id']??'')==$choice->id)>{{ $choice->campus_name_en }}</option>@endforeach</select></div>
</form></div></section>
<section class="card"><div class="card-header gep-summary-header flex-wrap gap-2"><h2 class="card-title">REPORT PREVIEW</h2><div class="ms-auto d-flex gap-2">@foreach(['print'=>['Print','ti-printer'],'xlsx'=>['Excel','ti-file-spreadsheet'],'pdf'=>['PDF','ti-file-type-pdf']] as $format=>[$label,$icon])<a class="btn btn-outline-primary" href="{{ route('gep.reports.student-statistics.download',[...$filters,'format'=>$format]) }}" @if($format==='print')target="_blank" rel="noopener"@endif><i class="ti {{ $icon }} me-1"></i>{{ $label }}</a>@endforeach</div></div>
<div class="card-body"><header class="gep-statistics-header">@if($logo)<img src="{{ $logo }}" alt="GEP Report Logo">@endif<h1>{{ $title }}</h1><p>{{ $termLabel }}</p></header>
<div class="table-responsive">@include('gep._student-statistics-summary-table')</div>
<p class="text-secondary small mt-3 mb-0">Levels follow GEP Level Settings order. Counts include active, completed, and graduated enrollments in the selected term. Pending and withdrawn students are excluded.</p></div></section>
</div>
@endsection
