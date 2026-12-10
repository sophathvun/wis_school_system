@extends('layouts.app')
@section('title','G12 Exam Date Settings')
@section('content')
@vite(['resources/js/g12ExamDateSettings.js','resources/css/pages/exam-language-signoff.css'])
<div class="card mx-auto" style="max-width:700px">
    @include('g12-national-exams.exam-date-settings-content',['modal'=>false])
</div>
@endsection
