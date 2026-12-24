<div class="support-span sr-student-card" data-referral-student-card hidden aria-live="polite">
    <div class="sr-student-main">@include('student-support.referral-card-wave')<div class="sr-student-photo" data-referral-photo><i class="ti ti-user" aria-hidden="true"></i></div><div class="sr-student-identity"><span class="sd-kicker">Student information</span><span class="sr-student-id" data-student-info="student_code"></span><strong lang="km" data-student-info="student_name_kh"></strong><strong data-student-info="student_name"></strong><p data-referral-placement></p></div></div>
</div>
<div class="support-span sr-section-title"><i class="ti ti-file-description" aria-hidden="true"></i><h3>Issue &amp; meeting details</h3></div>
@php
    $disciplineReferral=$section==='discipline';
    $oldMeeting=(array)old('meeting_with',[]);
    $defaultAudience=in_array('guardian',$oldMeeting,true)?(in_array('student',$oldMeeting,true)?'student_guardian':'guardian'):(count(array_intersect(['mother','father'],$oldMeeting))?(in_array('student',$oldMeeting,true)?'student_parent':'parent'):'student');
@endphp
<div class="support-span sr-referral-pair">
@if($disciplineReferral)
    <input type="hidden" name="referral_context" value="discipline"><input type="hidden" name="kind" value="discipline">
    <div class="sd-field has-value sr-locked-field"><label class="form-label" for="referralLockedKind">Support Type</label><input id="referralLockedKind" class="form-control" value="Discipline" readonly aria-readonly="true"><i class="ti ti-lock" aria-hidden="true"></i></div>
@else
    @include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'kind','label'=>'Support Type','type'=>'select','options'=>['discipline'=>'Discipline','counselling'=>'Counselling'],'value'=>'counselling','required'=>true])
@endif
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
<div class="support-span sr-referral-pair">
@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'category_id','label'=>'Issue Category','type'=>'select','options'=>$disciplineOptions->where('kind','category')->where('active',true),'required'=>true])
@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'specific_ids','label'=>'Specific Issue','type'=>'select','multiple'=>true,'options'=>$disciplineOptions->where('kind','issue')->where('active',true),'required'=>true,'wide'=>false])
</div>
<div class="support-span sr-referral-pair">
@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'occurred_on','label'=>'Date of Concern','type'=>'date','value'=>$date,'required'=>true])
@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'priority','label'=>'Priority','type'=>'select','options'=>['normal'=>'Normal','high'=>'High','urgent'=>'Urgent'],'value'=>'normal','required'=>true])
</div>
<div class="support-span sr-editor-field"><label id="referral-editor-label">Issue description <span aria-hidden="true">*</span></label>
    <div class="sr-editor-toolbar" role="toolbar" aria-label="Issue description formatting">
        <select data-editor-font aria-label="Font family"><option value="Arial">Arial</option><option value="Kantumruy Pro">Kantumruy Pro</option><option value="Khmer OS Battambang">Khmer OS Battambang</option><option value="Times New Roman">Times New Roman</option><option value="Georgia">Georgia</option></select>
        <select data-editor-size aria-label="Font size"><option value="2">12</option><option value="3" selected>14</option><option value="4">18</option><option value="5">24</option><option value="6">32</option></select>
        <input type="color" value="#243957" data-editor-color aria-label="Font color">
        @foreach(['bold'=>['ti-bold','Bold'],'italic'=>['ti-italic','Italic'],'underline'=>['ti-underline','Underline'],'justifyLeft'=>['ti-align-left','Align left'],'justifyCenter'=>['ti-align-center','Align center'],'justifyRight'=>['ti-align-right','Align right']] as $command=>[$icon,$label])<button type="button" data-editor-command="{{ $command }}" aria-label="{{ $label }}" title="{{ $label }}"><i class="ti {{ $icon }}" aria-hidden="true"></i></button>@endforeach
        <button type="button" data-editor-image-button aria-label="Attach image to description" title="Attach image"><i class="ti ti-photo-plus" aria-hidden="true"></i></button>
    </div>
    <div class="sr-editor" contenteditable="true" role="textbox" aria-multiline="true" aria-required="true" aria-labelledby="referral-editor-label" data-referral-editor></div>
    <input type="hidden" name="description_html" data-referral-html><input type="file" accept="image/jpeg,image/png,image/webp" data-editor-image-picker hidden><input type="file" name="editor_images[]" data-editor-image-files multiple hidden>
    <template data-referral-editor-initial>{!! old('_form')==='referral'?app(\App\Services\StudentReferralRichText::class)->clean(old('description_html','')):'' !!}</template>
    <small class="form-hint">Use factual observations. Formatting is saved; confidential counselling notes belong in Confidential Notes.</small>
</div>
@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'level_id','label'=>'Issue level','type'=>'select','options'=>$disciplineOptions->where('kind','level')->where('active',true)])
@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'consequence_id','label'=>'Proposed consequence','type'=>'select','options'=>$disciplineOptions->where('kind','consequence')->where('active',true)])
<p class="support-span form-hint" data-referral-consequence>Consequences are proposals and are not applied automatically.</p>
<div class="support-span sr-upload-zone" data-referral-drop><i class="ti ti-cloud-upload" aria-hidden="true"></i><strong>Attach supporting documents</strong><span>Drop images or PDF files here, or browse.</span><button type="button" class="btn btn-sm btn-outline-primary" data-referral-browse>Browse files</button><input type="file" name="attachments[]" accept="image/jpeg,image/png,image/webp,application/pdf" multiple hidden data-referral-files><small>Images are converted to WebP below 40 KB. PDFs are compressed when possible; signed or already optimized PDFs retain their originals.</small><ul data-referral-file-list></ul></div>
@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'additional_comment','label'=>'Additional comment','type'=>'textarea','wide'=>true,'max'=>4000])
@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'involved_roles','label'=>'Involved roles','type'=>'select','multiple'=>true,'options'=>$disciplineOptions->where('kind','role')->where('active',true),'wide'=>true])
@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'intake_status','label'=>'Case status','type'=>'select','options'=>['referred'=>'Pending review / Referred','open'=>'Open','in_progress'=>'In progress','monitoring'=>'Monitoring','closed'=>'Resolved'],'value'=>'referred','required'=>true])
<input type="hidden" data-referral-manage-discipline value="{{ $permissions['discipline-manage']?1:0 }}"><input type="hidden" data-referral-manage-counselling value="{{ $permissions['counselling-manage']?1:0 }}">
<div class="support-span" data-referral-closure hidden>@include('student-support.discipline-field',['fieldPrefix'=>'referral','name'=>'closure_summary','label'=>'Resolution summary','type'=>'textarea','wide'=>true,'max'=>4000])</div>
