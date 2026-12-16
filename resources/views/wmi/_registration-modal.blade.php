<div class="modal modal-blur fade wmi-registration-modal" id="wmiRegistrationModal" tabindex="-1" aria-labelledby="wmiRegistrationTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><form class="modal-content wmi-year-modal" data-registration-form>
    @csrf
    <div class="modal-header"><span class="wmi-content-icon me-3"><i class="ti ti-user-plus" aria-hidden="true"></i></span><h2 class="modal-title" id="wmiRegistrationTitle">Register WMI Student</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body">
        <div class="wmi-registration-layout">
            <aside class="wmi-registration-sidebar" aria-label="Student type">
                <div class="wmi-registration-sidebar-title">Register Student</div>
                <div class="wmi-source-options" role="radiogroup" aria-label="Student source">
                    <label><input class="visually-hidden" type="radio" name="student_source" value="western" checked><i class="ti ti-school" aria-hidden="true"></i><span>Western Student</span><i class="ti ti-chevron-right ms-auto" aria-hidden="true"></i></label>
                    <label><input class="visually-hidden" type="radio" name="student_source" value="other"><i class="ti ti-user-plus" aria-hidden="true"></i><span>Other School Student</span><i class="ti ti-chevron-right ms-auto" aria-hidden="true"></i></label>
                </div>
            </aside>
            <div class="wmi-registration-main">
                <div class="alert alert-danger" role="alert" data-registration-error hidden></div>
        <section data-western-fields class="wmi-registration-card">
            <h3 class="wmi-registration-card-title">Find Western Student</h3><div class="wmi-registration-card-body"><div class="wmi-form-grid wmi-lookup-grid">
                <div class="wmi-modal-field premium-form-field"><label class="form-label" for="wmiRegAcademicYear">Enrollment Academic Year</label><select class="form-select" id="wmiRegAcademicYear" data-registration-picker="Academic Year"><option value="">Select Academic Year</option>@foreach($registrationAcademicYears as $year)<option value="{{ $year->id }}" @selected($loop->first)>{{ $year->academic_year }}</option>@endforeach</select></div>
                <div class="wmi-modal-field premium-form-field"><label class="form-label" for="wmiRegLookupCampus">Campus</label><select class="form-select" id="wmiRegLookupCampus" data-registration-picker="Campus"><option value="">All Campuses</option>@foreach($registrationCampuses as $campus)<option value="{{ $campus->id }}">{{ $campus->campus_name_en }}</option>@endforeach</select></div>
                <div class="wmi-modal-field premium-form-field"><label class="form-label" for="wmiRegLookupGrade">Grade</label><select class="form-select" id="wmiRegLookupGrade" data-registration-picker="Grade"><option value="">Select Academic Year first</option></select></div>
                <div class="wmi-modal-field premium-form-field"><label class="form-label" for="wmiRegStudent">Student Name</label><select class="form-select" id="wmiRegStudent" data-wmi-student-picker disabled><option value="">Select Academic Year first</option></select></div>
            </div>
            <input type="hidden" name="enrollment_id">
        </div></section>
