@if(!empty($referralDropdown))
<div class="support-student-picker sd-referral-student-dropdown sd-field" data-student-picker data-premium-student-field>
    <label class="form-label" id="referralStudentLabel" for="referralStudentToggle">Student <span class="text-danger">*</span></label>
    <div class="location-combobox">
        <button class="location-combobox-toggle" type="button" id="referralStudentToggle" data-student-dropdown-toggle aria-labelledby="referralStudentLabel referralStudentSelection" aria-haspopup="listbox" aria-expanded="false" aria-controls="referralStudentResults" aria-required="true" disabled>
            <span class="location-combobox-selected" id="referralStudentSelection" data-student-display>Select a student</span><i class="ti ti-chevron-down" aria-hidden="true"></i>
        </button>
        <div class="location-combobox-menu sd-student-menu" data-student-menu hidden>
            <div class="sd-student-search-heading"><i class="ti ti-search" aria-hidden="true"></i><span>Find a student</span></div>
            <input class="form-control location-combobox-search" type="search" data-student-query placeholder="Student ID, English or Khmer name" autocomplete="off" aria-label="Search students by ID or name" aria-controls="referralStudentResults" disabled>
            <div class="location-combobox-results" role="listbox" aria-label="Students" id="referralStudentResults" data-student-results></div>
            <small class="sd-student-search-status" role="status" data-student-selected>Select a student from the list.</small>
        </div>
    </div>
    <input type="hidden" name="enrollment_id" data-student-value required>
</div>
@else
<div class="support-span support-student-picker support-appointment-student-search" data-student-picker>
    <div class="sd-field"><label class="form-label" for="appointmentStudentSearch">Search student <span aria-hidden="true">*</span></label><input id="appointmentStudentSearch" class="form-control" type="search" data-student-query placeholder="Student ID, English or Khmer name" autocomplete="off" aria-label="Search student by ID or name" role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="appointmentStudentResults"><i class="ti ti-search support-appointment-search-icon" aria-hidden="true"></i></div>
    <input type="hidden" name="enrollment_id" data-student-value required>
    <div class="support-search-results" role="listbox" aria-label="Student results" data-student-results id="appointmentStudentResults" hidden></div>
    <small class="text-secondary" role="status" data-student-selected>Enter at least 2 characters, then select the student's academic year and class.</small>
</div>
<div class="support-span sr-appointment-student-card" data-appointment-student-card hidden aria-live="polite">
    <div class="sr-student-main">@include('student-support.referral-card-wave')<div class="sr-student-photo" data-appointment-photo></div><div class="sr-student-identity"><span class="sd-kicker">Student information</span><span class="sr-student-id" data-appointment-info="student_code"></span><strong lang="km" data-appointment-info="student_name_kh"></strong><strong data-appointment-info="student_name"></strong><p data-appointment-placement></p><div class="sr-appointment-case-numbers" data-appointment-case-numbers></div></div></div>
</div>
@endif
