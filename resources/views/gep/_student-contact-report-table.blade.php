<table class="table table-vcenter gep-report-table gep-contact-list-table mb-0">
    <thead><tr><th>No.</th><th>Photo</th><th>Student Information</th><th>Level</th><th>Contact Information</th></tr></thead>
    <tbody>
    @forelse($records as $enrollment)
        @php
            $student=$enrollment->gepStudent;
            $profile=$student->profile??[];
            $groupName=trim((string)$enrollment->group?->session_name);
            $groupCode=['Morning'=>'M','Afternoon'=>'A','Evening'=>'E'][$groupName]??$enrollment->group?->group_code??$groupName;
        @endphp
        <tr>
            <td class="text-center"><span class="badge bg-blue-lt text-blue gep-contact-number">{{ ($rowOffset??1)+$loop->index }}</span></td>
            <td class="text-center">
                @if($student->photo_url)
                    <img class="gep-contact-photo" src="{{ $student->photo_url }}" alt="Student photo: {{ $profile['full_name_en']??$student->student_identifier }}" loading="lazy" width="60" height="80">
                @else
                    <span class="gep-contact-photo gep-contact-photo-empty"><i class="ti ti-user" aria-hidden="true"></i><span class="visually-hidden">No student photo</span></span>
                @endif
            </td>
            <td>
                <div class="fw-semibold">{{ $student->student_identifier }}</div>
                <div class="d-flex align-items-center gap-2"><span class="school-profile-khmer">{{ $profile['full_name_kh']??'' }}</span>@if($enrollment->student_type==='new')<span class="badge bg-green-lt text-green">New</span>@endif</div>
                <div>{{ $profile['full_name_en']??'' }}</div>
                <div class="text-secondary">Gender: <span>{{ $profile['gender']??'—' }}</span></div>
            </td>
            <td>
                <div class="fw-semibold">{{ $enrollment->campus?->campus_name_en }}</div>
                <div class="text-secondary">{{ $termLabel }}</div>
                <div class="text-nowrap">{{ $enrollment->level?->level_name }} - {{ $enrollment->schoolClass?->class_name }} (Group: {{ $groupCode?:'—' }})</div>
                <span class="badge bg-blue-lt text-blue mt-1">{{ $enrollment->classType?->type_name?:'—' }}</span>
            </td>
            <td>
                <dl class="gep-contact-details">
                    <dt>Phone:</dt><dd>{{ $enrollment->contact_phones['home']?:'—' }}</dd>
                    <dt>Email:</dt><dd class="gep-contact-email">{{ $profile['email']??'—' }}</dd>
                    <dt>Mother Phone:</dt><dd>{{ $enrollment->contact_phones['mother']?:'—' }}</dd>
                    <dt>Father Phone:</dt><dd>{{ $enrollment->contact_phones['father']?:'—' }}</dd>
                </dl>
            </td>
        </tr>
    @empty
        <tr><td colspan="5" class="text-center py-5">No students match the selected filters.</td></tr>
    @endforelse
    </tbody>
</table>
