@if(empty($pdfExport))
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>WMI Room Assignment</title><style>{!! file_get_contents(resource_path('css/pages/wmi-room-assignment.css')) !!}</style></head><body class="room-assignment-preview">
<nav class="room-assignment-toolbar"><strong>Room Assignment</strong><div><button onclick="window.print()">Print</button><button onclick="window.close()">Close</button></div></nav>
@endif
@forelse($pages as $page)
    @if(!$loop->first)
        @if(!empty($pdfExport))<pagebreak />@else<div class="room-assignment-break"></div>@endif
    @endif
    <section class="room-assignment-page">
        <table class="room-assignment-heading"><tr><td style="width:25mm">@if($schoolLogo)<img src="{{ $schoolLogo }}" style="width:21mm;height:21mm" alt="Western International School">@else<strong>WESTERN<br>INTERNATIONAL SCHOOL</strong>@endif</td><td><h1>Rooms Assignment for WMI {{ $page['year'] }} Contest</h1></td><td style="width:25mm;text-align:right"><img src="{{ $wmiLogo }}" style="width:21mm;height:21mm" alt="WMI"></td></tr></table>
        <table class="room-assignment-grid"><thead>
            <tr><th rowspan="2" style="width:7%">Room #</th><th rowspan="2" style="width:7%">Total</th><th colspan="13">Grade</th><th rowspan="2" style="width:9%">Remarks</th></tr>
            <tr>@foreach($grades as $grade)<th style="width:5.92%">{{ $grade }}</th>@endforeach</tr>
        </thead><tbody>
            @foreach($page['rows'] as $row)
                @if($row['kind']==='center')
                <tr class="assignment-center"><td colspan="16">{{ $row['label'] }}</td></tr>
                @else
                <tr class="assignment-{{ $row['kind'] }}"><td>{{ $row['label'] }}</td><td><strong>{{ $row['total'] }}</strong></td>@foreach($row['counts'] as $count)<td>{{ $count?:'' }}</td>@endforeach<td class="assignment-remarks">{{ $row['remarks'] }}</td></tr>
                @endif
            @endforeach
        </tbody></table>
        @if($page['last'])
        <table class="room-assignment-signature"><tr><td style="background:#5999cd;color:#fff">Registrar's Office</td></tr><tr><td>{{ $date }}</td></tr></table>
        @endif
    </section>
@empty
    <section class="room-assignment-page">No candidates match the selected filters.</section>
@endforelse
@if(empty($pdfExport))</body></html>@endif
