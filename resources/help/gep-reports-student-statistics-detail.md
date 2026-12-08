## Prepare the statistics

**Drop-Out means Withdrawn.** Monthly Drop-Out counts withdrawals dated within Report Month. Cumulative Drop-Out counts withdrawals in the selected term through that month, including legacy Withdrawn records with no Withdrawn Date. Those undated records cannot be assigned to a month until their actual withdrawal dates are supplied; the report displays a notice when they exist.

Choose **Report Date** after **Report Month**. The calendar supports typed dates and **Today**. Report Date defaults to today and appears in the preview, A4 print, Excel statistics sheets, and PDF. It does not change the student-count cutoff: Report Month still controls the statistics.

**Prepared By** and **Approved By**, including their positions, come from **GEP Reports > Report Signatories** for each reported campus. All-campus output shows each campus's own signatories. Missing assignments display a dash. Changes to these assignments require the separate signatory permissions.

1. Open **GEP Reports > Stu. Statistics (Detail)**.
2. Select an **Academic Year / Term** and **Report Month**.
3. Select a **Campus**, or leave **All campuses** selected to include every campus your account can access.
4. Review the table. Statistics refresh automatically when the term, campus, or report month changes.

The **Academic Year / Term** and **Campus** dropdowns are searchable. Open a dropdown and type in its search box to find an item, then select it. **All campuses** remains available in the Campus dropdown.

Campus choices follow the selected Academic Year / Term and show only permitted campuses with enrollment or approved withdrawal records in that term. Changing the term resets Campus to **All campuses**.

For **Report Month**, open the calendar, use the arrows or year field to choose a year, then select a month. The current selection is highlighted. Choosing a different month refreshes the statistics automatically.

Each campus has a section with one row per level, class, and class type. The report combines Morning (M), Afternoon (A), and Evening (E) sessions into that row, with Total and Female columns for each session. FT means Full-Time; PT means Part-Time.

Rows follow the level order configured in GEP Settings, then class names ascending A to Z within each level (for example, YL1-A, YL1-B, YL2-A).

## Understand the counts

- **Grand Total** counts eligible enrollments, with a separate female count.
- **Old / New** follows the enrollment's student type.
- Students enrolled after the selected month and pending enrollments are excluded. Withdrawn students are excluded from student totals when their withdrawal date is on or before the month end.
- **Monthly Drop-Out** counts approved withdrawals dated in the selected month.
- **Cumulative Drop-Out** counts approved withdrawals in the selected term through the selected month. Withdrawal history remains included after re-enrollment. Repeated copies of the same enrollment's withdrawal on the same date count once.
- **S. Total** sums the campus rows; the final **Grand Total** sums all displayed campuses.
- **Paid / Unpaid** counts the current payment status recorded on each term enrollment. **Not Recorded** students are included in student totals but excluded from both payment counts. These are manual payment markers, not payment transactions or month-end payment snapshots.

The report uses recorded enrollments and withdrawal history. It is not a saved monthly snapshot of past class placements. Check enrollment dates, sessions, student types, and withdrawal dates if a figure needs review.

## Print or download

Click **Print** for an **A4 landscape** preview, or **PDF** to download the same table. Both use the configured GEP report logo and the selected month in the title. Campus sections, subtotals, and the grand total remain together in the report; long reports continue onto additional pages with column headers.

Use **Excel** to download the selected term, month, and campus statistics as a workbook with the same grouped columns, payment counts, campus sections, subtotals, and grand total. The column headers repeat on printed Excel pages. Payment subtotals and the grand total also use formulas.

The **Excel** menu offers **Statistics** and **Statistics and List Report (CEN)**. The CEN option follows the monthly CEN template: a **Statistics** worksheet followed by a student-list worksheet for each campus in the selected report. Choosing one campus exports only that campus; **All campuses** includes every permitted campus represented in the report.

CEN student lists use the same month-end enrollment eligibility as the statistics. They include Full Name, Gender, DOB, Age, Student ID, Level, Group, Class Type, and Remark. Student IDs remain text so leading zeros are preserved. Age recalculates from DOB using today's date, as in the sample. Class totals, campus subtotals, the grand total, and each campus list's student total use Excel formulas. The CEN statistics sheet follows the sample's columns, including Campus and Remarks; payment counts remain available in the regular Statistics export.

Choose **Statistics and List Report (Campus)** for the campus template workbook. It includes **Statistics**, plus **Student List**, **Transfer Drop**, and **New Students** sheets for each selected campus. All campuses exports separate campus sheets. Student lists follow the statistics' month-end eligibility; New Students includes the eligible enrollments marked New. Transfer Drop shows outgoing transfers dated in the selected Report Month. Its Drop Out List includes all recorded withdrawals in the selected term, regardless of Report Month, including withdrawal history retained after re-enrollment. Drop means withdrawn. Empty transfer and withdrawal lists total zero. Transfer details use recorded source and destination placements. Student IDs and phone numbers are stored as text.

Excel totals use formulas: each class total adds Groups M, A, and E; campus subtotals add class rows; the final total adds campus subtotals. Campus workbook lists also have formula counts for students, transfers, withdrawals, and new students. Editing exported figures recalculates these totals in Excel.

If a class has no students in a session group, that group's Total and Female cells are blank in the preview and all exports. Subtotals and the grand total still show zero values.

Use **Close** in the print preview to close the tab. If no rows appear, check the term, month, campus permissions, and enrollment dates.
