<form action="{{ route('gep.dashboard') }}" method="get" class="gep-dash-filters gep-dash-panel" data-gep-dashboard-filters>
    <div class="scholarship-field"><label for="gep-dash-year">Academic Year</label><select id="gep-dash-year" name="academic_year_id" class="form-select" data-placeholder="All academic years"><option value="">All academic years</option>@foreach($years as $year)<option value="{{ $year->id }}" @selected((int)$yearId===$year->id)>{{ $year->academic_year }}</option>@endforeach</select></div>
    <div class="scholarship-field"><label for="gep-dash-term">Term</label><select id="gep-dash-term" name="term_assignment_id" class="form-select" data-placeholder="All terms"><option value="">All terms</option>@foreach($terms as $item)<option value="{{ $item->id }}" @selected((int)$termId===$item->id)>{{ $item->term->term_name }} · {{ ucfirst($item->lifecycle_status) }}</option>@endforeach</select></div>
    <div class="scholarship-field"><label for="gep-dash-campus">Campus</label><select id="gep-dash-campus" name="campus_id" class="form-select" data-placeholder="All permitted campuses"><option value="">All permitted campuses</option>@foreach($campuses as $campus)<option value="{{ $campus->id }}" @selected((int)$campusId===$campus->id)>{{ $campus->campus_name_en }}</option>@endforeach</select></div>
</form>
<div class="gep-dash-metrics">
    @foreach([
        ['students','Total students','users','blue','Active + Completed + Withdrawn'],
        ['active','Active students','user-check','green','Active in this selection'],
        ['new','New students','user-plus','violet','Marked New in enrollment'],
        ['completed','Completed students','certificate','blue','Completed in this selection'],
        ['withdrawn','Withdrawn students','user-minus','rose','Withdrawn in this selection'],
    ] as [$key,$label,$icon,$color,$note])
    <section class="gep-dash-metric" style="--metric-color:var(--dash-{{ $color }})"><div class="gep-dash-metric-top"><span>{{ $label }}</span><i class="ti ti-{{ $icon }}"></i></div><strong>{{ number_format($metrics[$key]) }}</strong>
        @if(in_array($key,['students','new']))<div class="gep-dash-genders">M: <b>{{ number_format($metrics[$key==='new'?'new_male':'male']) }}</b><span>|</span> F: <b>{{ number_format($metrics[$key==='new'?'new_female':'female']) }}</b></div>@else<div class="gep-dash-metric-note">{{ $note }}</div>@endif
    </section>
    @endforeach
