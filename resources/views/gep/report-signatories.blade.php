@extends('layouts.app')
@section('title','GEP Assign Report Signatories')
@section('content')
@vite(['resources/css/pages/gep-promotion.css','resources/css/pages/gep-report-signatories.css','resources/js/gepReportSignatories.js'])
<div class="gep-promotion gep-promotion-form gep-signatories" data-gep-signatories>
<section class="card"><header class="card-header signatory-header"><div class="d-flex align-items-center gap-3"><span class="signatory-icon"><i class="ti ti-signature" aria-hidden="true"></i></span><div><small>GEP REPORTS</small><h1 class="card-title mb-0">Assign Report Signatories</h1></div></div></header>
<div class="card-body"><p class="text-secondary mb-3">Assign the preparer and approver for each campus. Staff positions fill automatically from HRM Staff Information.</p>
@if($filterCampuses->isNotEmpty())<form method="GET" data-signatory-filters class="signatory-filter"><div class="scholarship-field"><label for="signatory-campus">Campus</label><select class="form-select" id="signatory-campus" name="campus_id" data-placeholder="All permitted campuses"><option value="">All permitted campuses</option>@foreach($filterCampuses as $campus)<option value="{{ $campus->id }}" @selected(($filters['campus_id']??'')==$campus->id)>{{ $campus->campus_name_en }}</option>@endforeach</select></div></form>@endif
</div></section>
@foreach($visible as $campus)
@php($assignment=$assignments->get($campus->id))
@php($staff=$staffByCampus->get($campus->id,collect()))
@php($canSave=$permissions[$campus->id][$assignment?'edit':'assign'])
<section class="card signatory-campus-card"><header class="card-header signatory-campus-heading"><div><h2 class="card-title mb-0"><i class="ti ti-building-community me-2" aria-hidden="true"></i>{{ $campus->campus_name_en }}</h2><small class="text-secondary">{{ $assignment?'Assigned report signatories':'No signatories assigned yet' }}</small></div><span class="badge {{ $canSave?'bg-primary-lt':'bg-secondary-lt' }}">{{ $canSave?($assignment?'Editable':'Ready to assign'):'View only' }}</span></header>
<form data-signatory-form data-save="{{ route('gep.report-signatories.save') }}" data-can-edit="{{ $permissions[$campus->id]['edit']?'true':'false' }}" class="card-body">
@csrf<input type="hidden" name="campus_id" value="{{ $campus->id }}"><input type="hidden" name="version" value="{{ $assignment?->version??0 }}">
<fieldset @disabled(!$canSave)><div class="signatory-grid">
@foreach(['prepared'=>'Prepared By','approved'=>'Approved By'] as $role=>$label)
@php($selectedStaff=$assignment?->{$role.'_by_staff_id'})
<section class="signatory-person"><h3><span class="signatory-role-icon"><i class="ti {{ $role==='prepared'?'ti-pencil-check':'ti-checkup-list' }}" aria-hidden="true"></i></span>{{ $label }}</h3>
<div class="scholarship-field"><label for="signatory-{{ $campus->id }}-{{ $role }}">{{ $label }}</label><select id="signatory-{{ $campus->id }}-{{ $role }}" class="form-select" name="{{ $role }}_by_staff_id" data-staff-role="{{ $role }}" data-placeholder="Select HRM staff" required><option value="">Select HRM staff</option>
@if($assignment&&!$canSave&&!$staff->contains('id',$selectedStaff))<option value="{{ $selectedStaff }}" selected data-position="{{ $assignment->{$role.'_by_position'} }}">{{ $assignment->{$role.'_by_name'} }}</option>@endif
@foreach($staff as $member)<option value="{{ $member->id }}" @selected($selectedStaff==$member->id) data-position="{{ $member->position?->name }}">{{ $member->name_en?:$member->name_kh }}{{ $member->staff_code?' / '.$member->staff_code:'' }}</option>@endforeach
</select></div>
@if($assignment&&$canSave&&!$staff->contains('id',$selectedStaff))<small class="text-warning">The previously assigned staff member is unavailable for this campus. Select a replacement.</small>@endif
<div class="scholarship-field"><label for="signatory-{{ $campus->id }}-{{ $role }}-position">Position</label><input class="form-control" id="signatory-{{ $campus->id }}-{{ $role }}-position" data-staff-position="{{ $role }}" value="{{ !$canSave||$staff->contains('id',$selectedStaff)?($assignment?->{$role.'_by_position'}??''):'' }}" readonly aria-label="{{ $label }} position from HRM"></div>
</section>
@endforeach
</div></fieldset>
<div class="alert alert-danger mt-3" data-signatory-error role="alert" hidden></div><div class="signatory-save-row"><span class="text-secondary small" data-signatory-status role="status" aria-live="polite">{{ $assignment?'Last saved '.$assignment->updated_at->timezone('Asia/Phnom_Penh')->format('d-M-Y H:i'):'No assignment saved' }}</span>
@if($canSave)<button type="submit" class="btn btn-primary" data-signatory-save><i class="ti ti-device-floppy me-2" aria-hidden="true"></i>{{ $assignment?'Save Changes':'Assign Signatories' }}</button>@endif</div>
</form></section>
@endforeach
</div>
@endsection
