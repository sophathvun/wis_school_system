<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $title }}</title><style>
@unless($pdfExport??false)@page{size:A4 landscape;margin:7mm}@endunless
body{font-family:Arial,dejavusans,sans-serif;color:#182b47;margin:0;background:white}
h1{text-align:center;font-size:17pt;margin:3mm 0}p{text-align:center;font-size:14pt;margin:1mm 0 4mm}
@if($pdfExport??false)
.gep-summary-table{width:100%;border-collapse:collapse;font-size:8pt;color:#182b47}
.gep-summary-table th,.gep-summary-table td{border:0.2mm solid #dbe5f1;padding:2mm .8mm;text-align:center;vertical-align:middle}
.gep-summary-table thead th,.gep-summary-table tfoot th{background:#3b73c9;color:#fff;font-weight:bold}
.gep-summary-table tbody th{text-align:left}.gep-summary-table tbody td:last-child{background:#e9f2ff;font-weight:bold}
.gep-summary-table .statistics-new-note{font-size:6pt;color:#25863b}.gep-summary-table tfoot .statistics-new-note{color:#d7f7df}
thead{display:table-header-group}tfoot{display:table-row-group}
@else
{!! file_get_contents(resource_path('css/pages/gep-statistics-summary.css')) !!}
.summary-paper .gep-summary-table{table-layout:fixed;width:100%;max-width:100%;min-width:0;font-size:{{ count($statistics['columns'])>20?'7':'8' }}pt}
.summary-paper .gep-summary-table th,.summary-paper .gep-summary-table td{box-sizing:border-box;padding:2mm .4mm;overflow-wrap:anywhere}
.summary-paper .gep-summary-table tbody th{white-space:normal}
.summary-paper .gep-summary-table .statistics-new-note{font-size:{{ count($statistics['columns'])>20?'5.5':'6' }}pt;white-space:normal;overflow-wrap:normal}
@media screen{.summary-paper{box-sizing:border-box;max-width:297mm;padding:7mm;margin:20px auto;background:#fff;box-shadow:0 4px 20px #17233b20}body{background:#eef2f7}}
@endif
</style></head><body>
@unless($pdfExport??false)@include('partials.national-exam-print-toolbar')@endunless
<div class="summary-paper">@if($logo)<img src="{{ $logo }}" style="width:75mm" alt="GEP Report Logo">@endif<h1>{{ $title }}</h1><p>{{ $termLabel }} | {{ $scopeLabel }}</p>
@include('gep._student-statistics-summary-table',['fitToPage'=>true])
</div></body></html>
