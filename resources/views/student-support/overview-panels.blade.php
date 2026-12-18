<div class="support-overview-panels">
    <section class="support-overview-card support-overview-start" aria-labelledby="support-start-heading">
        <div class="support-overview-heading">
            <span class="support-overview-icon"><i class="ti ti-school" aria-hidden="true"></i></span>
            <div><span class="support-overview-eyebrow">Student support</span><h2 id="support-start-heading">Start with the student</h2></div>
        </div>
        <p class="support-overview-description">Connect students with the right support and make the next step clear.</p>
        <div class="support-overview-actions">
            @if($permissions['refer'])
            <button class="support-overview-action" type="button" data-support-open="supportReferralModal">
                <span class="support-action-icon"><i class="ti ti-file-plus" aria-hidden="true"></i></span>
                <span><strong>New referral</strong><small>Record a concern and request support</small></span>
                <i class="ti ti-arrow-up-right" aria-hidden="true"></i>
            </button>
            @endif
            @if($permissions['appointments-manage']||$permissions['appointments-campus'])
            <button class="support-overview-action action-meeting" type="button" data-support-open="supportAppointmentModal">
                <span class="support-action-icon"><i class="ti ti-calendar-plus" aria-hidden="true"></i></span>
                <span><strong>Book appointment</strong><small>Meet with a student, parent or guardian</small></span>
                <i class="ti ti-arrow-up-right" aria-hidden="true"></i>
            </button>
            @endif
            @if(!$permissions['refer']&&!$permissions['appointments-manage']&&!$permissions['appointments-campus'])
            <div class="support-overview-access-note"><i class="ti ti-info-circle" aria-hidden="true"></i>Your role can review permitted records. Contact your campus support team to arrange a referral or meeting.</div>
            @endif
        </div>
    </section>
    <section class="support-overview-card support-overview-care" aria-labelledby="support-records-heading">
        <div class="support-overview-heading">
            <span class="support-overview-icon"><i class="ti ti-shield-check" aria-hidden="true"></i></span>
            <div><span class="support-overview-eyebrow">Care &amp; confidentiality</span><h2 id="support-records-heading">Student-centred records</h2></div>
        </div>
        <ul class="support-overview-principles">
            <li><span><i class="ti ti-folders" aria-hidden="true"></i></span><div><strong>Separate case access</strong><small>Discipline and counselling records follow your permissions.</small></div></li>
            <li><span><i class="ti ti-lock" aria-hidden="true"></i></span><div><strong>Confidential notes</strong><small>Visible only to authorized counselling staff.</small></div></li>
            <li><span><i class="ti ti-calendar-event" aria-hidden="true"></i></span><div><strong>Privacy in the calendar</strong><small>Meeting details are masked when access is restricted.</small></div></li>
        </ul>
        <a class="support-overview-footer-link" href="{{ route('student-discipline.index',['section'=>'settings','campus_id'=>$campus,'academic_year_id'=>request('academic_year_id')]) }}"><span><i class="ti ti-clock" aria-hidden="true"></i>Set my availability</span><i class="ti ti-arrow-right" aria-hidden="true"></i></a>
    </section>
</div>
<section class="support-overview-card support-overview-appointments" aria-labelledby="support-today-heading">
    <div class="support-overview-schedule-heading">
        <div class="support-overview-heading">
            <span class="support-overview-icon"><i class="ti ti-calendar-event" aria-hidden="true"></i></span>
            <div><span class="support-overview-eyebrow">Your daily schedule</span><h2 id="support-today-heading">Today's appointments <span class="support-overview-count">{{ $appointments->total() }}</span></h2><p class="support-overview-date">{{ \Carbon\Carbon::parse($meetingDate)->format('l, d F Y') }} <span>&middot; Cambodia time</span></p></div>
        </div>
        @if($permissions['appointments'])<a class="support-overview-list-link" href="{{ route('student-discipline.index',['section'=>'appointments','campus_id'=>$campus,'academic_year_id'=>request('academic_year_id')]) }}">View all appointments <i class="ti ti-arrow-right" aria-hidden="true"></i></a>@endif
    </div>
    @if($appointments->isNotEmpty())
        <div class="support-overview-schedule-table">@include('student-support.appointments-table')</div>
    @else
        <div class="support-overview-empty">
            <span class="support-overview-empty-icon"><i class="ti ti-calendar-check" aria-hidden="true"></i><span><i class="ti ti-check" aria-hidden="true"></i></span></span>
            <h3>No appointments today</h3>
            <p>No meetings match your selected filters today.</p>
            @if($permissions['appointments-manage']||$permissions['appointments-campus'])<button type="button" class="btn btn-outline-primary" data-support-open="supportAppointmentModal"><i class="ti ti-calendar-plus" aria-hidden="true"></i>Book an appointment</button>
            @elseif($permissions['calendar'])<a class="btn btn-outline-primary" href="{{ route('student-discipline.index',['section'=>'calendar','campus_id'=>$campus,'academic_year_id'=>request('academic_year_id')]) }}"><i class="ti ti-calendar" aria-hidden="true"></i>Open calendar</a>@endif
        </div>
    @endif
</section>
@include('student-support.upcoming-appointments')

@include('student-support/staff-directory')
