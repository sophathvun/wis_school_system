<section class="support-overview-card support-overview-appointments" aria-labelledby="support-today-heading">
    <div class="support-overview-schedule-heading">
        <div class="support-overview-heading">
            <span class="support-overview-icon"><i class="ti ti-calendar-event" aria-hidden="true"></i></span>
            <div><span class="support-overview-eyebrow">Your daily schedule</span><h2 id="support-today-heading">Today's appointments <span class="support-overview-count">{{ $appointments->total() }}</span></h2><p class="support-overview-date">{{ \Carbon\Carbon::parse($meetingDate)->format('l, d F Y') }} <span>&middot; Cambodia time</span></p></div>
        </div>
        @if($permissions['appointments'])<a class="support-overview-list-link" href="{{ route('student-discipline.index',['section'=>'appointments','campus_id'=>$campus,'academic_year_id'=>$widgetAcademicYear??request('academic_year_id')]) }}">View all appointments <i class="ti ti-arrow-right" aria-hidden="true"></i></a>@endif
    </div>
    @if($appointments->isNotEmpty())
        <div class="support-overview-schedule-table">@include('student-support.appointments-table')</div>
    @else
        <div class="support-overview-empty">
            <span class="support-overview-empty-icon"><i class="ti ti-calendar-check" aria-hidden="true"></i><span><i class="ti ti-check" aria-hidden="true"></i></span></span>
            <h3>No appointments today</h3>
            <p>No meetings match your selected filters today.</p>
            @if($permissions['appointments-manage']||$permissions['appointments-campus'])@if($dashboardWidget??false)<a class="btn btn-outline-primary" href="{{ route('student-discipline.index',['section'=>'dashboard','campus_id'=>$campus,'academic_year_id'=>$widgetAcademicYear??request('academic_year_id'),'open'=>'appointment']) }}"><i class="ti ti-calendar-plus" aria-hidden="true"></i>Book an appointment</a>@else<button type="button" class="btn btn-outline-primary" data-support-open="supportAppointmentModal"><i class="ti ti-calendar-plus" aria-hidden="true"></i>Book an appointment</button>@endif
            @elseif($permissions['calendar'])<a class="btn btn-outline-primary" href="{{ route('student-discipline.index',['section'=>'calendar','campus_id'=>$campus,'academic_year_id'=>$widgetAcademicYear??request('academic_year_id')]) }}"><i class="ti ti-calendar" aria-hidden="true"></i>Open calendar</a>@endif
        </div>
    @endif
</section>
