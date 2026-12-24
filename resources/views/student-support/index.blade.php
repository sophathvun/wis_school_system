@extends('layouts.app')
@section('title','Student Discipline & Counselling')
@section('page-header','')
@section('content')
@vite(['resources/css/pages/student-support.css','resources/css/pages/student-discipline.css','resources/js/studentSupport.js','resources/js/studentDiscipline.js'])
<div class="support-workspace" data-student-support data-form-layout="stacked" data-program="{{ $program }}" data-campus="{{ $campus }}" data-academic-year="{{ request('academic_year_id') }}" data-students-url="{{ route('student-discipline.students') }}" data-contacts-url="{{ route('student-discipline.contacts') }}" data-calendar-url="{{ route('student-discipline.calendar') }}">
    @php($supportHelpSlug=['dashboard'=>'guide','discipline'=>'cases'][$section]??$section)
    <nav class="support-help-actions" aria-label="Discipline and counselling help">
        <a class="btn btn-sm btn-outline-primary" href="{{ route('help.show','discipline-'.$supportHelpSlug) }}"><i class="ti ti-book me-1" aria-hidden="true"></i>Help Guide</a>
        <a class="btn btn-sm btn-ghost-secondary" href="{{ route('help.index',['category'=>'student-support']) }}"><i class="ti ti-lifebuoy me-1" aria-hidden="true"></i>Help Center</a>
    </nav>
    @if(session('success'))<div class="alert alert-success mt-3" role="status">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger mt-3" role="alert"><strong>Please check the form.</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if($section!=='settings')
    @if($section==='discipline')
    <section class="support-filter-panel" aria-labelledby="support-data-filter-heading">
        <header class="support-section-header"><h2 id="support-data-filter-heading"><i class="ti ti-filter" aria-hidden="true"></i>Data Filter</h2></header>
    @endif
    <form class="support-filterbar {{ $section==='discipline'?'support-discipline-filters':'' }}" method="get" data-support-auto-filter><input type="hidden" name="section" value="{{ $section }}"><label>Academic Year<select class="form-select" name="academic_year_id" data-support-select><option value="">All academic years</option>@foreach($academicYears as $year)<option value="{{ $year->id }}" @selected((string)request('academic_year_id')===(string)$year->id)>{{ $year->academic_year }}</option>@endforeach</select></label><label>Campus<select class="form-select" name="campus_id" data-support-select>@if($canFilterAllCampuses)<option value="all" @selected($allCampuses)>All campuses</option>@endif @foreach($campuses as $c)<option value="{{ $c->id }}" @selected(!$allCampuses&&$campus===$c->id)>{{ $c->campus_name_en }}</option>@endforeach</select></label>
        @if($section==='dashboard')
            @include('student-support.month-range')
        @elseif($section==='discipline')
            <input type="hidden" name="month_from" value="{{ request('month_from') }}"><input type="hidden" name="month_to" value="{{ request('month_to') }}">
            <input type="hidden" name="case_date" value="{{ request('case_date') }}">
        @endif
        @if($section==='discipline')
        <label class="support-case-filter">Case<select class="form-select" name="case_filter" data-support-select><option value="">All cases</option>@foreach($caseChoices as $choice)<option value="{{ $choice->id }}" @selected((string)request('case_filter')===(string)$choice->id)>#{{ $choice->id }} &middot; {{ $choice->title }} &middot; {{ $choice->student_name }}</option>@endforeach</select></label>
        <label class="support-case-filter">Student Name<select class="form-select" name="student_filter" data-support-select><option value="">All students</option>@foreach($studentChoices as $choice)<option value="{{ $choice->student_key }}" @selected((string)request('student_filter')===(string)$choice->student_key)>{{ implode(' | ',array_filter([$choice->student_code,$choice->student_name,$choice->student_name_kh])) }}</option>@endforeach</select></label>
        @endif
        @if(in_array($section,['referrals','counselling']))<label class="flex-fill">Search students or cases<input class="form-control" name="q" value="{{ request('q') }}" placeholder="Student ID, name or case title"></label>@endif
        @if(in_array($section,['discipline','counselling']))<label>Status<select class="form-select" name="status" data-support-select><option value="">All statuses</option>@if($section==='discipline')<option value="active" @selected(request('status')==='active')>All open cases</option>@endif @foreach(['referred','open','in_progress','monitoring','closed'] as $status)<option value="{{ $status }}" @selected(request('status')===$status)>{{ ucfirst(str_replace('_',' ',$status)) }}</option>@endforeach</select></label>@endif
        @if($section==='appointments')<label>Appointment date<input type="date" class="form-control" name="date" value="{{ $meetingDate }}"></label>@endif
        @if($section==='reports')<label>From<input type="date" class="form-control" name="from" value="{{ $from }}"></label><label>To<input type="date" class="form-control" name="to" value="{{ $to }}"></label>@endif
    </form>
    @if($section==='discipline' && $monthStart)<p class="text-secondary small">Month range: {{ $monthStart->format('M Y') }} &ndash; {{ $monthEnd->format('M Y') }}</p>@endif
    @if($section==='discipline' && request('case_date'))<p class="text-secondary small">Case date: {{ \Carbon\Carbon::parse(request('case_date'))->format('d M Y') }}</p>@endif
    @if($section==='discipline')</section>@endif
    @endif
    @if($reminders->isNotEmpty())<div class="alert alert-info"><i aria-hidden="true" class="ti ti-bell me-2"></i>Upcoming meetings: @foreach($reminders as $reminder)<a class="me-3" href="{{ route('student-discipline.meeting',$reminder->id) }}">{{ \Carbon\Carbon::parse($reminder->starts_at,'UTC')->timezone(\App\Services\StudentSupport::TIMEZONE)->format('d M, H:i') }}</a>@endforeach</div>@endif
    @if($section==='dashboard')
        <div class="support-metrics">
            @foreach([['Open cases',$stats['open'],'ti-folders','blue'],["Today's Cases",$stats['today_cases'],'ti-calendar-check','green'],['Students receiving support',$stats['students'],'ti-users','green'],["Today's appointments",$stats['today'],'ti-calendar-event','purple'],['Overdue case reviews',$stats['overdue'],'ti-clock-exclamation','pink']] as [$label,$value,$icon,$tone])
            @php($campusCard=in_array($label,['Open cases',"Today's Cases"]))
            <article class="support-metric-card metric-{{ $tone }} {{ $campusCard?'support-open-card':'' }}">
                <svg class="support-metric-wave" viewBox="0 0 400 100" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path class="support-metric-wave-back" d="M0 60 C95 95 185 85 275 65 C330 53 370 48 400 53 V100 H0 Z"/><path class="support-metric-wave-front" d="M0 22 C90 15 135 85 235 96 C295 104 350 95 400 87 V100 H0 Z"/></svg>
                <span class="support-metric-icon"><i aria-hidden="true" class="ti {{ $icon }}"></i></span>
                <div class="support-metric-content">
                    @if($campusCard)
                        <span class="support-metric-label">{{ $label==='Open cases'?'Open Discipline Cases':"Today's Discipline Cases" }}</span>
                        <div class="support-open-campus-list">
                        @foreach($label==='Open cases'?$openCaseCampuses:$todayCaseCampuses as $campusCount)
                            @if($campusCount['url'])<a class="support-open-campus" href="{{ $campusCount['url'] }}" title="View {{ $campusCount['total'] }} {{ $label==='Open cases'?'open':"today's" }} discipline cases at {{ $campusCount['name'] }}">
                            @else<span class="support-open-campus">@endif
                                <span class="support-open-campus-name"><span class="support-campus-number">{{ $loop->iteration }}</span><span>{{ $campusCount['name'] }}</span></span><b>{{ number_format($campusCount['total']) }} <small>({{ $campusCount['percentage'] }}%)</small></b>
                            @if($campusCount['url'])</a>@else</span>@endif
                        @endforeach
                        </div>
                        <div class="support-open-total"><span>Total Cases</span><b>{{ number_format($value) }}</b></div>
                    @else
                        <strong>{{ number_format($value) }}</strong><span class="support-metric-label">{{ $label }}</span><small>Within your permitted records</small>
                    @endif
                </div>
            </article>
            @endforeach
        </div>
        @include('student-support.overview-panels')
    @elseif(in_array($section,['referrals','discipline','counselling']))
        <section class="support-panel {{ $section==='discipline'?'support-discipline-panel':'' }}"><div class="support-panel-heading {{ $section==='discipline'?'support-section-header':'' }}"><div><h2>{{ \App\Support\StudentSupportPermissions::SECTIONS[$section][0] }}</h2><p>{{ $section==='referrals'?'Review, assign and track student requests.':'Record progress, agreed actions and review dates.' }}</p></div>@if($permissions['refer'])<button class="btn btn-primary" type="button" data-support-open="supportReferralModal"><i aria-hidden="true" class="ti ti-plus me-1"></i>New referral</button>@endif</div>
        @if($section==='discipline')
            @include('student-support.discipline-case-list')
        @else
        <div class="table-responsive"><table class="table support-table"><thead><tr><th>Student / Case</th><th>Concern</th><th>Status</th><th>Assigned to</th><th>Review</th><th>Action</th></tr></thead><tbody>@forelse($records as $record)<tr><td><strong>{{ $record->student_name }}</strong>@if($allCampuses)<small class="text-primary">{{ $campuses->firstWhere('id',$record->campus_id)?->campus_name_en }}</small>@endif<small>{{ $record->student_code }} · #{{ $record->id }}</small><small>{{ $record->academic_label }} · {{ $record->class_label }}</small></td><td>{{ $record->title }}<small>{{ ucfirst($record->kind) }} · {{ $record->category }}</small></td><td><span class="support-status status-{{ $record->status }}">{{ str_replace('_',' ',ucfirst($record->status)) }}</span><small>{{ ucfirst($record->priority) }} priority</small></td><td>{{ $record->assignee?->name??'Awaiting assignment' }}</td><td>{{ $record->review_on?->format('d M Y')??'—' }}</td><td>@if($support->canRead($r->user(),$record))<a class="btn btn-sm btn-outline-primary" href="{{ route('student-discipline.cases.show',$record) }}">Open case</a>@endif
            @if($section==='referrals'&&$permissions['assign'])<form method="post" action="{{ route('student-discipline.cases.assign',$record) }}" class="support-assignment mt-2">@csrf<input type="hidden" name="program" value="{{ $program }}"><input type="hidden" name="version" value="{{ $record->version }}"><label class="visually-hidden" for="assign-{{ $record->id }}">Assign referral</label><select id="assign-{{ $record->id }}" class="form-select form-select-sm" name="assigned_to" required><option value="">Assign staff…</option>@foreach($assignees as $person)@if(\App\Support\StudentSupportPermissions::allows($person,$record->kind.'-manage',(int)$record->campus_id))<option value="{{ $person->id }}">{{ $person->name }}</option>@endif @endforeach</select><input name="reason" class="form-control form-control-sm mt-1" placeholder="Assignment reason" maxlength="1000" required><button class="btn btn-sm btn-primary mt-1">Assign</button></form>@endif</td></tr>@empty<tr><td colspan="6" class="support-empty"><i aria-hidden="true" class="ti ti-inbox"></i>No records match this selection.</td></tr>@endforelse</tbody></table></div>{{ $records->links() }}
        @endif</section>
    @elseif($section==='appointments')
        <section class="support-panel"><div class="support-panel-heading"><div><h2>Appointments &amp; Parent Meetings</h2><p>{{ \Carbon\Carbon::parse($meetingDate)->format('l, d F Y') }} · Cambodia time</p></div>@if($permissions['appointments-manage']||$permissions['appointments-campus'])<button class="btn btn-primary" type="button" data-support-open="supportAppointmentModal"><i aria-hidden="true" class="ti ti-calendar-plus me-1"></i>Book appointment</button>@endif</div>@include('student-support.appointments-table'){{ $appointments->links() }}</section>
    @elseif($section==='calendar')
        <section class="support-panel"><div class="support-panel-heading"><div><h2>Appointment Calendar</h2><p>Cambodia time · {{ $permissions['appointments-campus']?'Campus appointments':'Shared meetings are masked where appropriate' }}</p></div>@if($permissions['appointments-manage']||$permissions['appointments-campus'])<button class="btn btn-primary" type="button" data-support-open="supportAppointmentModal">Book appointment</button>@endif</div>
        <div class="support-calendar-toolbar"><button type="button" class="btn btn-icon" data-calendar-prev aria-label="Previous period"><i aria-hidden="true" class="ti ti-chevron-left"></i></button><button type="button" class="btn" data-calendar-today>Today</button><button type="button" class="btn btn-icon" data-calendar-next aria-label="Next period"><i aria-hidden="true" class="ti ti-chevron-right"></i></button><strong data-calendar-heading></strong><select class="form-select" data-calendar-view aria-label="Calendar view"><option value="month">Month</option><option value="week">Week</option><option value="day">Day</option><option value="agenda">Agenda</option></select><select class="form-select" data-calendar-staff aria-label="Filter by staff"><option value="">All staff</option>@foreach($staff as $person)<option value="{{ $person->id }}">{{ $person->name }}</option>@endforeach</select><select class="form-select" data-calendar-type aria-label="Meeting type"><option value="">All meeting types</option>@foreach(\App\Services\StudentSupport::TYPES as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select><select class="form-select" data-calendar-status aria-label="Meeting status"><option value="">All statuses</option>@foreach(\App\Services\StudentSupport::STATUSES as $status)<option value="{{ $status }}">{{ ucfirst(str_replace('_',' ',$status)) }}</option>@endforeach</select></div>
        <p role="status" class="text-secondary" data-calendar-message></p><div class="support-calendar" data-support-calendar></div></section>
    @elseif($section==='plans')
        <section class="support-panel"><h2>Support &amp; Follow-up Plans</h2><p>Open a case to create a measurable action and assign a review date.</p><div class="table-responsive"><table class="table support-table"><thead><tr><th>Action / goal</th><th>Student</th><th>Responsible staff</th><th>Due</th><th>Status</th></tr></thead><tbody>@forelse($actions as $action)<tr><td><a href="{{ route('student-discipline.cases.show',$action->case_id) }}">{{ $action->title }}</a><small>{{ $action->goal }}</small></td><td>{{ $action->supportCase->student_name }}</td><td>{{ $action->owner?->name }}</td><td class="{{ $action->due_on->isPast()&&$action->status!=='completed'?'text-danger':'' }}">{{ $action->due_on->format('d M Y') }}</td><td><span class="support-status">{{ ucfirst(str_replace('_',' ',$action->status)) }}</span></td></tr>@empty<tr><td colspan="5" class="support-empty">No follow-up actions.</td></tr>@endforelse</tbody></table></div>{{ $actions->links() }}</section>
    @elseif($section==='reports')
        @include('student-support.discipline-summary')
        <section class="support-panel"><div class="support-panel-heading"><div><h2>Student Support Statistics</h2><p>{{ $from }} to {{ $to }} · Case occurrence date / appointment start date</p></div>@if($permissions['export'])<div class="dropdown"><button class="btn btn-primary dropdown-toggle" type="button" data-bs-toggle="dropdown">Export case list</button><div class="dropdown-menu dropdown-menu-end">@foreach(['excel'=>'Excel (.xlsx)','pdf'=>'PDF'] as $format=>$label)<a class="dropdown-item" href="{{ route('student-discipline.export',['campus_id'=>$campus,'program'=>$program,'from'=>$from,'to'=>$to,'format'=>$format,'academic_year_id'=>request('academic_year_id')]) }}">{{ $label }}</a>@endforeach</div></div>@endif</div><p><strong>{{ $reportStudents }}</strong> unique students · <strong>{{ $breakdown->sum('total') }}</strong> cases · <strong>{{ $reportMeetings->sum('total') }}</strong> appointments</p><div class="support-grid"><div><h3>Cases by type and status</h3><table class="table"><thead><tr><th>Type</th><th>Status</th><th>Total</th></tr></thead><tbody>@forelse($breakdown as $row)<tr><td>{{ ucfirst($row->kind) }}</td><td>{{ ucfirst(str_replace('_',' ',$row->status)) }}</td><td>{{ $row->total }}</td></tr>@empty<tr><td colspan="3">No cases in this period.</td></tr>@endforelse</tbody></table></div><div><h3>Appointment outcomes</h3><table class="table"><thead><tr><th>Status</th><th>Total</th></tr></thead><tbody>@forelse($reportMeetings as $row)<tr><td>{{ ucfirst(str_replace('_',' ',$row->status)) }}</td><td>{{ $row->total }}</td></tr>@empty<tr><td colspan="2">No appointments in this period.</td></tr>@endforelse</tbody></table></div></div><p class="form-hint">Statistics contain aggregate counts. Identifiable exports contain only cases you are authorized to open, and exclude session notes and confidential notes.</p></section>
    @elseif($section==='settings')
        @include('student-support.settings')
    @endif
    @include('student-support.forms')
</div>
@endsection
