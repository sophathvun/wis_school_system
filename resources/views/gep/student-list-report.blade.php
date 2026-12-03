@extends('layouts.app')
@section('title','GEP '.($reportLabel??'Student List'))
@section('content')
@vite(['resources/css/pages/gep-promotion.css','resources/css/pages/gep-attendance.css','resources/css/pages/gep-attendance-reports.css','resources/js/gepStudentListReport.js'])
@include('gep._student-list-report-content')
@endsection
