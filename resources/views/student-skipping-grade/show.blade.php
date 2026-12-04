@extends('layouts.app')
@section('title','Grade Skipping Request')
@section('page-header')
<div class="container-fluid"><div class="page-pretitle">Students · Student Skipping Grade</div><h2 class="page-title">Request #{{ $record->id }}</h2></div>
@endsection
@section('content')
@include('student-skipping-grade._workspace-start')
@php
    $s=$record->student_snapshot;
    $requestedYear=$s['target_academic_year']??$s['academic_year'];
    $existingPromotion=$record->student_snapshot['existing_promotion']??null;
    $sequential=$record->usesSequentialFlow();
    $historical=!empty($s['historical_import']);
    $approvalName=$sequential?($record->approvalSteps->last()?->actor_snapshot['name']??$record->approver?->name):$record->approver?->name;
    $centralHistorical=\App\Support\StudentSkippingGradePermissions::canApproveHistorical(auth()->user(),$record);
    $canFinalize=!$historical && ($centralHistorical || ($sequential?($canReview && $currentStep?->is_final):$permissions['approve']));
    $canReject=!$historical && ($sequential?$canReview:$permissions['reject']);
    $canManageDocuments=$record->status==='draft' && \App\Support\StudentSkippingGradePermissions::canEdit(auth()->user(),$record);
    $canSubmit=!$historical && $record->status==='draft' && \App\Support\StudentSkippingGradePermissions::canSubmit(auth()->user(),$record);
