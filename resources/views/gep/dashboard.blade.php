@extends('layouts.app')
@section('title','GEP Dashboard')
@section('content')
@vite(['resources/css/pages/gep-dashboard.css','resources/js/gepDashboard.js'])
<div class="gep-dashboard">
    @if(!$canView)
        <section class="gep-dash-panel mt-3"><h2>Welcome to GEP</h2><p class="text-secondary mb-0">Enrollment insights are available to staff with GEP enrollment access. Contact your administrator to enable access for your campus.</p></section>
    @else
        @include('gep._dashboard-content')
        @include('staff-management._photo-viewer')
    @endif
</div>
@endsection
