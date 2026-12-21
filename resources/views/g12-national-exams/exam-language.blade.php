@extends('layouts.app')
@section('title','G12 National Exams — Select Exam Language')
@section('page-header','')
@section('content')
@vite(['resources/js/examLanguageSignoff.js','resources/js/g12ExamDateSettings.js','resources/css/pages/exam-language-signoff.css'])
@vite(['resources/css/pages/g9-national-exams.css','resources/css/pages/g9-exam-language.css','resources/js/g12ExamLanguage.js'])
<div data-exam-language data-g12-exam-language>
    <section class="card mb-3">
        <div class="card-header g9-header"><h3 class="card-title"><i class="ti ti-language me-2" aria-hidden="true"></i>Select Exam Language</h3><a class="btn btn-sm btn-outline-light ms-auto" href="{{ route('help.show','g12-exam-language') }}"><i class="ti ti-book me-1" aria-hidden="true"></i>Help &amp; guides</a><button class="btn btn-sm btn-outline-light" type="button" data-language-toggle aria-controls="examLanguageFilters" aria-expanded="true" aria-label="Collapse filters"><i class="ti ti-chevron-up" aria-hidden="true"></i></button></div>
        <form method="GET" action="{{ route('g12-national-exams.exam-language') }}" id="examLanguageFilters" class="card-body exam-language-filters">
            @foreach(['academic_year_id'=>['Academic Year',$years,'academic_year'],'campus_id'=>['Campus',$campuses,'campus_name_en'],'class_id'=>['Grade 12 Class',$classes,'class_name'],'group_id'=>['Group',$groups,'group_name'],'student_id'=>['Student Name',$students,'full_name_en']] as $field=>[$label,$choices,$name])
            <div class="premium-form-field staff-form-field"><label class="form-label" for="language-{{ $field }}">{{ $label }}</label><select class="form-select" id="language-{{ $field }}" name="{{ $field }}" aria-label="{{ $label }}">
                <option value="">{{ $field==='academic_year_id'?'Select academic year':'All '.strtolower($label) }}</option>
                @foreach($choices as $choice)<option value="{{ $choice->id }}" @selected(request($field)==$choice->id)>{{ $field==='class_id'?\App\Services\G12ExamLanguageChoices::classLabel($choice->class_name):($field==='student_id'?$choice->student_id.' | '.$choice->full_name_kh.' | '.$choice->full_name_en:$choice->{$name}) }}</option>@endforeach
            </select></div>
            @endforeach
            <div class="premium-form-field staff-form-field"><label class="form-label" for="language-exam-language">Exam Language</label><select class="form-select" id="language-exam-language" name="exam_language" aria-label="Exam Language"><option value="">All exam languages</option>@foreach(['english'=>'English','khmer'=>'Khmer','not_exam'=>'Not Exam','unselected'=>'Not selected'] as $value=>$label)<option value="{{ $value }}" @selected(request('exam_language')===$value)>{{ $label }}</option>@endforeach</select></div>
            <div class="premium-form-field staff-form-field"><label class="form-label" for="language-exam-stream">Exam Stream</label><select class="form-select" id="language-exam-stream" name="exam_stream" aria-label="Exam Stream"><option value="">All exam streams</option><option value="science" @selected(request('exam_stream')==='science')>Science</option><option value="social_science" @selected(request('exam_stream')==='social_science')>Social Science</option></select></div>
            <input type="hidden" id="exam-language-per-page" name="per_page" value="{{ request('per_page','25') }}">
        </form>
    </section>
    <section class="exam-language-summary mb-3" aria-label="Exam language summary">
        @foreach(['khmer'=>['Exam in Khmer','ti-language','blue'],'english'=>['Exam in English','ti-world','green'],'not_exam'=>['Not Exam','ti-user-off','orange'],'unselected'=>['Not Selected Yet','ti-hourglass','purple'],'repeaters'=>['សិស្សត្រួតថ្នាក់ជាតិទី១២','ti-school','red']] as $key=>[$title,$icon,$color])
        <article class="card exam-language-summary-card" style="--summary-color:var(--tblr-{{ $color }});--summary-tint:var(--tblr-{{ $color }}-lt)">
            <div class="card-body"><div class="exam-language-summary-heading"><h3>{{ $title }}</h3><span class="exam-language-summary-icon"><i class="ti {{ $icon }}" aria-hidden="true"></i></span></div>
                @if(in_array($key,['khmer','english'],true))
                <div class="exam-language-summary-streams">
                    @foreach(['science'=>'Science','social_science'=>'Social Science'] as $stream=>$label)
                    <div><span>{{ $label }}:</span><strong>{{ number_format($languageSummary[$key][$stream]) }}</strong><small>({{ number_format($languageSummary[$key]['total'] ? $languageSummary[$key][$stream]*100/$languageSummary[$key]['total'] : 0,1) }}%)</small></div>
                    @endforeach
                    <div class="exam-language-summary-stream-total"><span>Total:</span><strong>{{ number_format($languageSummary[$key]['total']) }}</strong></div>
                </div>
                @else
                <div class="exam-language-summary-total"><span>Total:</span><strong>{{ number_format($languageSummary[$key]['total']) }}</strong></div>
                <div class="exam-language-summary-genders"><span>M: <strong>{{ number_format($languageSummary[$key]['male']) }}</strong></span><span aria-hidden="true">|</span><span>F: <strong>{{ number_format($languageSummary[$key]['female']) }}</strong></span></div>
                @endif
            </div>
        </article>
        @endforeach
    </section>
    <section class="card">
        <div class="card-header g9-header flex-wrap gap-2"><div><h3 class="card-title">Grade 12 Exam Language Choices</h3><div class="small mt-1">Record exam stream and examination language choices.</div></div><span class="exam-language-count ms-auto">{{ number_format($records->total()) }} students</span>
            @if(request('academic_year_id') && ($editCampuses || \App\Support\G12NationalExamPermissions::allows(auth()->user(),'exam-date-settings')))
            <div class="d-flex flex-column gap-2 border border-light border-opacity-25 rounded-3 p-2" role="group" aria-label="Exam report settings">
            @if($editCampuses)
            <a data-signoff-open class="btn btn-sm btn-outline-light" href="{{ route('exam-language-signoff.edit',['module'=>'g12','academic_year_id'=>request('academic_year_id'),'campus_id'=>in_array((int)request('campus_id'),$editCampuses,true)?request('campus_id'):$editCampuses[0]]) }}"><i class="ti ti-settings me-1" aria-hidden="true"></i>Statistics Signature Settings</a>
            @endif
            @if(request('academic_year_id') && \App\Support\G12NationalExamPermissions::allows(auth()->user(),'exam-date-settings'))
            <a data-exam-date-open class="btn btn-sm btn-outline-light" href="{{ route('g12-national-exams.exam-date-settings',['academic_year_id'=>request('academic_year_id')]) }}"><i class="ti ti-calendar me-1" aria-hidden="true"></i>Exam Date Settings</a>
            @endif
            </div>
            @endif
            @if(request('academic_year_id'))
            <div class="exam-language-export-actions gap-2 border border-light border-opacity-25 rounded-3 p-2" role="group" aria-label="Report exports">
            @foreach(['print'=>['Print','ti-printer','primary'],'excel'=>['Excel','ti-file-spreadsheet','success'],'pdf'=>['PDF','ti-file-type-pdf','danger']] as $format=>[$label,$icon,$color])
            @if(\App\Support\G12NationalExamPermissions::allows(auth()->user(),'exam-language-reports-'.$format) && (in_array($format,['print','pdf'],true) || $records->total()))
            <div class="dropdown" data-export-format="{{ $format }}"><button class="btn btn-sm exam-language-header-action dropdown-toggle w-100" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="ti {{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}</button><div class="dropdown-menu dropdown-menu-end g9-report-menu"><div class="g9-report-menu-heading">Choose a report</div>
                @if($records->total())
                @if(in_array($format,['print','excel'],true))
                @php($repeaterMoeysReady=request('campus_id') && in_array(request('exam_language'),['english','khmer'],true) && ($hasRepeaterReportRows??false))
                @if($repeaterMoeysReady)<a class="dropdown-item g9-report-option" href="{{ route('g12-national-exams.exam-language.report',['type'=>'moeys-repeater-list','format'=>$format,...request()->except(['page','per_page','type','format','exam_stream'])]) }}" @if($format==='print') target="_blank" rel="noopener" @endif>@else<div class="dropdown-item g9-report-option disabled" aria-disabled="true">@endif
                    <span class="g9-report-option-icon"><i class="ti ti-repeat" aria-hidden="true"></i></span><span class="g9-report-option-text"><span class="g9-report-option-title school-profile-khmer">បញ្ជីសិស្សត្រួតថ្នាក់ជាតិទី១២ (MoEYS)</span><small>{{ $repeaterMoeysReady?($format==='excel'?'Repeater student list and statistics in two template sheets':'A4 repeater student list matching the Excel template'):(request('campus_id') && in_array(request('exam_language'),['english','khmer'],true)?'No qualifying repeaters for the selected filters':'Select Campus and Exam Language first') }}</small></span>
                @if($repeaterMoeysReady)</a>@else</div>@endif
                @endif
                @if(in_array($format,['print','pdf'],true))
                @php($moeysPrintReady=request('campus_id') && in_array(request('exam_language'),['english','khmer'],true))
                @if($moeysPrintReady)<a class="dropdown-item g9-report-option" href="{{ route('g12-national-exams.exam-language.report',['type'=>'moeys-list','format'=>$format,...request()->except(['page','per_page','type','format','exam_stream'])]) }}" @if($format==='print') target="_blank" rel="noopener" @endif>@else<div class="dropdown-item g9-report-option disabled" aria-disabled="true">@endif
                    <span class="g9-report-option-icon"><i class="ti ti-list-details" aria-hidden="true"></i></span><span class="g9-report-option-text"><span class="g9-report-option-title school-profile-khmer">បញ្ជីឈ្មោះសិស្ស (MoEYS)</span><small>{{ $moeysPrintReady?'A4 student lists matching the Excel template':'Select Campus and Exam Language first' }}</small></span>
                @if($moeysPrintReady)</a>@else</div>@endif
                @if($moeysPrintReady)<a class="dropdown-item g9-report-option" href="{{ route('g12-national-exams.exam-language.report',['type'=>'moeys-statistics','format'=>$format,...request()->except(['page','per_page','type','format','exam_stream'])]) }}" @if($format==='print') target="_blank" rel="noopener" @endif>@else<div class="dropdown-item g9-report-option disabled" aria-disabled="true">@endif
                    <span class="g9-report-option-icon"><i class="ti ti-chart-bar" aria-hidden="true"></i></span><span class="g9-report-option-text"><span class="g9-report-option-title school-profile-khmer">ស្ថិតិសិស្សប្រឡងថ្នាក់ទី១២ (MoEYS)</span><small>{{ $moeysPrintReady?'A4 statistics matching the Excel statistics sheet':'Select Campus and Exam Language first' }}</small></span>
                @if($moeysPrintReady)</a>@else</div>@endif
                @if($moeysPrintReady)<a class="dropdown-item g9-report-option" href="{{ route('g12-national-exams.exam-language.report',['type'=>'moeys-repeaters','format'=>$format,...request()->except(['page','per_page','type','format','exam_stream'])]) }}" @if($format==='print') target="_blank" rel="noopener" @endif>@else<div class="dropdown-item g9-report-option disabled" aria-disabled="true">@endif
                    <span class="g9-report-option-icon"><i class="ti ti-repeat" aria-hidden="true"></i></span><span class="g9-report-option-text"><span class="g9-report-option-title school-profile-khmer">ស្ថិតិសិស្សត្រួតថ្នាក់ទី១២ (MoEYS)</span><small>{{ $moeysPrintReady?'A4 statistics matching the Excel repeater sheet':'Select Campus and Exam Language first' }}</small></span>
                @if($moeysPrintReady)</a>@else</div>@endif
                @endif
                @if($format==='excel')<a class="dropdown-item g9-report-option" href="{{ route('g12-national-exams.exam-language.report',['type'=>'list','format'=>'excel',...request()->except(['page','per_page','type','format'])]) }}"><span class="g9-report-option-icon"><i class="ti ti-list-details" aria-hidden="true"></i></span><span class="g9-report-option-title school-profile-khmer">បញ្ជីឈ្មោះសិស្សជ្រើសរើសភាសាប្រឡង</span></a>@endif
                @if($format==='excel')
                @php($moeysReady=request('campus_id') && in_array(request('exam_language'),['english','khmer'],true) && in_array(request('exam_stream'),['science','social_science'],true))
                @if($moeysReady)<a class="dropdown-item g9-report-option" href="{{ route('g12-national-exams.exam-language.report',['type'=>'moeys','format'=>'excel',...request()->except(['page','per_page','type','format'])]) }}">@else<div class="dropdown-item g9-report-option disabled" aria-disabled="true">@endif
                    <span class="g9-report-option-icon"><i class="ti ti-file-spreadsheet" aria-hidden="true"></i></span><span class="g9-report-option-text"><span class="g9-report-option-title school-profile-khmer">បញ្ជីឈ្មោះសិស្សថ្នាក់ទី១២ (MoEYS)</span><small>{{ $moeysReady?'Export using the MoEYS template':'Select Campus, Exam Language, and Exam Stream first' }}</small></span>
                @if($moeysReady)</a>@else</div>@endif
                @php($combinedMoeysReady=request('campus_id') && in_array(request('exam_language'),['english','khmer'],true))
                @if($combinedMoeysReady)<a class="dropdown-item g9-report-option" href="{{ route('g12-national-exams.exam-language.report',['type'=>'moeys-combined','format'=>'excel',...request()->except(['page','per_page','type','format','exam_stream'])]) }}">@else<div class="dropdown-item g9-report-option disabled" aria-disabled="true">@endif
                    <span class="g9-report-option-icon"><i class="ti ti-file-spreadsheet" aria-hidden="true"></i></span><span class="g9-report-option-text"><span class="g9-report-option-title school-profile-khmer">បញ្ជីឈ្មោះសិស្ស និងស្ថិតិ (MoEYS)</span><small>{{ $combinedMoeysReady?'Student lists and statistics; includes all exam streams':'Select Campus and Exam Language first' }}</small></span>
                @if($combinedMoeysReady)</a>@else</div>@endif
                @endif
                @php($verificationReady=request('academic_year_id') && request('campus_id'))
                @foreach(['g9-verification'=>\App\Services\G12G9CertificateVerification::TITLE,'g9-verification-provinces'=>\App\Services\G12G9CertificateVerification::PROVINCIAL_TITLE] as $verificationType=>$verificationTitle)
                @if($verificationReady)<a class="dropdown-item g9-report-option" href="{{ route('g12-national-exams.exam-language.report',['type'=>$verificationType,'format'=>$format,...request()->except(['page','per_page','type','format'])]) }}" @if($format==='print') target="_blank" rel="noopener" @endif>@else<div class="dropdown-item g9-report-option disabled" aria-disabled="true">@endif
                    <span class="g9-report-option-icon"><i class="ti ti-certificate" aria-hidden="true"></i></span><span class="g9-report-option-text"><span class="g9-report-option-title school-profile-khmer">{{ $verificationTitle }}</span><small>{{ $verificationReady?($verificationType==='g9-verification-provinces'?'Grade 9 certificate verification for provinces outside Phnom Penh':'Grade 9 certificate verification; table headers repeat on every page'):'Select Academic Year and Campus first' }}</small></span>
                @if($verificationReady)</a>@else</div>@endif
                @endforeach
                @foreach(\App\Services\G12ExamLanguageReports::TITLES as $type=>$title)<a class="dropdown-item g9-report-option" href="{{ route('g12-national-exams.exam-language.report',['type'=>$type,'format'=>$format,...request()->except(['page','per_page','type','format'])]) }}" @if($format==='print') target="_blank" rel="noopener" @endif><span class="g9-report-option-icon"><i class="ti {{ $type==='campus'?'ti-building':'ti-buildings' }}" aria-hidden="true"></i></span><span class="g9-report-option-title school-profile-khmer">{{ $title }}</span></a>@endforeach
                @endif
                    @if(in_array($format,['print','excel','pdf'],true))
                    <div class="dropdown-divider"></div>
                    @foreach(['khmer'=>'កិច្ចសន្យាប្រឡងភាសាខ្មែរ','english'=>'កិច្ចសន្យាប្រឡងភាសាអង់គ្លេស'] as $language=>$contractTitle)
                    <a class="dropdown-item g9-report-option" href="{{ route('g12-national-exams.exam-language.blank-contract',['language'=>$language,'format'=>$format,'academic_year_id'=>request('academic_year_id')]) }}" @if($format==='print') target="_blank" rel="noopener" @endif><span class="g9-report-option-icon"><i class="ti ti-file-text" aria-hidden="true"></i></span><span class="g9-report-option-text"><span class="g9-report-option-title school-profile-khmer">{{ $contractTitle }}</span><small>Blank form only</small></span><i class="ti ti-chevron-right g9-report-option-arrow" aria-hidden="true"></i></a>
                    @endforeach
                    @endif
            </div></div>
            @endif
            @endforeach
            </div>
            @endif
            <div class="d-flex flex-column gap-2 border border-light border-opacity-25 rounded-3 p-2" role="group" aria-label="Survey form printing">
            @if($surveyCount)
            <a class="btn btn-sm exam-language-header-action" href="{{ route('g12-national-exams.exam-language.print-survey',request()->except(['page','per_page'])) }}" target="_blank" rel="noopener" title="Print matching survey forms across every list page"><i class="ti ti-printer me-1" aria-hidden="true"></i>Print Survey Forms ({{ $surveyCount }})</a>
            @else<button class="btn btn-sm exam-language-header-action" type="button" disabled title="A matching enrollment group and track are required"><i class="ti ti-printer me-1" aria-hidden="true"></i>Print Survey Form</button>@endif
            @if(request('academic_year_id'))
            <div class="dropdown"><button class="btn btn-sm btn-outline-light dropdown-toggle w-100" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="ti ti-file me-1" aria-hidden="true"></i>Print Blank Form</button>
                <div class="dropdown-menu dropdown-menu-end g9-report-menu">
                    <div class="g9-report-menu-heading">Choose a blank survey form</div>
                    @foreach(\App\Services\G12ExamSurveyForms::TYPES as $type=>$label)
                    <a class="dropdown-item g9-report-option" href="{{ route('g12-national-exams.exam-language.print-survey',['academic_year_id'=>request('academic_year_id'),'blank_type'=>$type]) }}" target="_blank" rel="noopener"><span class="g9-report-option-icon"><i class="ti ti-file-text" aria-hidden="true"></i></span><span class="g9-report-option-text"><span class="g9-report-option-title">{{ $label }}</span><small>Blank student details and choices</small></span><i class="ti ti-chevron-right g9-report-option-arrow" aria-hidden="true"></i></a>
                    @endforeach
                </div>
            </div>
            @endif
            </div>
        </div>
        <div class="card-body py-3 text-secondary small">Choices are saved for the selected academic year. Student Exam Records are managed separately.</div>
        @if($surveyUnsupported)
        <div class="alert alert-warning mx-3 mb-3" role="status"><div class="w-100">
            <p class="mb-2">{{ $surveyUnsupported }} student(s) need a matching enrollment Group and Track before a survey form can be printed: A/M + Science-English, or III + Science-Khmer / Social Science-Khmer.</p>
            <ul class="list-unstyled mb-0" aria-label="Students needing enrollment corrections" data-survey-unsupported-students>
                @foreach($surveyUnsupportedStudents as $enrollment)
                <li class="d-flex flex-wrap align-items-center gap-2 py-1">
                    <span>Student ID: <strong>{{ $enrollment->student->student_id }}</strong></span>
                    <span class="school-profile-khmer">{{ $enrollment->student->full_name_kh }}</span>
                    <span>{{ $enrollment->student->full_name_en }}</span>
                    <span class="badge bg-orange-lt">Campus: {{ $enrollment->campus?->campus_name_en ?: $enrollment->campus?->campus_name_kh ?: '—' }}</span>
                </li>
                @endforeach
            </ul>
        </div></div>
        @endif
        <div class="table-responsive"><table class="table table-vcenter card-table exam-language-table"><thead><tr><th>No.</th><th>Photo</th><th>Student</th><th>Grade</th><th>Parent Information</th><th>G9 National Exams</th><th>Exam Language</th><th>Action</th></tr></thead><tbody>
            @forelse($records as $enrollment)
            @php($selection = $selections->get($enrollment->student_id))
            @php($displayPhone = \App\Support\PhoneNumber::formatCambodian($selection?->phone_number))
            @php($g9 = $g9Histories[$enrollment->id])
            @php($gender = match(mb_strtolower(trim((string)$enrollment->student->gender))) { 'male','m','ប្រុស'=>'ប្រុស', 'female','f','ស្រី'=>'ស្រី', default=>'' })
            <tr><td data-label="No."><span class="badge bg-blue-lt exam-language-row-number">{{ $records->firstItem()+$loop->index }}</span></td><td data-label="Photo"><div class="exam-language-photo-info"><span class="exam-language-student-photo">@if($enrollment->student->photo_path)<img src="{{ asset('storage/'.$enrollment->student->photo_path) }}" alt="{{ $enrollment->student->full_name_en }}" loading="lazy" width="50" height="66">@else<i class="ti ti-user" aria-hidden="true"></i><span class="visually-hidden">No student photo</span>@endif</span><small class="text-secondary">{{ $enrollment->student->student_id }}</small></div></td><td data-label="Student"><div><div class="exam-language-name-row"><span class="school-profile-khmer exam-language-name">{{ $enrollment->student->full_name_kh }}</span>@if($gender)<span class="badge bg-blue-lt school-profile-khmer exam-language-gender-badge">{{ $gender }}</span>@endif</div><div>{{ $enrollment->student->full_name_en }}</div><small class="text-secondary d-block">DOB.: <span class="school-profile-khmer exam-language-dob">{{ $enrollment->student->date_of_birth ? \App\Support\G9CandidateReport::khmerDate($enrollment->student->date_of_birth->format('Y-m-d')) : '—' }}</span></small><small class="text-secondary d-block">POB.: <span class="school-profile-khmer exam-language-dob">{{ $enrollment->student->birth_province_kh ?: $enrollment->student->birthProvince?->province_name_kh ?: '—' }}</span></small><small class="text-secondary d-block">Phone: <span class="text-nowrap">{{ $displayPhone ?: '—' }}</span></small></div></td><td data-label="Grade"><div><strong>{{ $enrollment->academicYear?->academic_year }}</strong><div class="exam-language-grade-line">{{ $enrollment->campus?->campus_name_en }} - {{ \App\Services\G12ExamLanguageChoices::classLabel($enrollment->schoolClass?->class_name??'') }} - {{ \App\Services\G12ExamLanguageChoices::groupLabel($enrollment)?:'—' }}</div><div class="small text-secondary mt-1 exam-language-track"><span>{{ $enrollment->academicTrack?->name_en ?: $enrollment->academicTrack?->name_kh ?: '—' }}</span></div></div></td><td data-label="Parent Information">
                <div class="school-profile-khmer exam-language-parents">
                    @foreach(['father','mother'] as $relationship)
                        @php($parent = \App\Services\ExamLanguageFamilyMembers::parent($enrollment->student,$relationship))
                        <span>{{ $relationship==='father' ? 'ឈ្មោះឪពុក៖' : 'ឈ្មោះម្តាយ៖' }}</span><div>{{ $parent?->full_name_kh ?: $parent?->full_name_en ?: '—' }}</div>
                        <span>មុខរបរ៖</span><div>{{ $parent?->occupationRecord?->occupation_name_kh ?: $parent?->occupation_kh ?: $parent?->occupationRecord?->occupation_name_en ?: $parent?->occupation_en ?: $parent?->occupation ?: '—' }}</div>
                    @endforeach
                </div>
            <div class="school-profile-khmer exam-language-address mt-2 pt-2 border-top">{{ \App\Services\G12ExamLanguageChoices::currentAddress($enrollment->student) ?: '—' }}</div></td>@include('g12-national-exams._exam-language-g9-history')<td data-label="Exam Language"><div data-language-selection="{{ $enrollment->id }}"><span class="badge bg-{{ $selection?->exam_language==='not_exam'?'orange':($selection?'blue':'secondary') }}-lt">{{ ['english'=>'English','khmer'=>'Khmer','not_exam'=>'Not Exam'][$selection?->exam_language]??'Not selected' }}</span><div class="small text-secondary mt-1"><span>{{ ['science'=>'Science','social_science'=>'Social Science'][$selection?->exam_stream]??'—' }}</span></div>@if(isset($examRepeaters[$enrollment->id]))<div class="mt-2"><span class="badge bg-red text-white" title="Failed G12 National Exam: {{ $examRepeaters[$enrollment->id]['academic_year'] }}">ត្រួតថ្នាក់ជាតិទី ១២ ({{ $examRepeaters[$enrollment->id]['academic_year'] }})</span></div>@endif<div class="exam-language-reason small text-secondary mt-2" @if(!$selection?->reason) hidden @endif>{{ $selection?->reason }}</div></div></td><td data-label="Action"><div class="d-flex flex-wrap gap-2">@if(in_array((int)$enrollment->campus_id,$editCampuses,true))<button type="button" class="btn btn-sm btn-outline-primary" data-language-edit data-url="{{ route('g12-national-exams.exam-language.save',$enrollment) }}" data-enrollment="{{ $enrollment->id }}" data-student="{{ $enrollment->student->student_id.' | '.$enrollment->student->full_name_kh.' | '.$enrollment->student->full_name_en }}" data-language="{{ $selection?->exam_language }}" data-stream="{{ $selection?->exam_stream }}" data-phone="{{ $displayPhone }}" data-reason="{{ $selection?->reason }}" data-version="{{ $selection?->version??0 }}"><i class="ti ti-edit me-1" aria-hidden="true"></i>Edit</button>@endif
