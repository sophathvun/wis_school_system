<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;

class HelpCenter
{
    public const CATEGORIES = [
        'student-support' => ['label'=>'Discipline & Counselling','icon'=>'ti-heart-handshake','description'=>'Referrals, discipline and counselling cases, appointments, follow-up, reports, and settings.'],
        'gep-start' => ['label'=>'Getting started with GEP','icon'=>'ti-compass','description'=>'Choose a GEP task and understand campus access.'],
        'gep-students' => ['label'=>'GEP Students','icon'=>'ti-users','description'=>'Enrollment, promotion, graduation, transfers, withdrawal, re-entry, ID cards, and CSV data.'],
        'gep-attendance' => ['label'=>'GEP Attendance','icon'=>'ti-calendar-check','description'=>'Daily attendance, approved leave, reports, and school calendars.'],
        'gep-settings' => ['label'=>'GEP Settings','icon'=>'ti-settings','description'=>'Academic years, terms, levels, classes, class types, and groups.'],
        'gep-reports' => ['label'=>'GEP Reports','icon'=>'ti-report-analytics','description'=>'GEP student lists, contact lists, statistics, and printing.'],
        'getting-started' => ['label'=>'Getting started','icon'=>'ti-compass','description'=>'Find your way around and understand access.'],
        'profile' => ['label'=>'My Profile','icon'=>'ti-user-circle','description'=>'Personal details, passwords, passkeys, QR name cards, and appearance preferences.'],
        'academic-reports' => ['label'=>'Academic Reports','icon'=>'ti-report-analytics','description'=>'Student lists, statistics, attendance sheets, MoEYS books, WIS certificates, labels, and photos.'],
        'g9' => ['label'=>'G9 National Exams','icon'=>'ti-school','description'=>'Candidates, scores, results, reports, and certificates.'],
        'g12' => ['label'=>'G12 National Exams','icon'=>'ti-certificate','description'=>'Exam records, assignments, grading, imports, reports, and collection.'],
        'attendance' => ['label'=>'Attendance','icon'=>'ti-calendar-check','description'=>'Subject sessions, daily records, approved leave, calendars, and reports.'],
        'administrator' => ['label'=>'Administrator','icon'=>'ti-shield-lock','description'=>'Users, roles, permissions, dashboards, branding, and database backups.'],
        'students' => ['label'=>'Students','icon'=>'ti-users','description'=>'Student records, enrollment, academic changes, family, documents, and admissions.'],
        'settings' => ['label'=>'Settings','icon'=>'ti-settings','description'=>'Academic periods, grades, classes, sessions, school details, and reference lists.'],
    ];

