<div class="support-settings-heading"><div><span class="support-settings-kicker">PREFERENCES &amp; SCHEDULING</span><h2>Settings &amp; Availability</h2><p>Set your working schedule and create a consistent booking experience for your campus.</p></div><span class="support-timezone-pill"><i class="ti ti-world" aria-hidden="true"></i>Cambodia time <span>UTC+7</span></span></div>
@php
    $settingsTabs=['availability'=>['My availability','ti-user-check','Your meeting schedule']];
    if($permissions['settings'])$settingsTabs['campus']=['Campus settings','ti-building-community','Rooms & booking preferences'];
    $policyIcons=['category'=>'ti-category','issue'=>'ti-list-details','level'=>'ti-stairs','consequence'=>'ti-shield-check','role'=>'ti-users-group'];
    foreach(\App\Services\StudentDiscipline::KINDS as $key=>$label)if($key!=='relationship')$settingsTabs[$key]=[$label,$policyIcons[$key],'School-wide policy'];
    $settingsTabs['relationship']=['Assign Relationship','ti-heart-handshake','Relationship names & status'];
    $selectedSettingsTab=old('_form')==='policy'?old('kind','category'):request('settings_tab','availability');
    if(!isset($settingsTabs[$selectedSettingsTab]))$selectedSettingsTab='availability';
    $isPolicyTab=isset($policyIcons[$selectedSettingsTab]);
@endphp
<div class="sd-settings-layout" data-settings-layout data-settings-initial="{{ $selectedSettingsTab }}">
    <aside class="sd-settings-sidebar" aria-label="Settings navigation">
        <div class="sd-settings-nav-heading"><span class="sd-settings-nav-title"><span class="sd-kicker">Workspace preferences</span><strong>Settings</strong></span><button type="button" class="sd-settings-collapse" data-settings-collapse aria-expanded="true" aria-controls="discipline-settings-tabs" aria-label="Collapse settings tabs" title="Collapse settings tabs"><i class="ti ti-layout-sidebar-left-collapse" aria-hidden="true"></i></button></div>
        <div id="discipline-settings-tabs" class="sd-settings-tabs" role="tablist" aria-label="Settings sections" aria-orientation="vertical">
            @foreach($settingsTabs as $key=>[$label,$icon,$description])
            <button type="button" id="settings-tab-{{ $key }}" class="sd-settings-tab {{ $selectedSettingsTab===$key?'is-active':'' }}" role="tab" aria-selected="{{ $selectedSettingsTab===$key?'true':'false' }}" aria-controls="settings-panel-{{ isset($policyIcons[$key])?'policy':$key }}" tabindex="{{ $selectedSettingsTab===$key?'0':'-1' }}" data-settings-tab="{{ $key }}" @if(isset($policyIcons[$key])) data-policy-kind="{{ $key }}" @endif aria-label="{{ $label }}" title="{{ $label }}"><span class="sd-settings-tab-icon"><i class="ti {{ $icon }}" aria-hidden="true"></i></span><span class="sd-settings-tab-copy"><strong>{{ $label }}</strong><small>{{ $description }}</small></span><i class="ti ti-chevron-right sd-settings-tab-arrow" aria-hidden="true"></i></button>
            @endforeach
        </div>
        <div class="sd-settings-nav-note"><i class="ti ti-lock" aria-hidden="true"></i><span>Settings follow your campus and permissions.</span></div>
    </aside>
    <div class="sd-settings-content">
    <section id="settings-panel-availability" class="support-settings-card support-settings-personal" role="tabpanel" aria-labelledby="settings-tab-availability" data-settings-panel="availability" tabindex="0" @if($selectedSettingsTab!=='availability') hidden @endif>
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
    <section id="settings-panel-campus" class="support-settings-card support-settings-campus" role="tabpanel" aria-labelledby="settings-tab-campus" data-settings-panel="campus" tabindex="0" @if($selectedSettingsTab!=='campus') hidden @endif>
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
        <div id="settings-panel-policy" role="tabpanel" aria-labelledby="settings-tab-{{ $isPolicyTab?$selectedSettingsTab:'category' }}" data-settings-panel="policy" tabindex="0" @if(!$isPolicyTab) hidden @endif>
            @include('student-support.discipline-policy')
        </div>
        <section id="settings-panel-relationship" class="support-panel" role="tabpanel" aria-labelledby="settings-tab-relationship" data-settings-panel="relationship" tabindex="0" @if($selectedSettingsTab!=='relationship') hidden @endif>
            @include('student-support.relationship-settings')
        </section>
    </div>
</div>
