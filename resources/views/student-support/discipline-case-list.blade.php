<div class="table-responsive sd-case-list-wrap">
<table class="table support-table sd-case-list">
    <thead><tr><th scope="col">No.</th><th scope="col">Photo</th><th scope="col">Student Information</th><th scope="col">Case</th><th scope="col">Concern</th><th scope="col">Assigned To</th><th scope="col">Review</th><th scope="col">Action</th></tr></thead>
    <tbody>
    @forelse($records as $record)
        @php
            $placement=$casePlacements->get($record->enrollment_id);
            if($placement && (int)$placement->campus_id!==(int)$record->campus_id)$placement=null;
            $photo=$record->student_photo?:($program==='wis'?$placement?->student?->photo_path:($placement?->gepStudent?->photo_path?:$placement?->gepStudent?->student?->photo_path));
            $group=$program==='wis'?($placement?->session?->session_short_name?:$placement?->schoolGroup?->group_name):($placement?->group?->group_code?:$placement?->group?->session_name);
            $campusName=$campuses->firstWhere('id',$record->campus_id)?->campus_name_en;
        @endphp
        <tr>
            <td data-label="No."><span class="sd-number-badge">{{ $records->firstItem()+$loop->index }}</span></td>
            <td data-label="Photo"><span class="sd-case-student-photo">@if($photo)<img src="{{ asset('storage/'.$photo) }}" alt="{{ $record->student_name }}" loading="lazy">@else<i class="ti ti-user" aria-hidden="true"></i><span class="visually-hidden">No student photo</span>@endif</span></td>
            <td data-label="Student Information" class="sd-case-student-info"><span class="badge bg-blue-lt">{{ $record->student_code }}</span><strong lang="km">{{ $record->student_name_kh?:'—' }}</strong><strong lang="en">{{ $record->student_name }}</strong><small>{{ implode(' - ',array_filter([$record->academic_label,$campusName,$record->class_label,$group])) }}</small></td>
            <td data-label="Case"><a class="sd-case-number" href="{{ route('student-discipline.cases.show',$record) }}">#{{ $record->id }}</a><small><span class="support-status status-{{ $record->status }}">{{ ucfirst(str_replace('_',' ',$record->status)) }}</span></small></td>
            <td data-label="Concern">{{ $record->title }}<small>{{ $record->category }}</small><small>{{ ucfirst($record->priority) }} priority</small></td>
            <td data-label="Assigned To">{{ $record->assignee?->name??'Awaiting assignment' }}</td>
            <td data-label="Review">{{ $record->review_on?->format('d M Y')??'—' }}</td>
            <td data-label="Action">@if($support->canRead($r->user(),$record))<a class="btn btn-sm btn-outline-primary" href="{{ route('student-discipline.cases.show',$record) }}">Open case</a>@endif</td>
        </tr>
    @empty
        <tr><td colspan="8" class="support-empty"><i class="ti ti-inbox" aria-hidden="true"></i>No records match this selection.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
{{ $records->links() }}
