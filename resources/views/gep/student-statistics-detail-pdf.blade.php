<!doctype html><html lang="en"><head><meta charset="utf-8"><style>
body{font-family:dejavusans;font-size:8pt;color:#152b3b}
h1{font-size:15pt;text-align:center;margin:3mm 0 1mm}
p{text-align:center;font-size:14pt;margin:0 0 3mm}
table.gep-statistics-table{width:100%;border-collapse:collapse;font-size:7pt}
.gep-statistics-table th,.gep-statistics-table td{border:0.2mm solid #526376;padding:1.2mm .5mm;text-align:center;vertical-align:middle}
.gep-statistics-table thead th{background:#8eb4df}
.gep-statistics-table .level{background:#e1e1e1}
.gep-statistics-table .payment{background:#f9c89b}
.gep-statistics-table .campus{background:#dce6bd}
.gep-statistics-table .campus-heading th{background:#205b69;color:#fff;text-align:left;font-size:10pt}
.gep-statistics-table .subtotal td,.gep-statistics-table .subtotal th{background:#8eb4df;font-weight:bold}
.gep-statistics-table .grand-total td,.gep-statistics-table .grand-total th{background:#efefdf;font-weight:bold}
thead{display:table-header-group}
{!! file_get_contents(resource_path('css/pages/gep-statistics-signatories.css')) !!}
</style></head><body>
@if($logo)<img src="{{ $logo }}" style="width:75mm" alt="GEP Report Logo">@endif
<h1>{{ $title }}</h1><p>{{ $termLabel }}</p>
@include('gep._student-statistics-detail-table')
@include('gep._statistics-signatories')
</body></html>
