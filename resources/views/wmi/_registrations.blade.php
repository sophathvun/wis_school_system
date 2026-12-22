<div data-wmi-registrations data-save-url="{{ route('wmi-management.registrations.store',[],false) }}" data-search-url="{{ route('wmi-management.registrations.enrollments',[],false) }}" data-import-url="{{ route('wmi-management.registrations.import-ids',[],false) }}" data-allocate-url="{{ route('wmi-management.registrations.allocate',[],false) }}">
    @include($tab==='candidates'?'wmi._candidate-filters':'wmi._registration-filters')
    @if($tab==='candidates')
        @include('wmi._candidate-summary')
    @else
    <div class="wmi-registration-summary wmi-prereg-summary mb-3" aria-label="Registration summary for selected filters">
        @foreach([['Registration','ti-users','blue','total','male','female'],['Online Registration','ti-world','teal','online_total','online_male','online_female']] as [$label,$icon,$tone,$total,$male,$female])
            <article class="card wmi-prereg-metric wmi-prereg-metric-{{ $tone }}"><div class="card-body">
                <div class="wmi-prereg-metric-heading"><h3>{{ $label }}</h3><span class="wmi-prereg-metric-icon"><i class="ti {{ $icon }}" aria-hidden="true"></i></span></div>
                <div class="wmi-prereg-metric-total"><span>Total</span><strong>{{ number_format($registrationSummary->$total ?? 0) }}</strong></div>
                <div class="wmi-prereg-metric-genders"><span><abbr title="Male">M:</abbr> <strong>{{ number_format($registrationSummary->$male ?? 0) }}</strong></span><span aria-hidden="true">|</span><span><abbr title="Female">F:</abbr> <strong>{{ number_format($registrationSummary->$female ?? 0) }}</strong></span></div>
            </div></article>
        @endforeach
        @php
            $schoolTotal=$registrationSchoolMetrics['total'];
            $schoolPercent=fn($count)=>$schoolTotal?round($count/$schoolTotal*100,1):0;
        @endphp
        <article class="card wmi-prereg-metric wmi-prereg-metric-violet"><div class="card-body">
            <div class="wmi-prereg-metric-heading"><h3>Schools</h3><span class="wmi-prereg-metric-icon"><i class="ti ti-school" aria-hidden="true"></i></span></div>
            <div class="wmi-prereg-metric-total"><span>Total</span><strong>{{ number_format($schoolTotal) }}</strong></div>
            <div class="wmi-prereg-school-split">@foreach(['private'=>'Private','public'=>'Public'] as $key=>$label)<div><span>{{ $label }}</span><strong>{{ number_format($registrationSchoolMetrics[$key]) }} <small>({{ $schoolPercent($registrationSchoolMetrics[$key]) }}%)</small></strong></div>@endforeach</div>
        </div></article>
    </div>
    @endif
    <section class="card wmi-years-card wmi-registration-list {{ $tab==='pre-registration'?'wmi-preregistration-list':'wmi-candidate-list' }}">
        <div class="card-header gap-3 flex-wrap"><span class="wmi-content-icon"><i class="ti ti-user-plus" aria-hidden="true"></i></span><div><div class="page-pretitle">Preliminary Round</div><h2 class="card-title mb-0">{{ $tab==='candidates'?'List of Candidates':'Pre Registration' }}</h2></div>
            @if($tab==='candidates')
                @include('wmi._candidate-export-menu')
            @else
                @include('wmi._registration-export-menu')
            @endif
        </div>
        @if($registrationYears->isEmpty()||$registrationCenters->isEmpty())<div class="card-body border-bottom"><div class="alert alert-info mb-0">Create a WMI Year and assign an exam center in Settings to start registration.</div></div>@endif
        @if($tab==='candidates' && !request()->filled('wmi_year_id'))
            <div class="card-body text-center py-5"><span class="wmi-empty-icon"><i class="ti ti-calendar" aria-hidden="true"></i></span><h3>Select WMI Year</h3><p class="text-secondary mb-0">Select a WMI Year in the filters above to display its candidate list.</p></div>
        @else
        <div class="table-responsive wmi-registration-table-wrap"><table class="table table-vcenter mb-0 wmi-registration-table"><thead><tr><th class="wmi-list-number">No.</th><th>Student Name</th><th>Contact Info</th><th>Study Information</th><th>Registration</th><th class="wmi-list-action">Action</th></tr></thead><tbody>
            @forelse($registrations as $record)
                @php($payload=array_merge($record->only(['id','wmi_year_id','wmi_exam_center_id','student_source','enrollment_id','student_code','student_name','student_name_kh','gender','current_grade','grade_contest','campus_study','registrar_campus_id','wmi_school_id','phone_number','telegram_number','email_address','room_no','seat_no','remark']),['date_of_birth'=>$record->date_of_birth?->format('Y-m-d'),'registration_channel'=>$record->registrar_campus_id?'campus':'online']))
                @php($payload['reference_documents']=$record->referenceDocumentLinks())
                <tr>
                    <td data-label="No."><span class="wmi-year-number">{{ $registrations->firstItem()+$loop->index }}</span></td>
                    <td data-label="Student Name">
                        <strong class="wmi-list-student-name">{{ $record->student_name }}</strong>
                        <div class="wmi-list-line"><span class="wmi-list-label">DOB.:</span> {{ $record->date_of_birth?->format('d-M-Y')?:'?' }}</div>
                        <div class="wmi-list-line"><span class="wmi-list-label">Gender:</span> {{ $record->gender==='M'?'Male':($record->gender==='F'?'Female':'?') }}</div>
                        <div class="wmi-list-line"><span class="wmi-list-label">Student ID:</span> {{ $record->student_code?:'?' }}</div>
                    </td>
                    <td data-label="Contact Info">
                        <div class="wmi-list-contact"><i class="ti ti-phone" aria-hidden="true"></i><span class="visually-hidden">Phone Number: </span>@if($record->phone_number)<a href="tel:{{ $record->phone_number }}">{{ $record->phone_number }}</a>@else<span>?</span>@endif</div>
                        <div class="wmi-list-contact"><i class="ti ti-brand-telegram" aria-hidden="true"></i><span class="visually-hidden">Telegram: </span><span>{{ $record->telegram_number?:'?' }}</span></div>
                        <div class="wmi-list-contact wmi-list-email"><i class="ti ti-mail" aria-hidden="true"></i><span class="visually-hidden">Email: </span>@if($record->email_address)<a href="mailto:{{ $record->email_address }}">{{ $record->email_address }}</a>@else<span>?</span>@endif</div>
                    </td>
                    <td data-label="Study Information">
                        <strong>{{ $record->student_source==='western'?'WESTERN INTERNATIONAL SCHOOL':$record->school?->name_en }}</strong>
                        <div class="wmi-list-line"><span class="wmi-list-label">School Type:</span> {{ $record->school?->school_type??'Private' }}</div>
                        @foreach($payload['reference_documents'] as $document)<div class="wmi-list-line"><a href="{{ $document['url'] }}" target="_blank" rel="noopener"><i class="ti ti-paperclip" aria-hidden="true"></i> {{ $document['name'] }}</a></div>@endforeach
                        <div class="wmi-list-inline"><span><span class="wmi-list-label">Campus:</span> {{ $record->campus_study }}</span><span><span class="wmi-list-label">Grade:</span> {{ $record->current_grade }}</span></div>
                    </td>
                    <td data-label="Registration">
                        @if($tab==='pre-registration')
                        <div class="wmi-list-line"><span class="wmi-list-label">Exam At:</span> {{ $record->center->location }}</div>
                        @else
                        <div class="wmi-list-line"><span class="wmi-list-label">Exam Center:</span> {{ $record->center->name }}</div>
                        @endif
                        <div class="wmi-list-line wmi-list-registration-pair"><span><span class="wmi-list-label">Grade Contest:</span> <span class="badge bg-blue-lt">{{ $record->grade_contest==='K'?'Kindergarten':$record->grade_contest }}</span></span>@if($tab==='pre-registration')<span><span class="wmi-list-label">Campus Reg.:</span> <span class="badge bg-purple-lt">{{ $record->campus_registered }}</span></span>@endif</div>
                        @if($tab==='candidates')
                        <div class="wmi-list-line wmi-list-registration-pair"><span><span class="wmi-list-label">Room:</span> <span class="badge bg-blue-lt">{{ $record->room_no ?? '—' }}</span></span><span aria-hidden="true">|</span><span><span class="wmi-list-label">Seat:</span> <span class="badge bg-purple-lt">{{ $record->seat_no ?? '—' }}</span></span></div>
                        @else
                        <div class="wmi-list-line"><span class="wmi-list-label">Registered by:</span> {{ $record->registered_by_label }}</div>
                        <div class="wmi-list-line"><span class="wmi-list-label">Registered Date:</span> {{ $record->created_at?->format('d-M-Y')?:'?' }}</div>
                        @endif
                    </td>
                    <td data-label="Action"><div class="wmi-list-actions">
                        <button type="button" class="btn btn-sm btn-outline-primary" @disabled(!\App\Support\WmiPermissions::current('preliminary-round.pre-registration.update')) data-wmi-registration-edit data-registration='@json($payload)' aria-label="Edit {{ $record->student_name }}"><i class="ti ti-edit me-1" aria-hidden="true"></i>Edit</button>
                        <button type="button" class="btn btn-sm btn-outline-danger" @disabled(!\App\Support\WmiPermissions::current('preliminary-round.pre-registration.delete')) data-wmi-registration-delete data-id="{{ $record->id }}" data-name="{{ $record->student_name }}" aria-label="Delete {{ $record->student_name }}"><i class="ti ti-trash me-1" aria-hidden="true"></i>Delete</button>
                    </div></td>
                </tr>
            @empty<tr class="wmi-registration-empty"><td colspan="6" class="text-center py-5"><span class="wmi-empty-icon"><i class="ti ti-users" aria-hidden="true"></i></span><h3>No candidates found</h3><p class="text-secondary mb-0">Register a Western student or a student from another school.</p></td></tr>@endforelse
        </tbody></table></div>
        <div class="card-footer">@include('wmi._center-pagination',['records'=>$registrations])</div>
        @endif
    </section>
</div>
