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
        <a class="support-overview-footer-link" href="{{ route('student-discipline.index',['section'=>'settings','campus_id'=>$campus,'academic_year_id'=>$widgetAcademicYear??request('academic_year_id')]) }}"><span><i class="ti ti-clock" aria-hidden="true"></i>Set my availability</span><i class="ti ti-arrow-right" aria-hidden="true"></i></a>
    </section>
