@extends('layouts.app')
@section('title','GEP Withdrawn Students')
@section('content')
@vite(['resources/css/reports.css','resources/css/pages/gep-promotion.css','resources/css/pages/gep-attendance.css','resources/css/pages/gep-attendance-reports.css','resources/js/gepWithdrawalReport.js'])
<div class="gep-report-main reports-workspace gep-promotion gep-attendance">
    <section class="card"><div class="card-header"><h2 class="card-title">GEP Withdrawn Students · Data Filters</h2></div><div class="card-body">
        <form method="get" class="row g-3" data-gep-withdrawal-filters>
            <input type="hidden" name="perPage" value="{{ $filters['perPage']??25 }}">
            @foreach(['term_assignment_id'=>['Academic Year / Term',$terms,'term'],'campus_id'=>['Campus',$campuses,'campus_name_en'],'level_id'=>['Level',$levels,'level_name'],'class_id'=>['Class',$classes,'class_name'],'group_id'=>['Group',$groups,'session_name']] as $key=>[$label,$choices,$name])
            <div class="col-md-4 report-filter-field scholarship-field"><label class="form-label" for="withdrawal-{{ $key }}">{{ $label }}</label><select class="form-select" id="withdrawal-{{ $key }}" name="{{ $key }}"><option value="">All {{ $label }}</option>
                @foreach($choices as $choice)
                @if($options[$key]->contains($choice->id))<option value="{{ $choice->id }}" @selected(($filters[$key]??'')==$choice->id)>{{ $key==='term_assignment_id'?$choice->academicYear->academic_year.' / '.$choice->term->term_name:$choice->$name }}</option>@endif
                @endforeach
            </select></div>
            @endforeach
            <div class="col-md-4 report-filter-field scholarship-field"><label class="form-label" for="withdrawal-status">Withdrawal Status</label><select class="form-select" id="withdrawal-status" name="withdrawal_status">@foreach(['approved'=>'Approved','pending'=>'Pending','rejected'=>'Rejected','all'=>'All Statuses'] as $value=>$label)<option value="{{ $value }}" @selected($filters['withdrawal_status']===$value)>{{ $label }}</option>@endforeach</select></div>
            <noscript><button class="btn btn-primary" type="submit">Apply Filters</button></noscript>
        </form>
    </div></section>
    <section class="card"><div class="card-header flex-wrap gap-3"><h2 class="card-title">REPORT PREVIEW</h2><div class="ms-auto d-flex gap-2">
        @foreach(['print'=>['Print','ti-printer'],'xlsx'=>['Excel','ti-file-spreadsheet'],'pdf'=>['PDF','ti-file-type-pdf']] as $format=>[$label,$icon])<a class="btn btn-outline-primary" href="{{ route('gep.reports.withdrawn-students.download',[...$filters,'format'=>$format]) }}" @if($format==='print') target="_blank" rel="noopener" @endif><i class="ti {{ $icon }} me-1"></i>{{ $label }}</a>@endforeach
    </div></div><div class="card-body"><div class="report-summary-card"><div class="report-summary-item report-summary-total"><div class="report-summary-label">Total Students</div><div class="report-summary-number">{{ number_format($total) }}</div></div></div><div class="table-responsive">@include('gep._withdrawal-report-table')</div></div>
    <div class="card-footer">@include('gep._reentry-pagination',['paginator'=>$withdrawals,'paginationId'=>'gep-withdrawal-report','selectedSize'=>$filters['perPage']??25])</div></section>
</div>
@endsection
