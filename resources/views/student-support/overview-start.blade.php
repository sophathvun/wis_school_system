    <section class="support-overview-card support-overview-start" aria-labelledby="support-start-heading">
        <div class="support-overview-heading">
            <span class="support-overview-icon"><i class="ti ti-school" aria-hidden="true"></i></span>
            <div><span class="support-overview-eyebrow">Student support</span><h2 id="support-start-heading">Start with the student</h2></div>
        </div>
        <p class="support-overview-description">Connect students with the right support and make the next step clear.</p>
        <div class="support-overview-actions">
            @if($permissions['refer'])
            @if($dashboardWidget??false)<a class="support-overview-action" href="{{ route('student-discipline.index',['section'=>'dashboard','campus_id'=>$campus,'academic_year_id'=>$widgetAcademicYear??request('academic_year_id'),'open'=>'referral']) }}">
                <span class="support-action-icon"><i class="ti ti-file-plus" aria-hidden="true"></i></span>
                <span><strong>New referral</strong><small>Record a concern and request support</small></span>
                <i class="ti ti-arrow-up-right" aria-hidden="true"></i>
            </a>@else<button class="support-overview-action" type="button" data-support-open="supportReferralModal">
                <span class="support-action-icon"><i class="ti ti-file-plus" aria-hidden="true"></i></span>
                <span><strong>New referral</strong><small>Record a concern and request support</small></span>
                <i class="ti ti-arrow-up-right" aria-hidden="true"></i>
            </button>@endif
            @endif
            @if($permissions['appointments-manage']||$permissions['appointments-campus'])
            @if($dashboardWidget??false)<a class="support-overview-action action-meeting" href="{{ route('student-discipline.index',['section'=>'dashboard','campus_id'=>$campus,'academic_year_id'=>$widgetAcademicYear??request('academic_year_id'),'open'=>'appointment']) }}">
                <span class="support-action-icon"><i class="ti ti-calendar-plus" aria-hidden="true"></i></span>
                <span><strong>Book appointment</strong><small>Meet with a student, parent or guardian</small></span>
                <i class="ti ti-arrow-up-right" aria-hidden="true"></i>
            </a>@else<button class="support-overview-action action-meeting" type="button" data-support-open="supportAppointmentModal">
                <span class="support-action-icon"><i class="ti ti-calendar-plus" aria-hidden="true"></i></span>
                <span><strong>Book appointment</strong><small>Meet with a student, parent or guardian</small></span>
                <i class="ti ti-arrow-up-right" aria-hidden="true"></i>
            </button>@endif
            @endif
            @if(!$permissions['refer']&&!$permissions['appointments-manage']&&!$permissions['appointments-campus'])
            <div class="support-overview-access-note"><i class="ti ti-info-circle" aria-hidden="true"></i>Your role can review permitted records. Contact your campus support team to arrange a referral or meeting.</div>
            @endif
        </div>
    </section>