    public function catalog(): array
    {
        return [
            ...$this->studentSupportCatalog(),
            ...$this->gepCatalog(),
            'gep-reports-assign-signatories'=>['title'=>'Assign GEP report signatories','summary'=>'Select HRM preparers and approvers and check automatic positions for your campus.','category'=>'gep-reports','action'=>'assign-signatories','route'=>'gep.reports.section','route_params'=>['reportSection'=>'assign-signatories'],'keywords'=>'GEP report authorization prepared by approved by position HRM campus filter assign edit'],
            'gep-reports-graduated-certificates'=>['title'=>'Print GEP Graduation Certificates','summary'=>'Customize portrait certificates of completion and print confirmed GEP graduates.','category'=>'gep-reports','action'=>'graduated-certificates','route'=>'gep.reports.section','route_params'=>['reportSection'=>'graduated-certificates'],'keywords'=>'GEP graduation certificate completion frame portrait template course issue date number print PDF'],
            'gep-reports-customize-student-list'=>['title'=>'Customize a GEP student list','summary'=>'Select and reorder student, enrollment, and family columns, then export the list to Excel.','category'=>'gep-reports','action'=>'customize-student-list','route'=>'gep.reports.section','route_params'=>['reportSection'=>'customize-student-list'],'keywords'=>'GEP customize student list select columns reorder sort Excel family'],
            'gep-reports-student-photos'=>['title'=>'Print GEP student photos','summary'=>'Filter GEP students and print or download PDF photo sheets at 4×6 or 3×4 cm.','category'=>'gep-reports','action'=>'student-photos','route'=>'gep.reports.section','route_params'=>['reportSection'=>'student-photos'],'keywords'=>'GEP photos 4x6 3x4 print PDF student class campus'],
            'gep-reports-student-statistics'=>['title'=>'Use GEP Student Statistics (Summary)','summary'=>'Compare campus totals across GEP levels in their configured order, including new-student counts.','category'=>'gep-reports','action'=>'student-statistics','route'=>'gep.reports.section','route_params'=>['reportSection'=>'student-statistics'],'keywords'=>'GEP statistics summary campus level order new students total print Excel PDF'],
            'gep-reports-student-statistics-detail'=>['title'=>'Print GEP Student Statistics (Detail)','summary'=>'Review monthly class and session totals for one campus or all permitted campuses.','category'=>'gep-reports','action'=>'student-statistics-detail','route'=>'gep.reports.section','route_params'=>['reportSection'=>'student-statistics-detail'],'keywords'=>'GEP statistics detail monthly dropout cumulative old new female payment campus A4 print PDF'],
            'gep-reports-student-list'=>['title'=>'Print GEP Student Lists','summary'=>'Choose multiple levels and classes, or all levels, and print a separate list for each class.','category'=>'gep-reports','action'=>'student-list','route'=>'gep.reports.section','route_params'=>['reportSection'=>'student-list'],'keywords'=>'GEP student list multi level all levels classes A4 print PDF Excel new students'],
            'gep-reports-attendance-list'=>['title'=>'Print GEP Student Attendance Lists','summary'=>'Prepare blank monthly class registers using the WIS attendance-list format.','category'=>'gep-reports','action'=>'attendance-list','route'=>'gep.reports.section','route_params'=>['reportSection'=>'attendance-list'],'keywords'=>'GEP monthly attendance list level class group blank register A4 landscape Excel PDF'],
            'gep-reports-student-contact-list'=>['title'=>'Print GEP Student Contact Lists','summary'=>'Select one or multiple levels and classes, or all levels, and print each class on separate pages.','category'=>'gep-reports','action'=>'student-contact-list','route'=>'gep.reports.section','route_params'=>['reportSection'=>'student-contact-list'],'keywords'=>'GEP contact phone mother father multi level all levels classes A4 print PDF Excel'],
            'attendance-transfer'=>['title'=>'Import and export historical attendance','summary'=>'Preview daily attendance CSV files, import valid rows, and download records needing review.','category'=>'attendance','action'=>'transfer','route'=>'transfer.index','keywords'=>'historical attendance CSV import export E U T Student ID duplicates review progress history'],
            'reports-workflow'=>['title'=>'Find the right Academic Report','summary'=>'Choose among all 15 report tabs and prepare filters, previews, and exports.','category'=>'academic-reports','action'=>null,'route'=>'reports.index','keywords'=>'Reports Academic Reports overview print Excel PDF tabs'],
            ...$this->academicReportCatalog(),
            'profile-overview'=>['title'=>'Find your way around My Profile','summary'=>'Open your personal workspace, review account details, and understand its sections.','category'=>'profile','action'=>null,'route'=>'profile','keywords'=>'My Profile personal account staff information status avatar'],
            'profile-edit'=>['title'=>'Update your profile photo and sign-in details','summary'=>'Edit personal information, change your password, and choose your login method.','category'=>'profile','action'=>null,'route'=>'profile','keywords'=>'Edit Profile name gender date of birth phone email username password photo upload crop'],
            'profile-passkeys'=>['title'=>'Set up face or passkey login','summary'=>'Register a device, review saved passkeys, and remove a passkey you no longer need.','category'=>'profile','action'=>null,'route'=>'profile','keywords'=>'Face or Passkey Login Windows Hello Face ID device PIN security key current password'],
            'profile-name-card'=>['title'=>'Share and manage your QR name card','summary'=>'Preview your public contact card, control visibility, and regenerate its QR link.','category'=>'profile','action'=>null,'route'=>'profile','keywords'=>'My Name Card QR public contact vCard print share orientation background regenerate'],
            'profile-preferences'=>['title'=>'Personalize your appearance preferences','summary'=>'Choose color mode, theme colors, sidebar appearance, fonts, and other display options.','category'=>'profile','action'=>null,'route'=>'profile','keywords'=>'Preferences Theme Settings dark light color scheme sidebar font theme base radius reset My Dashboard'],
            'settings-workflow'=>['title'=>'Find the right Settings page','summary'=>'Understand the Settings menu and prepare shared school configuration in order.','category'=>'settings','action'=>'settings.view','route'=>null,'keywords'=>'overview setup configuration main menu submenus settings'],
            'settings-academic-years'=>['title'=>'Manage academic years and Summer periods','summary'=>'Create regular and Summer periods, set their lifecycle, and finish a Summer period.','category'=>'settings','action'=>'academic-years.view','route'=>'academic-years.index','keywords'=>'academic year AY Code started finished archived Summer 2026 dates'],
            'settings-grades'=>['title'=>'Configure grades and short names','summary'=>'Maintain grade names, abbreviations, display order, and availability.','category'=>'settings','action'=>'grades.view','route'=>'grades.index','keywords'=>'Nursery N K1 K2 K3 Grade 9 Grade 12 short name grade order'],
            'settings-classes'=>['title'=>'Maintain classes for student placement','summary'=>'Maintain class names, display order, and availability for student placement.','category'=>'settings','action'=>'classes.view','route'=>'classes.index','keywords'=>'class A B C N-A K1-A 12A enrollment placement'],
            'settings-sessions'=>['title'=>'Configure study sessions','summary'=>'Maintain session names and short names used in student enrollment.','category'=>'settings','action'=>'sessions.view','route'=>'sessions.index','keywords'=>'Morning Afternoon Full-Day M A III study group'],
            'settings-education-levels'=>['title'=>'Maintain education levels','summary'=>'Organize education-level names, abbreviations, and display order.','category'=>'settings','action'=>'education-levels.view','route'=>'education-levels.index','keywords'=>'kindergarten primary secondary education level order'],
            'settings-programs'=>['title'=>'Configure education programs','summary'=>'Create programs for the correct education level and optional academic year.','category'=>'settings','action'=>'programs.view','route'=>'programs.index','keywords'=>'program name code education level academic year'],
            'settings-school-information'=>['title'=>'Maintain school and campus information','summary'=>'Update school names, campus labels, addresses, contact details, and logos.','category'=>'settings','action'=>'school-info.view','route'=>'schoolInfo.index','keywords'=>'School Information campus English Khmer logo phone address Google Map'],
            'settings-locations'=>['title'=>'Maintain countries and address locations','summary'=>'Build the country, province, district, commune, and village hierarchy.','category'=>'settings','action'=>'locations.view','route'=>'locations.index','keywords'=>'country province city district commune village nationality phone code address birthplace'],
            'settings-occupations'=>['title'=>'Maintain occupation choices','summary'=>'Keep English and Khmer occupation names consistent for family records.','category'=>'settings','action'=>'occupations.view','route'=>'occupations.index','keywords'=>'occupation job employment parent family'],
            'settings-academic-tracks'=>['title'=>'Configure academic tracks','summary'=>'Maintain science streams, examination languages, codes, and grade scope.','category'=>'settings','action'=>'academic-tracks.view','route'=>'academic-tracks.index','keywords'=>'Grade 12 Science Social Science Khmer English academic track code'],
            'settings-withdrawal-reasons'=>['title'=>'Maintain student withdrawal reasons','summary'=>'Create reason labels, stable keys, and the display order used by withdrawal forms.','category'=>'settings','action'=>'withdrawal-reasons.view','route'=>'withdrawal-reasons.index','keywords'=>'withdraw student reason key active inactive order'],
            'settings-document-types'=>['title'=>'Configure student document types','summary'=>'Define document categories, stable keys, labels, and availability for uploads.','category'=>'settings','action'=>'student-document-types.view','route'=>'student-document-types.index','keywords'=>'Document Types student documents upload birth certificate transcript type key'],
            'getting-started'=>['title'=>'Get started with the school system','summary'=>'Navigation, filters, permissions, and finding help.','category'=>'getting-started','action'=>null,'route'=>null,'keywords'=>'help navigation access campus year Khmer ជំនួយ'],
            'g9-workflow'=>['title'=>'G9 examination workflow','summary'=>'Follow the process from candidate preparation to certificate receipt.','category'=>'g9','action'=>'view','route'=>'index','keywords'=>'overview checklist process ថ្នាក់ទី៩'],
            'g9-candidates'=>['title'=>'Find and prepare G9 candidates','summary'=>'Check candidate details, exam center, room, seat, and attendance.','category'=>'g9','action'=>'candidates','route'=>'candidates','keywords'=>'student seat room បេក្ខជន'],
            'g9-exam-language'=>['title'=>'Grade 9 exam language choices, forms and reports','summary'=>'Filter students, read summary cards, record exam language choices, and print or export forms and statistics.','category'=>'g9','action'=>'exam-language','route'=>'exam-language','keywords'=>'Select Exam Language Khmer English Not Exam Not Selected summary cards male female filters pagination parent address application checkbox guardian signature Grade 9 Print Excel PDF permission'],
            'g12-exam-language'=>['title'=>'Record Grade 12 exam language and stream choices','summary'=>'Record exam choices and G9 history, and print the matching Part-Time or Full-Day survey form.','category'=>'g12','action'=>'exam-language','route'=>'exam-language','keywords'=>'G12 Grade 12 Select Exam Language English Khmer Science Social Science Not Exam reason campus permission Print Survey Form Part-Time Full-Day Group A M III Track'],
            'g9-settings'=>['title'=>'Set exam center details and document dates','summary'=>'Configure year defaults, center overrides, locations, and issue dates.','category'=>'g9','action'=>'settings','route'=>'settings','keywords'=>'date lunar solar principal city province Result Issue Date កាលបរិច្ឆេទ'],
            'g9-eoy'=>['title'=>'Assign the end-of-year average','summary'=>'Select candidates, record EOY averages, and open score-card reports.','category'=>'g9','action'=>'eoy','route'=>'eoy-average','keywords'=>'EOY average annual score មធ្យមភាគ'],
            'g9-scoring'=>['title'=>'Enter scores and record absence','summary'=>'Enter subject marks and understand passed, failed, absent, and pending results.','category'=>'g9','action'=>'scoring','route'=>'scoring','keywords'=>'marks total letter grade attendance ពិន្ទុ អវត្តមាន'],
            'g9-results'=>['title'=>'Explore results, graphs, and statistics','summary'=>'Use filters and compare outcomes, letter grades, and subjects.','category'=>'g9','action'=>'results','route'=>'results','keywords'=>'graph English Khmer percentage passed failed និទ្ទេស លទ្ធផល'],
            'g9-reports'=>['title'=>'Print and export G9 result reports','summary'=>'Choose the right report and understand dates, totals, and page sizes.','category'=>'g9','action'=>'results','route'=>'results','keywords'=>'Print Excel PDF DoEYS WIS branch room subject បញ្ជី ស្ថិតិ'],
            'g9-certificates'=>['title'=>'Print and track certificates and student receipt','summary'=>'Print one certificate or a filtered batch, upload signed copies, record collection, and review imported history.','category'=>'g9','action'=>'certificates','route'=>'certificates','keywords'=>'certificate print provisional batch filters A4 received recipient WebP historical number សញ្ញាបត្រ'],
            'g9-certificate-numbers'=>['title'=>'Generate certificate numbers safely','summary'=>'Check eligibility, review numbering settings, and preserve issued numbers.','category'=>'g9','action'=>'certificates-number-manage','route'=>'certificates','keywords'=>'prefix serial numbering ៩២៥០០០១ generate'],
            'g9-imports'=>['title'=>'Import and export candidate data','summary'=>'Use the template, review a preview, and confirm an import.','category'=>'g9','action'=>'imports','route'=>'imports-exports','keywords'=>'Excel backup review template duplicates upload'],
            'g9-photos'=>['title'=>'Upload student photos in bulk','summary'=>'Preview photo matches before confirming a bulk upload.','category'=>'g9','action'=>'photos','route'=>'bulk-photos','keywords'=>'picture image student matching filename រូបថត'],
            'g12-workflow'=>['title'=>'G12 national examination workflow','summary'=>'Prepare exam records, assign centers, verify results, and track certificates.','category'=>'g12','action'=>'view','route'=>'index','keywords'=>'overview checklist ថ្នាក់ទី១២'],
            'g12-records'=>['title'=>'Manage G12 student exam records','summary'=>'Find students and maintain examination details separately from school profiles.','category'=>'g12','action'=>'records','route'=>'records','keywords'=>'student identity academic year campus create edit បេក្ខជន'],
            'g12-centers'=>['title'=>'Manage G12 exam centers','summary'=>'Create, edit, and activate centers for examination assignment.','category'=>'g12','action'=>'centers','route'=>'centers','keywords'=>'settings center ID active inactive មណ្ឌលប្រឡង'],
            'g12-assignments'=>['title'=>'Assign exam center, room, and seat','summary'=>'Check assignment totals and update each candidate’s examination location.','category'=>'g12','action'=>'assign-centers','route'=>'assign-centers','keywords'=>'room seat language selected class បន្ទប់ លេខតុ'],
            'g12-scoring'=>['title'=>'Enter G12 subject and overall grades','summary'=>'Record A–F subject grades, Score / Rank, and the overall Letter Grade.','category'=>'g12','action'=>'scoring','route'=>'scoring','keywords'=>'science social English Khmer marks ពិន្ទុ និទ្ទេស'],
            'g12-scoring-csv'=>['title'=>'Export and import G12 scoring CSV','summary'=>'Review a scoring spreadsheet before confirming grade updates.','category'=>'g12','action'=>'scoring','route'=>'scoring','keywords'=>'CSV Excel score import export preview'],
            'g12-ocr'=>['title'=>'Scan and review MoEYS result images','summary'=>'Upload a center’s images, inspect OCR matches, and confirm reviewed grades.','category'=>'g12','action'=>'scoring-ocr-upload','route'=>'scoring','keywords'=>'OCR Google Cloud Vision scan image unmatched review'],
            'g12-results'=>['title'=>'Review G12 results and result exports','summary'=>'Filter final outcomes and choose Grade A, result-list, or statistics reports.','category'=>'g12','action'=>'results','route'=>'results','keywords'=>'passed failed pending A F Print PDF Excel លទ្ធផល'],
            'g12-reports'=>['title'=>'Use G12 graphs and statistics','summary'=>'Explore the Reports workspace and export available graphs and tables.','category'=>'g12','action'=>'reports','route'=>'reports','keywords'=>'chart graph DoEYS statistics campus percentage ស្ថិតិ'],
            'g12-grade-a'=>['title'=>'Prepare Grade A certificates','summary'=>'Review eligible Grade A students, numbering, layout, and PDF output.','category'=>'g12','action'=>'reports','route'=>'reports','keywords'=>'A certificate editor frame issue date number សញ្ញាបត្រ'],
            'g12-certificates'=>['title'=>'Track G12 certificates and collection','summary'=>'Manage provisional and original certificates, school receipt, and student collection.','category'=>'g12','action'=>'certificates','route'=>'certificates','keywords'=>'soft hard MoEYS copy signed receipt received collected correction'],
            'g12-imports'=>['title'=>'Import G12 Excel records and review history','summary'=>'Match campuses and centers, inspect proposed changes, and confirm an import.','category'=>'g12','action'=>'imports','route'=>'imports','keywords'=>'MoEYS Excel template workbook duplicate backup'],
            'g12-photos'=>['title'=>'Preview and upload G12 student photos','summary'=>'Match images or ZIP contents to students and upload selected photos.','category'=>'g12','action'=>'photos','route'=>'photos','keywords'=>'photo ZIP image portrait replace bulk រូបថត'],
            'attendance-workflow'=>['title'=>'Understand the Attendance workflow','summary'=>'Choose subject attendance, daily attendance, leave, settings, or reports.','category'=>'attendance','action'=>'view','route'=>null,'keywords'=>'overview teacher admin student វត្តមាន'],
            'attendance-subject'=>['title'=>'Take and submit subject attendance','summary'=>'Open a scheduled session, mark each student, save a draft, and submit.','category'=>'attendance','action'=>'subject','route'=>'index','keywords'=>'teacher present absent late excused sick draft submit វត្តមានមុខវិជ្ជា'],
            'attendance-daily'=>['title'=>'Record admin daily attendance','summary'=>'Use P, E, U, and L, apply Present to blanks, and correct past records.','category'=>'attendance','action'=>'daily','route'=>'admin-daily','keywords'=>'autosave daily class missed periods absence E U P L អវត្តមាន'],
            'attendance-leave'=>['title'=>'Record and manage approved student leave','summary'=>'Record full or partial leave, attach approval, and shorten or cancel remaining leave.','category'=>'attendance','action'=>'daily','route'=>'admin-daily','keywords'=>'approved leave reason permission letter future excused ច្បាប់'],
            'attendance-calendar'=>['title'=>'Configure school days and public holidays','summary'=>'Set the year and campus calendar and understand scheduled subject sessions.','category'=>'attendance','action'=>'settings','route'=>'settings','keywords'=>'weekdays holidays schedule calendar Monday Friday ថ្ងៃឈប់សម្រាក'],
            'attendance-detail'=>['title'=>'View a student’s absent and late records','summary'=>'Select a student and date range in Stu. Attendance Detail.','category'=>'attendance','action'=>'detail','route'=>'reports','keywords'=>'Student Absent Record detail date range reason អវត្តមាន'],
            'attendance-statistics'=>['title'=>'Review Attendance Statistics','summary'=>'Compare attendance totals using the same year, campus, grade, and date range.','category'=>'attendance','action'=>'statistics','route'=>'reports','keywords'=>'statistics percentage totals daily students ស្ថិតិ'],
            'attendance-exports'=>['title'=>'Print and export attendance reports','summary'=>'Review filters and export student detail or statistics to Print, Excel, or PDF.','category'=>'attendance','action'=>'reports','route'=>'reports','keywords'=>'print Excel PDF report export download'],
            'attendance-corrections'=>['title'=>'Correct attendance and review its history','summary'=>'Reopen submitted sessions, edit past daily marks, and understand audit history.','category'=>'attendance','action'=>'view','route'=>null,'keywords'=>'reopen correction history audit delete locked version'],
            'admin-workflow'=>['title'=>'Administrator setup and access checklist','summary'=>'Plan users, roles, departments, campus access, and routine administration.','category'=>'administrator','action'=>'administrator.view','route'=>null,'keywords'=>'administrator setup security access admin អ្នកគ្រប់គ្រង'],
            'admin-users'=>['title'=>'Create and maintain user accounts','summary'=>'Manage account details, roles, campus assignment, and password changes.','category'=>'administrator','action'=>'super-admin','route'=>'users.index','keywords'=>'users account username email password campus active global'],
            'admin-roles'=>['title'=>'Create and maintain roles','summary'=>'Define reusable roles and understand their department and scope.','category'=>'administrator','action'=>'super-admin','route'=>'roles.index','keywords'=>'role code department global campus status'],
            'admin-department-permissions'=>['title'=>'Set permissions by department','summary'=>'Choose a department and configure its main menus, submenus, and actions.','category'=>'administrator','action'=>'settings.manage','route'=>'access-management.index','keywords'=>'Permissions by Dept Select Department Full Access search'],
            'admin-role-permissions'=>['title'=>'Set permissions by role','summary'=>'Select a role and department, then review and save its permission tree.','category'=>'administrator','action'=>'settings.manage','route'=>'access-management.index','keywords'=>'Permissions by Role Role Department Select Role main submenu'],
            'admin-user-permissions'=>['title'=>'Review inherited and additional user permissions','summary'=>'Inspect a user’s role and department access and assign additional permissions.','category'=>'administrator','action'=>'settings.manage','route'=>'access-management.index','keywords'=>'override inherited direct user campus Full Access denied'],
            'admin-permission-list'=>['title'=>'Find and report permission definitions','summary'=>'Search the Permission List and print or export access summaries.','category'=>'administrator','action'=>'settings.manage','route'=>'access-management.index','keywords'=>'Permission List code module action report Excel Print'],
            'admin-dashboards'=>['title'=>'Build and assign dashboard templates','summary'=>'Arrange sections and widgets and assign dashboard templates to users or roles.','category'=>'administrator','action'=>'super-admin','route'=>'dashboard-templates.index','keywords'=>'dashboard template widgets sections columns drag assignments'],
            'admin-branding'=>['title'=>'Update system branding and logos','summary'=>'Upload the correct sidebar, login, shortcut, report, and footer assets.','category'=>'administrator','action'=>'branding.view','route'=>'branding-settings.index','keywords'=>'branding logo favicon shortcut school footer theme image'],
            'admin-backups'=>['title'=>'Create and download database backups','summary'=>'Review storage, create SQL backups, and keep a secure external copy.','category'=>'administrator','action'=>'database-backups.view','route'=>'database-backups.index','keywords'=>'database backup SQL storage download delete restore'],
            'students-workflow'=>['title'=>'Find the right Student workspace','summary'=>'Understand all Student submenus and choose the correct enrollment or academic workflow.','category'=>'students','action'=>'students.view','route'=>null,'keywords'=>'student navigation overview workflow សិស្ស'],
            'students-search'=>['title'=>'Search students and verify their records','summary'=>'Find the right student using year, campus, class, and identity filters.','category'=>'students','action'=>'students.search.view','route'=>'searchStudent.index','keywords'=>'Search Students ID name phone enrollment ស្វែងរកសិស្ស'],
            'students-enrollment'=>['title'=>'Register and manage student enrollment','summary'=>'Create an enrollment and review student, family, class, and academic history.','category'=>'students','action'=>'students.enrollment.view','route'=>'studentEnrollment.index','keywords'=>'Student Enrollment new old family photo academic year ចុះឈ្មោះ'],
            'students-placement'=>['title'=>'Run a student placement test','summary'=>'Manage applicants, test forms, sessions, marking, results, and the enrollment queue.','category'=>'students','action'=>'placement-tests.view','route'=>'placement-tests.index','keywords'=>'Student Placement Test applicants questions scan publish passed admission'],
            'students-summer'=>['title'=>'Register Summer School students','summary'=>'Manage summer registrations and continue eligible students at Western.','category'=>'students','action'=>'summer-school.view','route'=>'summer-school.index','keywords'=>'Summer School convert continue enrollment family documents'],
            'students-families'=>['title'=>'Manage families, contacts, and siblings','summary'=>'Review shared family records and link the correct children and guardians.','category'=>'students','action'=>'families.view','route'=>'families.index','keywords'=>'Family Management parent guardian mother father phone siblings គ្រួសារ'],
            'students-promotion'=>['title'=>'Promote students to the next academic year','summary'=>'Review source enrollments and destination classes before applying promotion.','category'=>'students','action'=>'students.promotion.view','route'=>'studentPromotion.index','keywords'=>'Student Promotion next grade year history class batch'],
            'students-transfer'=>['title'=>'Transfer students between campuses or classes','summary'=>'Check the source and destination before applying a student transfer.','category'=>'students','action'=>'students.transfer.view','route'=>'studentTransfer.index','keywords'=>'Student Transfer campus class selected history reverse'],
            'students-graduation'=>['title'=>'Record student graduation','summary'=>'Choose the graduation scope, date, and certificate details and verify the outcome.','category'=>'students','action'=>'students.graduation.view','route'=>'studentGraduation.index','keywords'=>'Student Graduation Grade 12 certificate alumni scope'],
            'students-withdrawal'=>['title'=>'Request and review student withdrawal','summary'=>'Record a withdrawal request and distinguish pending requests from approved withdrawal.','category'=>'students','action'=>'students.view','route'=>'withdrawStudent.index','keywords'=>'Withdraw Student parent signed approve reject cancel reason'],
            'students-reentry'=>['title'=>'Re-enter an officially withdrawn student','summary'=>'Return an eligible student to a regular academic-year enrollment.','category'=>'students','action'=>'student-reentry.view','route'=>'student-reentry.index','keywords'=>'Student Re-entry withdrawn return source history effective date'],
            'students-id-cards'=>['title'=>'Generate and print student ID cards','summary'=>'Review student identity, generate QR links, and print individual or class cards.','category'=>'students','action'=>'student-id-card-qr.view','route'=>'student-id-card-qr.index','keywords'=>'Stu. ID Card QR code print template public link'],
            'students-documents'=>['title'=>'Upload and manage student documents','summary'=>'Choose the student and document type, then upload, preview, or download files.','category'=>'students','action'=>'student-documents.view','route'=>'student-documents.index','keywords'=>'Student Documents PDF JPG DOCX type title number attachment ឯកសារ'],
            'students-skipping'=>['title'=>'Prepare and approve a grade-skipping request','summary'=>'Create a draft, attach signed documents, and follow the saved approval flow.','category'=>'students','action'=>'student-skipping-grade.view','route'=>'student-skipping-grade.index','keywords'=>'Grade Skipping approval Central VP My Approvals archive parent signature'],
            'students-scholarship'=>['title'=>'Manage the WIS Scholarship examination','summary'=>'Follow exam setup, candidates, seating, scores, review, awards, and publication.','category'=>'students','action'=>'western-scholarship.view','route'=>'western-scholarship.index','keywords'=>'WIS Scholarship exam ranks award percentage certificate publish'],
            'students-data-transfer'=>['title'=>'Import and export student CSV data','summary'=>'Use separate files for student information, enrollment history, and family members.','category'=>'students','action'=>'student-data-transfer.view','route'=>'student-data-transfer.index','keywords'=>'Import Export Data Student ID CSV academic year failed rows template'],
        ];
    }

