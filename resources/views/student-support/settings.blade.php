<div class="support-settings-heading"><div><span class="support-settings-kicker">PREFERENCES &amp; SCHEDULING</span><h2>Settings &amp; Availability</h2><p>Set your working schedule and create a consistent booking experience for your campus.</p></div><span class="support-timezone-pill"><i class="ti ti-world" aria-hidden="true"></i>Cambodia time <span>UTC+7</span></span></div>
<div class="support-settings-grid">
    <section class="support-settings-card support-settings-personal">
        <header class="support-settings-card-header"><span class="support-settings-icon"><i class="ti ti-user-check" aria-hidden="true"></i></span><div><h2>My availability</h2><p>Choose when you are available for student and family meetings.</p></div></header>
        <div class="support-settings-scope"><i class="ti ti-link" aria-hidden="true"></i>Personal schedule <span>Shared across WIS &amp; GEP</span></div>
        <form method="post" action="{{ route('student-discipline.availability') }}" data-support-lines class="support-settings-form">@csrf<input type="hidden" name="program" value="{{ $program }}"><input type="hidden" name="campus_id" value="{{ $campus }}">
            <div class="support-settings-body">
                <section class="support-setting-section"><h3><span>01</span>Weekly schedule</h3>@include('student-support.hours',['hours'=>$availability,'prefix'=>'my'])</section>
                <section class="support-setting-section"><h3><span>02</span>Time away</h3>@include('student-support.settings-list',['listId'=>'my-unavailable','listName'=>'unavailable_dates','listLabel'=>'Unavailable dates','listHelp'=>'Add leave days or dates when you cannot take appointments.','listValues'=>$availability['unavailable_dates']??[],'listType'=>'date','listMax'=>100])</section>
                <div class="support-settings-note"><i class="ti ti-info-circle" aria-hidden="true"></i><p>Bookings are checked against your availability and existing appointments in both workspaces.</p></div>
            </div>
            <footer class="support-settings-footer"><span><i class="ti ti-lock" aria-hidden="true"></i>Updates your schedule only</span><button class="btn btn-primary" type="submit"><i class="ti ti-device-floppy me-1" aria-hidden="true"></i>Save my availability</button></footer>
        </form>
    </section>
    @if($permissions['settings'])
    <section class="support-settings-card support-settings-campus">
        <header class="support-settings-card-header"><span class="support-settings-icon"><i class="ti ti-building-community" aria-hidden="true"></i></span><div><h2>Campus settings</h2><p>Manage shared spaces and the booking rules for this campus.</p></div></header>
        <div class="support-settings-scope"><i class="ti ti-map-pin" aria-hidden="true"></i>{{ $campuses->firstWhere('id',$campus)?->campus_name_en }} <span>{{ strtoupper($program) }} workspace</span></div>
        <form method="post" action="{{ route('student-discipline.settings') }}" data-support-lines class="support-settings-form">@csrf<input type="hidden" name="program" value="{{ $program }}"><input type="hidden" name="campus_id" value="{{ $campus }}">
            <div class="support-settings-body">
                <section class="support-setting-section"><h3><span>01</span>Campus opening hours</h3>@include('student-support.hours',['hours'=>$settings,'prefix'=>'campus'])</section>
                <section class="support-setting-section"><h3><span>02</span>Spaces &amp; referral options</h3>
                    @include('student-support.settings-list',['listId'=>'campus-rooms','listName'=>'rooms','listLabel'=>'Meeting rooms','listHelp'=>'Staff can select these rooms when booking an appointment.','listValues'=>$settings['rooms'],'listPlaceholder'=>'e.g. Student Affairs Office','listMin'=>1])
                    @include('student-support.settings-list',['listId'=>'campus-categories','listName'=>'categories','listLabel'=>'Referral categories','listHelp'=>'Keep categories clear and consistent for student support records.','listValues'=>$settings['categories'],'listPlaceholder'=>'e.g. Academic support','listMin'=>1])
                </section>
                <section class="support-setting-section"><h3><span>03</span>Booking preferences</h3>
                    <div class="support-setting-field"><label for="support-meeting-buffer">Preparation time</label><p class="support-field-help" id="support-buffer-help">Reserve time before and after every appointment.</p><div class="support-number-control"><input class="form-control" id="support-meeting-buffer" name="buffer" type="number" min="0" max="60" value="{{ $settings['buffer'] }}" required aria-describedby="support-buffer-help support-buffer-preview"><span>minutes</span></div><p class="support-buffer-preview" id="support-buffer-preview" data-buffer-preview>A 30-minute meeting reserves {{ 30+2*$settings['buffer'] }} minutes in the schedule.</p></div>
                    <div class="support-setting-field"><label for="support-invitation-template">Default meeting invitation</label><p class="support-field-help" id="support-invitation-help">A welcoming message staff can personalize for each meeting.</p><textarea class="form-control" id="support-invitation-template" name="invitation_template" rows="4" maxlength="2000" required aria-describedby="support-invitation-help">{{ $settings['invitation_template'] }}</textarea><div class="support-textarea-meta"><span><i class="ti ti-mail" aria-hidden="true"></i>Used in meeting invitations</span><span data-invitation-count>{{ mb_strlen($settings['invitation_template']) }} / 2,000</span></div></div>
                </section>
            </div>
            <footer class="support-settings-footer"><span><i class="ti ti-building" aria-hidden="true"></i>Applies to this campus</span><button class="btn btn-primary" type="submit"><i class="ti ti-device-floppy me-1" aria-hidden="true"></i>Save campus settings</button></footer>
        </form>
    </section>
    @endif
</div>
