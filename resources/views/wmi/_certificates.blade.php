<section class="card wmi-years-card wmi-registration-list" data-wmi-certificates>
    <div class="card-header gap-3 flex-wrap"><span class="wmi-content-icon"><i class="ti ti-certificate" aria-hidden="true"></i></span><h2 class="card-title mb-0">WMI Certificates</h2><div class="ms-auto d-flex gap-2">
        @foreach(['print'=>['ti-printer','Print'],'pdf'=>['ti-file-type-pdf','PDF']] as $format=>[$icon,$label])
        @if(\App\Support\WmiPermissions::current('preliminary-round.certificates.'.$format))<a class="btn wmi-candidate-export-button" data-wmi-certificate-export="{{ $format }}" href="{{ route('wmi-management.certificates.export',['format'=>$format,...request()->only(['wmi_year_id','award_type','grade_contest','campus_study','q'])]) }}"><i class="ti {{ $icon }} me-2" aria-hidden="true"></i>{{ $label }}</a>@endif
        @endforeach
    </div></div>
    <div class="card-body">
        <p class="text-secondary">Print certificates for present candidates using the template saved for their WMI year and award. Absent candidates are excluded. Assign an award in Scoring before printing.</p>
        <form method="get" class="row g-3 mb-4" data-certificate-filters><input type="hidden" name="tab" value="certificates">
            <div class="col-md-3"><label class="form-label" for="certificate-filter-year">WMI Year</label><select class="form-select" name="wmi_year_id" id="certificate-filter-year" data-certificate-filter="WMI Year">@foreach($certificateYears as $year)<option value="{{ $year->id }}" @selected($certificateYear?->id===$year->id)>WMI {{ $year->year }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label" for="certificate-filter-award">Award</label><select class="form-select" name="award_type" id="certificate-filter-award" data-certificate-filter="Award"><option value="">All Awards</option>@foreach(\App\Models\WmiCertificateTemplate::TYPES as $type=>$label)<option value="{{ $type }}" @selected(request('award_type')===$type)>{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label" for="certificate-filter-grade">Grade Contest</label><select class="form-select" name="grade_contest" id="certificate-filter-grade" data-certificate-filter="Grade Contest"><option value="">All Grades</option>@foreach(\App\Http\Controllers\WmiRegistrationController::GRADES as $grade)<option value="{{ $grade }}" @selected(request('grade_contest')===$grade)>Grade {{ $grade }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label" for="certificate-filter-campus">Campus Study</label><select class="form-select" name="campus_study" id="certificate-filter-campus" data-certificate-filter="Campus Study"><option value="">All Campuses</option>@foreach($certificateCampuses as $campus)<option value="{{ $campus }}" @selected(request('campus_study')===$campus)>{{ $campus }}</option>@endforeach</select></div>
            <div class="col-md-9"><label class="form-label" for="certificate-search">Student ID, Name, or Reference</label><input class="form-control" name="q" id="certificate-search" value="{{ request('q') }}"></div><div class="col-md-3 d-flex align-items-end"><button class="btn btn-primary w-100">Apply Filters</button></div>
        </form>
    </div>
    <div class="table-responsive"><table class="table table-vcenter mb-0"><thead><tr><th>No.</th><th>Student</th><th>Grade Contest</th><th>Award</th><th>Certificate</th></tr></thead><tbody>
        @forelse($certificateRows as $record)
        @php($type=\App\Support\WmiCertificates::awardType($record->award))
        <tr><td><span class="wmi-year-number">{{ $certificateRows->firstItem()+$loop->index }}</span></td><td>
            @if($record->student_source==='western'&&$record->student_code)
            <div class="text-secondary small mb-1">ID: {{ $record->student_code }}</div>
            @endif
            <strong>{{ $record->student_name }}</strong>
            <div class="mt-1"><span class="text-secondary">Gender:</span> <span class="badge bg-{{ strtoupper($record->gender)==='F'?'pink':'blue' }}-lt">{{ strtoupper($record->gender)==='M'?'Male':(strtoupper($record->gender)==='F'?'Female':($record->gender?:'—')) }}</span></div>
            <div class="mt-1 text-break">{{ $record->student_source==='western'?'WESTERN INTERNATIONAL SCHOOL':($record->school?->name_en?:'—') }}</div>
            <div class="d-flex flex-wrap gap-1 mt-1"><span><span class="text-secondary">Campus:</span> {{ $record->campus_study?:'—' }}</span><span aria-hidden="true">|</span><span><span class="text-secondary">Grade:</span> {{ $record->current_grade?:'—' }}</span></div>
        </td><td>
            <div class="text-break"><span class="text-secondary">Exam Center:</span> {{ $record->center?->name?:'—' }}</div>
            <div class="mt-1"><span class="text-secondary">Grade Contested:</span> {{ $record->grade_contest?:'—' }}</div>
            <div class="d-flex flex-wrap align-items-center gap-1 mt-1"><span class="text-nowrap"><span class="text-secondary">Room:</span> <span class="badge bg-blue-lt">{{ $record->room_no??'—' }}</span></span><span aria-hidden="true">|</span><span class="text-nowrap"><span class="text-secondary">Seat:</span> <span class="badge bg-blue-lt">{{ $record->seat_no??'—' }}</span></span></div>
        </td><td>@include('wmi._award-label',['awardName'=>$record->award])</td><td>
            @if($type&&$certificateTemplates->has($type))
            <button type="button" class="wmi-certificate-thumbnail" data-certificate-preview="{{ route('wmi-management.certificates.candidate',[$record,'preview']) }}" data-certificate-name="{{ $record->student_name }}" data-certificate-filename="WMI-{{ $certificateYear->year }}-{{ $record->id }}-{{ $type }}" data-certificate-print="{{ route('wmi-management.certificates.candidate',[$record,'print']) }}" data-certificate-download="{{ route('wmi-management.certificates.candidate',[$record,'pdf']) }}" aria-label="Open certificate for {{ $record->student_name }}" title="Click to open certificate">
                <img alt="Certificate for {{ $record->student_name }}" hidden><span data-thumbnail-status><i class="ti ti-certificate" aria-hidden="true"></i></span><span class="wmi-certificate-thumbnail-caption"><i class="ti ti-zoom-in" aria-hidden="true"></i> View certificate</span>
            </button>
            @else
            <span class="badge bg-yellow-lt">{{ !$type?'Award required':'Template needed' }}</span>
            @endif
        </td></tr>
        @empty<tr><td colspan="5" class="text-center text-secondary py-5">No present candidates match the selected filters.</td></tr>@endforelse
    </tbody></table></div>
    @include('wmi._center-pagination',['records'=>$certificateRows,'defaultPageSize'=>'25','pageSizes'=>['all','25','50','75','100']])
</section>
<div class="modal fade wmi-certificate-viewer" id="wmiCertificateViewer" tabindex="-1" aria-labelledby="wmiCertificateViewerTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><div><h3 class="modal-title" id="wmiCertificateViewerTitle">Certificate</h3><div class="text-secondary small" data-certificate-student></div></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body"><p class="text-center text-secondary" role="status" data-certificate-status>Loading certificate…</p><img class="wmi-certificate-preview-image" data-certificate-image alt="Certificate preview" hidden></div>
        <div class="modal-footer">
            @if(\App\Support\WmiPermissions::current('preliminary-round.certificates.print'))
            <button type="button" class="btn btn-primary" data-certificate-popup-print disabled><i class="ti ti-printer me-2" aria-hidden="true"></i>Print</button>
            @endif
            @if(\App\Support\WmiPermissions::current('preliminary-round.certificates.pdf'))
            <button type="button" class="btn btn-outline-primary" data-certificate-popup-jpg disabled><i class="ti ti-download me-2" aria-hidden="true"></i>Download JPG (300 DPI)</button>
            @endif
            <button type="button" class="btn" data-bs-dismiss="modal">Close</button>
        </div>
    </div></div>
</div>