    public function articles(User $user,?string $program=null): array
    {
        $articles=[];
        foreach($this->catalog() as $slug=>$article){
            if($program==='gep'&&!str_starts_with($article['category'],'gep-')&&!in_array($article['category'],['profile','student-support'],true))continue;
            $permissions=match($article['category']){'g12'=>G12NationalExamPermissions::class,'attendance'=>AttendancePermissions::class,default=>G9NationalExamPermissions::class};
            if($article['category']==='student-support'){
                if(!StudentSupportPermissions::campuses($user,$article['action']))continue;
            }elseif($article['category']==='gep-start'){
                if(!isset(ProgramWorkspace::available($user)['gep']))continue;
            }elseif($article['category']==='gep-students'){
                if(!GepStudentPermissions::allows($user,$article['action']))continue;
            }elseif($article['category']==='gep-attendance'){
                if(!GepAttendancePermissions::allows($user,$article['action']))continue;
            }elseif($article['category']==='gep-settings'){
                if(!GepSettingsPermissions::allows($user,$article['action']))continue;
            }elseif($article['category']==='gep-reports'){
                if(!GepReportPermissions::allows($user,$article['action']))continue;
            }elseif($article['category']==='academic-reports'){
                if($article['action'] ? !AcademicReportPermissions::canView($user,$article['action']) : !AcademicReportPermissions::visibleTypes($user))continue;
            }elseif($article['category']==='administrator'){
                if(!$this->administratorAllows($user,$article['action']))continue;
            }elseif($article['category']==='students'){
                if(!$this->studentsAllows($user,$article['action']))continue;
            }elseif($article['category']==='settings'){
                if(!$this->settingsAllows($user,$article['action']))continue;
            }elseif($article['action']&&!$permissions::allows($user,$article['action']))continue;
            $body=file_get_contents(resource_path('help/'.$slug.'.md'));
            $articles[$slug]=$article+['slug'=>$slug,'body'=>$body,'route_prefix'=>str_starts_with($article['category'],'gep-')?'':match($article['category']){'g12'=>'g12-national-exams.','attendance'=>'attendance.','administrator','students','settings','profile','academic-reports','student-support'=>'',default=>'g9-national-exams.'},'minutes'=>max(1,(int)ceil(str_word_count($body)/180))];
        }
        return $articles;
    }

