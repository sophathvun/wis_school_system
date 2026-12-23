@if(empty($pdfExport))
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>WMI Medal Statistics</title><style>{!! file_get_contents(resource_path('css/pages/wmi-medal-statistics.css')) !!}</style></head><body class="medal-preview">
<nav class="medal-toolbar"><strong>Medal Statistics</strong><div><button onclick="window.print()">Print</button><button onclick="window.close()">Close</button></div></nav>
@endif
@forelse($pages as $page)
    @if(!$loop->first)
        @if(!empty($pdfExport))<pagebreak />@else<div class="medal-page-break"></div>@endif
    @endif
    <section class="medal-page">
        <table class="medal-heading"><tr><td style="width:40mm">@if($schoolLogo)<img src="{{ $schoolLogo }}" style="width:36mm;height:32mm" alt="Western International School">@else<strong>WESTERN<br>INTERNATIONAL SCHOOL</strong>@endif</td><td><h1 style="color:#435c77">WMI {{ $page['year'] }} (Medals)</h1><div style="color:#ed7d31;font-size:16pt">Preliminary Round - Cambodia</div></td><td style="width:40mm;text-align:right"><img src="{{ $wmiLogo }}" style="width:30mm;height:30mm" alt="WMI"></td></tr></table>
        <table class="medal-grid"><thead>
            <tr><th rowspan="2" style="width:4.5%">No.</th><th rowspan="2" style="width:14%">Medal</th><th colspan="13">Grade</th><th rowspan="2" style="width:8.5%">Total</th></tr>
            <tr>@foreach($grades as $grade)<th style="width:5.61%">{{ $grade }}</th>@endforeach</tr>
        </thead><tbody>
            <tr class="medal-total"><td colspan="16" style="text-align:left;font-weight:bold">Contest Date: {{ $page['contestDate'] }}</td></tr>
            @foreach($page['medals'] as $medal)
            <tr class="{{ $loop->even?'medal-stripe':'' }}"><td>{{ $loop->iteration }}</td><td style="text-align:left"><img src="{{ $medalIcons[$medal['name']] }}" style="width:4mm;height:5mm;vertical-align:middle" alt="{{ $medal['name'] }} medal"> {{ $medal['name'] }}</td>@foreach($medal['grades'] as $count)<td>{{ $count }}</td>@endforeach<td><strong>{{ $medal['total'] }}</strong></td></tr>
            @endforeach
            <tr class="medal-total"><td colspan="2" rowspan="2"><strong>Total Medals</strong></td>@foreach($page['totalGrades'] as $count)<td><strong>{{ $count }}</strong></td>@endforeach<td><strong>{{ $page['totalMedals'] }}</strong></td></tr>
            <tr class="medal-percentages">@foreach($page['percentages'] as $percent)<td><strong>{{ $percent }}%</strong></td>@endforeach<td><strong>{{ $page['percentage'] }}%</strong></td></tr>
            <tr class="medal-students"><td colspan="2"><strong>Number of Students</strong></td>@foreach($page['presentGrades'] as $count)<td><strong>{{ $count }}</strong></td>@endforeach<td><strong>{{ $page['present'] }}</strong></td></tr>
        </tbody></table>
        <table class="medal-footer-layout"><tr><td style="width:35%;vertical-align:top">
            <table class="medal-footer"><tr><td style="background:#1f4e78;color:white">Registrar's Office</td></tr><tr><td>{{ $date }}</td></tr></table>
        </td><td style="width:22%"></td><td style="width:43%;vertical-align:top">
            <table class="medal-footer"><tr><th style="background:#1f4e78;color:#ffff00">Total Candidates</th><th style="background:#1f4e78;color:#ffff00">{{ $page['candidates'] }}</th></tr><tr><td>Present</td><td>{{ $page['present'] }}</td></tr><tr><td>Absent</td><td>{{ $page['absent'] }}</td></tr></table>
        </td></tr></table>
    </section>
@empty
    <section class="medal-page">No candidates match the selected filters.</section>
@endforelse
@if(empty($pdfExport))</body></html>@endif
