@extends('layouts.app')
@section('title','Student Council')
@section('page-header','')
@section('content')
@vite(['resources/css/pages/student-council.css','resources/js/studentCouncil.js'])
<div class="council-workspace" data-student-council data-success="{{ session('success','') }}">
    <div class="council-layout">
        <aside class="council-sidebar">
            <header class="council-nav-header"><h2><i class="ti ti-users-group me-2" aria-hidden="true"></i>Student Council</h2><button type="button" class="council-nav-toggle" aria-controls="council-navigation" aria-expanded="true" data-council-toggle><i class="ti ti-layout-sidebar-left-collapse" aria-hidden="true" data-council-chevron></i></button></header>
            <nav id="council-navigation" aria-label="Student Council sections">
                @foreach($tabs as $tab=>[$label,$icon,$title,$description])
                <a class="council-tab {{ $activeTab===$tab?'active':'' }}" href="{{ route('student-council.index',['tab'=>$tab]) }}" title="{{ $label }}" @if($activeTab===$tab) aria-current="page" @endif><span class="council-tab-icon"><i class="ti {{ $icon }}" aria-hidden="true"></i></span><span class="council-tab-label">{{ $label }}</span><i class="ti ti-chevron-right council-tab-arrow" aria-hidden="true"></i></a>
                @endforeach
            </nav>
        </aside>
        <section class="council-content" aria-label="{{ $tabs[$activeTab][2] }}">
            @if($activeTab==='certificates')<header class="council-content-heading"><h2 id="council-section-heading">{{ $tabs[$activeTab][2] }}</h2></header>@endif
            <div class="council-content-body">
                @if(session('success'))<noscript><div class="alert alert-success" role="status">{{ session('success') }}</div></noscript>@endif
                @if($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
                @if($activeTab==='students')
                    @include('student-council.member-form')
                    @include('student-council.members')
                @elseif($activeTab==='settings')
                    @include('student-council.positions')
                @else
                    <div class="council-empty"><span class="council-empty-icon"><i class="ti {{ $tabs[$activeTab][1] }}" aria-hidden="true"></i></span><h3>{{ $activeTab==='certificates'?'Council certificates':'Council configuration' }}</h3><p>{{ $activeTab==='certificates'?'Certificate templates and generation options will be configured here.':'Council positions and other module settings will be configured here.' }}</p></div>
                @endif
            </div>
        </section>
    </div>
</div>
@endsection
