<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Discipline &amp; Counselling - Campus Summary</title><link rel="stylesheet" href="{{ ($pdf??false)?resource_path('css/pages/student-discipline-print.css'):Vite::asset('resources/css/pages/student-discipline-print.css') }}"></head><body>
@unless($pdf??false)<div class="report-toolbar"><button type="button" onclick="window.print()">Print A4</button> <button type="button" onclick="window.close()">Close</button></div>@endunless
<header><div class="statistics-logo">@if($report['logo_url']??null)<img src="{{ $report['logo_url'] }}" alt="School Logo 1">@endif</div><h1>{{ match($report['case_type']){'counselling'=>'Counselling Cases - Campus Summary','all'=>'Discipline & Counselling - Campus Summary',default=>'Discipline Cases - Campus Summary'} }}</h1><p>{{ strtoupper($report['program']) }} | {{ $report['academic_year_label'] }} | {{ $report['from'] }} to {{ $report['to'] }} | {{ ucfirst($report['case_type']) }}</p></header>
@include('student-support.discipline-summary-table')
@unless($pdf??false)
<script>
window.addEventListener('load',async()=>{
    await document.fonts?.ready;
    requestAnimationFrame(()=>requestAnimationFrame(()=>window.print()));
},{once:true});
</script>
@endunless
</body></html>
