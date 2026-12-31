<section class="support-overview-card support-overview-upcoming" aria-labelledby="support-upcoming-heading">
    <div class="support-overview-schedule-heading">
        <div class="support-overview-heading">
            <span class="support-overview-icon"><i class="ti ti-calendar-time" aria-hidden="true"></i></span>
            <div><span class="support-overview-eyebrow">Plan ahead</span><h2 id="support-upcoming-heading">Upcoming appointments <span class="support-overview-count">{{ number_format($upcomingTotal) }}</span></h2><p class="support-overview-date">Next scheduled meetings <span>&middot; Cambodia time</span></p></div>
        </div>
        @if($permissions['calendar'])<a class="support-overview-list-link" href="{{ route('student-discipline.index',['section'=>'calendar','campus_id'=>$campus,'academic_year_id'=>$widgetAcademicYear??request('academic_year_id')]) }}">Open calendar <i class="ti ti-arrow-right" aria-hidden="true"></i></a>@endif
    </div>
    @if($upcomingAppointments->isNotEmpty())
        <ul class="support-upcoming-list">
            @foreach($upcomingAppointments as $meeting)
            @php($localStart=$meeting->starts_at->timezone(\App\Services\StudentSupport::TIMEZONE))
            @php($localEnd=$meeting->ends_at->timezone(\App\Services\StudentSupport::TIMEZONE))
            <li class="support-upcoming-item upcoming-{{ $meeting->type }}">
                <div class="support-upcoming-date" aria-label="{{ $localStart->format('d F Y') }}"><span>{{ $localStart->format('M') }}</span><strong>{{ $localStart->format('d') }}</strong><small>{{ $localStart->format('D') }}</small></div>
                <div class="support-upcoming-detail">
                    <div class="support-upcoming-topline"><span class="support-upcoming-type">{{ \App\Services\StudentSupport::TYPES[$meeting->type] }}</span><span class="support-status status-{{ $meeting->status }}">{{ ucfirst(str_replace('_',' ',$meeting->status)) }}</span></div>
                    <h3><a href="{{ route('student-discipline.meeting',$meeting) }}">{{ $meeting->title }}</a></h3>
                    <p class="support-upcoming-student"><i class="ti ti-user" aria-hidden="true"></i><span>{{ $meeting->student_name }} <small>ID: {{ $meeting->student_code }}</small></span></p>
                    <div class="support-upcoming-meta"><span><i class="ti ti-clock" aria-hidden="true"></i>{{ $localStart->format('d M Y, H:i') }} &ndash; {{ $localEnd->format($localStart->isSameDay($localEnd)?'H:i':'d M Y, H:i') }}</span><span><i class="ti ti-user-check" aria-hidden="true"></i>{{ $meeting->host?->name??'Unassigned host' }}</span><span><i class="ti ti-map-pin" aria-hidden="true"></i>{{ $meeting->room }}</span></div>
                    <a class="support-upcoming-link" href="{{ route('student-discipline.meeting',$meeting) }}">View appointment <i class="ti ti-arrow-right" aria-hidden="true"></i></a>
                </div>
            </li>
            @endforeach
        </ul>
        @if($upcomingTotal>$upcomingAppointments->count())<p class="support-upcoming-summary">Showing the next {{ $upcomingAppointments->count() }} of {{ number_format($upcomingTotal) }} upcoming appointments.</p>@endif
    @else
        <div class="support-overview-empty">
            <span class="support-overview-empty-icon"><i class="ti ti-calendar-time" aria-hidden="true"></i></span>
            <h3>No upcoming appointments</h3><p>Future scheduled meetings matching your filters will appear here.</p>
            @if($permissions['appointments-manage']||$permissions['appointments-campus'])@if($dashboardWidget??false)<a class="btn btn-outline-primary" href="{{ route('student-discipline.index',['section'=>'dashboard','campus_id'=>$campus,'academic_year_id'=>$widgetAcademicYear??request('academic_year_id'),'open'=>'appointment']) }}"><i class="ti ti-calendar-plus" aria-hidden="true"></i>Book an appointment</a>@else<button type="button" class="btn btn-outline-primary" data-support-open="supportAppointmentModal"><i class="ti ti-calendar-plus" aria-hidden="true"></i>Book an appointment</button>@endif
@endif
        </div>
    @endif
</section>
