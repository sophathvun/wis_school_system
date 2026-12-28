import { studentPhotoUrl } from './studentPhotoUrl.js';
import { formatStudentBirthplace } from './student-profile.js';
import birthplaceStyles from '../../css/components/student-profile-birthplace.css?raw';
const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, char => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
export const studentProfileMarkup = (student = {}) => {
    const photo = student.photo_path
        ? `<button type="button" class="btn p-0 border-0 student-profile-photo-view-trigger student-photo-view-trigger" data-photo-url="${escapeHtml(studentPhotoUrl(student))}" data-photo-title="${escapeHtml(student.full_name_en || student.student_id || "Student Photo")}" aria-label="View student photo"><img src="${escapeHtml(studentPhotoUrl(student))}" alt="Student photo" style="width:120px;height:160px;object-fit:cover;border-radius:.75rem;border:1px solid var(--tblr-border-color);cursor:zoom-in;"></button>`
        : `<div class="avatar avatar-xl" style="width:120px;height:160px;border-radius:.75rem;">${escapeHtml((student.full_name_en || student.student_no || "?").charAt(0).toUpperCase())}</div>`;
    const profileRow = (label, value) =>
        `<div class="d-flex align-items-start py-2"><div class="fw-semibold text-nowrap" style="flex:0 0 155px;">${label}</div><div class="fw-semibold text-center me-3" style="flex:0 0 12px;">:</div><div class="flex-fill">${value || "-"}</div></div>`;
    const date = student.date_of_birth
        ? new Date(`${String(student.date_of_birth).slice(0, 10)}T00:00:00`)
        : null;
    const profileDate =
        date && !Number.isNaN(date.getTime())
            ? `${String(date.getDate()).padStart(2, "0")}-${date.toLocaleString("en-US", { month: "short" })}-${date.getFullYear()}`
            : "-";
    const khmerDigits = "០១២៣៤៥៦៧៨៩";
    const khmerNumber = (value) =>
        String(Math.max(0, value))
            .split("")
            .map((digit) => khmerDigits[Number(digit)] ?? digit)
            .join("");
    const khmerMonths = [
        "មករា",
        "កុម្ភៈ",
        "មីនា",
        "មេសា",
        "ឧសភា",
        "មិថុនា",
        "កក្កដា",
        "សីហា",
        "កញ្ញា",
        "តុលា",
        "វិច្ឆិកា",
        "ធ្នូ",
    ];
    const profileDateKhmer =
        date && !Number.isNaN(date.getTime())
            ? `${khmerNumber(date.getDate())} ${khmerMonths[date.getMonth()]} ${khmerNumber(date.getFullYear())}`
            : "-";
    let age = "-";
    let ageEnglish = "-";
    if (date && !Number.isNaN(date.getTime())) {
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        let years = today.getFullYear() - date.getFullYear();
        let months = today.getMonth() - date.getMonth();
        let days = today.getDate() - date.getDate();
        if (days < 0) {
            months -= 1;
            days += new Date(
                today.getFullYear(),
                today.getMonth(),
                0,
            ).getDate();
        }
        if (months < 0) {
            years -= 1;
            months += 12;
        }
        age = `${khmerNumber(years)}ឆ្នាំ ${khmerNumber(months)}ខែ ${khmerNumber(days)}ថ្ងៃ`;
        ageEnglish = `${years} years ${months} months ${days} days`;
    }
    const birthplaceMarkup = (language) => `<div class="student-profile-birthplace"><span class="student-profile-birthplace-text">${escapeHtml(formatStudentBirthplace(student, language))}</span></div>`;
    const birthPlace = birthplaceMarkup("kh");
    const birthPlaceEn = birthplaceMarkup("en");
    return `<div class="text-center mb-4">${photo}</div><div class="student-profile-section-header row g-3 align-items-center mb-4"><div class="col-md-6"><div class="h3 mb-0 khmer-font-muol d-flex align-items-center gap-2"><img src="/flags/cambodia.svg" alt="Cambodia flag" style="width:24px;height:16px;object-fit:cover;">ប្រវត្តិរូបសិស្ស</div></div><div class="col-md-6"><div class="h3 mb-0 d-flex align-items-center gap-2"><img src="/flags/uk.svg" alt="United Kingdom flag" style="width:24px;height:16px;object-fit:cover;">STUDENT PROFILE</div></div></div><div class="row g-4"><div class="col-md-6"><div class="school-profile-khmer">${profileRow("អត្តលេខសិស្ស", escapeHtml(student.student_id || "-"))}${profileRow("ឈ្មោះ", escapeHtml(student.full_name_kh || "-"))}${profileRow("ភេទ", escapeHtml(student.gender_kh || "-"))}${profileRow("ថ្ងៃ ខែ ឆ្នាំកំណើត", `${escapeHtml(profileDateKhmer)}<div>អាយុ: ${age}</div>`)}${profileRow("ទីកន្លែងកំណើត", birthPlace)}${profileRow("សញ្ជាតិ", escapeHtml(student.nationality_country?.nationality_name_kh || "-"))}${profileRow("លេខទូរស័ព្ទ", escapeHtml(student.home_phone || "-"))}${profileRow("អ៊ីមែល", escapeHtml(student.email || "-"))}${profileRow("អាសយដ្ឋានបច្ចុប្បន្ន", escapeHtml(student.current_address_kh || "-"))}</div></div><div class="col-md-6"><div>${profileRow("Student ID", escapeHtml(student.student_id || "-"))}${profileRow("Name", escapeHtml(student.full_name_en || "-"))}${profileRow("Gender", escapeHtml(student.gender || "-"))}${profileRow("Date of Birth", `${escapeHtml(profileDate)}<div>Age: ${escapeHtml(ageEnglish)}</div>`)}${profileRow("Place of Birth", birthPlaceEn)}${profileRow("Nationality", escapeHtml(student.nationality_country?.nationality_name_en || "-"))}${profileRow("Phone", escapeHtml(student.home_phone || "-"))}${profileRow("Email", escapeHtml(student.email || "-"))}${profileRow("Current Address", escapeHtml(student.current_address_en || "-"))}</div></div></div>`;
};
export const studentFamilyMarkup = (student = {}) => {
    const members = (student.families || []).flatMap(
        (family) => family.members || [],
    );
    const parent = (type) =>
        members.find((member) => member.relationship_type === type) || {};
    const familyRow = (khmerLabel, englishLabel, khmerValue, englishValue) =>
        `<div class="student-profile-paired-row"><div class="d-flex align-items-start py-2 school-profile-khmer"><div class="fw-semibold text-nowrap" style="flex:0 0 155px;">${khmerLabel}</div><div class="fw-semibold text-center me-3" style="flex:0 0 12px;">:</div><div class="flex-fill">${escapeHtml(khmerValue || "-")}</div></div><div class="d-flex align-items-start py-2"><div class="fw-semibold text-nowrap" style="flex:0 0 155px;">${englishLabel}</div><div class="fw-semibold text-center me-3" style="flex:0 0 12px;">:</div><div class="flex-fill">${escapeHtml(englishValue || "-")}</div></div></div>`;
    const parentHeading = (khmer, english, extraClass = "") =>
        `<div class="student-profile-paired-row student-family-parent-heading ${extraClass}"><div class="parent-heading-box school-profile-khmer khmer-font-muol" style="background:#1e3a5f !important;color:#fff !important;padding:5px 8px;border-radius:4px;font-family:'Khmer OS Muol Light','Khmer OS Siemreap',sans-serif;font-weight:300;">${khmer}</div><div class="parent-heading-box" style="background:#1e3a5f !important;color:#fff !important;padding:5px 8px;border-radius:4px;font-family:Arial,sans-serif;font-weight:700;">${english}</div></div>`;
    const mother = parent("mother");
    const father = parent("father");
    const guardian = parent("guardian");
    const parentRows = (khmer, english, member) =>
        `${parentHeading(khmer, english)}${familyRow("ឈ្មោះម្ដាយ", "Mother's Name", member.full_name_kh, member.full_name_en)}${familyRow("មុខរបរ", "Occupation", member.occupation_kh || member.occupation, member.occupation_en || member.occupation)}${familyRow("សញ្ជាតិ", "Nationality", member.nationality_kh, member.nationality_en)}${familyRow("លេខទូរស័ព្ទ", "Phone Number", member.phone, member.phone)}${familyRow("កន្លែងការងារ", "Workplace", member.workplace, member.workplace)}`;
    const fatherRows = `${parentHeading("ឪពុក", "FATHER", "student-family-father-heading")}${familyRow("ឈ្មោះឪពុក", "Father's Name", father.full_name_kh, father.full_name_en)}${familyRow("មុខរបរ", "Occupation", father.occupation_kh || father.occupation, father.occupation_en || father.occupation)}${familyRow("សញ្ជាតិ", "Nationality", father.nationality_kh, father.nationality_en)}${familyRow("លេខទូរស័ព្ទ", "Phone Number", father.phone, father.phone)}${familyRow("កន្លែងការងារ", "Workplace", father.workplace, father.workplace)}`;
    const guardianRows = members.some((member) => member.relationship_type === "guardian")
        ? `${parentHeading("អាណាព្យាបាល", "GUARDIAN")}${familyRow("ឈ្មោះអាណាព្យាបាល", "Guardian's Name", guardian.full_name_kh, guardian.full_name_en)}${familyRow("មុខរបរ", "Occupation", guardian.occupation_kh || guardian.occupation, guardian.occupation_en || guardian.occupation)}${familyRow("សញ្ជាតិ", "Nationality", guardian.nationality_kh, guardian.nationality_en)}${familyRow("លេខទូរស័ព្ទ", "Phone Number", guardian.phone, guardian.phone)}${familyRow("កន្លែងការងារ", "Workplace", guardian.workplace, guardian.workplace)}`
        : "";
    return `<div class="student-profile-section-card"><div class="student-profile-section-card-header"><div class="student-profile-section-header row g-3 align-items-center"><div class="col-md-6"><div class="h3 mb-0 khmer-font-muol d-flex align-items-center gap-2"><img src="/flags/cambodia.svg" alt="Cambodia flag" style="width:24px;height:16px;object-fit:cover;">ព័ត៌មានអាណាព្យាបាល</div></div><div class="col-md-6"><div class="h3 mb-0 d-flex align-items-center gap-2"><img src="/flags/uk.svg" alt="United Kingdom flag" style="width:24px;height:16px;object-fit:cover;">PARENT INFORMATION</div></div></div></div><div class="student-profile-section-card-body"><div class="student-profile-paired-rows">${parentRows("ម្ដាយ", "MOTHER", mother)}${fatherRows}${guardianRows}</div></div></div>`;
};
export const printStudentProfile = (studentProfileContent, currentStudentProfile, studentProfileModal, reportLogoPath = '') => {
    if (!studentProfileContent?.innerHTML || !currentStudentProfile) return;
    const reportWindow = window.open(
        "",
        "student-profile-report",
        "width=900,height=700",
    );
    if (!reportWindow) return;
    const studentName =
        currentStudentProfile.full_name_en ||
        currentStudentProfile.student_id ||
        "Student";
    const reportLogo = reportLogoPath
        ? new URL(reportLogoPath, window.location.origin).href
        : "";
    const studentPhoto = currentStudentProfile.photo_url ? escapeHtml(currentStudentProfile.photo_url) : currentStudentProfile.photo_path
        ? `/storage/${escapeHtml(currentStudentProfile.photo_path)}`
        : "";
    const reportSource = document.createElement("div");
    reportSource.innerHTML = studentProfileContent.innerHTML;
    reportSource
        .querySelectorAll(".student-photo-siblings-row")
        .forEach((element) => element.remove());
    reportWindow.document
        .write(`<!doctype html><html><head><meta charset="utf-8"><title>Student Profile Report - ${escapeHtml(studentName)}</title><style>
        ${birthplaceStyles}
        @page { size: A4 portrait; margin: 12mm; }
        @font-face { font-family: 'Khmer OS Muol Light'; src: url('/fonts/khmer/KhmerOSmuollight.ttf') format('truetype'); font-weight: 300; }
        @font-face { font-family: 'Khmer OS Siemreap'; src: url('/fonts/khmer/KhmerOSsiemreap.ttf') format('truetype'); font-weight: 400; }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        body { margin: 0; color: #253858; font-family: Arial, sans-serif; font-size: 10pt; }
        .khmer-font-muol { font-family: 'Khmer OS Muol Light', 'Khmer OS Siemreap', sans-serif !important; font-weight: 300; }
        .school-profile-khmer { font-family: 'Khmer OS Siemreap', sans-serif !important; font-weight: 400; }
        .report-header { position: relative; display: flex; flex-direction: column; align-items: stretch; min-height: 190px; margin-bottom: 16px; padding: 10px 12px; border-bottom: 2px solid #1e3a5f; }
        .report-brand-row { display: flex; align-items: flex-start; justify-content: flex-start; min-height: 80px; }
        .report-logo { width: 260px; height: 80px; display: flex; align-items: center; justify-content: flex-start; }
        .report-logo img { max-width: 260px; max-height: 80px; object-fit: contain; }
        .report-photo-row { position: absolute; right: 16px; bottom: 16px; display: flex; justify-content: flex-end; align-items: center; }
        .report-student-photo { width: 110px; height: 140px; object-fit: cover; border: 1px solid #1e3a5f; border-radius: 5px; }
        .report-student-photo-placeholder { width: 110px; height: 140px; border: 1px solid #cbd5e1; border-radius: 5px; display: flex; align-items: center; justify-content: center; color: #94a3b8; font-size: 8pt; }
        .report-header h1 { width: 100%; padding: 0; box-sizing: border-box; }
        h1 { margin: 0; text-align: center; color: #1e3a5f; line-height: 1.35; }
        h1 .report-title-kh { display: block; font-family: 'Khmer OS Muol Light', 'Khmer OS Siemreap', sans-serif; font-size: 18pt; font-weight: 300; }
        h1 .report-title-en { display: block; font-family: Arial, sans-serif; font-size: 13pt; font-weight: 600; letter-spacing: .04em; }
        .student-profile-section-card { border: 1px solid #cbd5e1; border-radius: 8px; overflow: hidden; margin-bottom: 14px; page-break-inside: avoid; }
        .student-profile-section-card-header { padding: 10px 14px; border-bottom: 1px solid #cbd5e1; }
        .student-profile-section-card-body { padding: 12px 14px; }
        .student-profile-section-header { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .student-profile-section-header .h3, .student-profile-section-card-header > .h3 { margin: 0; font-size: 14pt; color: #1e3a5f; }
        .student-profile-section-header .h3 { gap: 14px !important; }
        .student-profile-section-header .h3 > img { margin-right: 12px !important; }
        .student-profile-paired-rows { display: flex; flex-direction: column; }
        .student-profile-paired-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 20px; padding: 0; }
        .student-profile-paired-row > .d-flex { display: flex; align-items: flex-start; min-width: 0; padding-top: 0 !important; padding-bottom: 0 !important; }
        .student-profile-paired-row .text-nowrap { flex: 0 0 130px !important; }
        .student-profile-paired-row > .student-profile-birthplace-row .text-nowrap { flex-basis: 110px !important; }
        .student-profile-paired-row .flex-fill { overflow-wrap: anywhere; }
        .student-family-parent-heading { align-items: center; gap: 20px; margin-top: 4px; margin-bottom: 6px; }
        .student-family-parent-heading > div { padding: 5px 8px; border-radius: 4px; background: #1e3a5f; color: #fff; font-weight: 700; }
        .student-family-parent-heading .school-profile-khmer { font-family: 'Khmer OS Muol Light', 'Khmer OS Siemreap', sans-serif !important; font-weight: 300; }
        .student-family-father-heading { border-top: 2px dotted #64748b; padding-top: 10px; margin-top: 10px; }
        .student-photo-siblings-row { display: flex; align-items: flex-start; gap: 16px; margin-bottom: 14px; }
        .student-photo-siblings-row > .student-siblings-section { flex: 1; }
        .student-sibling-list { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; }
        .student-sibling-card { display: flex; gap: 8px; padding: 8px; border: 1px solid #cbd5e1; border-radius: 6px; }
        .student-sibling-photo { width: 42px; height: 54px; object-fit: cover; }
        .student-sibling-info { min-width: 0; font-size: 8pt; }
        .student-sibling-name-kh, .student-sibling-name-en { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .student-profile-enrollment-table { width: 100%; border-collapse: collapse; }
        .student-profile-enrollment-table th, .student-profile-enrollment-table td { border-bottom: 1px solid #e2e8f0; padding: 6px; text-align: center; vertical-align: middle; }
        .badge { display: inline-block; padding: 3px 6px; border-radius: 4px; }
        .bg-success-lt { background: #dcfce7; color: #15803d; } .bg-warning-lt { background: #fef3c7; color: #b45309; } .bg-blue-lt { background: #dbeafe; color: #1d4ed8; } .bg-secondary-lt { background: #e2e8f0; color: #475569; }
        .btn { display: inline-block; text-decoration: none; border: 0; background: transparent; color: #2563eb; }
        .student-profile-photo-view-trigger { border: 0; background: transparent; }
        .student-profile-photo-view-trigger img { width: 90px !important; height: 120px !important; }
        .table-responsive { overflow: visible; }
        @media print { .student-profile-section-card { break-inside: avoid; } }
    </style></head><body><div class="report-header"><div class="report-brand-row"><div class="report-logo">${reportLogo ? `<img src="${escapeHtml(reportLogo)}" alt="School logo">` : ""}</div></div><h1><span class="report-title-kh">ប្រវត្តិរូបសិស្ស</span><span class="report-title-en">STUDENT PROFILE</span></h1><div class="report-photo-row">${studentPhoto ? `<img class="report-student-photo" src="${studentPhoto}" alt="Student photo">` : '<div class="report-student-photo-placeholder">Photo</div>'}</div></div>${reportSource.innerHTML}</body></html>`);
    reportWindow.document.close();
    reportWindow.addEventListener("afterprint", () => {
        reportWindow.close();
    });
    reportWindow.addEventListener("beforeunload", () => {
        window.focus();
        if (
            studentProfileModal &&
            !document.body.classList.contains("modal-open")
        ) {
            studentProfileModal.show();
        }
    });
    reportWindow.focus();
    Promise.all([reportWindow.document.fonts.ready,...Array.from(reportWindow.document.images,image=>image.decode?.().catch(()=>{}) || Promise.resolve())]).then(() => {
        if (reportWindow.closed) return;
        window.setTimeout(() => { if (!reportWindow.closed) reportWindow.print(); }, 300);
    });
};
