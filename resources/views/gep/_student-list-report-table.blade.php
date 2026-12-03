<table class="table table-vcenter gep-report-table mb-0">
    <thead><tr><th>No.</th><th>Student ID</th><th>Khmer Name / English Name</th><th>Gender</th><th>Date of Birth</th><th>Campus</th><th>Level</th><th>Class</th><th>Class Type</th><th>Group</th><th>Status</th></tr></thead>
    <tbody>@forelse($records as $enrollment)
        @php($profile=$enrollment->gepStudent->profile??[])
        <tr><td>{{ ($rowOffset??1)+$loop->index }}</td><td>{{ $enrollment->gepStudent->student_identifier }}</td><td><div class="d-flex align-items-center gap-2"><span class="school-profile-khmer">{{ $profile['full_name_kh']??'' }}</span>@if($enrollment->student_type==='new')<span class="badge bg-green-lt text-green">New</span>@endif</div><div>{{ $profile['full_name_en']??'' }}</div></td><td>{{ $profile['gender']??'' }}</td><td>{{ $profile['date_of_birth']??'' }}</td><td>{{ $enrollment->campus?->campus_name_en }}</td><td>{{ $enrollment->level?->level_name }}</td><td>{{ $enrollment->schoolClass?->class_name }}</td><td>{{ $enrollment->classType?->type_name }}</td><td>{{ $enrollment->group?->session_name }}</td><td>{{ ucfirst($enrollment->enrollment_status) }}</td></tr>
    @empty<tr><td colspan="11" class="text-center py-5">No students match the selected filters.</td></tr>@endforelse</tbody>
</table>
