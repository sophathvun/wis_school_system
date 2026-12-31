<div class="table-responsive sd-case-list-wrap">
<table class="table support-table sd-case-list">
    <thead><tr><th scope="col">No.</th><th scope="col">Photo</th><th scope="col">Student Information</th><th scope="col">Case</th><th scope="col">Concern</th><th scope="col">Assigned To</th><th scope="col">Concerned Date</th><th scope="col">Action</th></tr></thead>
    <tbody>
    @forelse($records as $record)
        @php
            $placement=$casePlacements->get($record->enrollment_id);
            if($placement && (int)$placement->campus_id!==(int)$record->campus_id)$placement=null;
            $photo=$record->student_photo?:($program==='wis'?$placement?->student?->photo_path:($placement?->gepStudent?->photo_path?:$placement?->gepStudent?->student?->photo_path));
            $group=$program==='wis'?($placement?->session?->session_short_name?:$placement?->schoolGroup?->group_name):($placement?->group?->group_code?:$placement?->group?->session_name);
            $campusName=$campuses->firstWhere('id',$record->campus_id)?->campus_name_en;
            $history=$caseHistories->get($record->student_key,collect());
            $referralYear=$program==='wis'?$placement?->academic_year_id:$placement?->termAssignment?->academic_year_id;
            $canRefer=$placement && $referralYear && in_array($placement->enrollment_status,['active','completed']) && \App\Support\StudentSupportPermissions::allows($r->user(),'refer',(int)$record->campus_id);
        @endphp
        <tr>
            <td data-label="No."><span class="sd-number-badge">{{ $records->firstItem()+$loop->index }}</span><button type="button" class="sd-history-toggle" data-case-history-toggle aria-expanded="false" aria-controls="disciplineHistory{{ $record->id }}" aria-label="Expand discipline history for {{ $record->student_name }}"><i class="ti ti-chevron-down" aria-hidden="true"></i><span>History ({{ $history->count() }})</span></button></td>
            <td data-label="Photo"><span class="sd-case-student-photo">@if($photo)<img src="{{ $program==='wis'?app(\App\Services\StudentPhotoCloud::class)->pathUrl($photo):asset('storage/'.$photo) }}" alt="{{ $record->student_name }}" loading="lazy">@else<i class="ti ti-user" aria-hidden="true"></i><span class="visually-hidden">No student photo</span>@endif</span></td>
            <td data-label="Student Information" class="sd-case-student-info"><span class="badge bg-blue-lt">{{ $record->student_code }}</span><strong lang="km">{{ $record->student_name_kh?:'—' }}</strong><strong lang="en">{{ $record->student_name }}</strong><small>{{ implode(' - ',array_filter([$record->academic_label,$campusName,$record->class_label,$group])) }}</small></td>
            <td data-label="Case"><a class="sd-case-number" href="{{ route('student-discipline.cases.show',$record) }}">#{{ $record->id }}</a><small><span class="support-status status-{{ $record->status }}">{{ ucfirst(str_replace('_',' ',$record->status)) }}</span></small></td>
            <td data-label="Concern">{{ $record->title }}<small>{{ $record->category }}</small></td>
            <td data-label="Assigned To">{{ $record->assignee?->name??'Awaiting assignment' }}</td>
            <td data-label="Concerned Date"><span class="sd-case-concerned-date"><i class="ti ti-calendar" aria-hidden="true"></i>@if($record->occurred_on)<time datetime="{{ $record->occurred_on->toDateString() }}">{{ $record->occurred_on->format('d M Y') }}</time>@else<span>Not recorded</span>@endif</span></td>
            <td data-label="Action"><div class="sd-case-actions">@if($support->canRead($r->user(),$record))<a class="btn btn-sm btn-outline-primary" href="{{ route('student-discipline.cases.show',$record) }}"><i class="ti ti-folder-open me-1" aria-hidden="true"></i>Open case</a>@endif
                @if($canRefer)<button type="button" class="btn btn-sm btn-outline-primary" data-case-referral="{{ json_encode(['academic_year_id'=>$referralYear,'campus_id'=>$record->campus_id,'enrollment_id'=>$record->enrollment_id]) }}"><i class="ti ti-plus me-1" aria-hidden="true"></i>New Referral</button>@endif</div></td>
        </tr>
        <tr id="disciplineHistory{{ $record->id }}" class="sd-case-history-row" hidden><td colspan="8">
            <section class="sd-case-history" aria-label="Discipline history for {{ $record->student_name }}">
                <header class="sd-history-header"><div><h3><i class="ti ti-history me-2" aria-hidden="true"></i>Discipline History</h3><p>{{ $record->student_name }}</p></div><span class="sd-history-count">{{ $history->count() }} {{ $history->count()===1?'case':'cases' }}</span></header>
                <div class="sd-history-records">
                @foreach($history as $past)
                    @php
                        $pastPlacement=$casePlacements->get($past->enrollment_id);
                        if($pastPlacement && (int)$pastPlacement->campus_id!==(int)$past->campus_id)$pastPlacement=null;
                        $pastGroup=$program==='wis'?($pastPlacement?->session?->session_short_name?:$pastPlacement?->schoolGroup?->group_name):($pastPlacement?->group?->group_code?:$pastPlacement?->group?->session_name);
                        $pastPlacementLabel=implode(' - ',array_filter([$past->academic_label,$historyCampusNames->get($past->campus_id),$past->class_label,$pastGroup]));
                    @endphp
                    <article class="sd-history-item">
                        <header class="sd-history-record-heading"><div><span class="sd-history-case-id">#{{ $past->id }}</span><time datetime="{{ $past->occurred_on?->toDateString() }}">{{ $past->occurred_on?->format('d M Y') }}</time><span class="support-status status-{{ $past->status }}">{{ ucfirst(str_replace('_',' ',$past->status)) }}</span></div><a class="btn btn-sm btn-outline-primary" href="{{ route('student-discipline.cases.show',$past) }}" aria-label="Open case #{{ $past->id }}"><i class="ti ti-external-link me-1" aria-hidden="true"></i>Open Case</a></header>
                        <div class="sd-history-details">
                            <div><h4>Issue Case</h4><p class="sd-history-title">{{ $past->title }}</p><small>{{ $past->category }}</small>
                                @if($past->referral_data['issues']??[])
                                    <div class="d-flex flex-wrap gap-1 mt-2" aria-label="Specific issues">@foreach($past->referral_data['issues'] as $issue)@if($issue['name_en']??$issue['name_kh']??'')<span class="badge bg-blue-lt text-wrap text-start">{{ $issue['name_en']??$issue['name_kh'] }}</span>@endif @endforeach</div>
                                @endif
                            </div>
                            <div><h4>Issue Description</h4><p class="sd-history-text">{{ $past->description?:'No issue description recorded.' }}</p></div>
                            <div><h4>Additional Comment</h4><p class="sd-history-text">{{ $past->referral_data['additional_comment']??'No additional comment recorded.' }}</p></div>
                        </div>
                        <footer class="sd-history-record-footer"><span><i class="ti ti-school me-1" aria-hidden="true"></i>{{ $pastPlacementLabel }}</span><span><i class="ti ti-user-check me-1" aria-hidden="true"></i>{{ $past->assignee?->name??'Awaiting assignment' }}</span></footer>
                    </article>
                @endforeach
                </div>
            </section>
        </td></tr>
    @empty
        <tr><td colspan="8" class="support-empty"><i class="ti ti-inbox" aria-hidden="true"></i>No records match this selection.</td></tr>
    @endforelse
    </tbody>
</table>
</div>
{{ $records->links() }}
