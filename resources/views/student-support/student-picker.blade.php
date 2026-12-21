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
<div class="support-span support-student-picker" data-student-picker><label class="form-label">Student enrollment<input class="form-control" type="search" data-student-query placeholder="Search by student ID or name (at least 2 characters)" autocomplete="off" aria-label="Search student enrollment"></label><input type="hidden" name="enrollment_id" data-student-value required><div class="support-search-results" role="listbox" aria-label="Student results" data-student-results hidden></div><small class="text-secondary" role="status" data-student-selected>Select the student's academic year and class from the results.</small></div>
@endif
