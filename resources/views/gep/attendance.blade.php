@extends('layouts.app')
@section('title','GEP Student Attendance')
@section('content')
@vite(['resources/css/pages/gep-promotion.css','resources/css/pages/gep-attendance.css','resources/js/gepAttendance.js'])
@include('gep._attendance-content')
@if($tab==='daily')@include('gep._enrollment-photo-viewer')@endif
@endsection