@endphp
<div class="skipping-page {{ $sequential?'skipping-workflow-fields':'' }}" data-skipping-page data-success="{{ session('success') }}">
    @if($record->isHistorical())<div class="alert alert-info"><strong>Historical Grade Skipping</strong><div>Approval records the past decision only. All student enrollments remain unchanged.</div></div>@endif
    @if($historical)<div class="alert alert-info">Historical request imported from the old system. Its original decision and approval number are preserved. Printing uses the system form; missing historical dates and signatures remain blank. Existing enrollment records are unchanged.</div>@endif
    @if($sequential)@include('student-skipping-grade._approval-workflow')@endif
    @if(auth()->user()->isSuperAdmin() && $record->status==='draft' && !$record->submitted_at && !$record->approvalSteps->count() && !$historical && $record->approval_flow_mode!==\App\Models\SkippingGradeSetting::current()->approval_flow_mode)
    <div class="card mb-3"><div class="card-header skipping-header"><h3 class="card-title">Update Draft Approval Flow</h3></div><div class="card-body">
        <p class="text-secondary">This draft uses the flow saved when it was created. The current setting is {{ \App\Models\SkippingGradeSetting::current()->approval_flow_mode==='legacy'?'Current Flow (Central Office approval)':'Step-by-step Flow' }}. Update this draft before submitting the parent-signed request.</p>
        <form method="post" action="{{ route('student-skipping-grade.flow.update',$record) }}" data-skipping-form data-confirm="Update this unsubmitted draft to the current approval flow?" novalidate>@csrf
            <input type="hidden" name="previous_mode" value="{{ $record->approval_flow_mode }}">
            <input type="hidden" name="flow_revision" value="{{ app(\App\Services\SkippingGradeWorkflow::class)->revision() }}">
            <div class="premium-form-field"><label class="form-label" for="flowChangeReason">Reason for Updating Flow <span class="text-danger">*</span></label><input id="flowChangeReason" name="reason" class="form-control" maxlength="1000" required></div>
            <button type="submit" class="btn btn-primary mt-3"><i class="ti ti-refresh me-1" aria-hidden="true"></i>Use Current Approval Flow</button>
        </form>
    </div></div>
    @endif
    @if($s['approval_flow_changes']??[])
    <details class="card mb-3"><summary class="card-body">Approval Flow Change History</summary><div class="card-body pt-0">
        @foreach(array_reverse($s['approval_flow_changes']) as $change)<div class="border-bottom py-2"><strong>{{ $change['previous']==='legacy'?'Current Flow':'Step-by-step Flow' }} → {{ $change['mode']==='legacy'?'Current Flow':'Step-by-step Flow' }}</strong><div>{{ $change['reason'] }}</div><small class="text-secondary">{{ $change['user_name'] }} · {{ \Carbon\Carbon::parse($change['changed_at'])->timezone('Asia/Bangkok')->format('d-M-Y H:i') }}</small></div>@endforeach
    </div></details>
    @endif
    <div class="card mb-3"><div class="card-header skipping-header skipping-record-header">
        <h3 class="card-title">{{ $s['name_en'] }} · {{ $s['student_id'] }}</h3>
        <span class="badge skipping-record-status skipping-status-{{ $record->status }}">{{ $record->status==='pending'?($sequential?'Pending Approval':'Submitted to Central Office'):ucfirst($record->status) }}</span>
        <div class="skipping-record-header-actions">
            @if($canPrint && $record->status!=='rejected')
                <a class="btn" target="_blank" href="{{ route('student-skipping-grade.print',['skipping'=>$record,'form'=>'request']) }}"><i class="ti ti-printer me-1"></i>Print Request</a>
                @if($record->status==='approved')<a class="btn" target="_blank" href="{{ route('student-skipping-grade.print',['skipping'=>$record,'form'=>'approval']) }}"><i class="ti ti-printer me-1"></i>Print Approval</a>@endif
            @endif
        </div>
    </div><div class="card-body">
    <div class="skipping-details skipping-request-details">
        <div class="skipping-request-details-photo">
            @if($photoUrl)<img src="{{ $photoUrl }}" alt="Student photo: {{ $s['name_en'] }}">
            @else<span><i class="ti ti-user" aria-hidden="true"></i>No photo</span>@endif
        </div>
        <div class="skipping-request-details-name"><small>Student Name</small><strong class="skipping-kh">{{ $s['name_kh'] }}</strong><strong>{{ $s['name_en'] }}</strong></div>
        <div class="skipping-request-details-campus"><small>Campus / Academic Year</small><strong>{{ $s['campus_en'] }} / {{ $s['academic_year'] }}</strong></div>
        <div class="skipping-request-details-grade"><small>Current → Requested Grade</small><strong>{{ $s['source_grade'] }}{{ $s['source_class'] }} → {{ $s['target_grade'] }}{{ $s['target_class'] }} / {{ $requestedYear }}</strong></div>
        <div class="skipping-request-details-dob"><small>Date of Birth</small><strong>{{ $s['date_of_birth']?\Carbon\Carbon::parse($s['date_of_birth'])->format('d-M-Y'):'—' }}</strong></div>
        <div class="skipping-request-details-parent"><small>Parent / Guardian</small><strong>{{ $record->parent_name }}</strong><span>{{ $record->parent_phone }}</span></div>
        <div class="skipping-request-details-application"><small>Application Date</small><strong>{{ $record->application_date->format('d-M-Y') }}</strong></div>
    </div>
    @if($record->reason)<p class="mt-3 skipping-prewrap">{{ $record->reason }}</p>@endif
    <div class="skipping-criteria mt-3">
        @foreach($criteriaOptions as $key=>$criterion)
            <div class="skipping-criterion">
                <i class="ti {{ $record->criteria[$key]?'ti-checkbox text-success':'ti-square text-secondary' }}"></i>
                <div>
                    <span class="skipping-kh">{{ $criterion['kh'] }}</span>
                    <small>{{ $criterion['en'] }}</small>
                    @if($key==='average' && $record->average_score!==null)
                        <div class="mt-2">Previous Year Average: <strong>{{ $record->average_score }} / {{ $record->average_scale }}</strong></div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
    @include('student-skipping-grade._saved-options',['optionsTitle'=>'Additional Request Options','savedOptions'=>$record->criteria['custom_options']??[]])
    @if(\App\Support\StudentSkippingGradePermissions::canEdit(auth()->user(),$record))<a class="btn btn-outline-primary mt-3 skipping-mobile-full-width" href="{{ route('student-skipping-grade.edit',$record) }}"><i class="ti ti-edit me-1"></i>{{ $record->status==='draft'?'Edit Draft':'Edit Request' }}</a>@endif
    </div></div>
    <div class="card mb-3"><div class="card-header skipping-header"><h3 class="card-title">{{ $canSubmit?'Supporting Documents & Submission':'Supporting Documents' }}</h3></div><div class="card-body">
        @if($canManageDocuments || $canSubmit)
            <form method="post" action="{{ $canManageDocuments?route('student-skipping-grade.attachments.upload',$record):route('student-skipping-grade.submit',$record) }}" enctype="multipart/form-data" data-skipping-form novalidate>@csrf
                @include('student-skipping-grade._supporting-documents-upload',['documentsEditable'=>$canManageDocuments,'documentsSaveAction'=>'save documents or submit the request'])
                @if($canSubmit)
                    <div class="skipping-form-grid mt-3">@include('student-skipping-grade._date-field',['dateName'=>'parent_signed_date','dateLabel'=>'Parent Signed Date'])</div>
                    <label class="form-check mt-3"><input class="form-check-input" type="checkbox" name="parent_signed" value="1"><span class="form-check-label">The parent/guardian has signed the request.</span></label>
                @endif
                <div class="d-flex flex-wrap gap-2 mt-3">
                    @if($canManageDocuments)<button type="submit" class="btn btn-outline-primary">Save Documents</button>@endif
                    @if($canSubmit)<button type="submit" class="btn btn-primary" formaction="{{ route('student-skipping-grade.submit',$record) }}" data-confirm="{{ $sequential&&!$record->isHistorical()?'Save attached documents and submit this parent-signed request to the first assigned reviewer?':'Save attached documents and submit this parent-signed request to Central Office?' }}">{{ $sequential&&!$record->isHistorical()?'Submit for Approval':'Submit to Central Office' }}</button>@endif
                </div>
            </form>
        @else
            @include('student-skipping-grade._supporting-documents-upload',['documentsEditable'=>false])
        @endif
    </div></div>
    @if($record->submitted_at)
        <div class="card mb-3"><div class="card-body"><div class="skipping-details skipping-submission-details"><div><small>Parent Signed Date</small><strong>{{ $record->parent_signed_at?->format('d-M-Y') }}</strong></div><div><small>Submitted</small><strong><span class="skipping-submission-date">{{ $record->submitted_at->format('d-M-Y') }}</span> <span class="skipping-submission-time">{{ $record->submitted_at->format('H:i') }}</span></strong></div><div><small>Requested By</small><strong>{{ $requester['name']??'Unavailable' }}</strong></div></div>@if($record->signed_request_archived_at)<span class="badge bg-secondary-lt mt-3">Signed request archived · {{ $record->signed_request_archived_at->format('d-M-Y') }} · Backup #{{ $record->signed_request_archive_id }}</span>@elseif($record->signed_request_path)<a class="btn btn-outline-primary mt-3" target="_blank" href="{{ route('student-skipping-grade.signed-request',$record) }}">View Signed Request</a>@endif</div></div>
    @endif
    @if($existingPromotion)
        <div class="alert alert-info"><strong>Already Promoted</strong> · {{ $existingPromotion['grade'] }} → {{ $s['target_grade'] }}{{ $s['target_class'] }} / {{ $requestedYear }}.
            @if($record->status==='approved')The existing enrollment was updated. The original promotion remains in student history.
            @else Central Office approval will update the existing enrollment. Until approval, the {{ $existingPromotion['grade'] }} placement stays unchanged.@endif
        </div>
    @endif
    @if($canReview && !$currentStep?->is_final && !$centralHistorical)
        <div class="card mb-3"><div class="card-header skipping-header"><h3 class="card-title">{{ $currentStep->title }} Review</h3></div><div class="card-body"><p>Review the request and attached documents. Approval at this step forwards the request to the next reviewer.</p><form method="post" action="{{ route('student-skipping-grade.review',$record) }}" data-skipping-form data-confirm="Approve your review and forward this request to the next reviewer?" novalidate>@csrf
            <input type="hidden" name="approval_step_id" value="{{ $currentStep->id }}"><input type="hidden" name="approval_step_revision" value="{{ $currentStep->revision }}">
            <div class="premium-form-field"><label class="form-label" for="reviewComments">Review Comments (Optional)</label><textarea id="reviewComments" name="comments" class="form-control" maxlength="1500" rows="2"></textarea></div><button type="submit" class="btn btn-success mt-3">Approve and Forward</button>
        </form></div></div>
    @endif
    @if($record->status==='pending' && $canFinalize)
    <div class="card mb-3"><div class="card-header skipping-header"><h3 class="card-title">{{ $sequential && !$centralHistorical?'Vice President — Final Approval':'Central Office Approval' }}</h3></div><div class="card-body"><form method="post" action="{{ route('student-skipping-grade.approve',$record) }}" data-skipping-form data-confirm="Approve this request for {{ $s['name_en'] }} in {{ $s['target_grade'] }}{{ $s['target_class'] }} for {{ $requestedYear }}?" novalidate>@csrf
        @if($sequential && !$centralHistorical)<input type="hidden" name="approval_step_id" value="{{ $currentStep->id }}"><input type="hidden" name="approval_step_revision" value="{{ $currentStep->revision }}">@endif
        <div class="skipping-form-grid skipping-approval-date-grid">@foreach(['received_date'=>'Request Received Date','review_date'=>'Committee Review Date','approval_date'=>'VP Approval Date','effective_date'=>'Grade Change Effective Date'] as $key=>$label)
            @include('student-skipping-grade._date-field',['dateName'=>$key,'dateLabel'=>$label,'defaultDate'=>$record->isHistorical()&&$key==='effective_date'?$record->application_date?->toDateString():now()->toDateString()])
        @endforeach</div>
        @if($record->isHistorical())
        <div class="premium-form-field mt-3"><label class="form-label" for="historicalApprovalNumber">Original Approval Number (Optional)</label><input id="historicalApprovalNumber" type="text" name="reference_number" class="form-control" maxlength="60" value="{{ old('reference_number') }}" autocomplete="off"></div>
        <small class="text-secondary d-block mt-2">Enter the number on the original approval document. Leave blank to generate a system number.</small>
        @endif
        <label class="d-block mt-3">Approval Notes<textarea class="form-control" name="approval_notes" rows="2" maxlength="1500"></textarea></label>
        <div class="skipping-form-grid mt-3"><label>Age Decision <span class="text-danger">*</span><select name="age_decision" class="form-select"><option value="standard">Meets the standard age requirement</option><option value="exception">Approve an age exception</option></select></label><label>Previous School <span class="text-danger">*</span><select name="school_decision" class="form-select"><option value="internal">Western International School</option><option value="external">Another school with supporting evidence</option></select></label></div>
        <div class="mt-3">Student Obligations on Approval Form</div>
        @foreach(['conduct'=>'Maintain good conduct','rules'=>'Follow school regulations','study'=>'Fulfil all study obligations'] as $key=>$label)<label class="form-check mt-2"><input class="form-check-input" type="checkbox" name="obligations[{{ $key }}]" value="1" checked><span class="form-check-label">{{ $label }}</span></label>@endforeach
        @include('student-skipping-grade._custom-options',['customOptions'=>$approvalCustomOptions,'optionsTitle'=>'Additional Approval Options','selectedOptions'=>[],'useDefaults'=>true])
        <label class="form-check mt-3"><input class="form-check-input" type="checkbox" name="vp_signed" value="1"><span class="form-check-label">The committee review is complete and the VP has signed the final request.</span></label>
        <p class="text-secondary mt-3">@if($record->isHistorical())Approval records this historical request only. No student enrollment is created or changed.@elseif($existingPromotion)Approval updates the existing {{ $existingPromotion['grade'] }} enrollment to {{ $s['target_grade'] }}{{ $s['target_class'] }}. The original promotion remains in history.@else Approval prepares the student enrollment in {{ $s['campus_en'] }} for {{ $requestedYear }}.@if($requestedYear!==$s['academic_year']) The current-year enrollment stays unchanged.@endif @endif The approval form includes the configured VP signature and stamp.</p>
        <button class="btn btn-success skipping-mobile-full-width" type="submit"><i class="ti ti-check me-1"></i>{{ $record->isHistorical()?'Approve Historical Request':'Approve and Move Grade' }}</button>
    </form></div></div>
    @elseif($record->status==='pending' && !$canReview)<div class="alert alert-info">@if($sequential)Awaiting {{ $currentStep?->reviewerNames()??'the assigned reviewer' }} ({{ $currentStep?->title }}).@else Awaiting Central Office approval after committee review and the VP’s final signature.@endif</div>@endif
    @if($record->status==='pending' && $canReject)
    <div class="card mb-3"><div class="card-body"><form method="post" action="{{ route('student-skipping-grade.reject',$record) }}" data-skipping-form data-confirm="Reject this request? {{ $existingPromotion ? 'The existing promoted placement will remain unchanged.' : 'The student will remain in the current grade.' }}" novalidate>@csrf
        @if($sequential)<input type="hidden" name="approval_step_id" value="{{ $currentStep->id }}"><input type="hidden" name="approval_step_revision" value="{{ $currentStep->revision }}">@endif
        <label class="d-block">Reason for Rejection <span class="text-danger">*</span><textarea class="form-control" name="rejection_reason" rows="2" maxlength="1500"></textarea></label><button class="btn btn-outline-danger mt-3 skipping-mobile-full-width" type="submit">Reject Request</button></form></div></div>
    @endif
    @if($record->status==='approved')
        @if($record->approval_snapshot['custom_options']??[])<div class="card mb-3"><div class="card-body">@include('student-skipping-grade._saved-options',['optionsTitle'=>'Additional Approval Options','savedOptions'=>$record->approval_snapshot['custom_options']])</div></div>@endif
        <div class="alert alert-success">
            <strong>{{ $record->reference_number }}</strong> · {{ $approvalName ? 'Approved by '.$approvalName : 'Approved' }}
            @if($record->approved_at) on {{ $record->approved_at->format('d-M-Y H:i') }} @endif.
            @if($historical || $record->isHistorical())Historical approval for @else Enrollment prepared in @endif
            {{ $s['target_grade'] }}{{ $s['target_class'] }} for {{ $requestedYear }}
            @if($record->effective_date) (effective {{ $record->effective_date->format('d-M-Y') }}) @endif.
            @if(($historical || $record->isHistorical()) && $permissions['approve'])
            <div class="mt-3"><button type="button" class="btn btn-outline-primary skipping-mobile-full-width" data-bs-toggle="collapse" data-bs-target="#historicalNumberCorrection" aria-expanded="false" aria-controls="historicalNumberCorrection"><i class="ti ti-edit me-1" aria-hidden="true"></i>Edit Approval Number</button></div>
            @endif
        </div>
        @if(($historical || $record->isHistorical()) && $permissions['approve'])
        <div class="collapse mb-3" id="historicalNumberCorrection"><div class="card"><div class="card-header skipping-header"><h3 class="card-title">Edit Historical Approval Number (Temporary)</h3></div><div class="card-body">
            <p class="text-secondary">Enter the number on the original signed approval form. This correction changes only the approval number and records who changed it and why.</p>
            <form method="post" action="{{ route('student-skipping-grade.approval-number.update',$record) }}" data-skipping-form data-confirm="Replace this historical approval number with the number on the original signed form?" novalidate>@csrf
                <input type="hidden" name="previous_reference_number" value="{{ $record->reference_number }}">
                <div class="skipping-form-grid">
                    <div class="premium-form-field"><label class="form-label" for="historicalNumberCorrectionValue">Original Approval Number <span class="text-danger">*</span></label><input id="historicalNumberCorrectionValue" name="reference_number" type="text" class="form-control" value="{{ old('reference_number',$record->reference_number) }}" maxlength="60" autocomplete="off" required></div>
                    <div class="premium-form-field"><label class="form-label" for="historicalNumberCorrectionReason">Correction Reason <span class="text-danger">*</span></label><input id="historicalNumberCorrectionReason" name="correction_reason" type="text" class="form-control" value="{{ old('correction_reason') }}" maxlength="1000" required></div>
                </div>
                <div class="d-flex gap-2 mt-3"><button type="submit" class="btn btn-primary">Save Approval Number</button><button type="button" class="btn btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#historicalNumberCorrection">Cancel</button></div>
            </form>
        </div></div></div>
        <div class="card mb-3"><div class="card-header skipping-header"><h3 class="card-title"><i class="ti ti-file-pencil me-2" aria-hidden="true"></i>Historical Approval Details</h3></div><div class="card-body">
            <p class="text-secondary">Match the approval number and dates to the original document. Corrections are recorded in history and appear on reports and newly printed forms. Other historical dates may stay blank when unknown.</p>
            <form method="post" action="{{ route('student-skipping-grade.approval-number.update',$record) }}" data-skipping-form data-confirm="Update these historical approval details?" novalidate>@csrf
                <input type="hidden" name="previous_reference_number" value="{{ $record->reference_number }}">
                <input type="hidden" name="previous_approval_dates" value="{{ json_encode($record->approvalDates()) }}">
                <div class="skipping-form-grid">
                    <div class="premium-form-field"><label class="form-label" for="correctedApprovalNumber">Original Approval Number <span class="text-danger">*</span></label><input id="correctedApprovalNumber" name="reference_number" type="text" class="form-control" value="{{ old('reference_number',$record->reference_number) }}" maxlength="60" autocomplete="off" required></div>
                    <div class="premium-form-field"><label class="form-label" for="approvalNumberReason">Correction Reason <span class="text-danger">*</span></label><input id="approvalNumberReason" name="correction_reason" type="text" class="form-control" value="{{ old('correction_reason') }}" maxlength="1000" required></div>
                </div>
                <div class="skipping-form-grid skipping-approval-date-grid mt-3">
                    @foreach(['received_date'=>'Request Received Date','review_date'=>'Committee Review Date','approval_date'=>'Original Approval Date','effective_date'=>'Grade Change Effective Date'] as $key=>$label)
                        @include('student-skipping-grade._date-field',['dateName'=>$key,'dateLabel'=>$label,'defaultDate'=>$record->$key?->toDateString()??'','dateRequired'=>$key==='approval_date'])
                    @endforeach
                </div>
                <button type="submit" class="btn btn-primary mt-3"><i class="ti ti-device-floppy me-1" aria-hidden="true"></i>Save Historical Approval Details</button>
            </form>
            @if($record->approval_snapshot['reference_number_changes']??[])
            <details class="mt-3"><summary>Approval Number Correction History</summary><div class="table-responsive mt-2"><table class="table table-vcenter"><thead><tr><th>Previous Number</th><th>Corrected Number</th><th>Reason</th><th>Changed By</th><th>Date</th></tr></thead><tbody>
                @foreach(array_reverse($record->approval_snapshot['reference_number_changes']) as $change)<tr><td>{{ $change['previous'] }}</td><td>{{ $change['number'] }}</td><td>{{ $change['reason'] }}</td><td>{{ $change['user_name'] }}</td><td>{{ \Carbon\Carbon::parse($change['changed_at'])->timezone('Asia/Bangkok')->format('d-M-Y H:i') }}</td></tr>@endforeach
            </tbody></table></div></details>
            @endif
            @if($record->approval_snapshot['approval_date_changes']??[])
            <details class="mt-3"><summary>Approval Date Correction History</summary><div class="table-responsive mt-2"><table class="table table-vcenter"><thead><tr><th>Field</th><th>Previous Date</th><th>Corrected Date</th><th>Reason</th><th>Changed By</th><th>Date</th></tr></thead><tbody>
                @foreach(array_reverse($record->approval_snapshot['approval_date_changes']) as $change)
                    @foreach($change['dates'] as $field=>$value)
                        @if($value!==($change['previous'][$field]??null))
                        <tr><td>{{ ucwords(str_replace('_',' ',$field)) }}</td><td>{{ !empty($change['previous'][$field])?\Carbon\Carbon::parse($change['previous'][$field])->format('d-M-Y'):'—' }}</td><td>{{ $value?\Carbon\Carbon::parse($value)->format('d-M-Y'):'—' }}</td><td>{{ $change['reason'] }}</td><td>{{ $change['user_name'] }}</td><td>{{ \Carbon\Carbon::parse($change['changed_at'])->timezone('Asia/Bangkok')->format('d-M-Y H:i') }}</td></tr>
                        @endif
                    @endforeach
                @endforeach
            </tbody></table></div></details>
            @endif
        </div></div>
        @endif
    @endif
    @if($record->status==='rejected')<div class="alert alert-danger"><strong>Rejected</strong><p class="mb-0 skipping-prewrap">{{ $record->rejection_reason }}</p></div>@endif
</div>
@include('student-skipping-grade._workspace-end')
@endsection
@push('styles') @vite('resources/css/pages/student-skipping-grade.css') @endpush
@push('scripts') @vite('resources/js/studentSkippingGrade.js') @endpush
