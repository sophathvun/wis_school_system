<!doctype html><html lang="en"><head><meta charset="utf-8"><title>GEP List of Withdrawn Students</title>
<style>
@font-face{font-family:gepwithdrawalkhmer;src:url('data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/khmer/KhmerOSsiemreap.ttf'))) }}')}
body{font-family:Arial,sans-serif;font-size:10pt;color:#000}
{!! file_get_contents(resource_path('css/pages/gep-withdrawal-print.css')) !!}
</style></head><body data-report-type="withdrawn-students">
<header class="withdrawn-report-header">@if($logo)<img class="withdrawn-report-logo" src="{{ $logo }}" alt="GEP Report Logo">@endif<div class="withdrawn-report-title"><h1>List of Withdrawn Students</h1><p>Academic Year / Term: {{ $term?$term->academicYear->academic_year.' / '.$term->term->term_name:'All Academic Years / Terms' }}</p><p>Campus: {{ $campus?->campus_name_en??'All Campuses' }}</p></div></header>
<div class="withdrawn-print-page">@include('gep._withdrawal-report-table')</div>
<style>{!! file_get_contents(resource_path('css/pages/gep-withdrawal-print.css')) !!}</style>
@unless($pdfExport??false)<script>document.fonts.ready.then(()=>window.print());</script>@endunless
</body></html>
