<div data-wmi-results>
    <section class="card wmi-data-filters mb-3" data-wmi-filter-panel>
        <div class="card-header wmi-data-filter-header gap-3"><i class="ti ti-adjustments-horizontal fs-2" aria-hidden="true"></i><h2 class="card-title mb-0">Result Filters</h2><button type="button" class="btn btn-icon ms-auto wmi-navigation-toggle" data-wmi-filter-toggle aria-controls="wmiDataFilters" aria-expanded="true" aria-label="Collapse filters"><i class="ti ti-chevron-up" aria-hidden="true"></i></button></div>
        <div class="card-body" id="wmiDataFilters"><form method="get" class="wmi-data-filter-grid wmi-result-filter-grid" data-registration-filters>
            <input type="hidden" name="tab" value="result"><input type="hidden" name="per_page" value="{{ request('per_page','25') }}"><input type="hidden" name="sort" value="{{ $sort }}"><input type="hidden" name="direction" value="{{ $direction }}">
            @foreach([
                ['wmi_year_id','WMI Year',$resultYears->map(fn($y)=>['id'=>$y->id,'name'=>'WMI '.$y->year]),'Select WMI Year'],
                ['wmi_exam_center_id','Exam Center',$resultCenters->map(fn($c)=>['id'=>$c->id,'name'=>$c->name]),'All Exam Centers'],
                ['grade_contest','Grade Contest',collect([['id'=>'all','name'=>'All Contest Grades']])->concat($resultGrades->map(fn($g)=>['id'=>$g,'name'=>$g==='K'?'Kindergarten':$g])),'Select Grade Contest'],
                ['campus_study','Campus',$resultCampuses->map(fn($c)=>['id'=>$c,'name'=>$c]),'All Campuses'],
                ['room_no','Room',$resultRooms->map(fn($r)=>['id'=>$r,'name'=>'Room '.$r]),'All Rooms'],
                ['seat_no','Seat',$resultSeats->map(fn($s)=>['id'=>$s,'name'=>'Seat '.$s]),'All Seats'],
                ['candidate_id','Student Name',$resultStudents->map(fn($s)=>['id'=>$s->id,'name'=>$s->student_name]),'All Students'],
            ] as [$name,$label,$options,$empty])
            <div class="wmi-filter-field premium-form-field"><label class="form-label" for="result-{{ $name }}">{{ $label }}</label><select class="form-select" id="result-{{ $name }}" name="{{ $name }}" data-registration-filter="{{ $label }}"><option value="">{{ $empty }}</option>@foreach($options as $option)<option value="{{ $option['id'] }}" @selected((string)request($name)===(string)$option['id'])>{{ $option['name'] }}</option>@endforeach</select></div>
            @endforeach
        </form></div>
    </section>
    @include('wmi._result-summary')
    <section class="card wmi-years-card wmi-result-card">
        <div class="card-header gap-3 flex-wrap"><span class="wmi-content-icon"><i class="ti ti-chart-bar" aria-hidden="true"></i></span><h2 class="card-title mb-0">Result List</h2>@include('wmi._result-export-menu')</div>
        <div class="table-responsive"><table class="table table-vcenter mb-0 wmi-result-table"><thead><tr>
            @foreach(\App\Http\Controllers\WmiResultController::COLUMNS as $key=>$label)
            @php($nextDirection=$sort===$key&&$direction==='asc'?'desc':'asc')
            <th scope="col" aria-sort="{{ $sort===$key?($direction==='asc'?'ascending':'descending'):'none' }}"><a class="table-sort-button text-uppercase" href="{{ request()->fullUrlWithQuery(['sort'=>$key,'direction'=>$nextDirection,'page'=>1]) }}">{{ $label }} <span class="table-sort-icon" aria-hidden="true">{{ $sort===$key?($direction==='asc'?'↑':'↓'):'↕' }}</span></a></th>
            @endforeach
        </tr></thead><tbody>
            @forelse($resultRecords as $record)
            <tr>
                <td data-label="No."><span class="wmi-year-number">{{ $resultRecords->firstItem()+$loop->index }}</span></td>
                <td data-label="Student Name"><strong>{{ $record->student_name }}</strong> <span class="badge bg-{{ strtoupper($record->gender)==='F'?'pink':'blue' }}-lt">{{ $record->gender }}</span></td>
                <td data-label="Room">{{ $record->room_no??'—' }}</td>
                <td data-label="Seat">{{ $record->seat_no??'—' }}</td>
                <td data-label="Award">@include('wmi._award-label',['awardName'=>$record->award])
                    @if($record->top_scorer)
                    <span class="badge wmi-top-scorer-badge wmi-result-champion-badge"><i class="ti ti-trophy" aria-hidden="true"></i>Top Scorer</span>
                    @endif
                </td>
                <td data-label="School Name"><strong>{{ $record->school_name??'—' }}</strong><div class="text-secondary mt-1">{{ $record->campus_study?:'—' }} | {{ $record->current_grade?:'—' }}</div></td>
            </tr>
            @empty
            <tr><td colspan="6" class="text-center py-5 text-secondary">No saved results match these filters. Enter scores in Scoring or import the committee's results.</td></tr>
            @endforelse
        </tbody></table></div>
        @include('wmi._center-pagination',['records'=>$resultRecords,'defaultPageSize'=>'25','pageSizes'=>['all','25','50','75','100']])
    </section>
</div>
