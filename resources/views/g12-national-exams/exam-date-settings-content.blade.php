<div data-signoff-settings data-g12-exam-date-settings data-load-url="{{ route('g12-national-exams.exam-date-settings') }}">
    <div class="{{ $modal?'modal-header g9-header':'card-header' }}">
        <h2 class="{{ $modal?'modal-title':'card-title' }}" id="g12ExamDateSettingsTitle">G12 Exam Date Settings</h2>
        @if($modal)
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        @else
        <a class="btn btn-outline-secondary ms-auto" href="{{ route('g12-national-exams.exam-language',['academic_year_id'=>$year->id]) }}">Back</a>
        @endif
    </div>
    <div class="{{ $modal?'modal-body':'card-body' }}">
        @if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif
        <div class="alert alert-danger @if(!isset($errors) || !$errors->any()) d-none @endif" role="alert" data-exam-date-error>@if(isset($errors) && $errors->any()){{ $errors->first() }}@endif</div>
        <form method="GET" action="{{ route('g12-national-exams.exam-date-settings') }}" data-exam-date-year-form>
            <div class="premium-form-field staff-form-field mb-4"><label class="form-label" for="exam-date-year">Academic Year</label><select class="form-select" id="exam-date-year" name="academic_year_id">@foreach($years as $choice)<option value="{{ $choice->id }}" @selected($year->id===$choice->id) data-en="{{ $choice->academic_year }}">{{ $choice->academic_year }}</option>@endforeach</select></div>
        </form>
        <p class="text-secondary">Set the Grade 12 National Exam session date for <span data-exam-date-year-label>{{ $year->academic_year }}</span>. This date applies to every campus and appears in the G9 certificate verification report heading for Print, Excel and PDF.</p>
        <form method="POST" action="{{ route('g12-national-exams.exam-date-settings.save') }}" data-exam-date-save>
            @csrf<input type="hidden" name="academic_year_id" value="{{ $year->id }}"><input type="hidden" name="version" value="{{ $setting->version??0 }}">
            @include('shared.exam-language-signoff-date',['role'=>'exam','settings'=>['exam_date'=>$setting->exam_date??'']])
            <p class="form-hint">Leave the date blank if it has not been confirmed. Reports will show a blank date placeholder.</p>
            <div class="d-flex justify-content-end gap-2 mt-4">
                @if($modal)<button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>@endif
                <button type="submit" class="btn btn-primary">Save Exam Date</button>
            </div>
        </form>
    </div>
</div>