</div>
<div class="gep-dash-caption"><i class="ti ti-info-circle"></i> Total students = Active + Completed + Withdrawn. All terms adds enrollments from every selected term; returning students count in each term. New students match the statistics summary: active, completed and graduated enrollments in enabled levels; withdrawn and pending enrollments are excluded.</div>
<section class="gep-dash-panel gep-dash-statistics" aria-labelledby="gepDashboardStatisticsTitle">
    <div class="gep-dash-statistics-header"><div class="gep-dash-statistics-title"><span class="gep-dash-statistics-icon"><i class="ti ti-chart-histogram" aria-hidden="true"></i></span><div><span class="gep-dash-kicker">CAMPUS &amp; LEVEL OVERVIEW</span><h2 id="gepDashboardStatisticsTitle">Student Statistics Summary</h2><p>{{ $yearLabel }} / {{ $term?->term?->term_name??'All terms' }}</p></div></div><span class="gep-dash-statistics-scope"><i class="ti ti-building" aria-hidden="true"></i>{{ $campusLabel }}</span></div>
    <div class="gep-dash-statistics-body">
        <div class="gep-dash-statistics-highlights">
            @foreach(['students'=>['Students in summary',$statistics['grandTotal']],'new'=>['New students',$statistics['grandNewTotal']]] as $key=>[$label,$total])
            <div><span>{{ $label }}</span><strong>{{ number_format($total) }}</strong><div class="gep-dash-summary-genders">
                M: {{ number_format($summaryGenders[$key]['male']) }} ({{ number_format($total?$summaryGenders[$key]['male']/$total*100:0,1) }}%)
                <span aria-hidden="true">|</span>
                F: {{ number_format($summaryGenders[$key]['female']) }} ({{ number_format($total?$summaryGenders[$key]['female']/$total*100:0,1) }}%)
            </div></div>
            @endforeach
            <div><span>Campuses</span><strong>{{ count($statistics['rows']) }}</strong><div class="gep-dash-summary-campus-badges">@foreach($statistics['rows'] as $row)<span>{{ $row['campus'] }}</span>@endforeach</div></div>
            <div><span>Levels with students</span><strong>{{ count(array_filter($statistics['columnTotals'])) }}</strong></div>
        </div>
        <div class="gep-dash-statistics-graph" data-gep-statistics-graph>
            <div class="gep-dash-graph-toolbar"><div><h3>Student distribution</h3><p>Total and new students in the current selection</p></div><div class="gep-dash-graph-tabs" role="tablist" aria-label="Student distribution grouping">
                <button type="button" id="gepGraphLevelTab" role="tab" aria-selected="true" aria-controls="gepGraphLevelPanel" data-gep-statistics-tab="level">By level</button>
                <button type="button" id="gepGraphCampusTab" role="tab" aria-selected="false" aria-controls="gepGraphCampusPanel" tabindex="-1" data-gep-statistics-tab="campus">By campus</button>
            </div></div>
            <div class="gep-dash-graph-legend"><span><i></i>Total students</span><span><i></i>New students <small>(included in total)</small></span></div>
            @php
                $levelPoints=collect($statistics['columns'])->map(fn($label,$i)=>['label'=>$label,'total'=>$statistics['columnTotals'][$i],'new'=>$statistics['columnNewTotals'][$i]])->all();
                $campusPoints=array_map(fn($row)=>['label'=>$row['campus'],'total'=>$row['total'],'new'=>$row['new_total']],$statistics['rows']);
            @endphp
            <div id="gepGraphLevelPanel" role="tabpanel" aria-labelledby="gepGraphLevelTab" data-gep-statistics-panel="level">@include('gep._dashboard-statistics-chart',['points'=>$levelPoints])</div>
            <div id="gepGraphCampusPanel" role="tabpanel" aria-labelledby="gepGraphCampusTab" data-gep-statistics-panel="campus" hidden>@include('gep._dashboard-statistics-chart',['points'=>$campusPoints])</div>
        </div>
        <div class="gep-dash-breakdown-heading"><h3>Campus and level breakdown</h3></div>
        <div class="gep-dash-summary-scroll" role="region" aria-label="Student statistics by campus and level">@include('gep._student-statistics-summary-table',['fitToPage'=>true])</div>
        <div class="gep-dash-summary-cards">
            @foreach([...$statistics['rows'],['campus'=>'Grand Total','cells'=>$statistics['columnTotals'],'newCells'=>$statistics['columnNewTotals'],'total'=>$statistics['grandTotal'],'new_total'=>$statistics['grandNewTotal']]] as $summaryRow)
            <section @class(['gep-dash-summary-campus','is-grand-total'=>$loop->last]) aria-label="{{ $summaryRow['campus'] }} statistics">
                <header><strong>{{ $summaryRow['campus'] }}</strong><span>Total: <b>{{ number_format($summaryRow['total']) }}</b><small>New: {{ number_format($summaryRow['new_total']) }}</small></span></header>
                <dl>@foreach($statistics['columns'] as $i=>$level)<div><dt>{{ $level }}</dt><dd>{{ number_format($summaryRow['cells'][$i]) }}<small>New: {{ number_format($summaryRow['newCells'][$i]) }}</small></dd></div>@endforeach</dl>
            </section>
            @endforeach
        </div>
        <p class="gep-dash-subtitle mt-3 mb-0">Counts include active, completed, and graduated students. Pending and withdrawn students are excluded. Levels follow GEP Level Settings order.@if(!$termId) All terms adds the counts from each selected term.@endif</p>
    </div>
</section>
<div class="gep-dash-main-grid gep-dash-insights">
    <section class="gep-dash-panel"><div class="gep-dash-heading"><div><span class="gep-dash-kicker">LEARNING JOURNEY</span><h2>Students by term</h2></div><span class="gep-dash-tag">{{ $yearLabel }}</span></div><p class="gep-dash-subtitle">Enrollment counts for each term, excluding withdrawn enrollments. Campus filter applies.</p>
        @php($peak=max(1,$trend->max('total')??0))
        @if($trend->sum('total'))<div class="gep-dash-chart" role="img" aria-label="Students by term: {{ $trend->map(fn($r)=>$r['label'].': '.$r['total'])->join(', ') }}">@foreach($trend as $point)<div class="gep-dash-chart-column"><strong>{{ number_format($point['total']) }}</strong><div class="gep-dash-chart-track"><span @class(['is-selected'=>$point['selected']]) style="height:{{ $point['total']*100/$peak }}%"></span></div><span>{{ $point['label'] }}</span></div>@endforeach</div>@else<div class="gep-dash-empty"><i class="ti ti-chart-bar"></i>No enrollment data for this selection.</div>@endif
    </section>
    <section class="gep-dash-panel"><div class="gep-dash-heading"><div><span class="gep-dash-kicker">STUDENT COMMUNITY</span><h2>Gender overview</h2></div><i class="ti ti-users text-secondary"></i></div>
        <p class="gep-dash-subtitle">Excludes withdrawn enrollments. All terms adds the records from each term.</p>
        @php($total=max(1,$genderMetrics['students']))
        <div class="gep-dash-gender-chart"><div class="gep-dash-donut" style="background:conic-gradient(var(--dash-blue) 0 {{ $genderMetrics['male']*100/$total }}%,var(--dash-violet) {{ $genderMetrics['male']*100/$total }}% {{ ($genderMetrics['male']+$genderMetrics['female'])*100/$total }}%,var(--tblr-border-color,#e5eaf2) 0)" role="img" aria-label="Male {{ $genderMetrics['male'] }}, female {{ $genderMetrics['female'] }}, unspecified {{ $genderMetrics['unknown_gender'] }}"><div><strong>{{ number_format($genderMetrics['students']) }}</strong><span>students</span></div></div></div>
        <div class="gep-dash-legend">@foreach(['male'=>['Male','blue'],'female'=>['Female','violet'],'unknown_gender'=>['Unspecified','gray']] as $key=>[$label,$color])<div><span class="gep-dash-dot" style="background:var(--dash-{{ $color }})"></span><span>{{ $label }}</span><strong>{{ number_format($genderMetrics[$key]) }}</strong><small>{{ round($genderMetrics[$key]*100/$total,1) }}%</small></div>@endforeach</div>
    </section>
