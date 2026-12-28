@php
    $policyKinds=\App\Services\WmiPolicyDocuments::KINDS;
    $canManage=\App\Support\WmiPermissions::current('settings.schedule-policies.manage');
    $canApprove=\App\Support\WmiPermissions::current('settings.schedule-policies.approve');
    $policyEditable=$canManage&&(!$policyDocument||$policyDocument->status==='draft');
@endphp
<section class="card wmi-years-card wmc-workspace" data-wmi-policies>
    <header class="card-header"><i class="ti ti-file-description me-2" aria-hidden="true"></i><div><h2 class="card-title mb-0">Schedule & Policies</h2><small>Center schedules, candidate rules and committee duties</small></div></header>
    <div class="card-body">
        @if(session('success'))<div data-policy-success="{{ session('success') }}" hidden></div>@endif
        @if(isset($errors)&&$errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $message)<div>{{ $message }}</div>@endforeach</div>@endif
        <form method="get" class="wmc-policy-filters" data-policy-filters><input type="hidden" name="tab" value="schedule-policies">
            <label class="wmc-field"><span>WMI Year</span><select class="form-select" id="policy-year" name="wmi_year_id" data-policy-picker="WMI Year">@foreach($policyYears as $year)<option value="{{ $year->id }}" @selected($policyYear?->id===$year->id)>WMI {{ $year->year }}</option>@endforeach</select></label>
            <label class="wmc-field"><span>Document Type</span><select class="form-select" id="policy-kind" name="kind" data-policy-picker="Document Type">@foreach($policyKinds as $kind=>$label)<option value="{{ $kind }}" @selected($kind===$policyKind)>{{ $label }}</option>@endforeach</select></label>
            @if($policyKind==='schedule')<label class="wmc-field"><span>Exam Center</span><select class="form-select" id="policy-center" name="wmi_exam_center_id" data-policy-picker="Exam Center">@forelse($policyCenters as $center)<option value="{{ $center->id }}" @selected($center->id===$policyCenter?->id)>{{ $center->name }}</option>@empty<option value="">No exam centers</option>@endforelse</select></label>@endif
            <label class="wmc-field"><span>Revision History</span><select class="form-select" id="policy-history" name="document_id" data-policy-picker="Revision History">@forelse($policyHistory as $record)<option value="{{ $record->id }}" @selected($record->id===$policyDocument?->id)>Revision {{ $record->revision }} · {{ ucfirst($record->status) }}</option>@empty<option value="">New document</option>@endforelse</select></label>
        </form>
        @if(!$policyYear||($policyKind==='schedule'&&!$policyCenter))<div class="wmc-empty">Add a WMI year and exam center first.</div>@else
        <div class="alert alert-info">{{ $policyKind==='schedule'?'This schedule applies only to the selected exam center. Its approved date and time are used for new committee approvals.':'This policy applies to the selected WMI year across all exam centers.' }} Approved revisions are attached when an exam committee is approved. Existing approved committee copies retain their attached versions.</div>
        <div class="d-flex gap-2 align-items-center flex-wrap mb-3"><span class="badge bg-primary-lt">{{ ucfirst($policyDocument?->status??'draft') }} · Revision {{ $policyDocument?->revision??1 }}</span>
        @if($policyDocument)@foreach(['print'=>['Print / Preview','ti-printer'],'pdf'=>['PDF','ti-file-type-pdf']] as $format=>[$label,$icon])@if(\App\Support\WmiPermissions::current('settings.schedule-policies.'.$format))<a class="btn btn-outline-primary" href="{{ route('wmi-management.policies.report',[$policyDocument,$format]) }}" @if($format==='print') target="_blank" rel="noopener" @endif data-policy-report><i class="ti {{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}</a>@endif @endforeach @endif</div>
        <form method="post" action="{{ route('wmi-management.policies.save') }}" data-policy-editor>@csrf
            <input type="hidden" name="wmi_year_id" value="{{ $policyYear->id }}"><input type="hidden" name="wmi_exam_center_id" value="{{ $policyKind==='schedule'?$policyCenter?->id:'' }}"><input type="hidden" name="kind" value="{{ $policyKind }}"><input type="hidden" name="document_id" value="{{ $policyDocument?->id }}"><input type="hidden" name="version" value="{{ $policyDocument?->version??0 }}">
            <fieldset @disabled(!$policyEditable)>
                <div class="wmc-declaration-grid mb-3">@foreach(['title'=>'Document Title','issue_date'=>'Issue Date','issuer'=>'Issued By'] as $name=>$label)<label class="wmc-field"><span>{{ $label }} <b class="text-danger">*</b></span><input class="form-control" name="{{ $name }}" type="{{ $name==='issue_date'?'date':'text' }}" value="{{ old($name,$policyContent[$name]??'') }}" maxlength="180" required></label>@endforeach</div>
                @if($policyKind==='schedule')
                <div class="wmc-declaration-grid mb-3">@foreach(['exam_date'=>['Exam Date','date'],'exam_start'=>['Start Time','time'],'exam_end'=>['End Time','time']] as $name=>[$label,$type])<label class="wmc-field"><span>{{ $label }} <b class="text-danger">*</b></span><input class="form-control" name="{{ $name }}" type="{{ $type }}" value="{{ old($name,$policyContent[$name]??'') }}" required></label>@endforeach</div>
                <div class="wmc-detail-grid mb-3">@foreach(['section_a'=>'Section A — Competition','section_b'=>'Section B — Competition'] as $name=>$label)<label class="wmc-field"><span>{{ $label }}</span><input class="form-control" name="{{ $name }}" value="{{ old($name,$policyContent[$name]??'') }}" maxlength="180" required></label>@endforeach</div>
                <label class="form-label">Remarks<textarea class="form-control" rows="2" name="remarks" maxlength="1000">{{ old('remarks',$policyContent['remarks']??'') }}</textarea></label>
                <label class="form-label mt-3">Schedule Notes <span class="text-secondary small">— one item per line</span><textarea class="form-control" rows="4" name="notes" maxlength="5000">{{ old('notes',implode("\n",$policyContent['notes']??[])) }}</textarea></label>
                @else
                <label class="wmc-field mb-3"><span>Introduction</span><input class="form-control" name="intro" maxlength="300" value="{{ old('intro',$policyContent['intro']??'') }}"></label>
                <label class="form-label">{{ $policyKind==='candidate'?'Exam Rules':'Duties' }} <b class="text-danger">*</b> <span class="text-secondary small">— one item per line; numbering is automatic</span><textarea class="form-control wmc-policy-rules" name="rules" rows="15" maxlength="30000" required>{{ old('rules',implode("\n",$policyContent['rules']??[])) }}</textarea></label>
                @endif
            </fieldset>
            @if($policyEditable)<button type="submit" class="btn btn-primary mt-3"><i class="ti ti-device-floppy me-1" aria-hidden="true"></i>Save Draft</button>@endif
        </form>
        @if($policyDocument)<div class="d-flex gap-2 flex-wrap mt-3">
            @if($policyDocument->status==='draft'&&$canApprove)<form method="post" action="{{ route('wmi-management.policies.transition',[$policyDocument,'approve']) }}" data-policy-transition="Approve document?">@csrf<input type="hidden" name="version" value="{{ $policyDocument->version }}"><button class="btn btn-success" type="submit"><i class="ti ti-circle-check me-1" aria-hidden="true"></i>Approve Document</button></form>@endif
            @if($policyDocument->status==='approved'&&$canManage)<form method="post" action="{{ route('wmi-management.policies.transition',[$policyDocument,'revise']) }}" data-policy-transition="Create a new draft revision?">@csrf<input type="hidden" name="version" value="{{ $policyDocument->version }}"><button class="btn btn-outline-primary" type="submit"><i class="ti ti-copy me-1" aria-hidden="true"></i>New Revision</button></form>@endif
        </div>@endif
        @endif
    </div>
</section>
