@extends('layouts.app')
@section('title','G9 National Exams — Select Exam Language')
@section('page-header','')
@section('content')
@vite(['resources/js/examLanguageSignoff.js','resources/css/pages/exam-language-signoff.css'])
@vite(['resources/css/pages/g9-national-exams.css','resources/css/pages/g9-exam-language.css','resources/js/g9ExamLanguage.js'])
<div data-exam-language>
    <section class="card mb-3">
        <div class="card-header g9-header"><h3 class="card-title"><i class="ti ti-language me-2" aria-hidden="true"></i>Select Exam Language</h3><a class="btn btn-sm btn-outline-light ms-auto" href="{{ route('help.show','g9-exam-language') }}"><i class="ti ti-book me-1" aria-hidden="true"></i>Help &amp; guides</a><button class="btn btn-sm btn-outline-light" type="button" data-language-toggle aria-controls="examLanguageFilters" aria-expanded="true" aria-label="Collapse filters"><i class="ti ti-chevron-up" aria-hidden="true"></i></button></div>
        <form method="GET" action="{{ route('g9-national-exams.exam-language') }}" id="examLanguageFilters" class="card-body exam-language-filters">
            @foreach(['academic_year_id'=>['Academic Year',$years,'academic_year'],'campus_id'=>['Campus',$campuses,'campus_name_en'],'class_id'=>['Grade 9 Class',$classes,'class_name'],'group_id'=>['Group',$groups,'group_name'],'student_id'=>['Student Name',$students,'full_name_en']] as $field=>[$label,$choices,$name])
            <div class="premium-form-field staff-form-field"><label class="form-label" for="language-{{ $field }}">{{ $label }}</label><select class="form-select" id="language-{{ $field }}" name="{{ $field }}" aria-label="{{ $label }}">
                <option value="">{{ $field==='academic_year_id'?'Select academic year':'All '.strtolower($label) }}</option>
                @foreach($choices as $choice)<option value="{{ $choice->id }}" @selected(request($field)==$choice->id)>{{ $field==='class_id'?\App\Services\G9ExamLanguageForms::classLabel($choice->class_name):($field==='student_id'?$choice->student_id.' | '.$choice->full_name_kh.' | '.$choice->full_name_en:$choice->{$name}) }}</option>@endforeach
            </select></div>
            @endforeach
            <div class="premium-form-field staff-form-field"><label class="form-label" for="language-exam-language">Exam Language</label><select class="form-select" id="language-exam-language" name="exam_language" aria-label="Exam Language"><option value="">All exam languages</option>@foreach(['english'=>'English','khmer'=>'Khmer','not_exam'=>'Not Exam','unselected'=>'Not selected'] as $value=>$label)<option value="{{ $value }}" @selected(request('exam_language')===$value)>{{ $label }}</option>@endforeach</select></div>
            <input type="hidden" id="exam-language-per-page" name="per_page" value="{{ request('per_page','25') }}">
        </form>
    </section>
    <section class="exam-language-summary mb-3" aria-label="Exam language summary">
        @foreach(['khmer'=>['Exam in Khmer','ti-language','blue'],'english'=>['Exam in English','ti-world','green'],'not_exam'=>['Not Exam','ti-user-off','orange'],'unselected'=>['Not Selected Yet','ti-hourglass','purple']] as $key=>[$title,$icon,$color])
        <article class="card exam-language-summary-card" style="--summary-color:var(--tblr-{{ $color }});--summary-tint:var(--tblr-{{ $color }}-lt)">
            <div class="card-body"><div class="exam-language-summary-heading"><h3>{{ $title }}</h3><span class="exam-language-summary-icon"><i class="ti {{ $icon }}" aria-hidden="true"></i></span></div>
                <div class="exam-language-summary-total"><span>Total:</span><strong>{{ number_format($languageSummary[$key]['total']) }}</strong></div>
                <div class="exam-language-summary-genders"><span>M: <strong>{{ number_format($languageSummary[$key]['male']) }}</strong></span><span aria-hidden="true">|</span><span>F: <strong>{{ number_format($languageSummary[$key]['female']) }}</strong></span></div>
            </div>
        </article>
        @endforeach
    </section>
    <section class="card">
        <div class="card-header g9-header flex-wrap gap-2"><div><h3 class="card-title">Grade 9 Language Selection Forms</h3><div class="small mt-1">Print, complete by hand, and sign.</div></div><span class="exam-language-count ms-auto">{{ number_format($records->total()) }} students</span>
            @if(request('academic_year_id') && $editCampuses)
            <a data-signoff-open class="btn btn-sm btn-outline-light" href="{{ route('exam-language-signoff.edit',['module'=>'g9','academic_year_id'=>request('academic_year_id'),'campus_id'=>in_array((int)request('campus_id'),$editCampuses,true)?request('campus_id'):$editCampuses[0]]) }}"><i class="ti ti-settings me-1" aria-hidden="true"></i>Statistics Signature Settings</a>
            @endif
            @if($printCampuses)
            @if(request('academic_year_id'))<a class="btn btn-sm btn-outline-light" href="{{ route('g9-national-exams.exam-language.print',[...request()->except(['page','per_page','student_id']),'blank'=>1]) }}" target="_blank" rel="noopener"><i class="ti ti-file me-1" aria-hidden="true"></i>Blank Form</a>@endif
            @if($printCount)<a class="btn btn-sm btn-light" href="{{ route('g9-national-exams.exam-language.print',request()->except(['page','per_page'])) }}" target="_blank" rel="noopener" title="Print all matching Grade 9 students across every list page"><i class="ti ti-printer me-1" aria-hidden="true"></i>Print Forms ({{ $printCount }})</a>@else<button class="btn btn-sm btn-light" disabled>Print Forms</button>@endif
            @endif
            @if(request('academic_year_id'))
            <div class="d-flex flex-wrap gap-2" aria-label="Language selection reports">
                @foreach(['print'=>['Print','ti-printer','primary'],'excel'=>['Excel','ti-file-spreadsheet','success'],'pdf'=>['PDF','ti-file-type-pdf','danger']] as $format=>[$label,$icon,$color])
                @if(\App\Support\G9NationalExamPermissions::allows(auth()->user(),'exam-language-reports-'.$format) && (in_array($format,['print','pdf'],true) || $records->total()))
                <div class="dropdown"><button class="btn btn-sm btn-light dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="ti {{ $icon }} me-1 text-{{ $color }}" aria-hidden="true"></i>{{ $label }}</button><div class="dropdown-menu dropdown-menu-end g9-report-menu">
                    <div class="g9-report-menu-heading"><span>Choose a report</span><span class="g9-report-format"><i class="ti {{ $icon }}" aria-hidden="true"></i>{{ $label }}</span></div>
                    @if($records->total())
                @if(in_array($format,['print','pdf'],true))
                @php($moeysPrintReady=request('campus_id') && in_array(request('exam_language'),['english','khmer'],true))
                @foreach(['moeys-list'=>'បញ្ជីឈ្មោះសិស្សថ្នាក់ទី៩ (MoEYS)','moeys-statistics'=>'ស្ថិតិសិស្សថ្នាក់ទី៩ (MoEYS)'] as $moeysType=>$moeysTitle)
                @if($moeysPrintReady)<a class="dropdown-item g9-report-option" href="{{ route('g9-national-exams.exam-language.report',['type'=>$moeysType,'format'=>$format,...request()->except(['page','per_page','type','format'])]) }}" @if($format==='print') target="_blank" rel="noopener" @endif>@else<div class="dropdown-item g9-report-option disabled" aria-disabled="true">@endif
                    <span class="g9-report-option-icon"><i class="ti {{ $moeysType==='moeys-list'?'ti-list-details':'ti-chart-bar' }}" aria-hidden="true"></i></span><span class="g9-report-option-text"><span class="g9-report-option-title school-profile-khmer">{{ $moeysTitle }}</span><small>{{ $moeysPrintReady?'A4 report matching the Excel template':'Select Campus and Exam Language first' }}</small></span>
                @if($moeysPrintReady)</a>@else</div>@endif
                @endforeach
                @endif
                @if($format==='excel')
                @php($moeysReady=request('campus_id') && in_array(request('exam_language'),['english','khmer'],true))
                @if($moeysReady)<a class="dropdown-item g9-report-option" href="{{ route('g9-national-exams.exam-language.report',['type'=>'moeys','format'=>'excel',...request()->except(['page','per_page','type','format'])]) }}">@else<div class="dropdown-item g9-report-option disabled" aria-disabled="true">@endif
                    <span class="g9-report-option-icon"><i class="ti ti-file-spreadsheet" aria-hidden="true"></i></span><span class="g9-report-option-text"><span class="g9-report-option-title school-profile-khmer">បញ្ជីឈ្មោះសិស្ស និងស្ថិតិ (MoEYS)</span><small>{{ $moeysReady?'Student list and statistics using the MoEYS template':'Select Campus and Exam Language first' }}</small></span>
                @if($moeysReady)</a>@else</div>@endif
                @endif
                    @foreach(\App\Services\G9ExamLanguageReports::TITLES as $type=>$title)<a class="dropdown-item g9-report-option" href="{{ route('g9-national-exams.exam-language.report',['type'=>$type,'format'=>$format,...request()->except(['page','per_page','type','format'])]) }}" @if($format==='print') target="_blank" rel="noopener" @endif><span class="g9-report-option-icon"><i class="ti {{ ['list'=>'ti-list-details','campus'=>'ti-building','all'=>'ti-buildings'][$type] }}" aria-hidden="true"></i></span><span class="g9-report-option-text"><span class="g9-report-option-title school-profile-khmer">{{ $title }}{{ $format==='excel'&&$type==='list'?' (EXCEL)':'' }}</span><small>{{ ['list'=>'Student language selections','campus'=>'Statistics by campus','all'=>'Statistics across all campuses'][$type] }}</small></span><i class="ti ti-chevron-right g9-report-option-arrow" aria-hidden="true"></i></a>@endforeach
                    @endif
                    @if(in_array($format,['print','pdf'],true))
                    <div class="dropdown-divider"></div>
                    @foreach(['khmer'=>'កិច្ចសន្យាប្រឡងភាសាខ្មែរ','english'=>'កិច្ចសន្យាប្រឡងភាសាអង់គ្លេស'] as $language=>$contractTitle)
                    <a class="dropdown-item g9-report-option" href="{{ route('g9-national-exams.exam-language.blank-contract',['language'=>$language,'format'=>$format]) }}" @if($format==='print') target="_blank" rel="noopener" @endif><span class="g9-report-option-icon"><i class="ti ti-file-text" aria-hidden="true"></i></span><span class="g9-report-option-text"><span class="g9-report-option-title school-profile-khmer">{{ $contractTitle }}</span><small>Blank form only</small></span><i class="ti ti-chevron-right g9-report-option-arrow" aria-hidden="true"></i></a>
                    @endforeach
                    @endif
                </div></div>
                @endif
                @endforeach
            </div>
            @endif
        </div>
        <div class="card-body py-3 text-secondary small">Only Grade 9 enrollments are listed. Printed forms include student details; exam-language choices and signatures remain blank. Printing does not change the student's exam language.</div>
        <div class="table-responsive"><table class="table table-vcenter card-table exam-language-table"><thead><tr><th>No.</th><th>Photo</th><th>Student</th><th>Grade</th><th>Parent Information</th><th>Address</th><th>Exam Language</th><th>Action</th></tr></thead><tbody>
            @forelse($records as $enrollment)
            @php($selection = $selections->get($enrollment->student_id))
            @php($displayPhone = \App\Support\PhoneNumber::formatCambodian($selection?->phone_number))
            @php($gender = match(mb_strtolower(trim((string)$enrollment->student->gender))) { 'male','m','ប្រុស'=>'ប្រុស', 'female','f','ស្រី'=>'ស្រី', default=>'' })
            <tr><td data-label="No."><span class="badge bg-blue-lt exam-language-row-number">{{ $records->firstItem()+$loop->index }}</span></td><td data-label="Photo"><div class="exam-language-photo-info"><span class="exam-language-student-photo">@if($enrollment->student->photo_path)<img src="{{ asset('storage/'.$enrollment->student->photo_path) }}" alt="{{ $enrollment->student->full_name_en }}" loading="lazy" width="50" height="66">@else<i class="ti ti-user" aria-hidden="true"></i><span class="visually-hidden">No student photo</span>@endif</span><small class="text-secondary">{{ $enrollment->student->student_id }}</small></div></td><td data-label="Student"><div><div class="exam-language-name-row"><span class="school-profile-khmer exam-language-name">{{ $enrollment->student->full_name_kh }}</span>@if($gender)<span class="badge bg-blue-lt school-profile-khmer exam-language-gender-badge">{{ $gender }}</span>@endif</div><div>{{ $enrollment->student->full_name_en }}</div><small class="text-secondary d-block">DOB.: <span class="school-profile-khmer exam-language-dob">{{ $enrollment->student->date_of_birth ? \App\Support\G9CandidateReport::khmerDate($enrollment->student->date_of_birth->format('Y-m-d')) : '—' }}</span></small><small class="text-secondary d-block">POB.: <span class="school-profile-khmer exam-language-dob">{{ $enrollment->student->birth_province_kh ?: $enrollment->student->birthProvince?->province_name_kh ?: '—' }}</span></small><small class="text-secondary d-block">Phone: <span class="text-nowrap">{{ $displayPhone ?: '—' }}</span></small></div></td><td data-label="Grade"><div><strong>{{ $enrollment->academicYear?->academic_year }}</strong><div class="exam-language-grade-line">{{ $enrollment->campus?->campus_name_en }} - {{ \App\Services\G9ExamLanguageForms::classLabel($enrollment->schoolClass?->class_name??'') }} - {{ \App\Services\G9ExamLanguageForms::groupLabel($enrollment)?:'—' }}</div></div></td><td data-label="Parent Information">
                <div class="school-profile-khmer exam-language-parents">
                    @foreach(['father','mother'] as $relationship)
                        @php($parent = \App\Services\ExamLanguageFamilyMembers::parent($enrollment->student,$relationship))
                        <span>{{ $relationship==='father' ? 'ឈ្មោះឪពុក៖' : 'ឈ្មោះម្តាយ៖' }}</span><div>{{ $parent?->full_name_kh ?: $parent?->full_name_en ?: '—' }}</div>
                        <span>មុខរបរ៖</span><div>{{ $parent?->occupationRecord?->occupation_name_kh ?: $parent?->occupation_kh ?: $parent?->occupationRecord?->occupation_name_en ?: $parent?->occupation_en ?: $parent?->occupation ?: '—' }}</div>
                    @endforeach
                </div>
            </td><td data-label="Address"><div class="school-profile-khmer exam-language-address">{{ \App\Services\G9ExamLanguageForms::currentAddress($enrollment->student) ?: '—' }}</div></td><td data-label="Exam Language"><div data-language-selection="{{ $enrollment->id }}"><span class="badge bg-{{ $selection?->exam_language==='not_exam'?'orange':($selection?'blue':'secondary') }}-lt">{{ ['english'=>'English','khmer'=>'Khmer','not_exam'=>'Not Exam'][$selection?->exam_language]??'Not selected' }}</span><div class="exam-language-reason small text-secondary mt-2" @if(!$selection?->reason) hidden @endif>{{ $selection?->reason }}</div></div></td><td data-label="Action"><div class="d-flex flex-wrap gap-2">@if(in_array((int)$enrollment->campus_id,$editCampuses,true))<button type="button" class="btn btn-sm btn-outline-primary" data-language-edit data-url="{{ route('g9-national-exams.exam-language.save',$enrollment) }}" data-enrollment="{{ $enrollment->id }}" data-student="{{ $enrollment->student->student_id.' | '.$enrollment->student->full_name_kh.' | '.$enrollment->student->full_name_en }}" data-language="{{ $selection?->exam_language }}" data-phone="{{ $displayPhone }}" data-reason="{{ $selection?->reason }}" data-version="{{ $selection?->version??0 }}"><i class="ti ti-edit me-1" aria-hidden="true"></i>Edit</button>@endif
            @if(in_array((int)$enrollment->campus_id,$printCampuses,true))<a class="btn btn-sm btn-outline-primary" href="{{ route('g9-national-exams.exam-language.print',['academic_year_id'=>request('academic_year_id'),'campus_id'=>$enrollment->campus_id,'student_id'=>$enrollment->student_id]) }}" target="_blank" rel="noopener"><i class="ti ti-printer me-1" aria-hidden="true"></i>Print Form</a>@else<span class="text-secondary">—</span>@endif</div></td></tr>
            @empty<tr><td colspan="8" class="text-center text-secondary py-5">No Grade 9 students match these filters.</td></tr>@endforelse
        </tbody></table></div>
        <div class="card-footer">
            <div id="exam-language-pagination"></div>
            @php($paginationData = ['current_page'=>$records->currentPage(),'last_page'=>$records->lastPage(),'from'=>$records->firstItem(),'to'=>$records->lastItem(),'total'=>$records->total()])
            <script type="application/json" data-language-pagination>@json($paginationData)</script>
            <noscript>{{ $records->onEachSide(1)->links() }}</noscript>
        </div>
    </section>
    <div class="modal modal-blur fade" id="examLanguageModal" tabindex="-1" aria-hidden="true" aria-labelledby="examLanguageModalTitle">
        <div class="modal-dialog modal-dialog-centered"><form class="modal-content" data-language-edit-form>
            <div class="modal-header g9-header"><div><h3 class="modal-title" id="examLanguageModalTitle">Edit Exam Language</h3><div class="small mt-2" data-language-student></div></div><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="alert alert-danger" role="alert" data-language-edit-error hidden></div>
                <div class="premium-form-field staff-form-field"><label class="form-label" for="editExamLanguage">Exam Language</label><select class="form-select" id="editExamLanguage" name="exam_language" required><option value="">Select exam language</option><option value="english">English</option><option value="khmer">Khmer</option><option value="not_exam">Not Exam</option></select></div>
                <div class="premium-form-field has-value mt-3"><label class="form-label" for="editExamLanguagePhone">Phone Number</label><input class="form-control" type="tel" inputmode="tel" id="editExamLanguagePhone" name="phone_number" maxlength="30" placeholder="011 989 898 or 097 898 8987" pattern="0[1-9][0-9] [0-9]{3} [0-9]{3,4}" title="Use 011 989 898 or 097 898 8987"><div class="form-hint">Used for the Excel student list.</div></div>
                <div class="mt-3" data-language-reason-field hidden><label class="form-label" for="editExamLanguageReason">Reason <span class="text-danger">*</span></label><textarea class="form-control" id="editExamLanguageReason" name="reason" rows="4" maxlength="2000" placeholder="Enter why the student will not take the examination"></textarea></div>
                <div class="form-hint mt-3">This choice is recorded for the selected academic year. Candidate records are managed separately.</div>
            </div>
            <div class="modal-footer"><button class="btn" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit" data-language-save><i class="ti ti-device-floppy me-1" aria-hidden="true"></i>Save Changes</button></div>
        </form></div>
    </div>
</div>
@endsection
