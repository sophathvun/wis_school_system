# WIS monthly statistics and list exports

`campus.xlsx` and `central.xlsx` are the supplied December 18, 2026 workbooks, kept here so deployments include the templates. They are private application resources, never public download endpoints.

`StatisticsListWorkbook` edits worksheet XML in copies of these files. It retains template styles, drawings and chart definitions, expands class/student rows, refreshes statistics, and writes Excel formulas for subtotals and totals. Calculation is automatic when Excel opens the file. Student IDs are text, including leading zeros. Sample student rows and the Campus hidden raw list are replaced; unused shared strings are removed.

The three group pairs in the supplied format are retained: M and A have their own columns; I/II/III and other groups are included in the first pair, labeled accordingly. The report date controls enrollment and withdrawal cutoffs. The current preferred placement counts once per student in the selected academic year; source withdrawals superseded by re-entry are excluded.

The Central workbook's historical comparison inputs are preserved. Current selected-year statistics and the selected month are refreshed from the database; historical figures linked to another workbook are retained as their supplied cached input values, avoiding external workbook prompts. This is not a reconstruction of every historical monthly snapshot. Central exports require a global staff account because the supplied historical sheets contain school-wide figures. Campus exports use only an authorized selected campus.

Deployment: run `php artisan migrate --force` and `php artisan optimize:clear`. The new tab permission is `reports.statistics-list-reports.view`, initially inherited by existing Statistics Detail permission holders and configurable in the permission list.

Two actions appear under that tab on the Permission page: `reports.statistics-list-reports.export-campus` and `reports.statistics-list-reports.export-central`. Campus staff need the Campus action for their assigned campus. Central staff may use the Campus action for any permitted campus and the Central action for the combined workbook. Central exports also require a global staff account. The action migration preserves existing Campus export access and grants the Central action to existing global holders of the tab permission; later permission changes are preserved when the catalog is refreshed.
