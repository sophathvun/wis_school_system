## Before you start

Open **Students → Grade Skipping**. Campus request creation, editing, submission, central review, settings, templates, and document archive actions have separate permissions.

Campus staff create requests only for students in their explicitly assigned campuses. Global access alone is not a substitute for that assignment. Super administrators retain broader access.

For **Historical Requests**, staff assigned to **CEN / Central Office** with **Global** access and the Create permission can select students from all campuses. This applies to campus selection, student search, and saving a historical draft. Regular requests and users outside Central Office retain the assigned-campus restriction.

## Import and export skipping-grade history (CSV)

Open the **Import/Export Data** tab below **Approval Flow**, then use **Sample CSV (2 records)** to download a UTF-8 CSV with two fictional examples. Replace both sample rows with the students' actual details before uploading. Student IDs are text: preserve leading zeros when editing in Excel and save as **CSV UTF-8**.

**Import History CSV** records previously approved history only. It requires the existing Central Office approval permission and Requests access. It does not move students, create enrollments, submit requests, or send approval notifications. Source placements must already exist in a finished or archived regular academic year. Enter the exact campus code, academic year, grade short name (or full grade name), class name, and session short name. If a source placement is ambiguous, supply its session. Target years, grades, classes, and sessions must already exist. The target grade must be higher than the source grade.

Keep the sample column names and order. Dates use **YYYY-MM-DD**; the approval date cannot precede the application date. Approval number and parent name are required. Each file supports up to 500 records and 2 MB. Any invalid row or duplicate rejects the entire file, with a CSV row number explaining the problem. Existing records are never overwritten. Imported records retain the importer and import time and cannot be resubmitted for another approval.

**Export History CSV** downloads approved historical records matching the Academic Year and Campus selected on the Import/Export Data tab, using the same import columns. It requires the existing report permission. Student identity and placement labels come from the saved historical snapshot. Reimporting an existing record is rejected as a duplicate. Sample download is available to users with approval or report permission.

## Create the draft

1. Select the intended student and current enrollment.
2. Review current and requested destination grades.
3. Complete the required request details.
4. Attach supporting documents and review the request form.
5. Save the draft and check its displayed status.

Check for an existing draft or pending request for the same enrollment before creating another one.

## Submit the signed request

Complete the parent-signature process and use the permitted Submit action. Review the supporting documents and required approval configuration before submission.

Each request keeps its saved approval-flow mode. Changing system settings affects new requests; it does not automatically replace the flow on an existing request.

## Follow approval

In Current Flow, the established Central Office process applies. In Step-by-step Flow, the saved eligible campus and central reviewers decide in order and the final Vice President approves last.

Assigned reviewers use **My Approvals**. Grade assignments use the student's current grade. One eligible reviewer can complete a step; rejection ends the workflow. Follow the request's actual status rather than assuming that printing an approval form completes approval.

## Verify the academic change

After approval, inspect the request outcome and resulting student grade/enrollment history. Do not manually apply an extra promotion to duplicate an approved grade-skipping change.

## Settings and document archive

Authorized users maintain Approval Flow, Approval Settings, committee names, signature/stamp, and form templates. Reviewers and signers must meet the configured campus and Central requirements.

The Supporting Document Archive has separate backup, deletion, and restore controls. Follow its verification and external-copy requirements before removing older files. Archiving documents is not approval of a request.

## Troubleshooting

If submission is blocked, check campus assignment, the current grade's reviewer coverage, required documents, and signer settings. If a reviewer cannot see a request, check the saved reviewer assignment and current approval step.

Central Office staff with the **Approve** permission can finalize submitted **Historical Requests** from any campus, even when the live reviewer sequence is configured. The parent-signed submission, approval dates, VP confirmation, and configured signature/stamp are still required. Approval records the historical decision without changing enrollments. The approving user, original flow, and original review steps are retained in the approval audit snapshot. Imported historical approvals remain protected from a second decision. Regular requests continue to follow their assigned reviewer sequence.

### Central Office historical submission

For **Campus Settings**, CEN / Central Office staff with **Global** access and the **Campus Settings** permission can select any active campus. **Save Campus Committee Names** permission is required to save changes. Staff without Global Central Office access remain limited to their assigned campuses. Global access alone does not grant the view or save permissions.

CEN / Central Office staff with **Submit Parent-signed Requests** permission can submit draft Historical Requests from other campuses using **Submit to Central Office**. **Central Office: Edit Draft and Submitted Requests** permission is also needed to upload or save supporting documents for another campus. After submission, staff with **Approve** permission can use **Approve Historical Request**. Submission and approval are separate steps. Historical approval does not create or change student enrollments. Regular requests retain assigned-campus submission restrictions; imported approved history cannot be submitted again.
## Delete a test request

A user with the **Super Administrator** role can choose **Delete** from the request list or detail page, enter a reason, and confirm **Delete Request**. This is available for draft, submitted, and rejected requests that have no approval or enrollment change recorded.

Deleted requests disappear from lists, reports, and approval queues. The system retains the request, uploaded documents, deletion reason, deleting user, and deletion time for audit. Student enrollments remain unchanged. Approved requests cannot be deleted through this action.
