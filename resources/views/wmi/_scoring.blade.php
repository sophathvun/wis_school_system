<div data-wmi-scoring>
<section class="card wmi-data-filters mb-3" data-wmi-filter-panel>
    <div class="card-header wmi-data-filter-header gap-3"><i class="ti ti-adjustments-horizontal fs-2" aria-hidden="true"></i><h2 class="card-title mb-0">Scoring Filters</h2><button type="button" class="btn btn-icon ms-auto wmi-navigation-toggle" data-wmi-filter-toggle aria-controls="wmiDataFilters" aria-expanded="true" aria-label="Collapse filters"><i class="ti ti-chevron-up" aria-hidden="true"></i></button></div>
    <div class="card-body" id="wmiDataFilters">
    <form method="get" class="wmi-data-filter-grid wmi-scoring-filter-grid" data-registration-filters>
        <input type="hidden" name="tab" value="scoring"><input type="hidden" name="per_page" value="{{ request('per_page','15') }}"><input type="hidden" name="sort" value="{{ $sort }}"><input type="hidden" name="direction" value="{{ $direction }}">
        @foreach([
            ['wmi_year_id','WMI Year',$scoringYears->map(fn($item)=>['id'=>$item->id,'name'=>'WMI '.$item->year]),'Select WMI Year'],
            ['wmi_exam_center_id','Exam Center',$scoringCenters->map(fn($item)=>['id'=>$item->id,'name'=>$item->name]),'All Exam Centers'],
            ['room_no','Room Number',$scoringRooms->map(fn($item)=>['id'=>$item,'name'=>'Room '.$item]),'All Rooms'],
            ['seat_no','Seat Number',$scoringSeats->map(fn($item)=>['id'=>$item,'name'=>'Seat '.$item]),'All Seats'],
            ['candidate_id','Student Name',$scoringStudents->map(fn($item)=>['id'=>$item->id,'name'=>$item->student_name]),'All Students'],
        ] as [$name,$label,$options,$empty])
        <div class="wmi-filter-field premium-form-field"><label class="form-label" for="scoring-{{ $name }}">{{ $label }}</label><select class="form-select" id="scoring-{{ $name }}" name="{{ $name }}" data-registration-filter="{{ $label }}"><option value="">{{ $empty }}</option>@foreach($options as $option)<option value="{{ $option['id'] }}" @selected((string)request($name)===(string)$option['id'])>{{ $option['name'] }}</option>@endforeach</select></div>
        @endforeach
    </form></div>
