<section class="support-report-student-card" aria-label="Selected student information">
    <svg class="support-report-student-wave" viewBox="0 0 1000 200" preserveAspectRatio="none" aria-hidden="true"><path class="wave-back" d="M0,95 C180,25 340,200 570,160 C780,120 850,60 1000,100 L1000,200 L0,200Z"/><path class="wave-front" d="M0,80 C220,50 340,240 1000,165 L1000,200 L0,200Z"/></svg>
    <div class="support-report-student-photo">
        @if($student['photo_url'])<img src="{{ $student['photo_url'] }}" alt="{{ $student['name_en'] }}" data-case-photo>@endif
        <i class="ti ti-user" aria-hidden="true" data-case-photo-fallback @if($student['photo_url']) hidden @endif></i>
    </div>
    <div class="support-report-student-info"><h3>Student Information</h3><span class="badge bg-primary-lt">{{ $student['student_id']?:'—' }}</span><strong class="khmer-text" lang="km">{{ $student['name_kh']?:'—' }}</strong><strong lang="en">{{ $student['name_en']?:'—' }}</strong></div>
    <div class="support-report-student-enrollment"><h3>Enrollment</h3><strong>{{ $student['academic_year']?:'—' }}</strong><span>{{ $student['placement']?:'—' }}</span></div>
</section>