    private function studentSupportCatalog(): array
    {
        $guides=[
            'guide'=>['Discipline & Counselling Help Guide','Start here: choose the right workflow and understand Overview filters.','view','dashboard','overview active academic year campus Central staff school counselling directory'],
            'referrals'=>['Submit and assign a student referral','Find a student, record a concern, and send it for review.','referrals','referrals','new referral student photo parent guardian specific issues rich text attachments'],
            'cases'=>['Manage Discipline Cases','Filter cases, review student details, record meetings, and follow decisions.','discipline','discipline','case number status review consequence approval apply close'],
            'counselling'=>['Manage Counselling Cases and confidential notes','Work with assigned students and keep sensitive notes within authorized access.','counselling','counselling','confidential privacy assigned counsellor session notes'],
            'appointments'=>['Book and manage appointments','Search students, link a related case, add co-hosts, and check availability.','appointments','appointments','booking parent guardian time conflict buffer repeat reminder SweetAlert'],
            'calendar'=>['Use the appointment calendar','Navigate month, week, day, and agenda views and return to Today.','calendar','calendar','today calendar date staff meeting type status Cambodia time'],
            'plans'=>['Track support and follow-up plans','Assign measurable actions and review progress against due dates.','plans','plans','support goal responsible staff due date completed overdue'],
            'reports'=>['Print and export Discipline & Counselling reports','Choose the period and campus scope and understand report totals.','reports','reports','report documents campus summary consequences male female Excel PDF print'],
            'settings'=>['Configure Settings & Availability','Manage personal hours, campus booking rules, and school-wide policy lists.','view','settings','issue categories specific issues levels consequences status toggle pagination display order'],
            'access'=>['Understand campus access and troubleshoot missing actions','Check workspace, campus, permissions, and common save or booking problems.','view','dashboard','permission access missing button no students inactive consequence stale version errors'],
        ];
        $articles=[];
        foreach($guides as $slug=>[$title,$summary,$action,$section,$keywords]){
            $articles['discipline-'.$slug]=compact('title','summary','action','keywords')+['category'=>'student-support','route'=>'student-discipline.index','route_params'=>['section'=>$section]];
        }
        return $articles;
    }

