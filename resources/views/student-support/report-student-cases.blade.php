<section class="support-panel">
    <div class="support-panel-heading"><div><h2>Student Cases</h2><p>{{ $academicYears->firstWhere('id',(int)request('academic_year_id'))?->academic_year?:'All academic years' }} &middot; {{ number_format($studentCaseRows->total()) }} case(s)</p></div></div>
    <div class="table-responsive"><table class="table support-table"><thead><tr><th>No.</th><th>Case</th>@unless($studentReportFilters['selected'])<th>Student</th>@endunless<th>Concern</th><th>Status</th><th>Assigned To</th><th>Concerned Date</th><th>Action</th></tr></thead><tbody>
        @forelse($studentCaseRows as $case)
        <tr data-student-report-case="{{ $case->id }}"><td><span class="badge bg-primary-lt">{{ $studentCaseRows->firstItem()+$loop->index }}</span></td><td><strong>#{{ $case->id }}</strong><small>{{ ucfirst($case->kind) }}</small></td>
            @unless($studentReportFilters['selected'])<td><strong>{{ $case->student_name }}</strong><small class="khmer-text" lang="km">{{ $case->student_name_kh }}</small><small>{{ $case->student_code }} &middot; {{ $case->class_label }}</small></td>@endunless
            <td>{{ $case->title }}<small>{{ $case->category }}</small></td><td><span class="support-status status-{{ $case->status }}">{{ $case->status==='closed'?'Resolved':'In Progress' }}</span></td><td>{{ $case->assignee?->name??'Awaiting assignment' }}</td><td class="text-nowrap"><i class="ti ti-calendar me-1" aria-hidden="true"></i>{{ $case->occurred_on?->format('d M Y')??'—' }}</td><td><a class="btn btn-sm btn-outline-primary text-nowrap" href="{{ route('student-discipline.cases.show',$case) }}"><i class="ti ti-folder-open me-1" aria-hidden="true"></i>Open case</a></td>
        </tr>
        @empty<tr><td colspan="{{ $studentReportFilters['selected']?7:8 }}" class="support-empty">No cases match the selected academic year and student filters.</td></tr>@endforelse
    </tbody></table></div>
    {{ $studentCaseRows->links() }}
</section>
