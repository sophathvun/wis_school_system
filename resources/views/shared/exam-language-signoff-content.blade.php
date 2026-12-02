<div class="card mx-auto" style="max-width:900px" data-signoff-settings data-load-url="{{ route('exam-language-signoff.edit',$module) }}" data-return-url="{{ route($module.'-national-exams.exam-language',['academic_year_id'=>$year->id,'campus_id'=>$campusId]) }}">
    <div class="card-header"><h2 class="card-title">{{ strtoupper($module) }} Statistics Signature Settings · {{ $year->academic_year }}</h2>@if(request()->boolean('modal'))<button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="Close"></button>@endif</div>
    <div class="card-body">
        @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
        <form method="GET" class="mb-4" data-signoff-campus-form><input type="hidden" name="academic_year_id" value="{{ $year->id }}"><div class="d-flex gap-2 align-items-start"><div class="premium-form-field staff-form-field has-value flex-grow-1"><label class="form-label" for="signoffCampus">Campus</label><select class="form-select" name="campus_id" id="signoffCampus">@foreach($campuses as $campus)<option value="{{ $campus->id }}" @selected($campusId==$campus->id)>{{ $campus->campus_name_en }}</option>@endforeach</select></div></div></form>
        <p class="text-secondary">These settings apply to this campus and academic year in campus statistics reports and the Excel student-list statistics sheet. Leave fields blank to print spaces for completion by hand.</p>
        <form method="POST" data-signoff-save action="{{ route('exam-language-signoff.save',$module) }}">@csrf<input type="hidden" name="academic_year_id" value="{{ $year->id }}"><input type="hidden" name="campus_id" value="{{ $campusId }}">
            <div class="row g-4">@foreach(['prepared'=>'Prepared by / រៀបចំដោយ','approved'=>'Approved by / អនុម័តដោយ'] as $role=>$label)<div class="col-md-6"><fieldset class="border rounded-3 p-3"><legend class="float-none w-auto px-2 fs-4">{{ $label }}</legend>@php($savedName=old($role.'_name',$settings[$role.'_name']??''))
                <div class="premium-form-field staff-form-field has-value mb-3"><label class="form-label" for="{{ $role }}_staff_id">Name</label>
                    <select class="form-select" id="{{ $role }}_staff_id" name="{{ $role }}_staff_id" data-signoff-staff="{{ $role }}">
                        <option value="">{{ $savedName ?: 'Select campus staff' }}</option>
                        @foreach($staff as $person)<option value="{{ $person->id }}" data-name="{{ $person->name_kh?:$person->name_en }}" data-position="{{ $person->position?->name }}" @selected(old($role.'_staff_id')==$person->id)>{{ $person->name_kh }}{{ $person->name_kh?' | ':'' }}{{ $person->name_en }}{{ $person->staff_code?' | '.$person->staff_code:'' }}</option>@endforeach
                    </select><input type="hidden" name="{{ $role }}_name" value="{{ $savedName }}" data-signoff-name="{{ $role }}">
                </div>
                @include('shared.exam-language-signoff-date',['role'=>$role])
                <div class="premium-form-field has-value mb-3"><label class="form-label" for="{{ $role }}_position">Position</label><input class="form-control" id="{{ $role }}_position" name="{{ $role }}_position" value="{{ old($role.'_position',$settings[$role.'_position']??'') }}" readonly><small class="text-secondary">Filled from the selected staff profile.</small></div>
                </fieldset></div>@endforeach</div>
            <div class="mt-4 text-end"><button class="btn btn-primary">Save Settings</button></div>
        </form>
    </div>
</div>