    private function gepCatalog(): array
    {
        $articles=['gep-overview'=>['title'=>'Get started with GEP','summary'=>'Find the right student task, attendance register, setting, or report.','category'=>'gep-start','action'=>null,'route'=>null,'keywords'=>'GEP help guide start workspace campus permission']];
        $summaries=[
            'enrollment'=>'Register WIS and new students, check family information, and maintain term payment status.',
            'promotion'=>'Select source students and move them into the destination term and class.',
            'graduation'=>'Prepare Level 12 graduation records and confirm eligible students.',
            'transfer'=>'Move students between permitted campuses or classes and retain their history.',
            'withdrawal'=>'Record withdrawal dates and reasons for the selected students.',
            'reentry'=>'Return withdrawn students to a permitted destination placement.',
            'id-card'=>'Prepare GEP student QR ID cards and print the selected students.',
            'import-export'=>'Download CSV templates, prepare data, review imports, and export records.',
            'help-guide'=>'Follow the GEP student workflow from enrollment through graduation.',
        ];
        foreach(GepStudentPermissions::SECTIONS as $key=>$section){
            $articles['gep-students-'.$key]=['title'=>$key==='help-guide'?'GEP Student Help Guide':'Use '.$section['label'],'summary'=>$summaries[$key],'category'=>'gep-students','action'=>$key,
                'route'=>$key==='help-guide'?null:'gep.students.section','route_params'=>['studentSection'=>$key],'keywords'=>'GEP student '.$key.' '.$summaries[$key]];
        }
        foreach(['daily'=>['Record GEP daily attendance','view'],'records'=>['Review GEP attendance reports','view'],'settings'=>['Set the GEP attendance calendar','settings']] as $tab=>[$title,$action])
            $articles['gep-attendance-'.$tab]=['title'=>$title,'summary'=>GepAcademicPermissions::ATTENDANCE_SECTIONS[$tab]['label'].' instructions for your permitted GEP classes.','category'=>'gep-attendance','action'=>$action,'route'=>'gep.academic.index','route_params'=>['academicMenu'=>'attendance','tab'=>$tab],'keywords'=>'GEP attendance '.$tab.' present tardy excused unexcused leave calendar report'];
        foreach(GepSettingsPermissions::SECTIONS as $key=>$section)
            $articles['gep-settings-'.$key]=['title'=>'Use '.$section['label'],'summary'=>$section['description'],'category'=>'gep-settings','action'=>$key,'route'=>'gep.settings.section','route_params'=>['section'=>$key],'keywords'=>'GEP setup settings '.$key.' '.$section['description']];
        return $articles;
    }

