@if(session('student-transfer_success'))<div class="alert alert-success" role="status">{{ session('student-transfer_success') }}</div>@endif
<section class="card promotion-history-card">
    <div class="card-header flex-wrap gap-3">
        <h2 class="card-title">TRANSFER HISTORY</h2>
        <div class="ms-auto d-flex align-items-center flex-wrap gap-3">
            <span class="promotion-chip">{{ number_format($history->total()) }} transfers</span>
            <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#gep-student-transfer-modal" @disabled(!$canTransfer)><i class="ti ti-plus me-2"></i>New Transfer</button>
        </div>
    </div>
    <form method="GET" class="card-body border-bottom promotion-history-filters" data-history-filters>
        <div class="scholarship-field"><label for="history-term">Academic year / term</label><select id="history-term" class="form-select" name="history_term"><option value="">All years / terms</option>@foreach($terms as $term)<option value="{{ $term->id }}" @selected(($historyFilters['history_term']??'')==$term->id)>{{ $term->academicYear->academic_year }} · {{ $term->term->term_name }}</option>@endforeach</select></div>
        <div class="scholarship-field"><label for="history-campus">Campus</label><select id="history-campus" class="form-select" name="history_campus"><option value="">All permitted campuses</option>@foreach($historyOptions['campuses'] as $campus)<option value="{{ $campus->id }}" @selected(($historyFilters['history_campus']??'')==$campus->id)>{{ $campus->campus_name_en }}</option>@endforeach</select></div>
        @foreach([['history_level','Level','levels','level_name'],['history_class','Class','classes','class_name'],['history_class_type','Class Type','types','type_name'],['history_group','Group','groups','session_name']] as [$key,$label,$list,$name])
            <div class="scholarship-field"><label for="{{ $key }}">{{ $label }}</label><select id="{{ $key }}" name="{{ $key }}" class="form-select"><option value="">All {{ strtolower($label) }}</option>@foreach($historyOptions[$list] as $item)<option value="{{ $item->id }}" @selected(($historyFilters[$key]??'')==$item->id)>{{ $item->$name }}</option>@endforeach</select></div>
        @endforeach
        <div class="scholarship-field"><label for="history-search">Search student</label><input type="search" id="history-search" name="history_search" class="form-control" maxlength="100" value="{{ $historyFilters['history_search']??'' }}"></div>
        <a class="btn btn-outline-secondary" href="{{ route('gep.students.section',['studentSection'=>'transfer']) }}">Reset</a>
    </form>
    <div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>No.</th><th>Photo</th><th>Student ID / Name</th><th>Transfer From</th><th>Transfer To</th><th>Action</th><th>Status</th><th>Transfer Date</th><th>Transferred By</th><th>Details</th></tr></thead><tbody>
    @forelse($history as $event)
    @php($student=$event->student) @php($from=$event->before['display']) @php($to=$event->after['display'])
    <tr><td><span class="badge bg-primary-lt text-nowrap">{{ $history->firstItem()+$loop->index }}</span></td>
    <td>@if($student?->photo_url)<img class="promotion-history-photo" src="{{ $student->photo_url }}" alt="" loading="lazy">@else<span class="promotion-avatar"><i class="ti ti-user"></i></span>@endif</td>
    <td><strong class="text-primary">{{ $student?->student_identifier??'-' }}</strong><div class="fw-semibold">{{ $student?->profile['full_name_en']??'Student' }}</div><small class="school-profile-khmer text-secondary">{{ $student?->profile['full_name_kh']??'' }}</small></td>
    @foreach([$from,$to] as $location)<td><strong>{{ $location['campus'] }} / {{ $location['term'] }}</strong><small class="d-block text-secondary">{{ $location['level'] }} / {{ $location['class'] }} / {{ $location['class_type'] }} / {{ $location['group'] }}</small></td>@endforeach
    <td><span class="badge bg-blue-lt text-nowrap">{{ $event->before['campus_id']==$event->after['campus_id']?'Class Transfer':'Campus Transfer' }}</span></td><td><span class="badge bg-green-lt">Completed</span></td>
    <td class="text-nowrap">{{ \Carbon\Carbon::parse($event->after['effective_on'])->format('d-M-Y') }}</td><td>{{ $event->transferred_by??'-' }}</td>
    <td><button type="button" class="btn btn-sm btn-outline-primary" data-student-transfer-details="{{ json_encode(['student'=>($student?->student_identifier??'').' / '.($student?->profile['full_name_en']??''),'from'=>implode(' / ',$from),'to'=>implode(' / ',$to),'transfer_date'=>$event->after['effective_on'],'reason'=>$event->after['reason'],'notes'=>$event->after['transfer_notes']??'','transferred_by'=>$event->transferred_by,'recorded_at'=>$event->created_at]) }}"><i class="ti ti-eye me-1"></i>View</button></td></tr>
    @empty<tr><td colspan="10"><div class="promotion-empty"><i class="ti ti-arrows-left-right"></i><h3>No transfer history yet</h3><p>Use New Transfer to move a student or selected classmates to another campus or class.</p></div></td></tr>@endforelse
    </tbody></table></div><div class="card-footer">{{ $history->links() }}</div>
</section>
