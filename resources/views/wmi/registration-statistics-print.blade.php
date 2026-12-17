@if(empty($pdfExport))
<!doctype html><html lang="en"><head><meta charset="utf-8"><title>WMI Registration Statistics</title>@vite('resources/css/pages/wmi-registration-statistics.css')</head><body>
<div class="statistics-toolbar"><strong>WMI · {{ \App\Support\WmiRegistrationReport::TYPES[$type] }}</strong><div><button onclick="window.print()">Print</button><button onclick="window.close()">Close</button></div></div>
@endif
@forelse($pages as $page)
@if(!empty($pdfExport)&&!$loop->first)<pagebreak />@endif
<div class="statistics-page">
    @if($type!=='statistics-detail'||$loop->first)
    <table class="statistics-heading"><tr><td class="statistics-logo">@if($schoolLogo)<img src="{{ $schoolLogo }}" width="100" alt="School Logo 2">@endif</td><td><h1>WMI {{ $page['year'] }} - Preliminary Round - Cambodia</h1><div>Statistics of Students Who Registered for WMI {{ $page['year'] }}</div></td><td class="statistics-logo"><img src="{{ $wmiLogo }}" width="100" height="100" alt="WMI"></td></tr></table>
    @include('wmi._registration-report-summary',['summary'=>$page['summary']])
    @endif
    <table class="statistics-table"><thead><tr><th style="width:3.6%">No.</th><th style="width:26%">{{ $columnLabel }}</th>@foreach($grades as $grade)<th class="grade">{{ $grade==='K'?'K':'G'.$grade }}</th>@endforeach<th class="total-heading" style="width:7%">Total</th></tr></thead>
        <tbody>
        @foreach($page['rows'] as $row)
            @if($row['kind']==='group')<tr class="statistics-section"><td colspan="16">{{ $row['label'] }}</td></tr>
            @else
                <tr class="statistics-{{ $row['kind'] }} {{ $loop->even?'is-even':'' }}">
                    @if($row['kind']==='data')<td class="number">{{ $row['number'] }}</td><td class="row-label">{{ $row['label'] }}</td>@else<td colspan="2" class="subtotal-label">{{ $row['label'] }}</td>@endif
                    @foreach($row['counts'] as $value)<td class="count">{{ $value||$row['kind']!=='data'?$value:'' }}</td>@endforeach
                    <td class="row-total" @if($row['kind']==='grand')style="background-color:#4676c7;color:#fff"@endif>{{ $row['total'] }}</td>
                </tr>
            @endif
        @endforeach
        </tbody>
    </table>
    @if($page['last'])<table class="statistics-signature"><tr><th>Registrar's Office</th></tr><tr><td>{{ $date }}</td></tr></table>@endif
    <table class="statistics-footer"><tr><td></td><td align="center">Page {{ $loop->iteration }} of {{ count($pages) }}</td><td align="right">Date: {{ $date }}</td></tr></table>
</div>
@empty<div class="statistics-empty">No registrations match the selected filters.</div>@endforelse
@if(empty($pdfExport))</body></html>@endif