    private function settingsAllows(User $user,string $action): bool
    {
        if($user->isSuperAdmin())return true;
        return $user->hasPermission('settings.view',$user->active_campus_id)
            && ($action==='settings.view'||$user->hasPermission($action,$user->active_campus_id));
    }

    private function academicReportCatalog(): array
    {
        $summaries = [
            'student-list'=>'Prepare class rosters and choose class scope and print format.',
            'student-contact-list'=>'Review parent and guardian contacts for the selected students.',
            'score-list'=>'Prepare quarterly score sheets with the required score columns.',
            'attendance-list'=>'Prepare monthly class attendance sheets for printing and export.',
            'student-statistics'=>'Compare student totals and new students by campus and grade.',
            'student-statistics-detail'=>'Review monthly class, session, gender, and withdrawal statistics.',
            'statistics-list-reports'=>'Export campus or Central statistics, transfer/drop records, and student lists for the selected period.',
            'withdrawn-students'=>'Filter withdrawal records by academic year, campus, and approval status.',
            'student-id-books-moeys'=>'Prepare MoEYS student ID books, covers, and saved list codes.',
            'moeys-sikkhakarik-book'=>'Prepare primary or secondary transcript covers and content.',
            'k3-certificate-wis'=>'Assign and preserve K3 WIS certificate numbers and prepare certificate content.',
            'g9-certificate-wis'=>'Assign and preserve G9 WIS certificate numbers and prepare certificate content.',
            'g12-certificate-wis'=>'Manage G12 WIS numbers, graduation confirmation, and certificate validity.',
            'moeys-id-number-book'=>'Select student information columns and sort a customized list.',
            'student-profile-label'=>'Prepare student file labels using the selected enrollment records.',
            'student-photo'=>'Print student photos in 3 x 4 or 4 x 6 layouts.',
        ];
        $articles=[];
        foreach(AcademicReportPermissions::REPORTS as $type=>$report){
            $articles['reports-'.$type]=[
                'title'=>'Use '.$report['label'], 'summary'=>$summaries[$type],
                'category'=>'academic-reports','action'=>$type,'route'=>'reports.index',
                'route_params'=>['type'=>$type],
                'keywords'=>'Reports Academic Reports '.$report['label'].' '.$type.' print preview export',
            ];
        }
        return $articles;
    }

