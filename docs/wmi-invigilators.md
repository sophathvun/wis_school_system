# WMI invigilator assignments

Open **WMI Management → Settings → Assign Invigilators**. Select a WMI year.
Rooms must already contain allocated candidates. Each exam center / room has two
slots, numbered 1 and 2. Add each assignment separately, using an existing WMI
invigilator, an HRM staff member, or manually entered details for an external person.

Invigilator profiles contain a stable code, name, gender, phone number, position,
and campus. Reuse the code to update the same person. Attendance defaults to
Present. Absent requires a substitute with the same profile fields. The original
invigilator remains on the assignment list; reports use the substitute and label
them as Substitute. A person cannot occupy two slots or rooms in the same WMI
year. Remove an existing assignment before moving someone to another room.

**Sample CSV (2 rows)** downloads two examples for the selected year: one Present
and one Absent with a substitute. Use UTF-8 CSV and preserve the headers. Enter
the exact exam center name and an allocated room number. Keep telephone numbers
as text to preserve leading zeros. The CSV has these columns:

```text
exam_center,room_no,slot,code,name,gender,phone,position,campus,attendance,substitute_code,substitute_name,substitute_gender,substitute_phone,substitute_position,substitute_campus
```

Import validates all rows before committing. Repeated room slots, missing fields,
conflicting person details, duplicate room duties, and stale versions reject the
whole import. Import updates matching slots and codes and retains assignments
not included in the file. Export CSV includes the selected year's assignments
and can be imported again. Sample data is never automatically inserted.

Envelope covers, attendance covers, and attendance lists share the saved room
assignments across Print, Excel, and PDF. Unassigned slots remain blank.

Deployment: apply `php artisan migrate --force`, install frontend dependencies,
and run `npm run build`. The migration registers the settings view and separate
Manage, Import, and Export permissions without granting them to existing roles.
Super administrators have access automatically.