<section class="wmi-registration-card" data-student-information><h3 class="wmi-registration-card-title">Student Information</h3><div class="wmi-registration-card-body"><div class="wmi-form-grid">
            <div class="wmi-modal-field premium-form-field"><label class="form-label" for="wmiReg_student_name">Full Name (English) <span class="text-danger" data-other-fields hidden>*</span></label><input class="form-control" id="wmiReg_student_name" name="student_name" type="text" maxlength="255" data-snapshot></div>
            <div class="wmi-modal-field premium-form-field"><label class="form-label" for="wmiRegGender">Gender</label><select class="form-select" id="wmiRegGender" name="gender" data-registration-picker="Gender"><option value="">Select Gender</option><option value="M">Male</option><option value="F">Female</option></select></div>
            <div class="wmi-modal-field wmi-registration-birth-date" data-wmi-birth-date data-age-cutoff="{{ now('Asia/Phnom_Penh')->subYearsNoOverflow(3)->format('Y-m-d') }}">
                @include('wmi._setting-date', ['name'=>'date_of_birth','label'=>'Date of Birth','value'=>'','required'=>false])
                <small class="form-hint mt-2 d-block" data-birth-date-hint>Other-school students must be at least 3 years old.</small>
            </div>
            <div class="wmi-modal-field premium-form-field wmi-contact-field"><label class="form-label" for="wmiReg_phone_number">Phone Number <span class="text-danger">*</span></label><span class="wmi-contact-icon" aria-hidden="true"><i class="ti ti-phone"></i></span><input class="form-control" id="wmiReg_phone_number" name="phone_number" type="tel" required maxlength="40" autocomplete="tel"></div>
            <div class="wmi-telegram-field"><div class="wmi-modal-field premium-form-field wmi-contact-field"><label class="form-label" for="wmiReg_telegram_number">Telegram Number <span class="text-danger">*</span></label><span class="wmi-contact-icon" aria-hidden="true"><i class="ti ti-brand-telegram"></i></span><input class="form-control" id="wmiReg_telegram_number" name="telegram_number" type="tel" required maxlength="40"></div><label class="form-check mt-2 mb-0"><input class="form-check-input" type="checkbox" id="wmiRegTelegramSame"><span class="form-check-label">Same as Phone Number</span></label></div>
            <div class="wmi-modal-field premium-form-field"><label class="form-label" for="wmiReg_email_address">Email</label><input class="form-control" id="wmiReg_email_address" name="email_address" type="email" maxlength="255" autocomplete="email"></div>
            <div class="wmi-modal-field premium-form-field"><label class="form-label" for="wmiReg_current_grade">Current Grade</label><input class="form-control" id="wmiReg_current_grade" name="current_grade" type="text" maxlength="100" placeholder="e.g. 1A, 1, 2A, K3, K" data-snapshot></div>
            <div class="wmi-modal-field premium-form-field"><label class="form-label" for="wmiReg_campus_study">Campus Study</label><input class="form-control" id="wmiReg_campus_study" name="campus_study" type="text" maxlength="255" readonly data-snapshot></div>
            <div class="wmi-modal-field premium-form-field" data-western-only><label class="form-label" for="wmiRegWesternSchool">School Name</label><input class="form-control" id="wmiRegWesternSchool" type="text" value="WESTERN INTERNATIONAL SCHOOL" readonly aria-readonly="true"></div>
            <div class="wmi-modal-field premium-form-field" data-other-fields hidden><label class="form-label" for="wmiRegSchoolType">School Type <span class="text-danger">*</span></label><select class="form-select" id="wmiRegSchoolType" name="school_type" data-registration-picker="School Type">@forelse(collect(['Private','Public'])->filter(fn($type) => $registrationSchools->contains('school_type', $type)) as $type)<option value="{{ $type }}">{{ $type }}</option>@empty<option value="">Assign schools in Settings first</option>@endforelse</select></div>
            <div class="wmi-modal-field premium-form-field" data-other-fields hidden><label class="form-label" for="wmiRegSchool">School Name <span class="text-danger">*</span></label><select class="form-select" id="wmiRegSchool" name="wmi_school_id" data-registration-picker="School Name"><option value="">Select School</option>@foreach($registrationSchools as $school)<option value="{{ $school->id }}" data-school-type="{{ $school->school_type }}">{{ $school->name_en }}</option>@endforeach<option value="__other__">Other (School not listed)</option></select></div>
            <div class="wmi-modal-field premium-form-field" data-school-name-other hidden><label class="form-label" for="wmiRegSchoolNameOther">School Name (English) <span class="text-danger">*</span></label><input class="form-control text-uppercase" id="wmiRegSchoolNameOther" name="school_name_other" maxlength="255" placeholder="Enter School Name in English" autocapitalize="characters" disabled></div>
            <div class="wmi-modal-field premium-form-field" data-western-only><label class="form-label" for="wmiReg_student_name_kh">Full Name (Khmer)</label><input class="form-control" id="wmiReg_student_name_kh" name="student_name_kh" type="text" maxlength="255" data-snapshot></div>
        </div></div></section>
<section class="wmi-registration-card" data-other-fields data-registration-documents hidden>
    <h3 class="wmi-registration-card-title">Attached Documents <span class="text-danger">*</span></h3>
    <div class="wmi-registration-card-body">
        <p class="form-hint">At least one document is required. Attach a student ID card, birth certificate, or supporting documents showing the student's current grade level and date of birth.</p>
        <div class="wmi-reference-drop" data-registration-document-drop tabindex="0" role="button" aria-label="Upload, drop or paste reference documents">
            <i class="ti ti-cloud-upload" aria-hidden="true"></i><strong>Drag and drop reference documents here</strong><span>or click, paste, or upload files</span>
            <input class="visually-hidden" id="wmiRegDocuments" type="file" name="reference_documents[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf" disabled tabindex="-1" aria-label="Reference documents" aria-describedby="wmiRegDocumentsHint wmiRegDocumentsError">
        </div>
        <small class="form-hint d-block mt-2" id="wmiRegDocumentsHint">JPG, PNG, WebP or PDF. Up to 5 files, maximum 10 MB each. Images are saved as WebP below 50 KB; PDFs keep their original format.</small>
        <div class="alert alert-danger mt-2" id="wmiRegDocumentsError" role="alert" hidden></div>
        <p class="form-hint mt-2" data-registration-document-existing hidden></p>
        <div class="wmi-reference-previews" data-registration-document-previews></div>
    </div>