</section>
<section class="card wmi-years-card wmi-scoring-card">
    <div class="card-header"><span class="wmi-content-icon me-3"><i class="ti ti-pencil-check" aria-hidden="true"></i></span><h2 class="card-title mb-0">Scoring List</h2></div>
    <div class="table-responsive"><table class="table table-vcenter mb-0 wmi-scoring-table"><thead><tr>
        @foreach(\App\Http\Controllers\WmiScoringController::COLUMNS as $key=>$label)
        <th scope="col" aria-sort="{{ $sort===$key?($direction==='asc'?'ascending':'descending'):'none' }}"><button type="button" class="table-sort-button" data-scoring-sort="{{ $key }}"><span class="wmi-scoring-heading">@foreach(explode("|",match($key){"room_no"=>"Room|Number","seat_no"=>"Seat|Number","score_a"=>"Score|SEC. A","score_b"=>"Score|SEC. B","total_score"=>"Total|Score",default=>$label}) as $line)<span>{{ $line }}</span>@endforeach</span> <span class="table-sort-indicator" aria-hidden="true">{{ $sort===$key?($direction==='asc'?'↑':'↓'):'↕' }}</span></button></th>
        @endforeach
    </tr></thead><tbody>
    @forelse($scoringRecords as $record)
        <tr data-scoring-row>
            <td data-label="No."><span class="wmi-year-number">{{ $scoringRecords->firstItem()+$loop->index }}</span></td><td data-label="Room Number">{{ $record->room_no??'—' }}</td><td data-label="Seat Number">{{ $record->seat_no??'—' }}</td><td data-label="Student Name"><strong>{{ $record->student_name }}</strong></td><td data-label="Gender">{{ $record->gender }}</td><td data-label="Grade Contest">{{ $record->grade_contest }}</td>
            @foreach(['score_a'=>'A','score_b'=>'B'] as $field=>$section)<td class="wmi-score-value" data-label="Score SEC. {{ $section }}">@if(\App\Support\WmiPermissions::current('preliminary-round.scoring.update'))<input class="form-control wmi-score-input" type="number" min="0" max="100" step="0.01" data-inline-score="{{ $field }}" value="{{ $record->$field }}" aria-label="Score section {{ $section }} for {{ $record->student_name }}">@else{{ $record->$field===null?'—':(float)$record->$field }}@endif</td>@endforeach
            <td class="wmi-score-value" data-label="Total Score" data-inline-total>{{ $record->total_score===null?'—':(float)$record->total_score }}</td>
            <td data-label="Award">{{ $record->award??'—' }}</td><td data-label="School / Campus">{{ $record->school_name??'—' }}<div class="text-secondary mt-1">{{ $record->campus_study }}</div></td>
            <td data-label="Action">@if(\App\Support\WmiPermissions::current('preliminary-round.scoring.update'))<button type="button" class="btn btn-sm btn-primary mb-1" data-scoring-save>Save scores</button> <button type="button" class="btn btn-sm btn-outline-primary" data-scoring-edit data-record="{{ json_encode($record->only(['id','student_name','score_a','score_b','award','award_id','score_version']),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) }}" data-url="{{ route('wmi-management.scoring.update',$record) }}">Edit scores</button>@else<span class="text-secondary">View only</span>@endif</td>
        </tr>
    @empty<tr><td colspan="12" class="text-center py-5">{{ request('wmi_year_id')?'No candidates match these filters.':'Select a WMI Year to display candidates.' }}</td></tr>@endforelse
    </tbody></table></div>
    @include('wmi._center-pagination',['records'=>$scoringRecords])
</section>
@if(\App\Support\WmiPermissions::current('preliminary-round.scoring.update'))
<div class="modal modal-blur fade" id="wmiScoringModal" tabindex="-1" aria-labelledby="wmiScoringTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content wmi-year-modal">
    <div class="modal-header"><h2 class="modal-title" id="wmiScoringTitle">Edit scores</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <form data-scoring-form>@csrf<input type="hidden" name="_method" value="PUT"><input type="hidden" name="version">
    <div class="modal-body"><p class="fw-bold" data-scoring-student></p><div class="row g-3">
    @foreach(['score_a'=>'Score SEC. A','score_b'=>'Score SEC. B'] as $name=>$label)<div class="{{ $name==='award'?'col-12':'col-6' }}"><div class="wmi-modal-field"><label class="form-label" for="score-{{ $name }}">{{ $label }}</label><input class="form-control" id="score-{{ $name }}" name="{{ $name }}" @if($name==='award') type="text" maxlength="100" @else type="number" min="0" max="100" step="0.01" @endif></div></div>@endforeach
    <div class="col-12"><div class="wmi-modal-field"><label class="form-label" for="score-award">Award</label><select class="form-select" name="award_id" id="score-award"><option value="">No award</option>@foreach($scoringAwards as $award)<option value="{{ $award->id }}">{{ $award->name }}</option>@endforeach</select></div><small class="text-secondary">Choose an active award from Assign Award settings.</small></div>
    </div><p class="mt-3 mb-0">Total Score: <strong data-scoring-total>—</strong></p></div>
    <div class="modal-footer"><button type="button" class="btn" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save scores</button></div>
    </form>
</div></div></div>
@endif
</div>
