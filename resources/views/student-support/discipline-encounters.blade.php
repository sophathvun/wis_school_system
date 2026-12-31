<section data-case-panel="meetings" hidden>
    <div class="sd-student-banner"><span class="sd-student-avatar">@if($case->student_photo)<img src="{{ $program==='wis'?app(\App\Services\StudentPhotoCloud::class)->pathUrl($case->student_photo):asset('storage/'.$case->student_photo) }}" alt="{{ $case->student_name }}" width="80" height="80">@else<i class="ti ti-user" aria-hidden="true"></i>@endif</span><div><span class="sd-kicker">{{ $case->student_code }}</span>@if($case->student_name_kh)<div lang="km">{{ $case->student_name_kh }}</div>@endif<strong>{{ $case->student_name }}</strong><p>{{ $case->student_gender?:'Gender not recorded' }} &middot; {{ $case->academic_label }} &middot; {{ $case->class_label }} &middot; {{ $case->campus_id?\App\Models\SchoolInfo::find($case->campus_id)?->campus_name_en:'' }}</p></div></div>
    <div class="support-panel mb-3"><div class="support-panel-heading"><div><span class="sd-kicker">One case, continuous support</span><h2>Meetings &amp; decisions</h2><p>Record each meeting against this case. Cancel an incorrect entry with a reason, then add a corrected record.</p></div><span class="badge bg-blue-lt">{{ $encounters->count() }} records</span></div>
        @forelse($encounters as $encounter)
        @php($entry=$encounter->data)
        <article class="sd-encounter"><header><div><span class="sd-kicker">{{ $encounter->met_on->format('d M Y') }} &middot; #{{ $encounter->id }}</span><h3>{{ $entry['category']['name_en'] }}</h3><p>{{ $encounter->creator?->name }} &middot; Incident: {{ $encounter->incident_on->format('d M Y') }}</p></div><span class="support-status">{{ ucfirst($encounter->status) }}</span></header>
            <div class="sd-issue-tags">@foreach($entry['issues'] as $issue)<span>{{ $issue['name_en'] }}</span>@endforeach</div><p class="support-prose">{{ $entry['description'] }}</p>
            <dl class="support-details"><dt>Level / consequence</dt><dd>{{ $entry['level']['name_en']??'Not applicable' }} / {{ isset($entry['consequence'])?$entry['consequence']['code'].' - '.$entry['consequence']['name_en']:'No disciplinary consequence' }}</dd><dt>Involved roles</dt><dd>{{ collect($entry['roles']??[])->pluck('name_en')->implode(', ')?:'Not recorded' }}</dd><dt>Involved staff</dt><dd>{{ collect($entry['staff']??[])->pluck('name')->implode(', ')?:'Not recorded' }}</dd><dt>Parent contact</dt><dd>{{ $entry['parent_required']?'Required':'Not required' }} &middot; {{ $entry['parent_contacted']?'Contact recorded':'Not contacted' }}@if($entry['parent_contacted'])<small>{{ $entry['contacted_on'] }} &middot; {{ $entry['contact_staff']['name']??'' }} &middot; {{ ucfirst($entry['contact_method']) }}<br>{{ $entry['contact_outcome'] }}</small>@endif</dd><dt>Parent meeting</dt><dd>{{ $entry['parent_meeting']?'Required':'Not required' }}</dd><dt>Referred to</dt><dd>{{ $entry['referral']['role']['name_en']??'None' }} @if($entry['referral']??null) &middot; {{ $entry['referral']['staff']['name'] }}<small>{{ $entry['referral_reason'] }}</small>@endif</dd><dt>Next review</dt><dd>{{ $entry['review_on']??'Not set' }}</dd>@if($encounter->applied_on)<dt>Applied on</dt><dd>{{ $encounter->applied_on->format('d M Y') }}</dd>@endif</dl>
            @if($entry['notes']??null)<p class="support-prose">{{ $entry['notes'] }}</p>@endif
            @if($entry['attachments']??[])<p class="form-hint">Attached: {{ collect($entry['attachments'])->pluck('name')->implode(', ') }}</p>@endif
            @if($encounter->review_reason)<div class="sd-callout"><p>{{ $encounter->reviewer?->name }}: {{ $encounter->review_reason }}</p></div>@endif
            @if($case->status!=='closed'&&((!in_array($encounter->status,['cancelled','rejected'])&&$permissions[$case->kind.'-manage'])||($encounter->status==='pending'&&$permissions['approve'])))
            <form method="post" action="{{ route('student-discipline.encounters.decision',$encounter) }}" class="sd-decision-form">@csrf<input type="hidden" name="_form" value="decision-{{ $encounter->id }}"><input type="hidden" name="program" value="{{ $program }}"><input type="hidden" name="version" value="{{ $encounter->version }}">
                @php($decisionChoices=[])
                @if($encounter->status==='pending'&&$permissions['approve'])@php($decisionChoices+=['approve'=>'Approve','reject'=>'Reject'])@endif
                @if($permissions[$case->kind.'-manage'])@if($encounter->status==='approved')@php($decisionChoices+=['apply'=>'Record consequence as applied'])@endif @php($decisionChoices+=['cancel'=>'Cancel this entry'])@endif
                <div class="sd-form-grid">
                    @include('student-support.discipline-field',['fieldPrefix'=>'decision-'.$encounter->id,'name'=>'action','label'=>'Decision','type'=>'select','options'=>$decisionChoices,'required'=>true])
                    @include('student-support.discipline-field',['fieldPrefix'=>'decision-'.$encounter->id,'name'=>'applied_on','label'=>'Date consequence applied','type'=>'date'])
                    @include('student-support.discipline-field',['fieldPrefix'=>'decision-'.$encounter->id,'name'=>'reason','label'=>'Decision / correction reason','type'=>'textarea','max'=>2000,'required'=>true,'wide'=>true])
                </div><button class="btn btn-outline-primary" type="submit">Record decision</button>
            </form>@endif
        </article>
        @empty<div class="support-empty">No structured meetings recorded yet. Existing sessions and notes remain in their original tab.</div>@endforelse
    </div>
    @if($permissions[$case->kind.'-manage']&&!in_array($case->status,['closed','referred']))
    <section class="support-panel"><div class="support-panel-heading"><div><span class="sd-kicker">Meeting record</span><h2>Record a meeting or intervention</h2><p>Use factual observations. Confidential session details belong in Confidential Notes.</p></div></div>
    <form method="post" action="{{ route('student-discipline.encounters.store',$case) }}" data-encounter-form>@csrf<input type="hidden" name="_form" value="meeting"><input type="hidden" name="program" value="{{ $program }}"><input type="hidden" name="version" value="{{ $case->version }}">
        <h3 class="sd-section-heading">Concern &amp; meeting</h3><div class="sd-form-grid">
            @include('student-support.discipline-field',['name'=>'incident_on','label'=>'Incident date','type'=>'date','value'=>$case->occurred_on->toDateString(),'required'=>true])
            @include('student-support.discipline-field',['name'=>'met_on','label'=>'Meeting date','type'=>'date','value'=>now(\App\Services\StudentSupport::TIMEZONE)->toDateString(),'required'=>true])
            @include('student-support.discipline-field',['name'=>'category_id','label'=>'Category of issue','type'=>'select','options'=>$disciplineOptions->where('active',true)->where('kind','category'),'required'=>true,'filterKind'=>'category'])
            @include('student-support.discipline-field',['name'=>'specific_ids','label'=>'Specific issues','type'=>'select','multiple'=>true,'options'=>$disciplineOptions->where('active',true)->where('kind','issue'),'required'=>true,'filterKind'=>'issue'])
            @include('student-support.discipline-field',['name'=>'description','label'=>'Concern / issue description','type'=>'textarea','max'=>8000,'required'=>true,'wide'=>true])
        </div>
        <h3 class="sd-section-heading">Response &amp; people involved</h3><div class="sd-form-grid">
            @include('student-support.discipline-field',['name'=>'level_id','label'=>'Disciplinary level (if applicable)','type'=>'select','options'=>$disciplineOptions->where('active',true)->where('kind','level'),'filterKind'=>'level'])
            @include('student-support.discipline-field',['name'=>'consequence_id','label'=>'Disciplinary consequence (one)','type'=>'select','options'=>$case->kind==='discipline'?$disciplineOptions->where('active',true)->where('kind','consequence'):[],'filterKind'=>'consequence'])
            @include('student-support.discipline-field',['name'=>'involved_roles','label'=>'Involved roles','type'=>'select','multiple'=>true,'options'=>$disciplineOptions->where('active',true)->where('kind','role')])
            @include('student-support.discipline-field',['name'=>'involved_staff','label'=>'Involved staff','type'=>'select','multiple'=>true,'options'=>$caseStaff->pluck('name','id')->all()])
        </div><div class="sd-callout" data-consequence-preview hidden><i class="ti ti-info-circle" aria-hidden="true"></i><p></p></div><p class="form-hint mt-2">Only enabled policy options are available. A consequence is counted in reports after it is approved and recorded as applied.</p>
        <h3 class="sd-section-heading">Parent communication</h3><div class="sd-form-grid">
            @include('student-support.discipline-field',['name'=>'parent_required','label'=>'Parent contact required via Homeroom Teacher','type'=>'select','options'=>[1=>'Yes',0=>'No'],'value'=>0,'required'=>true])
            @include('student-support.discipline-field',['name'=>'parent_contacted','label'=>'Parent contacted','type'=>'select','options'=>[1=>'Yes',0=>'No'],'value'=>0,'required'=>true])
            @include('student-support.discipline-field',['name'=>'contacted_on','label'=>'Parent contacted on','type'=>'date'])
            @include('student-support.discipline-field',['name'=>'contacted_by','label'=>'Staff who contacted the parent','type'=>'select','options'=>$caseStaff->pluck('name','id')->all()])
            @include('student-support.discipline-field',['name'=>'contact_method','label'=>'Contact method','type'=>'select','options'=>['phone'=>'Phone','meeting'=>'Meeting','message'=>'Message','other'=>'Other']])
            @include('student-support.discipline-field',['name'=>'parent_meeting','label'=>'Meeting with parent required','type'=>'select','options'=>[1=>'Yes',0=>'No'],'value'=>0,'required'=>true])
            @include('student-support.discipline-field',['name'=>'contact_outcome','label'=>'Contact outcome','type'=>'textarea','max'=>2000,'wide'=>true])
        </div><p class="form-hint mt-2">This records communication already made. Saving does not send a message or book a parent meeting.</p>
        <h3 class="sd-section-heading">Referral &amp; follow-up</h3><div class="sd-form-grid">
            @include('student-support.discipline-field',['name'=>'referral_role_id','label'=>'Refer to role','type'=>'select','options'=>$disciplineOptions->where('active',true)->where('kind','role'),'emptyLabel'=>'None'])
            @include('student-support.discipline-field',['name'=>'referral_user_id','label'=>'Referral recipient','type'=>'select','options'=>$caseStaff->pluck('name','id')->all()])
            @include('student-support.discipline-field',['name'=>'referral_reason','label'=>'Referral reason','type'=>'textarea','max'=>2000])
            @include('student-support.discipline-field',['name'=>'review_on','label'=>'Next review date','type'=>'date'])
            @include('student-support.discipline-field',['name'=>'notes','label'=>'Additional notes','type'=>'textarea','wide'=>true])
        </div>
        @if($permissions['documents'])@include('student-support.discipline-field',['name'=>'attachment_ids','label'=>'Supporting documents already uploaded to this case','type'=>'select','multiple'=>true,'options'=>$case->documents->pluck('name','id')->all(),'wide'=>true])<p class="form-hint mt-2">Upload supporting forms in Documents before saving a decision that requires a document.</p>@endif
        <div class="sd-form-footer"><p>Records are preserved with the policy labels and requirements used today.</p><button class="btn btn-primary" type="submit">Save meeting record</button></div>
    </form></section>@endif
</section>
