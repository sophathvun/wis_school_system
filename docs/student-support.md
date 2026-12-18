# Student Discipline & Counselling

The Overview staff directory lists current active HR profiles belonging to the School Counselling Department for the selected campus, regardless of position. Department names School Counselling and School Counselling Department are accepted with case and surrounding whitespace normalized. Active secondary campus assignments are included and each staff profile is counted once. Its totals describe the current team, independently of the academic-year filter on student cases and appointments. Contact details prefer work email; square photos reuse existing staff photo storage. Profiles do not need linked login accounts to appear in this directory.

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

A case has Overview, Sessions & Notes, Actions & Plans, Documents and authorized History tabs. Appointment records support confirmation, check-in, completion, cancellation, no-show, attendance, outcomes, invitations, rescheduling and authorized schedule history.

Student lookup searches current/non-deleted active or completed enrollment records and shows academic year/term/class so staff can select the correct placement. Case and appointment student information is snapshotted; subsequent enrollment changes do not erase historical records.

## Verification

`php artisan test --compact tests/Feature/StudentSupportTest.php`

The tests use isolated SQLite fixtures and private fake storage. Browser smoke checks under `storage/app/private/student-support-check` use generated fixture pages and mocked lookup/calendar responses; they do not modify live data. Production builds and native Excel workbook parsing were also checked.

Broader regression run: the existing GEP report/help tests have seven baseline failures (including missing fixture tables and a statistics-list help mapping). These were reproduced against HEAD before this module. They are separate from the passing student-support and academic-permission checks.
