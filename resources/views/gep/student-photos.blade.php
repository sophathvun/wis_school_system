@extends('layouts.app')
@section('title','GEP Student Photos')
@section('content')
@vite(['resources/css/pages/gep-promotion.css','resources/css/pages/student-photo-report.css','resources/js/gepStudentPhotos.js'])
<style>
.gep-photo-header{background:#23395d;color:#fff;border-bottom:0;border-radius:var(--tblr-card-border-radius,12px) var(--tblr-card-border-radius,12px) 0 0}.gep-photo-header .card-title{color:#fff}.gep-photo-header .btn-outline-primary{color:#fff;border-color:#dbe5f6}.gep-photo-header .btn-outline-primary:hover{background:#fff;color:#23395d}.gep-photo-header .badge{background:#ffffff20!important;color:#fff!important}
[data-gep-photo-filters] .scholarship-select-toggle{position:relative;padding-right:36px;background-image:none}
[data-gep-photo-filters] .scholarship-select-toggle::after{content:'';position:absolute;right:15px;top:50%;width:8px;height:8px;border:solid currentColor;border-width:0 2px 2px 0;transform:translateY(-70%) rotate(45deg);pointer-events:none;opacity:.65}
[data-gep-photo-filters] .is-open .scholarship-select-toggle::after{transform:translateY(-25%) rotate(225deg)}
</style>
<div class="d-grid gap-3 gep-promotion">
<section class="card"><div class="card-header gep-photo-header"><h2 class="card-title">STUDENT PHOTOS</h2><a class="btn btn-outline-primary ms-auto" href="{{ route('help.show','gep-reports-student-photos') }}">Help &amp; guides</a></div><div class="card-body">
<form method="get" class="row g-3" data-gep-photo-filters>
@php($fields=[
    ['term_assignment_id','Academic Year / Term','Select Academic Year / Term',$terms->map(fn($t)=>['value'=>$t->id,'label'=>$t->academicYear->academic_year.' / '.$t->term->term_name])],
    ['campus_id','Campus','Select Campus',$campuses->map(fn($c)=>['value'=>$c->id,'label'=>$c->campus_name_en])],
    ['level_class','Level / Class','All Levels / Classes',$classes],
    ['student_id','Student Name','All Students',$students->map(fn($s)=>['value'=>$s->id,'label'=>($s->profile['full_name_en']??$s->profile['full_name_kh']??'').' ('.$s->student_identifier.')'])]
])
@foreach($fields as [$name,$label,$placeholder,$choices])
<div class="col-sm-6 col-xl-3 scholarship-field"><label for="photo-{{ $name }}" class="form-label">{{ $label }}</label><select id="photo-{{ $name }}" name="{{ $name }}" class="form-select"><option value="">{{ $placeholder }}</option>@foreach($choices as $choice)<option value="{{ $choice['value'] }}" @selected((string)($filters[$name]??'')===(string)$choice['value'])>{{ $choice['label'] }}</option>@endforeach</select></div>
@endforeach
</form></div></section>
<section class="card"><div class="card-header gep-photo-header flex-wrap gap-2"><h2 class="card-title">REPORT PREVIEW</h2><span class="badge bg-primary-lt">{{ $photoStudents->count() }} students</span>
<div class="ms-auto d-flex gap-2">@foreach(['print'=>['Print','ti-printer'],'pdf'=>['PDF','ti-file-type-pdf']] as $format=>[$label,$icon])<div class="dropdown"><button class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown" @disabled(!$hasDataFilter)><i class="ti {{ $icon }} me-1"></i>{{ $label }}</button><div class="dropdown-menu dropdown-menu-end">@foreach(['4x6'=>'Photo 4×6 cm','3x4'=>'Photo 3×4 cm'] as $size=>$sizeLabel)<a class="dropdown-item" href="{{ route('gep.reports.student-photos.download',[...$filters,'format'=>$format,'photo_size'=>$size]) }}" @if($format==='print')target="_blank" rel="noopener"@endif>{{ $sizeLabel }}</a>@endforeach</div></div>@endforeach</div></div>
<div class="card-body">@include('reports._student-photo-preview')</div></section>
</div>
@endsection
