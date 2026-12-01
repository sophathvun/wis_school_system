<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>GEP Student List</title>
@unless($pdfExport??false)@vite(['resources/css/pages/gep-attendance-report-print.css','resources/js/printPage.js'])@endunless
</head><body data-print-mode="1">
<header class="gep-print-header">@if($logo)<img class="gep-print-logo" src="{{ $logo }}" alt="GEP Report Logo">@endif<h1>GEP Student List</h1><p>{{ $termLabel }}</p><p>{{ $scopeLabel?:'All permitted campuses and classes' }} / {{ ucfirst($filters['enrollment_status']??'All statuses') }}</p></header>
<table class="gep-print-totals"><tr><td>Total: <strong>{{ $total }}</strong></td><td>Male: <strong>{{ $male }}</strong></td><td>Female: <strong>{{ $female }}</strong></td></tr></table>
@include('gep._student-list-report-table',['rowOffset'=>1])
</body></html>
