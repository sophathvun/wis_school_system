# CEN statistics layout

`cen-statistics-layout.json` contains blank headers, column dimensions, styles,
and the theme from the supplied November 2026 GEP statistics workbook. It does
not contain the source workbook's student records. `GepCenStatisticsExport`
supplies the selected report data and formulas at export time.

Keep the styles as standard SpreadsheetML. Source revision attributes and
`mc:Ignorable` were removed: reserializing that metadata without its original
namespace declarations causes Microsoft Excel to request workbook recovery.
The CEN export regression test checks that any remaining ignorable prefixes
resolve to declared namespaces.

Student ID cells use the text number format to preserve leading zeros.

`campus-statistics-layout.json` contains the blank layout from
`STD_2026-Term 3_Statistics_List_Report.xlsx`. It retains the Statistics,
Student List, Transfer To/Drop, and New Students layouts, excluding source
student records, unused worksheets, table formulas, and revision metadata.
`GepCampusStatisticsExport` supplies current report data and formula totals.
