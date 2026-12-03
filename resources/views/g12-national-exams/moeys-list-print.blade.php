@php($statistics=$statistics??false)
@php($landscape=$statistics && ($pages[0]['orientation']??'landscape')==='landscape')
@php($reportTitle=$pages[0]['report_title']??($statistics?'ស្ថិតិសិស្សប្រឡងថ្នាក់ទី១២ (MoEYS)':'បញ្ជីឈ្មោះសិស្ស (MoEYS)'))
<!doctype html><html lang="km"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $reportTitle }}</title><style>
@font-face{font-family:moeysbody;src:url('data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/khmer/KhmerOSsiemreap.ttf'))) }}')}
@font-face{font-family:moeysheading;src:url('data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/khmer/KhmerOSmuollight.ttf'))) }}')}
@font-face{font-family:moeysornament;src:url('data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/khmer/Tacteing.ttf'))) }}')}
{!! file_get_contents(resource_path('css/pages/g12-moeys-list.css')) !!}
@if($statistics){!! file_get_contents(resource_path('css/pages/g12-moeys-statistics.css')) !!}@endif
@page{size:A4 {{ $landscape?'landscape':'portrait' }};margin:8mm 9mm}
body{margin:0;background:#eef2f7}.moeys-page{box-sizing:border-box;background:white;width:{{ $landscape?'279':'192' }}mm;min-height:{{ $landscape?'194':'281' }}mm;margin:20px auto;padding:6mm;box-shadow:0 4px 20px #17233b20}
.moeys-toolbar{max-width:760px;margin:16px auto;padding:14px;background:white;border-radius:12px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;font:14px Arial,sans-serif}.moeys-toolbar button{background:#3b70c6;color:white;border:0;border-radius:8px;padding:10px 18px;cursor:pointer}
@media screen and (max-width:760px){body{overflow-x:auto}.moeys-page{margin:12px}}
@media print{body{background:#fff}.moeys-toolbar{display:none}.moeys-page{width:auto;min-height:0;margin:0;padding:0;box-shadow:none;break-after:page;page-break-after:always}.moeys-page:last-child{break-after:auto;page-break-after:auto}}
@if(!$statistics)
@media screen{.moeys-page{min-height:0}}
@endif
</style></head><body><div class="moeys-toolbar"><strong>{{ $reportTitle }}</strong><span>A4 {{ $landscape?'landscape':'portrait' }} · 100% scale · Browser headers and footers off</span><button type="button" id="moeysPrint">Print</button> <button type="button" onclick="window.close()">Close</button></div>
<main>@foreach($pages as $page)@include($statistics?'g12-national-exams.moeys-statistics-page':'g12-national-exams.moeys-list-page')@endforeach</main>
<script>document.getElementById('moeysPrint').addEventListener('click',async()=>{await document.fonts.ready;window.print();});</script>
</body></html>
