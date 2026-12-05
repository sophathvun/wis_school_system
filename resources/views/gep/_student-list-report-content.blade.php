<div class="gep-promotion gep-promotion-form gep-attendance gep-attendance-reports gep-student-list-report" data-gep-student-list>
    <main class="gep-report-main">
        <section class="card gep-student-filter-card"><div class="card-header"><h2 class="card-title">Datas Filter</h2><button type="button" class="btn btn-sm btn-outline-light ms-auto" data-student-filter-toggle aria-controls="gep-student-list-filters" aria-expanded="true" aria-label="Collapse filters"><i class="ti ti-chevron-up" aria-hidden="true"></i></button></div>
            @if($errors->any())<div class="alert alert-danger m-3" role="alert">{{ $errors->first() }}</div>@endif
            <form id="gep-student-list-filters" method="GET" class="gep-attendance-filters gep-report-filter-layout" data-student-list-filters>
                <input type="hidden" name="perPage" value="{{ $perPage }}">
                <div class="gep-report-selection-row">
                    <div class="scholarship-field"><label for="student-list-term">Academic Year / Term</label><select id="student-list-term" name="term_assignment_id" class="form-select">@foreach($terms as $assignment)<option value="{{ $assignment->id }}" @selected(($filters['term_assignment_id']??'')==$assignment->id)>{{ $assignment->academicYear->academic_year }} / {{ $assignment->term->term_name }}</option>@endforeach</select></div>
                    @foreach([['campus_id','Campus','campus_name_en'],['level_id','Level','level_name'],['class_id','Class','class_name'],['class_type_id','Class Type','type_name'],['group_id','Group','session_name']] as [$key,$label,$name])<div class="scholarship-field"><label for="student-list-{{ $key }}">{{ $label }}</label><select id="student-list-{{ $key }}" name="{{ in_array($key,['level_id','class_id'])?str_replace('_id','_ids[]',$key):$key }}" class="form-select" @if(in_array($key,['level_id','class_id'])) multiple @endif><option value="">{{ $key==='level_id'?'All levels':($key==='class_id'?'All classes':'') }}</option>
                    @foreach($options[$key] as $item)<option value="{{ $item->id }}" @selected(in_array($key,['level_id','class_id'])?in_array($item->id,$filters[str_replace('_id','_ids',$key)]??array_filter([$filters[$key]??null])):(($filters[$key]??'')==$item->id))>{{ $item->$name }}</option>@endforeach</select></div>@endforeach
                    <div class="scholarship-field gep-report-student-filter"><label for="student-list-student">Student Name / ID</label><select id="student-list-student" name="student_id" class="form-select"><option value=""></option>@foreach($options['students'] as $student)<option value="{{ $student->id }}" @selected(($filters['student_id']??'')==$student->id)>{{ $student->student_identifier }} / {{ $student->profile['full_name_kh']??'' }} / {{ $student->profile['full_name_en']??'' }}</option>@endforeach</select></div>
                @unless($contactList??false)
                <div class="scholarship-field"><label for="student-list-status">Enrollment Status</label><select id="student-list-status" name="enrollment_status" class="form-select"><option value=""></option>@foreach(['active','pending','completed','graduated'] as $status)<option value="{{ $status }}" @selected(($filters['enrollment_status']??'')===$status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
                @endunless
                @if($attendanceList??false)
                    <div class="scholarship-field"><label for="student-list-month">Month</label><input id="student-list-month" name="month" type="month" class="form-control" value="{{ $filters['month'] }}"></div>
                    <div class="scholarship-field"><label for="student-list-report-date">Report Date</label><input id="student-list-report-date" name="report_date" type="date" class="form-control" value="{{ $filters['report_date'] }}"></div>
                @endif
                </div>
            </form>
        </section>
        @if(!empty($filters['campus_id']))
        <section class="card gep-report-preview"><div class="card-header flex-wrap gap-3"><div><h2 class="card-title">REPORT PREVIEW</h2><small>{{ $termLabel }}</small></div><div class="gep-report-actions ms-auto">
            <a class="btn btn-outline-light" href="{{ route('help.show',$helpKey??(($contactList??false)?'gep-reports-student-contact-list':'gep-reports-student-list')) }}"><i class="ti ti-book me-1"></i>Help &amp; guides</a>
            @foreach(['print'=>['Print','ti-printer'],'xlsx'=>['Excel','ti-file-spreadsheet'],'pdf'=>['PDF','ti-file-type-pdf']] as $format=>[$label,$icon])<a class="btn btn-outline-light {{ !$term?'disabled':'' }}" href="{{ route($downloadRoute??'gep.reports.student-list.download',[...$filters,'format'=>$format]) }}" @if($format==='print') target="_blank" rel="noopener" @endif><i class="ti {{ $icon }} me-1"></i>{{ $label }}</a>@endforeach
        </div></div>
        <div class="gep-student-summary">
            <div class="gep-student-summary-card"><div class="gep-student-summary-title"><strong>Total Students</strong><span class="gep-student-summary-icon"><i class="ti ti-users" aria-hidden="true"></i></span></div><div class="gep-student-summary-total">Total: <strong>{{ number_format($total) }}</strong></div><div class="gep-student-summary-genders">M: <strong>{{ number_format($male) }}</strong><span aria-hidden="true">|</span>F: <strong>{{ number_format($female) }}</strong></div></div>
            <div class="gep-student-summary-card gep-student-summary-new"><div class="gep-student-summary-title"><strong>New Students</strong><span class="gep-student-summary-icon"><i class="ti ti-user-plus" aria-hidden="true"></i></span></div><div class="gep-student-summary-total">Total: <strong>{{ number_format($newTotal) }}</strong></div><div class="gep-student-summary-genders">M: <strong>{{ number_format($newMale) }}</strong><span aria-hidden="true">|</span>F: <strong>{{ number_format($newFemale) }}</strong></div></div>
        </div>
        @if($attendanceList??false)
        <div class="table-responsive p-3">@include('reports._table',['type'=>'attendance-list','enrollments'=>$attendanceEnrollments,'attendanceGep'=>true,'attendanceTermLabel'=>$termLabel,'attendanceLogoOverride'=>$logo])</div>
        @else
        <div class="table-responsive mt-3">@include('gep._student-list-report-table',['rowOffset'=>$records->firstItem()?:1])</div>
        <div class="card-footer">@include('gep._reentry-pagination',['paginator'=>$records,'paginationId'=>'gep-student-list','selectedSize'=>$perPage])</div>
        @endif
        </section>
        @else
        <div class="card"><div class="card-body text-center text-secondary py-5">Select a Campus to display the student list.</div></div>
        @endif
    </main>
</div>
