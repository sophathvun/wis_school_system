<td data-label="G9 National Exams">
    @php($hasG9Details = collect($g9)->only(['exam_center','exam_date','room_number','seat_number'])->contains(fn($value) => filled($value)))
    <div class="exam-language-g9-history">
        <div class="school-profile-khmer fw-semibold text-nowrap">{{ $g9['exam_center'] ?: '—' }}</div>
        @if(filled($g9['province_kh']??'') || filled($g9['province_en']??''))<div class="school-profile-khmer small text-secondary mt-1">ខេត្ត/ក្រុង៖ {{ ($g9['province_kh']??'') ?: ($g9['province_en']??'') }}</div>@endif
        <div class="school-profile-khmer small mt-1">សម័យប្រឡង៖ {{ filled($g9['exam_date']) ? \App\Support\G9CandidateReport::khmerDate($g9['exam_date']) : '—' }}</div>
        <div class="school-profile-khmer small mt-1 text-nowrap">លេខបន្ទប់៖ {{ filled($g9['room_number']) ? $g9['room_number'] : '—' }} <span class="text-secondary mx-1">|</span> លេខតុ៖ {{ filled($g9['seat_number']) ? $g9['seat_number'] : '—' }}</div>
        @if(($g9['western_outcome']??null)==='failed' && !($g9['external_override']??false))
            <span class="badge bg-red-lt mt-2">Failed the G9 National Exams</span>
        @elseif(in_array($g9['western_outcome']??null,['pending','absent'],true) && !($g9['external_override']??false))
            <span class="badge bg-yellow-lt mt-2">{{ $g9['western_outcome']==='absent' ? 'Absent from the G9 National Exams' : 'G9 National Exam result pending' }}</span>
        @endif
        @if($g9['automatic'])
            <span class="badge bg-blue-lt mt-2" title="Filled from the student's most recent passed Western G9 exam record up to this academic year"><i class="ti ti-link me-1" aria-hidden="true"></i>Western G9</span>
        @elseif(filled($g9['school_name']??''))
            <div class="small text-secondary mt-2">Other School: {{ $g9['school_name'] }}</div>
        @endif
        @if(in_array((int)$enrollment->campus_id,$g9EditCampuses,true))
            <button class="btn btn-sm {{ $hasG9Details ? 'btn-success' : 'btn-danger' }} mt-2" type="button" data-g9-history-edit data-url="{{ route('g12-national-exams.exam-language.g9-history.save',$enrollment) }}" data-student="{{ $enrollment->student->student_id.' | '.$enrollment->student->full_name_kh.' | '.$enrollment->student->full_name_en }}" data-history="{{ json_encode($g9) }}"><i class="ti ti-edit me-1" aria-hidden="true"></i>{{ $hasG9Details ? 'Edit G9 Details' : 'Add G9 Details' }}</button>
        @endif
    </div>
</td>
