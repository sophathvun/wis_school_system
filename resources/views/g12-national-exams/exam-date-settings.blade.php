@extends('layouts.app')
@section('title','G12 Exam Date Settings')
@section('content')
@vite(['resources/js/g12ExamDateSettings.js','resources/css/pages/exam-language-signoff.css'])
<div class="card mx-auto" style="max-width:700px" data-signoff-settings data-g12-exam-date-settings>
    <div class="card-header"><h2 class="card-title">G12 Exam Date Settings</h2><a class="btn btn-outline-secondary ms-auto" href="{{ route('g12-national-exams.exam-language',['academic_year_id'=>$year->id]) }}">Back</a></div>
    <div class="card-body">
        @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
        @if(isset($errors) && $errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
        <form method="GET" action="{{ route('g12-national-exams.exam-date-settings') }}" data-exam-date-year-form>
            <div class="premium-form-field staff-form-field mb-4"><label class="form-label" for="exam-date-year">Academic Year</label><select class="form-select" id="exam-date-year" name="academic_year_id">@foreach($years as $choice)<option value="{{ $choice->id }}" @selected($year->id===$choice->id) data-en="{{ $choice->academic_year }}">{{ $choice->academic_year }}</option>@endforeach</select></div>
        </form>
        <p class="text-secondary">Set the Grade 12 National Exam session date for {{ $year->academic_year }}. This date applies to every campus and appears in the G9 certificate verification report heading for Print, Excel and PDF.</p>
        <form method="POST" action="{{ route('g12-national-exams.exam-date-settings.save') }}" data-exam-date-save>
            @csrf<input type="hidden" name="academic_year_id" value="{{ $year->id }}"><input type="hidden" name="version" value="{{ $setting->version??0 }}">
            @include('shared.exam-language-signoff-date',['role'=>'exam','settings'=>['exam_date'=>$setting->exam_date??'']])
            <p class="form-hint">Leave the date blank if it has not been confirmed. Reports will show a blank date placeholder.</p>
            <div class="text-end mt-4"><button type="submit" class="btn btn-primary">Save Exam Date</button></div>
        </form>
    </div>
</div>
@endsection
