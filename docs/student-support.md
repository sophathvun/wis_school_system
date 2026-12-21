# Student Discipline & Counselling

The Overview staff directory lists current active HR profiles belonging to the School Counselling Department across all campuses, regardless of position. Department names School Counselling and School Counselling Department are accepted with case and surrounding whitespace normalized. Each staff profile is listed and counted once, using its primary campus or the first active campus assignment when no primary campus is recorded. The list sorts ascending by campus name, position name, then staff name. Campus summary cards use this same campus grouping. Its totals describe the current team, independently of the campus and academic-year filters on student cases and appointments. Contact details prefer work email; square photos reuse existing staff photo storage. Profiles do not need linked login accounts to appear in this directory.

The module is available from Student Affairs in WIS and from the GEP sidebar. It follows the currently selected workspace; campus access is checked on every read and write. Existing student, enrollment, family and user records are reused. There is no production data conversion.

## Deploy

1. Deploy application code and run `php artisan migrate --force`.
2. Build frontend assets with `npm ci` and `npm run build`, or deploy the built assets through the existing release process.
3. Grant the required **Student Discipline & Counselling** permissions on the Permission page. Migration and catalog repair do not grant access. Refreshing the foundation seeder preserves explicit grants for this module.
4. Open Settings & Availability in each workspace/campus to configure rooms, categories, opening hours, preparation time, and the default invitation text. Each host can also set personal hours and unavailable dates.
5. The existing Laravel scheduler must run `php artisan schedule:run` every minute. `student-support:reminders` runs every five minutes and creates private reminders displayed inside this module. This release does not send SMS, email, Telegram messages, or parent notifications.

All appointment form times are Cambodia time (`Asia/Phnom_Penh`), stored in UTC. Preparation time applies before and after both appointments. Weekly series are booked atomically: one unavailable occurrence rejects the whole series. Staff, student identities (including WIS-linked GEP students), and rooms are checked across both workspaces. Each occurrence can be rescheduled or cancelled separately.

## Access setup

Every user needs the relevant WIS/GEP workspace access, a permitted campus, and the module's View permission.

- Referral staff: Referrals + Submit student referrals. They see their own/assigned referrals, but submission does not grant access to the resulting confidential case.
- Discipline officer: Discipline view + Manage discipline cases. Add Plans, Documents, Assign, and Audit as needed.
- Counsellor: Counselling view + Manage assigned counselling cases. Counselling cases are restricted to the assigned counsellor unless the additional all-counselling-cases permission is granted. Confidential Notes is separate; case access is still required.
- Appointment host: Appointments + Manage own appointments. Hosts/co-hosts must have an authorized workspace and campus. Campus appointment management can be granted separately.
- Calendar viewer: Calendar permission shows neutral `Student meeting` entries unless the viewer has access to the actual appointment. It does not reveal students, attendee details, counselling case data, or private appointment links.
- Principal/reviewer: Discipline view + Approve discipline actions. Approval does not require counselling access or confidential-note access.
- Central/campus reports: Reports shows aggregate counts for permitted campuses. Identifiable Excel/PDF exports require Export and contain only accessible cases; confidential notes, session notes and referral descriptions are excluded.
- Printing, private documents, settings and audit history each require separate permissions.

Disciplinary actions must be approved before starting. Support actions do not require disciplinary approval. Case closure requires all recorded actions to be completed, a closure summary, and a reason. Cases can be reopened with a recorded reason. Notes are append-only and encrypted with the application's existing encryption key. Corrections are new notes. Attachments remain on the private local disk and require an authorized download route. There are no hard-delete endpoints.

## Screens

Module screens are sidebar submenus under Discipline & Counselling in both WIS and GEP. Visibility follows campus permissions, and case/appointment details keep their corresponding submenu active.

Overview, Referrals & Requests, Discipline Cases, Counselling Cases, Appointments & Meetings, Calendar (month/week/day/agenda), Support & Follow-up, Reports & Documents, Settings & Availability.

A case has Overview, Meetings & Decisions, Sessions & Notes, Actions & Plans, Documents and authorized History tabs. Appointment records support confirmation, check-in, completion, cancellation, no-show, attendance, outcomes, invitations, rescheduling and authorized schedule history.

## Structured discipline workflow

Apply `2026_12_21_000002_add_student_discipline_workflow.php` with the normal `php artisan migrate --force` deployment, then run `npm run build`. This migration is applied in the local development database. It creates configuration and meeting tables for both WIS and GEP and adds the Central policy permission without granting it automatically.

In Settings & Availability, authorized Central staff can configure issue categories, their specific issues, disciplinary levels, consequences and involved/referral roles. Grant View, Settings and **Manage school-wide discipline configuration (Central)**. English and Khmer labels are supported. Codes remain fixed; retire options instead of deleting them. DO-01 through DO-07 start inactive and may be enabled using their existing code names. Descriptions are optional. Central staff can update names, allowed levels, approval and document requirements.

