@extends('layouts.app')
@section('title','My WMI Committee Assignment')
@section('content')
@vite('resources/css/pages/wmi-management.css')
<div class="container-xl py-3">
    @if($preview??false)<div class="alert alert-info"><strong>Staff Assignment Preview</strong> — This uses a saved committee member to show the staff template. Previewing does not approve the declaration or send notifications.</div><a class="btn btn-outline-primary mb-3" href="{{ route('wmi-management.section',['section'=>'preliminary-round','tab'=>'exam-committees','wmi_year_id'=>$committee->wmi_year_id,'wmi_exam_center_id'=>$committee->wmi_exam_center_id,'committee_id'=>$committee->id]) }}">Back to Exam Committees</a>@endif
    <a href="{{ route('notifications.index') }}" class="btn btn-outline-secondary mb-3"><i class="ti ti-arrow-left me-1" aria-hidden="true"></i>Back to Notifications</a>
    <section class="card wmi-years-card">
        <header class="card-header wmc-assignment-header"><div class="wmc-assignment-brand"><img class="wmc-assignment-logo" src="{{ asset('images/wmi_logo.png') }}" alt="World Mathematics Invitational" width="58" height="58"><div><div class="small">WMI {{ $document['year'] }} · Preliminary Round</div><h1 class="card-title mb-0">My Committee Assignment</h1></div></div><span class="badge bg-white text-dark ms-auto">{{ ucfirst($committee->status) }} · Revision {{ $committee->revision }}</span></header>
        <div class="card-body">
            <h2>{{ $document['center'] }}</h2><p class="text-secondary">Declaration {{ $document['declaration_number'] }} · {{ $document['location'] }}</p>
            @php
                $staffCard=app(\App\Services\WmiCommitteeNotifications::class)->staffCard($assignments);
                $assignmentHighlights=[
                    ['Exam Date',$document['exam_date']?\Carbon\Carbon::parse($document['exam_date'])->format('d-M-Y'):'Not set','ti-calendar-event','green','Examination day'],
                    ['Exam Time',($document['exam_start']?:'Not set').' – '.($document['exam_end']?:'Not set'),'ti-clock','purple','Cambodia time · UTC+7'],
                    ['Assigned To',$assignments[0]['name']??'No committee members saved','ti-user-check','pink','Your committee appointment'],
                ];
            @endphp
            <div class="wmc-assignment-highlights">
                @foreach($assignmentHighlights as [$label,$value,$icon,$tone,$hint])
                <article class="wmc-highlight wmc-highlight-{{ $tone }} {{ $icon==='ti-user-check'?'wmc-highlight-staff':'' }}">
                    <svg class="wmc-highlight-wave" viewBox="0 0 400 100" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path class="wmc-highlight-wave-back" d="M0 60 C95 95 185 85 275 65 C330 53 370 48 400 53 V100 H0 Z"/><path class="wmc-highlight-wave-front" d="M0 22 C90 15 135 85 235 96 C295 104 350 95 400 87 V100 H0 Z"/></svg>
                    @if($icon==='ti-user-check')
                    <span class="wmc-assignee-photo">
                        @if($staffCard['photo'])<img src="{{ $staffCard['photo'] }}" alt="{{ $staffCard['name_en'] }} staff photo" width="76" height="94" onerror="this.hidden=true;this.nextElementSibling.hidden=false;">@endif
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" @if($staffCard['photo']) hidden @endif><circle cx="12" cy="8" r="4"/><path d="M5 21v-2a7 7 0 0 1 14 0v2"/></svg>
                    </span>
                    @else
                    <span class="wmc-highlight-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                            @if($icon==='ti-calendar-event')
                                <rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 11h18"/><path d="m9 16 2 2 4-4"/>
                            @elseif($icon==='ti-clock')
                                <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
                            @else
                                <circle cx="9" cy="7" r="4"/><path d="M2 21v-2a7 7 0 0 1 12-5m1 5 2 2 5-6"/>
                            @endif
                        </svg>
                    </span>
                    @endif
                    @if($icon==='ti-user-check')
                    <div class="wmc-highlight-content wmc-assignee-information"><span class="wmc-assignee-label">Assigned To</span>@if($staffCard['name_kh'])<strong class="wmc-assignee-khmer" lang="km">{{ $staffCard['name_kh'] }}</strong>@endif<strong class="wmc-assignee-english">{{ $staffCard['name_en'] }}</strong><small class="wmc-assignee-position">{{ $staffCard['position'] }}@if($staffCard['campus']) <span>({{ $staffCard['campus'] }})</span>@endif</small></div>
                    @else
                    <div class="wmc-highlight-content"><strong>{{ $value }}</strong><span>{{ $label }}</span><small>{{ $hint }}</small></div>
                    @endif
                </article>
                @endforeach
            </div>
            <p class="text-secondary small">All dates and times are Cambodia time (UTC+7).</p>
            @foreach($assignments as $assignment)
            <section class="card mb-3"><div class="card-body"><div class="d-flex flex-wrap align-items-center gap-2 mb-2"><h3 class="mb-0">{{ $assignment['label'] }}</h3><span class="badge bg-primary-lt">{{ $assignment['title'] }}</span></div><p>{{ $assignment['duty'] }}</p>
                @if($assignment['overall']??false)<strong>Room Coverage: Overall — all exam rooms</strong>@elseif($assignment['rooms'])<strong>Assigned Rooms: {{ implode(', ',$assignment['rooms']) }}</strong>@endif
            </div></section>
            @endforeach
            <h3 class="mt-4">Your Committee Meetings</h3>
            @forelse($meetings as $meeting)<div class="card mb-2"><div class="card-body d-flex flex-wrap gap-3"><strong><i class="ti ti-calendar-event me-1" aria-hidden="true"></i>{{ \Carbon\Carbon::parse($meeting['date'])->format('d-M-Y') }} · {{ $meeting['time'] }}</strong><span><i class="ti ti-map-pin me-1" aria-hidden="true"></i>{{ $meeting['location'] }}</span></div></div>@empty<p class="text-secondary">No meetings scheduled for your committees.</p>@endforelse
            <h3 class="mt-4">Schedule & Policies</h3>
            <div class="wmc-policy-links">
                @forelse(app(\App\Services\WmiPolicyDocuments::class)->visible($document,$assignments) as $policy)
                <article class="wmc-policy-link"><div><strong>{{ $policy['content']['title'] }}</strong><small>{{ $policy['center']??'All exam centers' }} · Approved revision {{ $policy['revision'] }}</small></div><div class="d-flex gap-2">
                    <a class="btn btn-outline-primary btn-sm" href="{{ route('wmi-management.committees.policy',[$committee,'policy'=>$policy['id'],'format'=>'print','preview'=>($preview??false)?1:0]) }}" target="_blank" rel="noopener"><i class="ti ti-eye me-1" aria-hidden="true"></i>View / Print</a>
                    <a class="btn btn-outline-primary btn-sm" href="{{ route('wmi-management.committees.policy',[$committee,'policy'=>$policy['id'],'format'=>'pdf','preview'=>($preview??false)?1:0]) }}"><i class="ti ti-file-type-pdf me-1" aria-hidden="true"></i>PDF</a>
                </div></article>
                @empty<p class="text-secondary">No approved schedule or policies were attached to this committee revision.</p>@endforelse
            </div>
        </div>
    </section>
</div>
@endsection
