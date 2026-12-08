<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $title }}</title>
<style>
@page{size:A4 landscape;margin:6mm}
body{font-family:Arial,sans-serif;background:white;margin:0;color:#152b3b}
{!! file_get_contents(resource_path('css/pages/gep-statistics-detail.css')) !!}
@if($pdfExport??false)
.gep-statistics-table{font-size:7.5pt}.gep-statistics-table th,.gep-statistics-table td{padding:1.2mm .6mm}
@endif
@unless($pdfExport??false)
@media screen{.statistics-paper{box-sizing:border-box;max-width:297mm;margin:20px auto;background:white;padding:6mm;box-shadow:0 4px 20px #17233b20}body{background:#eef2f7}}
@endunless
</style></head><body>
@unless($pdfExport??false)@include('partials.national-exam-print-toolbar')@endunless
<main class="statistics-paper"><header class="gep-statistics-header">@if($logo)<img src="{{ $logo }}" alt="GEP Report Logo">@endif<h1>{{ $title }}</h1><p>{{ $termLabel }}</p></header>
@include('gep._student-statistics-detail-table')
@include('gep._statistics-signatories')
</main></body></html>
