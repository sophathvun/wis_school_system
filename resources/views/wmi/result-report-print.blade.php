@if(empty($pdfExport))
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>WMI - {{ $title }}</title><style>{!! file_get_contents(resource_path('css/pages/wmi-result-report.css')) !!}</style></head><body class="result-preview">
<nav class="result-print-toolbar"><strong>{{ $title }}</strong><div><button type="button" onclick="window.print()">Print</button><button type="button" onclick="window.close()">Close</button></div></nav>
@endif
@forelse($pages as $page)
    @if(!$loop->first)
        @if(!empty($pdfExport))<pagebreak />@else<div class="result-page-break"></div>@endif
    @endif
    <section class="result-report-page result-report-{{ $type }}">
        @if($page['showHeading'])
        <table class="result-heading"><tr>
            <td class="result-logo" style="width:29mm">@if($schoolLogo)<img src="{{ $schoolLogo }}" style="width:27mm;height:27mm" alt="Western International School">@else<strong>WESTERN<br>INTERNATIONAL SCHOOL</strong>@endif</td>
            <td class="result-heading-text" style="font-size:14pt"><h1 style="font-size:16pt">RESULT OF WMI {{ $page['year'] }} PRELIMINARY ROUND - CAMBODIA</h1><div style="font-size:14pt">CONTEST DATE: {{ strtoupper($page['contestDate']) }}</div><div style="font-size:14pt">{{ $page['label'] }}</div></td>
            <td class="result-logo" style="width:29mm"><img src="{{ $wmiLogo }}" style="width:27mm;height:27mm" alt="World Mathematics Invitational"></td>
        </tr></table>
        @endif
        <table class="result-report-grid"><thead><tr>
            @foreach($headers as $index=>$label)<th style="width:{{ $widths[$index] }}%">{{ $label }}</th>@endforeach
        </tr></thead><tbody>
            @foreach($page['students'] as $student)
            <tr class="{{ $loop->even?'result-stripe':'' }}">
                @foreach($student['values'] as $index=>$value)
                <td class="{{ ($type==='grade'&&$index===2)||($type==='campus'&&in_array($index,[1,3]))?'result-text-left':'' }}" style="height:{{ $student['height'] }}mm">
                    @if($index===($type==='campus'?7:6))
                    @if(isset($pdfBadges))
                    @php($badge=$pdfBadges[hash('sha256',$student['awardTone'].':'.$value)])
                    <img src="{{ $badge['src'] }}" style="width:{{ $badge['width'] }}mm;height:{{ $badge['height'] }}mm" alt="{{ $value }}">
                    @else
                    <span class="result-award-badge result-award-{{ $student['awardTone'] }}">{{ $value }}</span>
                    @endif
                    @else
                    {{ $value }}
                    @endif
                    @if($index===($type==='campus'?7:6)&&$student['topScorer'])
                    <br>
                    @if(isset($pdfBadges))
                    @php($badge=$pdfBadges[hash('sha256','top:TOP SCORER')])
                    <img src="{{ $badge['src'] }}" style="width:{{ $badge['width'] }}mm;height:{{ $badge['height'] }}mm" alt="TOP SCORER">
                    @else
                    <span class="result-top-scorer">TOP SCORER</span>
                    @endif
                    @endif
                </td>
                @endforeach
            </tr>
            @endforeach
        </tbody></table>
        @if($page['last'])
        <table class="result-signature"><tr><td>{{ $page['total'] }} students</td><td class="result-committee">DATE: {{ strtoupper($page['issueDate']) }}<br><strong>WMI ORGANIZING COMMITTEE</strong></td></tr></table>
        @endif
    </section>
@empty
    <section class="result-report-page"><p>No saved results match the selected filters.</p></section>
@endforelse
@if(empty($pdfExport))</body></html>@endif