In a case's Meetings & Decisions tab, record the incident and meeting dates, one category, multiple linked specific issues, the level and one consequence, involved staff/roles, parent contact, referral recipient, review date, notes and existing case documents. Parent contact via HR is labelled **Homeroom Teacher**. A parent-contact record does not send a notification, and a required parent meeting does not automatically book an appointment. Use Appointments & Meetings for scheduling. Referral recipients must already have case access; assign or hand over the case first when needed. Confidential session details belong in Confidential Notes.

Meetings retain the selected policy labels and requirements at the time they were saved. A consequence moves from Pending to Approved/Rejected and then Applied; only Applied consequences count in the campus summary. Cancellation requires a reason and preserves the audit trail. Pending or approved consequences block case closure. Approval permission is separate from case management permission. Upload required documents before recording the decision.

Reports & Documents includes the campus summary, filtered by academic year, campus, date range and case type. It counts distinct cases and students per campus, male/female/unknown totals, and each consequence code. A meeting date or application date in the range qualifies a case; consequence totals use application dates. A transferred student can count once at each campus. Print requires Print permission and PDF/Excel require Export permission for every selected campus. Excel row and column totals remain formulas. Confidential notes and meeting descriptions are excluded.

Forms use the system's searchable selects, floating labels and premium date/time pickers with Today controls. Behaviour and styling live in separate JavaScript and CSS files.

Settings & Availability uses a left-hand tab panel with the selected form on the right: My Availability, Campus Settings (when permitted), Issue Categories, Specific Issues, Disciplinary Levels, Consequences and Involved / Referral Roles. Collapse the navigation to an icon rail and expand it again with the header control; the browser remembers this preference. Arrow Up/Down and Home/End navigate the tabs. The active tab stays selected when changing campus or academic year. On smaller screens, the navigation sits above the form.

On a policy tab, select **Add New** to open a blank popup for that setting type. **Edit** opens the existing option in the same popup. The form shows category and consequence fields only when relevant. Cancel or Escape closes it; validation errors reopen the popup with the submitted values. These controls require the existing Central policy permission.

Status uses the same ON/OFF switch styling as Grade Settings. In the list, a click saves immediately and temporarily disables the switch while saving; failed saves keep the previous state. In Add/Edit, the switch changes the form value and saves with the form. Status changes require Central policy permission, check the current configuration version, and are recorded in the audit trail. Unconfigured consequences cannot be activated.

Student lookup searches current/non-deleted active or completed enrollment records and shows academic year/term/class so staff can select the correct placement. Case and appointment student information is snapshotted; subsequent enrollment changes do not erase historical records.

The New Referral popup has searchable Academic Year, Campus, Grade and Group filters. It defaults to the started academic year (latest year when none is started). Campus choices are limited to eligible enrollments in that year and campuses where the user can submit referrals; WIS campus academic-year availability also applies. Grade and Group choices follow the preceding selections. WIS groups use the enrollment's session, with its school group as fallback; GEP uses its group. Student lookup matches Student ID, English name and Khmer name within the selection. Changing a filter clears the selected student and dependent filters. Submitting a referral also checks that the student belongs to the selected academic year.

After selecting a student, the popup displays a photo, ID, Khmer/English names, placement, and separate mother/father blocks with occupation and phone. Parent information follows the linked enrollment family records; missing values are labelled Not Recorded. The detail endpoint requires referral permission at the selected campus.

Structured intake uses active issue categories, multiple linked specific issues, configured levels, a proposed consequence and involved roles. Meeting participants can include Student, Mother, Father and Guardian. Guardian name, relationship and phone become required when Guardian is selected. Description formatting supports fonts, sizes, colors, alignment and inline images. Server sanitization removes executable content, remote images and unsupported formatting; the plain description remains available to existing reports. Additional comments and selected policy labels are retained in the case's referral snapshot.

Status labels are Pending Review / Referred, Open, In Progress, Monitoring and Resolved. Referral-only users start at Pending Review; other starting statuses require the corresponding case-management permission. Resolved requires a resolution summary and cannot include an unresolved proposed consequence. Selecting a consequence proposes it; it is not applied and does not count as an applied consequence in reports. Staff review and record actual decisions in Meetings & Decisions.

Supporting documents accept up to 10 images/PDFs and the editor accepts up to 5 inline images, each up to 10 MB. Images are converted server-side to WebP below 40,000 bytes. PDFs use the existing Ghostscript compressor, including small files. Signed files, already optimized PDFs, or files that cannot be reduced retain their originals; the save confirmation identifies this condition. Compression depends on the configured Ghostscript binary. Files stay on private storage and use authorized document routes. Validation errors reopen the popup and retain text; files must be reselected.

Deploy the intake migration with `php artisan migrate --force` and rebuild assets with `npm run build`. The migration `2026_12_21_000003_add_student_referral_intake.php` is applied locally.

## Verification

`php artisan test --compact tests/Feature/StudentSupportTest.php`

The tests use isolated SQLite fixtures and private fake storage. Browser smoke checks under `storage/app/private/student-support-check` use generated fixture pages and mocked lookup/calendar responses; they do not modify live data. Production builds and native Excel workbook parsing were also checked.

Broader regression run: the existing GEP report/help tests have seven baseline failures (including missing fixture tables and a statistics-list help mapping). These were reproduced against HEAD before this module. They are separate from the passing student-support and academic-permission checks.
