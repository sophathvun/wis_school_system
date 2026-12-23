<section class="card wmi-years-card" data-wmi-certificates>
    <div class="card-header gap-3 flex-wrap"><span class="wmi-content-icon"><i class="ti ti-certificate" aria-hidden="true"></i></span><h2 class="card-title mb-0">WMI Certificates</h2><div class="ms-auto d-flex gap-2">
        @foreach(['print'=>['ti-printer','Print Certificates'],'pdf'=>['ti-file-type-pdf','PDF']] as $format=>[$icon,$label])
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
    <div class="table-responsive"><table class="table table-vcenter mb-0"><thead><tr><th>No.</th><th>Student</th><th>Grade / Campus</th><th>Award</th><th>Certificate Template</th></tr></thead><tbody>
        @forelse($certificateRows as $record)
        @php($type=\App\Support\WmiCertificates::awardType($record->award))
        <tr><td><span class="wmi-year-number">{{ $certificateRows->firstItem()+$loop->index }}</span></td><td><strong>{{ $record->student_name }}</strong><div class="text-secondary">{{ $record->student_code?:$record->reference }}</div></td><td>Grade {{ $record->grade_contest }}<div class="text-secondary">{{ $record->campus_study }}</div></td><td>@include('wmi._award-label',['awardName'=>$record->award])</td><td><span class="badge bg-{{ $type&&$certificateTemplates->has($type)?'green':'yellow' }}-lt">{{ !$type?'Award required':($certificateTemplates->has($type)?'Ready':'Template needed') }}</span></td></tr>
        @empty<tr><td colspan="5" class="text-center text-secondary py-5">No present candidates match the selected filters.</td></tr>@endforelse
    </tbody></table></div>
    @include('wmi._center-pagination',['records'=>$certificateRows,'defaultPageSize'=>'25','pageSizes'=>['all','25','50','75','100']])
</section>