    private function administratorAllows(User $user,string $action): bool
    {
        if($user->isSuperAdmin())return true;
        if($action==='super-admin'||!$user->hasPermission('administrator.view'))return false;
        return $user->hasPermission($action)||($action==='database-backups.view'&&$user->hasPermission('settings.manage'));
    }

    private function studentsAllows(User $user,string $action): bool
    {
        if($user->isSuperAdmin())return true;
        return match($action){
            'students.enrollment.view'=>(new StudentEnrollmentPermissions($user))->allows('view'),
            'summer-school.view'=>(new SummerSchoolPermissions($user))->allows('view'),
            'families.view'=>(new FamilyPermissions($user))->allows('view'),
            'placement-tests.view'=>PlacementTestPermissions::allows($user,'view'),
            'student-id-card-qr.view'=>StudentIdCardPermissions::allows($user,'view'),
            'student-skipping-grade.view'=>StudentSkippingGradePermissions::allows($user,'view'),
            'western-scholarship.view'=>ScholarshipPermissions::allows($user,'view'),
            default=>$user->hasPermission('students.view',$user->active_campus_id)&&$user->hasPermission($action,$user->active_campus_id),
        };
    }

    public function search(array $articles,string $query,string $category=''): array
    {
        $terms=preg_split('/\s+/u',mb_strtolower(trim($query)),-1,PREG_SPLIT_NO_EMPTY);
        return array_filter($articles,function($article)use($terms,$category){
            if($category!==''&&$article['category']!==$category)return false;
            $text=mb_strtolower($article['title'].' '.$article['summary'].' '.$article['keywords'].' '.$article['body']);
            foreach($terms as $term)if(!str_contains($text,$term))return false;
            return true;
        });
    }

    public function render(string $body): string
    {
        return Str::markdown($body,['html_input'=>'strip','allow_unsafe_links'=>false,'heading_permalink'=>['apply_id_to_heading'=>true,'insert'=>'none']]);
    }
}