</section>
<section class="wmi-registration-card" data-registration-information><h3 class="wmi-registration-card-title">Registration Information</h3><div class="wmi-registration-card-body">        <div class="wmi-form-grid wmi-registration-details-grid">
            <div class="wmi-modal-field premium-form-field"><label class="form-label" for="wmiRegYear">WMI Year <span class="text-danger">*</span></label><select class="form-select" id="wmiRegYear" name="wmi_year_id" required data-registration-picker="WMI Year"><option value="">Select WMI Year</option>@foreach($registrationYears as $year)<option value="{{ $year->id }}" data-grade-zero-from="{{ $year->grade_zero_birth_from?->format('Y-m-d') }}">WMI {{ $year->year }}</option>@endforeach</select></div>
            <div class="wmi-modal-field premium-form-field"><label class="form-label" for="wmiRegExamAt">Exam At <span class="text-danger">*</span></label><select class="form-select" id="wmiRegExamAt" required data-registration-picker="Exam At" disabled><option value="">Select WMI Year first</option></select></div>
            <div class="wmi-modal-field premium-form-field" data-exam-center-display><label class="form-label" for="wmiRegCenterDisplay">Exam Center</label><input class="form-control" id="wmiRegCenterDisplay" type="text" readonly aria-readonly="true"></div>
            <div class="wmi-modal-field premium-form-field" data-exam-center-choice hidden><label class="form-label" for="wmiRegCenter">Exam Center <span class="text-danger">*</span></label><select class="form-select" id="wmiRegCenter" name="wmi_exam_center_id" required data-registration-picker="Exam Center"><option value="">Select Exam Center</option>@foreach($registrationCenters as $center)<option value="{{ $center->id }}" data-year="{{ $center->wmi_year_id }}" data-location="{{ trim($center->location) }}">{{ $center->name }}</option>@endforeach</select><div class="form-hint mt-2">Several exam centers use this location. Choose an exam center.</div></div>

            <div class="wmi-modal-field premium-form-field"><label class="form-label" for="wmiRegRegistrar">Campus Registered <span class="text-danger">*</span></label><select class="form-select" id="wmiRegRegistrar" disabled data-default-campus="{{ $registrationDefaultCampusId ?? 'online' }}" required data-registration-picker="Campus Registered"><option value="online" @selected(!$registrationDefaultCampusId)>Online</option>@foreach($registrationCampuses as $campus)<option value="{{ $campus->id }}" @selected((string) $registrationDefaultCampusId === (string) $campus->id)>{{ $campus->campus_name_en }}</option>@endforeach</select></div>
            <div class="wmi-modal-field premium-form-field"><label class="form-label" for="wmiRegContestGrade">Contest Grade <span class="text-danger">*</span></label><select class="form-select" id="wmiRegContestGrade" name="grade_contest" required data-registration-picker="Contest Grade"><option value="">Select Contest Grade</option>@foreach(\App\Http\Controllers\WmiRegistrationController::GRADES as $grade)<option value="{{ $grade }}">{{ $grade==='K'?'K (Grade 0)':$grade }}</option>@endforeach</select></div>
            <div class="wmi-modal-field premium-form-field wmi-registration-remark"><label class="form-label" for="wmiRegRemark">Remark</label><textarea class="form-control" id="wmiRegRemark" name="remark" rows="2" maxlength="2000"></textarea></div>
        </div>
</div></section>
        <p class="form-hint mt-3 mb-0">The WMI Committee assigns the WMI ID later. Exam dates, issue dates, certificates, and awarding details are managed in Settings.</p>
            </div>
        </div>
    </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit" data-registration-save><i class="ti ti-check me-2" aria-hidden="true"></i><span>Register Candidate</span></button></div>
</form></div></div>

