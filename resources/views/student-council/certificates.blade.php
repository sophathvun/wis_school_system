@vite(['resources/css/g9Certificate.css','resources/css/pages/student-council-certificates.css','resources/js/studentCouncilCertificates.js'])
@php($layout=$certificatePayload['layout'])
<section class="council-card mb-3">
    <header class="council-card-header"><h2><i class="ti ti-certificate me-2" aria-hidden="true"></i>Student Council Certificates</h2></header>
    <form method="get" class="council-filter-grid" data-council-filters><input type="hidden" name="tab" value="certificates">
        <div class="staff-form-field"><label class="form-label" for="council-year">Academic Year</label><select id="council-year" name="academic_year_id" class="form-select" data-council-select><option value="">Select academic year</option>@foreach($years as $year)<option value="{{ $year->id }}" @selected(request('academic_year_id')==$year->id)>{{ $year->academic_year }}</option>@endforeach</select></div>
        <div class="staff-form-field"><label class="form-label" for="council-campus">Campus</label><select id="council-campus" name="campus_id" class="form-select" data-council-select><option value="">All permitted campuses</option>@foreach($campuses as $campus)<option value="{{ $campus->id }}" @selected(request('campus_id')==$campus->id)>{{ $campus->campus_name_en }}</option>@endforeach</select></div>
        <div class="staff-form-field"><label class="form-label" for="council-position">Leadership Position</label><select id="council-position" name="leadership_position" class="form-select" data-council-select><option value="">All positions</option>@foreach($positions as $position)<option @selected(request('leadership_position')===$position)>{{ $position }}</option>@endforeach</select></div>
        <div class="staff-form-field"><label class="form-label" for="council-student">Student Name</label><select id="council-student" name="student_id" class="form-select" data-council-select><option value="">All students</option>@foreach($students as $student)<option value="{{ $student->id }}" @selected(request('student_id')==$student->id)>{{ $student->student_id }} | {{ $student->full_name_kh }} | {{ $student->full_name_en }}</option>@endforeach</select></div>
    </form>
</section>
@if(request('academic_year_id'))
@if($certificatePayload['canManage'])
<form method="post" action="{{ route('student-council.certificates.settings') }}" class="council-card mb-3" data-council-certificate-settings>@csrf
    @foreach(['academic_year_id','campus_id','leadership_position','student_id'] as $key)<input type="hidden" name="{{ $key }}" value="{{ request($key) }}">@endforeach
    <input type="hidden" name="settings_version" value="{{ $certificatePayload['settings']?->version??0 }}">
    <header class="council-card-header"><h3>Certificate Settings</h3></header>
    <div class="council-form-grid council-certificate-settings-grid">
        @include('student-council.service-date',['id'=>'council-given-date','name'=>'given_date','label'=>'Given Date'])
        <div class="council-field"><label class="form-label" for="council-prefix">Certificate Prefix</label><input class="form-control" id="council-prefix" name="number_prefix" value="{{ old('number_prefix',$certificatePayload['prefix']) }}" maxlength="20" pattern="[A-Za-z0-9-]+" required></div>
        <div class="council-field council-certificate-location"><label class="form-label" for="council-location">Given Location</label><input class="form-control" id="council-location" name="given_location" value="{{ old('given_location',$certificatePayload['settings']?->given_location??'the Institute of Technology of Cambodia, Phnom Penh, Cambodia') }}" maxlength="250" required></div>
        <div class="council-certificate-setting-actions"><button class="btn btn-outline-primary" name="action" value="save">Save Settings</button><button class="btn btn-primary" name="action" value="assign">Assign Certificate Numbers</button></div>
    </div><p class="g9-certificate-note px-3">New numbering starts at 001 and follows Position Order, Campus, then Grade/Class across this academic year's permitted campuses. List filters do not change assignment order. Existing certificate numbers are kept.</p><span hidden data-council-initial-given-date="{{ old('given_date',$certificatePayload['settings']?->given_date?->toDateString()??'') }}"></span>
</form>
@endif
<section class="council-card">
    <header class="council-card-header"><h3>Certificate Preview</h3><div class="council-list-toolbar">
    @foreach(['print'=>['Print','ti-printer',$printCampuses],'pdf'=>['PDF','ti-file-type-pdf',$exportCampuses]] as $format=>[$label,$icon,$allowed])@if($allowed)<a class="btn council-header-button report-{{ $format==='print'?'print':'pdf' }}-link" href="{{ route('student-council.certificates.report',request()->only('academic_year_id','campus_id','leadership_position','student_id','certificate_member_id','include_frame')+['format'=>$format]) }}" @if($format==='print')target="_blank" rel="noopener"@endif data-council-certificate-report><i class="ti {{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}</a>@endif @endforeach
    </div></header>
    <div class="p-3"><label class="form-check mb-3"><input type="checkbox" class="form-check-input" data-council-certificate-frame @checked(request()->boolean('include_frame'))><span class="form-check-label">Include frame in Print / PDF (leave off for preprinted paper)</span></label>
    @if($certificatePayload['preview'])
        @include('student-council.certificate-editor')
        <div class="g9-screen-preview council-certificate-preview" data-g9-certificate-preview>@include('student-council.certificate-page',['certificateValues'=>$certificatePayload['values'],'showFrame'=>true])</div>
        <p class="g9-certificate-note mt-2">The preview always shows the Scholarship portrait frame. Print/PDF uses the saved template and assigned number.</p>
    @else<div class="text-secondary py-4 text-center">No council members match the selected filters.</div>@endif
    </div>
    <div class="table-responsive"><table class="table council-position-table"><thead><tr><th>No.</th><th>Certificate Number</th><th>Student</th><th>Leadership Position</th><th>Preview</th></tr></thead><tbody>
    @foreach($members as $member)<tr><td>{{ $members->firstItem()+$loop->index }}</td><td>{{ $member->certificate?->certificate_number?:'Not assigned' }}</td><td><span lang="km">{{ $member->enrollment?->student?->full_name_kh }}</span><br>{{ $member->enrollment?->student?->full_name_en }}</td><td>{{ $member->leadership_position }}</td><td><a class="btn btn-sm btn-outline-primary" href="{{ route('student-council.index',request()->only('academic_year_id','campus_id','leadership_position','student_id','include_frame')+['tab'=>'certificates','certificate_member_id'=>$member->id]) }}">Preview</a></td></tr>@endforeach
    </tbody></table></div><div class="p-3">{{ $members->links() }}</div>
</section>
@else<div class="council-empty"><h3>Select an Academic Year</h3><p>Load council members to set certificate dates, assign numbers, and preview certificates.</p></div>@endif
