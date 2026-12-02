@extends('layouts.app')
@section('title','Statistics Signature Settings')
@section('content')
<div class="card mx-auto" style="max-width:900px">
    <div class="card-header"><h2 class="card-title">{{ strtoupper($module) }} Statistics Signature Settings · {{ $year->academic_year }}</h2><a class="btn btn-outline-primary ms-auto" href="{{ route($module.'-national-exams.exam-language',['academic_year_id'=>$year->id,'campus_id'=>$campusId]) }}">Back to students</a></div>
    <div class="card-body">
        @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
        <form method="GET" class="mb-4"><input type="hidden" name="academic_year_id" value="{{ $year->id }}"><label class="form-label" for="signoffCampus">Campus</label><div class="d-flex gap-2"><select class="form-select" name="campus_id" id="signoffCampus">@foreach($campuses as $campus)<option value="{{ $campus->id }}" @selected($campusId==$campus->id)>{{ $campus->campus_name_en }}</option>@endforeach</select><button class="btn btn-outline-primary">Load</button></div></form>
        <p class="text-secondary">These settings apply to this campus and academic year in campus statistics reports and the Excel student-list statistics sheet. Leave fields blank to print spaces for completion by hand.</p>
        <form method="POST" action="{{ route('exam-language-signoff.save',$module) }}">@csrf<input type="hidden" name="academic_year_id" value="{{ $year->id }}"><input type="hidden" name="campus_id" value="{{ $campusId }}">
            <div class="row g-4">@foreach(['prepared'=>'Prepared by / រៀបចំដោយ','approved'=>'Approved by / អនុម័តដោយ'] as $role=>$label)<div class="col-md-6"><fieldset class="border rounded-3 p-3"><legend class="float-none w-auto px-2 fs-4">{{ $label }}</legend>@foreach(['name'=>'Name','date'=>'Date','position'=>'Position'] as $field=>$title)<div class="mb-3"><label class="form-label" for="{{ $role.'_'.$field }}">{{ $title }}</label><input class="form-control" type="{{ $field==='date'?'date':'text' }}" id="{{ $role.'_'.$field }}" name="{{ $role.'_'.$field }}" value="{{ old($role.'_'.$field,$settings[$role.'_'.$field]??'') }}" @if($field!=='date') maxlength="255" @endif></div>@endforeach</fieldset></div>@endforeach</div>
            <div class="mt-4 text-end"><button class="btn btn-primary">Save Settings</button></div>
        </form>
    </div>
</div>
@endsection
