<div class="support-span sr-student-card" data-referral-student-card hidden aria-live="polite">
    <div class="sr-student-main">@include('student-support.referral-card-wave')<div class="sr-student-photo" data-referral-photo><i class="ti ti-user" aria-hidden="true"></i></div><div class="sr-student-identity"><span class="sd-kicker">Student information</span><span class="sr-student-id" data-student-info="student_code"></span><strong lang="km" data-student-info="student_name_kh"></strong><strong data-student-info="student_name"></strong><p data-referral-placement></p></div></div>
</div>
<div class="support-span sr-section-title"><i class="ti ti-file-description" aria-hidden="true"></i><h3>Issue &amp; meeting details</h3></div>
@php
    $disciplineReferral=$section==='discipline';
    $oldMeeting=(array)old('meeting_with',[]);
    $defaultAudience=in_array('guardian',$oldMeeting,true)?(in_array('student',$oldMeeting,true)?'student_guardian':'guardian'):(count(array_intersect(['mother','father'],$oldMeeting))?(in_array('student',$oldMeeting,true)?'student_parent':'parent'):'student');
@endphp
<div class="support-span sr-referral-triple">
@if($disciplineReferral)
    <input type="hidden" name="referral_context" value="discipline"><input type="hidden" name="kind" value="discipline">
    <div class="sd-field has-value sr-locked-field"><label class="form-label" for="referralLockedKind">Support Type</label><input id="referralLockedKind" class="form-control" value="Discipline" readonly aria-readonly="true"><i class="ti ti-lock" aria-hidden="true"></i></div>
@else
    @include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'kind','label'=>'Support Type','type'=>'select','options'=>['discipline'=>'Discipline','counselling'=>'Counselling'],'value'=>'counselling','required'=>true])
@endif
@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'category_id','label'=>'Issue Category','type'=>'select','options'=>$disciplineOptions->where('kind','category')->where('active',true),'required'=>true])
@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'specific_ids','label'=>'Specific Issue','type'=>'select','multiple'=>true,'options'=>$disciplineOptions->where('kind','issue')->where('active',true),'required'=>true,'wide'=>false])
</div>
<div class="support-span sr-meeting-audience">
@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'meeting_audience','label'=>'Meeting With','type'=>'select','options'=>['student'=>'Student','parent'=>'Parent','student_parent'=>'Student & Parent','guardian'=>'Guardian','student_guardian'=>'Student & Guardian'],'value'=>$defaultAudience,'required'=>true])
</div>
<div class="support-span sr-meeting-parents" data-referral-parent-selection hidden>
    <div class="sr-parent-selection-heading"><strong>Select Parent(s) <span class="text-danger">*</span></strong><small>Select Mother, Father, or both to attend the meeting.</small></div>
    <div class="sr-parent-selection-grid">
    @foreach(['mother'=>'Mother','father'=>'Father'] as $parentKey=>$parentLabel)
        <label class="sr-selectable-parent" data-referral-parent="{{ $parentKey }}">
            <input type="checkbox" name="parent_selection[]" value="{{ $parentKey }}" @checked(in_array($parentKey,(array)old('parent_selection',$oldMeeting),true)) disabled>
            <span class="sr-parent-selection-content">@include('student-support.referral-card-wave')<span class="sr-parent-selection-title"><i class="ti ti-users" aria-hidden="true"></i>{{ $parentLabel }}<i class="ti ti-circle-check sr-parent-selected-icon" aria-hidden="true"></i></span><strong lang="km" data-parent-info="name_kh"></strong><span data-parent-info="name_en">Select a student first</span><span class="sr-parent-phone"><i class="ti ti-phone" aria-hidden="true"></i><span data-parent-info="phone">Not recorded</span></span></span>
        </label>
    @endforeach
    </div>
</div>
<section class="support-span sr-guardian-card" data-referral-guardian hidden aria-label="Guardian details">
    @include('student-support.referral-card-wave')
    <h4 class="sr-guardian-card-title"><i class="ti ti-user-shield" aria-hidden="true"></i>Guardian Details</h4>
    <div class="sr-guardian-grid">
    @include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'guardian_name','label'=>'Guardian Name','max'=>150,'required'=>true])
    @include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'guardian_phone','label'=>'Guardian Phone Number','max'=>40,'required'=>true])
    @include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'guardian_relationship_id','label'=>'Relationship','type'=>'select','options'=>$disciplineOptions->where('kind','relationship')->where('active',true),'required'=>true])
    @if($disciplineOptions->where('kind','relationship')->where('active',true)->isEmpty())<p class="support-span text-secondary small mb-0">No active relationships are available. Add or enable them in Settings &amp; Availability &gt; Assign Relationship.</p>@endif
    </div>
</section>

<div class="support-span sr-referral-triple">
@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'occurred_on','label'=>'Date of Concern','type'=>'date','value'=>$date,'required'=>true])
@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'intake_status','label'=>'Case Status','type'=>'select','options'=>['in_progress'=>'In Progress','closed'=>'Resolved'],'value'=>'in_progress','required'=>true])
<div class="sd-field sr-involved-people"><label class="form-label" for="referralPeople">Involved Person</label><select id="referralPeople" class="form-select" name="involved_people[]" multiple data-discipline-select data-referral-people data-initial="{{ json_encode(old('involved_people',[])) }}"><option value="homeroom" data-person="homeroom" @selected(in_array('homeroom',(array)old('involved_people',[]),true))>Homeroom Teacher</option></select></div>
</div>
<div class="support-span sr-homeroom-contact" data-referral-homeroom hidden>
    @include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'homeroom_name','label'=>'Homeroom Teacher Name','max'=>150])
    @include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'homeroom_phone','label'=>'Homeroom Teacher Phone Number','type'=>'tel','max'=>40])
</div>
@include('student-support.referral-editor',['editorName'=>'description_html','editorLabel'=>'Purpose of the Meeting','editorRequired'=>true])
<input type="file" name="editor_images[]" data-editor-image-files multiple hidden>
@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'level_id','label'=>'Issue level','type'=>'select','options'=>$disciplineOptions->where('kind','level')->where('active',true)])
@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'consequence_id','label'=>'Proposed consequence','type'=>'select','options'=>$disciplineOptions->where('kind','consequence')->where('active',true)])
<p class="support-span form-hint" data-referral-consequence>Consequences are proposals and are not applied automatically.</p>
<div class="support-span sr-upload-zone" data-referral-drop><i class="ti ti-cloud-upload" aria-hidden="true"></i><strong>Attach supporting documents</strong><span>Drop images or PDF files here, or browse.</span><button type="button" class="btn btn-sm btn-outline-primary" data-referral-browse>Browse files</button><input type="file" name="attachments[]" accept="image/jpeg,image/png,image/webp,application/pdf" multiple hidden data-referral-files><small>Images are converted to WebP below 40 KB. PDFs are compressed when possible; signed or already optimized PDFs retain their originals.</small><ul data-referral-file-list></ul></div>
@include('student-support.referral-editor',['editorName'=>'additional_comment_html','editorLabel'=>'Additional Comment','editorRequired'=>false])

<p class="support-span form-hint" data-referral-status-permission hidden>Case management permission is required to select an initial case status.</p>
<input type="hidden" data-referral-manage-discipline value="{{ $permissions['discipline-manage']?1:0 }}"><input type="hidden" data-referral-manage-counselling value="{{ $permissions['counselling-manage']?1:0 }}">
<div class="support-span" data-referral-closure hidden>@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'closure_summary','label'=>'Resolution summary','type'=>'textarea','wide'=>true,'max'=>4000])</div>
