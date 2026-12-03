<!doctype html>
<html lang="en"><head><meta charset="utf-8">
<style>
body{font-family:dejavusans;font-size:9pt;color:#000}
h1{font-size:15pt;text-align:center;margin:4mm 0 1mm}
p.scope{text-align:center;margin:0 0 2mm;font-size:9pt}
table.reports-withdrawn-table{width:100%;border-collapse:collapse;font-size:8pt}
.reports-withdrawn-table th,.reports-withdrawn-table td{border:0.2mm solid #000;padding:1mm;text-align:center;vertical-align:middle}
.reports-withdrawn-table th{background:#d9eaf7}
.reports-withdrawn-table td.left{text-align:left}
.khmer-name,.reason-khmer{font-family:gepwithdrawalkhmer}
.withdrawn-photo-cell img{width:13mm;height:16mm}
.student-id-line,.gender-line,.requested-phone{font-size:7pt}
thead{display:table-header-group}
</style></head><body>
@if($logo)<img src="{{ $logo }}" style="width:64mm" alt="GEP Report Logo">@endif
<h1>List of Withdrawn Students</h1>
<p class="scope">Academic Year / Term: {{ $term?$term->academicYear->academic_year.' / '.$term->term->term_name:'All Academic Years / Terms' }}</p>
<p class="scope">Campus: {{ $campus?->campus_name_en??'All Campuses' }}</p>
@include('gep._withdrawal-report-table')
</body></html>