</div>
<div class="gep-dash-main-grid gep-dash-insights">
    <section class="gep-dash-panel"><div class="gep-dash-heading"><div><span class="gep-dash-kicker">CAMPUS SNAPSHOT</span><h2>Enrollment by campus</h2></div><i class="ti ti-building text-secondary"></i></div>
        <div class="table-responsive"><table class="table gep-dash-table"><thead><tr><th>Campus</th><th>Students</th><th>Active</th><th>New</th><th>Completed</th><th>Withdrawn</th></tr></thead><tbody>@forelse($campusRows as $row)<tr><td><span class="gep-dash-campus-icon"><i class="ti ti-school"></i></span><strong>{{ $row['label'] }}</strong></td><td>{{ number_format($row['total']) }}</td><td>{{ number_format($row['active']) }}</td><td>{{ number_format($row['new']) }}</td><td>{{ number_format($row['completed']) }}</td><td>{{ number_format($row['withdrawn']) }}</td></tr>@empty<tr><td colspan="6" class="text-center text-secondary py-4">No campus enrollments to display.</td></tr>@endforelse</tbody></table></div>
    </section>
    <section class="gep-dash-panel"><div class="gep-dash-heading"><div><span class="gep-dash-kicker">PROGRAM MIX</span><h2>Students by level</h2></div><i class="ti ti-stairs-up text-secondary"></i></div>
        <p class="gep-dash-subtitle">Excludes withdrawn enrollments. All terms adds the records from each term.</p>
        @php($levelPeak=max(1,$levelRows->max('total')??0))
        <div class="gep-dash-levels">@forelse($levelRows as $row)<div><div class="d-flex justify-content-between mb-2"><span>{{ $row['label'] }}</span><strong>{{ number_format($row['total']) }}</strong></div><div class="gep-dash-level-track"><span style="width:{{ $row['total']*100/$levelPeak }}%"></span></div></div>@empty<div class="gep-dash-empty">No level data for this selection.</div>@endforelse</div>
    </section>
</div>
@include('gep._dashboard-staff')
<section class="gep-dash-panel"><div class="gep-dash-heading"><div><span class="gep-dash-kicker">ENROLLMENT ACTIVITY</span><h2>Recent enrollments</h2></div><a class="btn btn-sm btn-outline-primary" href="{{ route('gep.students.section',['studentSection'=>'enrollment']) }}">View enrollments<i class="ti ti-arrow-up-right ms-2"></i></a></div><p class="gep-dash-subtitle">Latest enrollment dates within your selection.</p>
    <div class="table-responsive"><table class="table gep-dash-table"><thead><tr><th>Student</th><th>Campus</th><th>Level</th><th>Term</th><th>Type</th><th>Status</th><th>Enrolled on</th></tr></thead><tbody>@forelse($recent as $row)<tr><td><strong>{{ $row->gepStudent->profile['full_name_en']??$row->gepStudent->profile['full_name_kh']??'Student' }}</strong><div class="small text-secondary">{{ $row->gepStudent->student_identifier }}</div></td><td>{{ $row->campus?->campus_name_en }}</td><td>{{ trim((string)$row->level?->short_name) ?: $row->level?->level_name }}</td><td>{{ $row->termAssignment?->term?->term_name }}</td><td>{{ ucfirst($row->student_type) }}</td><td><span class="gep-dash-status gep-dash-status-{{ $row->enrollment_status }}">{{ ucfirst($row->enrollment_status) }}</span></td><td class="text-nowrap">{{ $row->enrolled_on?->format('d-M-Y')??'—' }}</td></tr>@empty<tr><td colspan="7" class="text-center text-secondary py-4">No enrollments yet. Choose another term or start from GEP Student Enrollment.</td></tr>@endforelse</tbody></table></div>
</section>
