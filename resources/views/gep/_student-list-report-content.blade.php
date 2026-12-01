<div class="gep-promotion gep-promotion-form gep-attendance gep-attendance-reports" data-gep-student-list>
    <aside class="card gep-report-navigation"><div class="card-header gep-report-navigation-header"><h2 class="card-title">REPORT TYPES</h2><button type="button" class="btn btn-outline-light btn-icon gep-report-navigation-toggle" aria-expanded="true" aria-controls="gep-student-report-tabs" aria-label="Collapse report types"><i class="ti ti-layout-sidebar-left-collapse"></i></button></div><nav id="gep-student-report-tabs" aria-label="GEP report types">
    @foreach($sections as $key=>$item)<a class="gep-report-tab {{ $key==='student-list'?'is-active':'' }}" href="{{ route('gep.reports.section',['reportSection'=>$key]) }}" title="{{ $item['label'] }}" @if($key==='student-list') aria-current="page" @endif><span class="gep-report-tab-icon"><i class="ti {{ $item['icon'] }}"></i></span><span><strong>{{ $item['label'] }}</strong></span></a>@endforeach
    </nav></aside>
    <main class="gep-report-main">
        <section class="card"><div class="card-header"><h2 class="card-title">STUDENT LIST</h2></div>
            @if($errors->any())<div class="alert alert-danger m-3" role="alert">{{ $errors->first() }}</div>@endif
            <form method="GET" class="gep-attendance-filters gep-report-filter-layout" data-student-list-filters>
                <input type="hidden" name="perPage" value="{{ $perPage }}">
                <div class="gep-report-selection-row">
                    <div class="scholarship-field"><label for="student-list-term">Academic Year / Term</label><select id="student-list-term" name="term_assignment_id" class="form-select">@foreach($terms as $assignment)<option value="{{ $assignment->id }}" @selected(($filters['term_assignment_id']??'')==$assignment->id)>{{ $assignment->academicYear->academic_year }} / {{ $assignment->term->term_name }}</option>@endforeach</select></div>
                    @foreach([['campus_id','Campus','campus_name_en'],['level_id','Level','level_name'],['class_id','Class','class_name'],['class_type_id','Class Type','type_name'],['group_id','Group','session_name']] as [$key,$label,$name])<div class="scholarship-field"><label for="student-list-{{ $key }}">{{ $label }}</label><select id="student-list-{{ $key }}" name="{{ $key }}" class="form-select"><option value=""></option>@foreach($options[$key] as $item)<option value="{{ $item->id }}" @selected(($filters[$key]??'')==$item->id)>{{ $item->$name }}</option>@endforeach</select></div>@endforeach
                    <div class="scholarship-field gep-report-student-filter"><label for="student-list-student">Student Name / ID</label><select id="student-list-student" name="student_id" class="form-select"><option value=""></option>@foreach($options['students'] as $student)<option value="{{ $student->id }}" @selected(($filters['student_id']??'')==$student->id)>{{ $student->student_identifier }} / {{ $student->profile['full_name_kh']??'' }} / {{ $student->profile['full_name_en']??'' }}</option>@endforeach</select></div>
                </div>
                <div class="scholarship-field"><label for="student-list-status">Enrollment Status</label><select id="student-list-status" name="enrollment_status" class="form-select"><option value=""></option>@foreach(['active','pending','completed','withdrawn','graduated'] as $status)<option value="{{ $status }}" @selected(($filters['enrollment_status']??'')===$status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
            </form>
        </section>
        <section class="card gep-report-preview"><div class="card-header flex-wrap gap-3"><div><h2 class="card-title">REPORT PREVIEW</h2><small>{{ $termLabel }}</small></div><div class="gep-report-actions ms-auto">
            @foreach(['print'=>['Print','ti-printer'],'xlsx'=>['Excel','ti-file-spreadsheet'],'pdf'=>['PDF','ti-file-type-pdf']] as $format=>[$label,$icon])<a class="btn btn-outline-light {{ !$term?'disabled':'' }}" href="{{ route('gep.reports.student-list.download',[...$filters,'format'=>$format]) }}" @if($format==='print') target="_blank" rel="noopener" @endif><i class="ti {{ $icon }} me-1"></i>{{ $label }}</a>@endforeach
        </div></div>
        <div class="gep-report-context"><strong>{{ number_format($total) }} students</strong><div class="text-secondary">M: {{ number_format($male) }} <span class="mx-2">|</span> F: {{ number_format($female) }}</div><small class="text-secondary">{{ $scopeLabel?:'All permitted campuses and classes' }}</small></div>
        <div class="table-responsive mt-3">@include('gep._student-list-report-table',['rowOffset'=>$records->firstItem()?:1])</div>
        <div class="card-footer">@include('gep._reentry-pagination',['paginator'=>$records,'paginationId'=>'gep-student-list','selectedSize'=>$perPage])</div>
        </section>
    </main>
</div>
