@extends('layouts.app')
@section('title','GEP Attendance Reports')
@section('content')
@vite(['resources/css/pages/gep-promotion.css','resources/css/pages/gep-attendance.css','resources/css/pages/gep-attendance-reports.css','resources/js/gepAttendance.js'])
@include('gep._attendance-reports-content')
@endsection