@if($surveyTypes[$enrollment->id])<a class="btn btn-sm btn-outline-primary" href="{{ route('g12-national-exams.exam-language.print-survey',['academic_year_id'=>$enrollment->academic_year_id,'student_id'=>$enrollment->student_id]) }}" target="_blank" rel="noopener"><i class="ti ti-printer me-1" aria-hidden="true"></i>Print Survey Form</a>@endif
</div></td></tr>
            @empty<tr><td colspan="8" class="text-center text-secondary py-5">No Grade 12 students match these filters.</td></tr>@endforelse
        </tbody></table></div>
        <div class="card-footer">
            <div id="exam-language-pagination"></div>
            @php($paginationData = ['current_page'=>$records->currentPage(),'last_page'=>$records->lastPage(),'from'=>$records->firstItem(),'to'=>$records->lastItem(),'total'=>$records->total()])
            <script type="application/json" data-language-pagination>@json($paginationData)</script>
            <noscript>{{ $records->onEachSide(1)->links() }}</noscript>
        </div>
    </section>
    <div class="modal modal-blur fade" id="g12G9HistoryModal" tabindex="-1" aria-hidden="true" aria-labelledby="g12G9HistoryTitle">
        <div class="modal-dialog modal-dialog-centered" style="max-width:520px"><form class="modal-content" data-g9-history-form>
            <div class="modal-header g9-header"><div><h3 class="modal-title" id="g12G9HistoryTitle">G9 National Exams</h3><div class="small mt-2" data-g9-history-student></div></div><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="alert alert-danger" role="alert" data-g9-history-error hidden></div>
                <p class="form-hint mb-3">Choose the G9 record used for G12 reporting. Select Other School if the student passed G9 elsewhere. The original Western record is preserved.</p>
                <div class="mb-3"><label class="form-label" for="g12G9Source">G9 Information Source</label><select class="form-select" id="g12G9Source" name="source"><option value="western">Western G9 (passed, automatic)</option><option value="other_school">Other School</option></select></div>
                <div class="mb-3" data-g9-other-school><label class="form-label" for="g12G9School">School where the student passed G9</label><input class="form-control" id="g12G9School" name="school_name" maxlength="255"></div>
                <div class="mb-3" data-g9-other-school><label class="form-label" for="g12G9ChangeReason">Reason for this change</label><textarea class="form-control" id="g12G9ChangeReason" name="change_reason" maxlength="2000" rows="2" placeholder="For example: Failed G9 at Western, then passed at another school."></textarea></div>
                <div class="mb-3"><label class="form-label" for="g12G9Center">Exam Center</label><input class="form-control" id="g12G9Center" name="exam_center" maxlength="255"></div>
                <div class="mb-3 staff-form-field"><label class="form-label" for="g12G9Province">នៅខេត្ត/ក្រុង</label><select class="form-select" id="g12G9Province" name="province_id" aria-label="នៅខេត្ត/ក្រុង"><option value="">ជ្រើសរើសខេត្ត/ក្រុង</option>@foreach($g9Provinces as $province)<option value="{{ $province->id }}" data-kh="{{ $province->province_name_kh }}">{{ $province->province_name_kh ?: 'មិនមានឈ្មោះជាភាសាខ្មែរ' }}</option>@endforeach</select></div>
                <div class="mb-3"><label class="form-label" for="g12G9Date">សម័យប្រឡង៖</label><input class="form-control" id="g12G9Date" name="exam_date" type="date" max="{{ now('Asia/Phnom_Penh')->toDateString() }}"></div>
                <div class="row g-3"><div class="col-6"><label class="form-label" for="g12G9Room">លេខបន្ទប់៖</label><input class="form-control" id="g12G9Room" name="room_number" maxlength="80"></div><div class="col-6"><label class="form-label" for="g12G9Seat">លេខតុ៖</label><input class="form-control" id="g12G9Seat" name="seat_number" maxlength="80"></div></div>
            </div>
            <div class="modal-footer"><button class="btn" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit" data-g9-history-save><i class="ti ti-device-floppy me-1" aria-hidden="true"></i>Save Changes</button></div>
        </form></div>
    </div>
    <div class="modal modal-blur fade" id="examLanguageModal" tabindex="-1" aria-hidden="true" aria-labelledby="examLanguageModalTitle">
        <div class="modal-dialog modal-dialog-centered"><form class="modal-content" data-language-edit-form>
            <div class="modal-header g9-header"><div><h3 class="modal-title" id="examLanguageModalTitle">Edit Exam Language</h3><div class="small mt-2" data-language-student></div></div><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="alert alert-danger" role="alert" data-language-edit-error hidden></div>
                <div class="premium-form-field staff-form-field"><label class="form-label" for="editExamLanguage">Exam Language</label><select class="form-select" id="editExamLanguage" name="exam_language" required><option value="">Select exam language</option><option value="english">English</option><option value="khmer">Khmer</option><option value="not_exam">Not Exam</option></select></div>
                <div class="premium-form-field staff-form-field mt-3" data-language-stream-field><label class="form-label" for="editExamStream">Exam Stream</label><select class="form-select" id="editExamStream" name="exam_stream"><option value="">Select exam stream</option><option value="science">Science</option><option value="social_science">Social Science</option></select></div>
                <div class="premium-form-field has-value mt-3"><label class="form-label" for="editExamLanguagePhone">Phone Number</label><input class="form-control" type="tel" inputmode="tel" id="editExamLanguagePhone" name="phone_number" maxlength="30" placeholder="011 989 898 or 097 898 8987" pattern="0[1-9][0-9] [0-9]{3} [0-9]{3,4}" title="Use 011 989 898 or 097 898 8987"><div class="form-hint">Used for the Excel student list.</div></div>
                <div class="mt-3" data-language-reason-field hidden><label class="form-label" for="editExamLanguageReason">Reason <span class="text-danger">*</span></label><textarea class="form-control" id="editExamLanguageReason" name="reason" rows="4" maxlength="2000" placeholder="Enter why the student will not take the examination"></textarea></div>
                <div class="form-hint mt-3">This choice is recorded for the selected academic year. Candidate records are managed separately.</div>
            </div>
            <div class="modal-footer"><button class="btn" type="button" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit" data-language-save><i class="ti ti-device-floppy me-1" aria-hidden="true"></i>Save Changes</button></div>
        </form></div>
    </div>
</div>
@endsection
