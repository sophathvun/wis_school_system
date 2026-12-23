<section class="card wmi-years-card" data-wmi-invigilators>
    <div class="card-header gap-3 flex-wrap"><span class="wmi-content-icon"><i class="ti ti-user-shield" aria-hidden="true"></i></span><h2 class="card-title mb-0">Assign Invigilators</h2>
        @if($invigilatorYear)
        <div class="ms-auto d-flex flex-wrap gap-2"><a class="btn btn-outline-light" href="{{ route('wmi-management.invigilators.download',[$invigilatorYear,'sample'=>1]) }}"><i class="ti ti-file-download me-1" aria-hidden="true"></i>Sample CSV (2 rows)</a>
            @if(\App\Support\WmiPermissions::current('settings.invigilators.export'))
            <a class="btn btn-outline-light" href="{{ route('wmi-management.invigilators.download',$invigilatorYear) }}">Export CSV</a>
            @endif
        </div>
        @endif
    </div>
    <div class="card-body">
        <p class="text-secondary">Assign two invigilators per room (slots 1 and 2). Present is the default. If absent, select or enter a substitute; the substitute appears on the envelope and attendance reports. Assign rooms and seats before assigning invigilators.</p>
        <form method="get" class="row g-3 mb-4" data-invigilator-filters><input type="hidden" name="tab" value="invigilators">
            <div class="col-md-4"><label class="form-label" for="invigilator-year">WMI Year</label><select class="form-select" id="invigilator-year" name="wmi_year_id" data-invigilator-filter="WMI Year">@foreach($invigilatorYears as $year)<option value="{{ $year->id }}" @selected($invigilatorYear?->id===$year->id)>WMI {{ $year->year }}</option>@endforeach</select></div>
            <div class="col-md-5"><label class="form-label" for="invigilator-center-filter">Exam Center</label><select class="form-select" id="invigilator-center-filter" name="wmi_exam_center_id" data-invigilator-filter="Exam Center"><option value="">All Exam Centers</option>@foreach($invigilatorCenters as $center)<option value="{{ $center->id }}" @selected(request('wmi_exam_center_id')==$center->id)>{{ $center->name }}</option>@endforeach</select></div>
        </form>
        @if($invigilatorYear)
        @php($invigilatorProfiles=$invigilatorPeople->map->only(['code','name','gender','phone','position','campus']))
        <script type="application/json" data-invigilator-people>@json($invigilatorProfiles)</script>
        <script type="application/json" data-invigilator-staff>@json($invigilatorStaff)</script>
        @php($invigilatorRoomOptions=$invigilatorRooms->map->only(['wmi_exam_center_id','room_no']))
        <script type="application/json" data-invigilator-rooms>@json($invigilatorRoomOptions)</script>
        @if(\App\Support\WmiPermissions::current('settings.invigilators.update'))
        <details class="mb-4 border rounded-3 p-3" data-invigilator-editor><summary class="fw-bold">Add / Edit Room Assignment</summary>
            <form class="row g-3 mt-1" method="post" action="{{ route('wmi-management.invigilators.save',$invigilatorYear) }}" data-invigilator-form>
                @csrf<input type="hidden" name="version" value="{{ $invigilatorYear->invigilator_version }}">
                <div class="col-md-6"><label class="form-label" for="invigilator-center">Exam Center</label><select class="form-select" name="exam_center" id="invigilator-center" data-invigilator-picker="Exam Center" required><option value="">Select Exam Center</option>@foreach($invigilatorCenters as $center)<option value="{{ $center->name }}" data-center-id="{{ $center->id }}">{{ $center->name }}</option>@endforeach</select></div>
                <div class="col-md-3"><label class="form-label" for="invigilator-room">Room</label><select class="form-select" name="room_no" id="invigilator-room" required><option value="">Select Room</option></select></div>
                <div class="col-md-3"><label class="form-label" for="invigilator-slot">Invigilator Slot</label><select class="form-select" name="slot" id="invigilator-slot" required><option value="1">1</option><option value="2">2</option></select></div>
                @foreach([''=>'Invigilator','substitute_'=>'Substitute'] as $prefix=>$heading)
                <div class="col-12" @if($prefix) data-invigilator-substitute hidden @endif><fieldset class="row g-3 border rounded-3 p-3 m-0" @if($prefix) disabled @endif>
                    <legend class="float-none w-auto px-2 fs-4">{{ $heading }}</legend>
                    <div class="col-md-6"><label class="form-label" for="{{ $prefix }}invigilator-existing">Select Existing / HRM Staff</label><select class="form-select" id="{{ $prefix }}invigilator-existing" data-invigilator-person="{{ $prefix }}" data-invigilator-picker="{{ $heading }}"><option value="">New / enter details below</option><optgroup label="WMI Invigilators">@foreach($invigilatorPeople as $person)<option value="person:{{ $person->code }}">{{ $person->code }} · {{ $person->name }}</option>@endforeach</optgroup><optgroup label="HRM Staff">@foreach($invigilatorStaff as $person)<option value="staff:{{ $person['code'] }}">{{ $person['name'] }} · {{ $person['campus'] }}</option>@endforeach</optgroup></select></div>
                    @foreach(['code'=>'Invigilator Code','name'=>'Name','gender'=>'Gender','phone'=>'Phone Number','position'=>'Position','campus'=>'Campus'] as $field=>$label)
                    <div class="col-md-{{ $field==='name'?6:4 }}"><label class="form-label" for="invigilator-{{ $prefix.$field }}">{{ $label }}</label>
                        @if($field==='gender')
                        <select class="form-select" name="{{ $prefix.$field }}" id="invigilator-{{ $prefix.$field }}" required><option value="">Select Gender</option><option value="M">Male</option><option value="F">Female</option></select>
                        @else
                        <input class="form-control" name="{{ $prefix.$field }}" id="invigilator-{{ $prefix.$field }}" maxlength="{{ ['code'=>60,'name'=>255,'phone'=>40,'position'=>150,'campus'=>150][$field] }}" @if($field==='phone') type="tel" @else type="text" @endif required @if($field==='code') placeholder="e.g. INV-001 or staff ID" pattern="[A-Za-z0-9][A-Za-z0-9_-]{0,59}" @endif>
                        @endif
                    </div>
                    @endforeach
                </fieldset></div>
                @if(!$prefix)
                <div class="col-md-4"><label class="form-label" for="invigilator-attendance">Attendance</label><select class="form-select" id="invigilator-attendance" name="attendance"><option value="present">Present</option><option value="absent">Absent</option></select></div>
                @endif
                @endforeach
                <div class="col-12 form-hint">Reuse the same code for an existing person. Saving updates that room slot; use Remove before moving a person to another room.</div>
                <div class="col-12 d-flex gap-2"><button type="submit" class="btn btn-primary">Save Assignment</button><button type="button" class="btn" data-invigilator-reset>Clear Form</button></div>
            </form>
        </details>
        @endif
        @if(\App\Support\WmiPermissions::current('settings.invigilators.import'))
        <details class="mb-4 border rounded-3 p-3"><summary class="fw-bold">Import Invigilators & Room Assignments</summary>
            <form class="mt-3" method="post" enctype="multipart/form-data" action="{{ route('wmi-management.invigilators.import',$invigilatorYear) }}" data-invigilator-import>
                @csrf<input type="hidden" name="version" value="{{ $invigilatorYear->invigilator_version }}">
                <p class="text-secondary">Use the sample CSV headers and exact exam center name for WMI {{ $invigilatorYear->year }}. One row = one room slot. Keep phone numbers as text to preserve leading zeros. For Absent, fill all substitute columns. All rows must pass validation before anything is saved.</p>
                <label class="form-label" for="invigilator-csv">CSV File (UTF-8, up to 2 MB / 1,000 rows)</label><input type="file" class="form-control mb-3" name="file" id="invigilator-csv" accept=".csv,.txt" required>
                <label class="form-check mb-3"><input type="checkbox" class="form-check-input" name="confirm" value="1" required><span class="form-check-label">I understand that matching room slots and invigilator codes will be updated.</span></label>
                <button class="btn btn-primary" type="submit">Import CSV</button>
            </form>
        </details>
        @endif
        @else
        <div class="alert alert-info">Create a WMI year first.</div>
        @endif
    </div>
    <div class="table-responsive"><table class="table table-vcenter"><thead><tr><th>No.</th><th>Exam Center / Room</th><th>Invigilator</th><th>Position / Campus</th><th>Attendance / Substitute</th><th>Action</th></tr></thead><tbody>
        @forelse($invigilatorAssignments as $assignment)
        @php($person=$assignment->person)
        @php($payload=['exam_center'=>$assignment->center->name,'room_no'=>$assignment->room_no,'slot'=>$assignment->slot,'attendance'=>$assignment->attendance]+$person->only(['code','name','gender','phone','position','campus']))
        @if($assignment->substitute)
            @foreach($assignment->substitute->only(['code','name','gender','phone','position','campus']) as $key=>$value)
                @php($payload['substitute_'.$key]=$value)
            @endforeach
        @endif
        <tr><td><span class="wmi-year-number">{{ $invigilatorAssignments->firstItem()+$loop->index }}</span></td><td>{{ $assignment->center->name }}<div class="mt-1">Room: <span class="badge bg-blue-lt">{{ $assignment->room_no }}</span> <span class="badge bg-secondary-lt">Slot {{ $assignment->slot }} / 2</span></div></td>
            <td><strong>{{ $person->name }}</strong> <span class="badge bg-{{ $person->gender==='F'?'pink':'blue' }}-lt">{{ $person->gender }}</span><div class="text-secondary">{{ $person->code }}</div><a href="tel:{{ $person->phone }}">{{ $person->phone }}</a></td><td>{{ $person->position }}<div class="text-secondary">{{ $person->campus }}</div></td>
            <td><span class="badge bg-{{ $assignment->attendance==='present'?'green':'red' }}-lt">{{ ucfirst($assignment->attendance) }}</span>
                @if($assignment->substitute)<div class="mt-1 small">Substitute: <strong>{{ $assignment->substitute->name }}</strong><br>{{ $assignment->substitute->phone }} · {{ $assignment->substitute->campus }}</div>@endif
            </td><td>
                @if(\App\Support\WmiPermissions::current('settings.invigilators.update'))
                <div class="d-flex gap-1"><button class="btn btn-sm btn-outline-primary" type="button" data-invigilator-edit='@json($payload)'>Edit</button><button class="btn btn-sm btn-outline-danger" type="button" data-invigilator-remove="{{ route('wmi-management.invigilators.remove',[$invigilatorYear,$assignment]) }}" data-version="{{ $invigilatorYear->invigilator_version }}">Remove</button></div>
                @endif
            </td></tr>
        @empty<tr><td colspan="6" class="text-center text-secondary py-4">No assignments yet. Add invigilators to slots 1 and 2 for each allocated room.</td></tr>@endforelse
    </tbody></table></div>
    @include('wmi._center-pagination',['records'=>$invigilatorAssignments,'defaultPageSize'=>'25','pageSizes'=>['all','25','50','75','100']])
</section>
