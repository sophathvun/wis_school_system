<div class="support-reports-layout" data-support-reports-layout>
    <nav class="support-report-nav" aria-label="Report categories">
        <div class="support-report-nav-header"><h3>Report Types</h3><button type="button" class="btn btn-icon btn-outline-light" data-support-report-toggle aria-expanded="true" aria-controls="support-report-type-list" aria-label="Collapse report types"><i class="ti ti-layout-sidebar-left-collapse" aria-hidden="true"></i></button></div>
        <div class="support-report-type-list" id="support-report-type-list">
        @foreach(['statistics'=>['ti-chart-bar','Case Statistics'],'student'=>['ti-user-search','Case by Student'],'discipline'=>['ti-list-details','Stu. Discipline List']] as $tab=>[$icon,$label])
            <a class="support-report-tab {{ $reportTab===$tab?'active':'' }}" href="{{ route('student-discipline.index',['section'=>'reports','report_tab'=>$tab,'program'=>$program,'academic_year_id'=>request('academic_year_id'),'campus_id'=>$allCampuses?'all':$campus,'from'=>$from,'to'=>$to]) }}" aria-label="{{ $label }}" @if($reportTab===$tab) aria-current="page" @endif><i class="ti {{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span></a>
        @endforeach
        </div>
    </nav>
    <div class="support-report-content">
        <section class="support-panel support-report-filters" aria-labelledby="report-filter-heading">
            <div class="support-panel-heading"><h2 id="report-filter-heading"><i class="ti ti-filter" aria-hidden="true"></i> Report Filters</h2></div>
            <form method="get" class="support-report-filter-grid {{ $reportTab==='student'?'support-student-report-filters':'' }}" data-support-auto-filter>
                <input type="hidden" name="section" value="reports"><input type="hidden" name="report_tab" value="{{ $reportTab }}"><input type="hidden" name="program" value="{{ $program }}">
                <label>Academic Year<select name="academic_year_id" class="form-select" data-support-select><option value="">All academic years</option>@foreach($academicYears as $year)<option value="{{ $year->id }}" @selected((string)request('academic_year_id')===(string)$year->id)>{{ $year->academic_year }}</option>@endforeach</select></label>
                <label>Campus<select name="campus_id" class="form-select" data-support-select><option value="all" @selected($allCampuses)>All Campuses</option>@foreach($campuses->filter(fn($c)=>\App\Support\StudentSupportPermissions::allows($r->user(),'reports',$c->id)) as $c)<option value="{{ $c->id }}" @selected(!$allCampuses&&$campus===$c->id)>{{ $c->campus_name_en }}</option>@endforeach</select></label>
                @if($reportTab==='student')
                    <label>Grade<select name="report_grade" class="form-select" data-support-select><option value="">All grades</option>@foreach($studentReportFilters['grades'] as $grade)<option value="{{ $grade['id'] }}" @selected((string)request('report_grade')===$grade['id'])>{{ $grade['label'] }}</option>@endforeach</select></label>
                    <label>Student Name<select name="report_student_id" class="form-select" data-support-select data-report-student-options="{{ route('student-discipline.report-students') }}"><option value="">All students</option>@foreach($studentReportFilters['students'] as $student)<option value="{{ $student['id'] }}" data-student="true" data-student-code="{{ $student['student_id'] }}" data-student-kh="{{ $student['name_kh'] }}" data-student-en="{{ $student['name_en'] }}" data-student-photo="{{ $student['photo_url'] }}" @selected((int)request('report_student_id')===$student['id'])>{{ $student['label'] }}</option>@endforeach</select></label>
                    <div class="support-report-student-search" data-report-student-search data-students-url="{{ route('student-discipline.report-students') }}">
                        <label for="support-report-student-search">Search Student</label>
                        <div class="support-report-student-search-control"><i class="ti ti-search" aria-hidden="true"></i><input type="search" id="support-report-student-search" name="report_search" class="form-control" value="{{ request('report_search') }}" placeholder="Student ID, Khmer or English name" autocomplete="off" maxlength="100" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="support-report-student-search-results"></div>
                        <div class="support-report-student-search-menu" hidden><div id="support-report-student-search-results" role="listbox" aria-label="Matching students"></div><p class="support-report-student-search-status" role="status" aria-live="polite"></p></div>
                    </div>
                @else
                <div class="support-report-range" data-report-date-range>
                    <span class="form-label" id="report-range-label">From – To</span>
                    <details>
                        <summary aria-labelledby="report-range-label report-range-value"><i class="ti ti-calendar" aria-hidden="true"></i><span id="report-range-value">{{ \Carbon\Carbon::parse($from)->format('d M Y') }} – {{ \Carbon\Carbon::parse($to)->format('d M Y') }}</span><i class="ti ti-chevron-down" aria-hidden="true"></i></summary>
                        <div class="support-report-range-menu">
                            <strong>Select date range</strong>
                            <div class="support-report-range-presets"><button type="button" data-report-preset="today">Today</button><button type="button" data-report-preset="week">Last 7 days</button><button type="button" data-report-preset="month">This month</button></div>
                            <div class="support-report-range-dates"><label>From<input type="date" name="from" class="form-control" value="{{ $from }}" required></label><label>To<input type="date" name="to" class="form-control" value="{{ $to }}" min="{{ $from }}" required></label></div>
                            <button type="submit" class="btn btn-primary w-100">Apply date range</button>
                        </div>
                    </details>
                </div>
                @endif
            </form>
        </section>
        @if($reportTab==='student'&&$studentReportFilters['selected'])
            @include('student-support.report-student-card',['student'=>$studentReportFilters['selected']])
        @endif
        @if($reportTab==='statistics')
            @include('student-support.report-statistics')
        @elseif($reportTab==='student')
            @include('student-support.report-student-cases')
        @else
            <section class="support-panel">
                <div class="support-panel-heading"><div><h2>{{ $reportTab==='student'?'Case by Student':'Stu. Discipline List' }}</h2><p>{{ $from }} to {{ $to }} &middot; {{ number_format($studentReportRows->total()) }} students</p></div></div>
                <p class="form-hint">{{ $reportTab==='student'?'Discipline and counselling totals by student, with their latest case in the selected period.':'One row per student showing their latest discipline case in the selected period.' }} Only records you are authorized to open are included.</p>
                <div class="table-responsive"><table class="table support-table"><thead><tr><th>Student</th><th>{{ $reportTab==='student'?'Cases / Resolved':'Cases' }}</th><th>Latest case</th><th>Status</th><th>Case date</th><th>Action</th></tr></thead><tbody>
                    @forelse($studentReportRows as $row)
                        @php($case=$studentReportCases->get($row->latest_id))
                        @if($case)
                        <tr><td><strong>{{ $case->student_name }}</strong><small class="khmer-text">{{ $case->student_name_kh }}</small><small>{{ $case->student_code }} &middot; {{ $case->class_label }}</small></td><td>{{ $row->case_count }}@if($reportTab==='student')<small>{{ $row->resolved_count }} resolved</small>@endif</td><td>#{{ $case->id }} &middot; {{ $case->title }}<small>{{ ucfirst($case->kind) }}</small></td><td><span class="support-status status-{{ $case->status }}">{{ $case->status==='closed'?'Resolved':'In Progress' }}</span></td><td>{{ $case->occurred_on?->format('d M Y') }}</td><td><a class="btn btn-sm btn-outline-primary" href="{{ route('student-discipline.cases.show',$case) }}">Open case</a></td></tr>
                        @endif
                    @empty<tr><td colspan="6" class="support-empty">No students match these filters.</td></tr>@endforelse
                </tbody></table></div>
                {{ $studentReportRows->links() }}
            </section>
        @endif
    </div>
</div>
