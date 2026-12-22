@if(empty($pdfExport))
<!doctype html><html lang="en"><head><meta charset="utf-8"><title>WMI {{ $reportTitle??'Registration List' }}</title>@vite('resources/css/pages/wmi-registration-report.css')</head><body>
<div class="report-toolbar"><strong>WMI · {{ $reportTitle??\App\Support\WmiRegistrationReport::TYPES[$type] }}</strong><div><button onclick="window.print()">Print</button><button onclick="window.close()">Close</button></div></div>
@endif
@forelse($pages as $page)
@if(!empty($pdfExport)&&!$loop->first)<pagebreak />@endif
<div class="registration-report-page{{ !$loop->first?' is-continuation':'' }}">
    @if($loop->first)
    <table class="report-heading"><tr><td class="report-logo">@if($schoolLogo)<img src="{{ $schoolLogo }}" width="100" alt="School Logo 2">@endif</td><td><h1>WMI {{ $page['year'] }} - Preliminary Round - Cambodia</h1><div class="report-subtitle">{{ $reportSubtitle??'Registration List of WMI' }} {{ $page['year'] }}</div></td><td class="report-logo"><img src="{{ $wmiLogo }}" width="100" height="100" alt="WMI"></td></tr></table>
    @include('wmi._registration-report-summary',['summary'=>$summary])
    @endif
    <table class="registration-report-table"><thead><tr><th style="width:6%">YEAR</th><th style="width:18%">STUDENT'S NAME</th><th style="width:23%">Contact Information</th><th style="width:23%">Study Information</th><th style="width:30%">Registration</th></tr></thead>
        <tbody>@foreach($page['groups']??[$page] as $group)<tr class="registration-group"><td colspan="4" style="border-right:0">{{ $group['label'] }}</td><td style="border-left:0;text-align:right;font-weight:normal">{{ $group['groupTotal'] }}</td></tr>
        @foreach($group['students'] as $r)
            <tr class="registration-student {{ $loop->even?'is-even':'' }}">
                <td class="year-cell">WMI {{ $r['year'] }}<div class="candidate-number">{{ $r['number'] }}</div></td>
                <td><strong>{{ $r['name'] }}</strong><div>D.O.B: {{ $r['dob'] }}</div><div>Gender: {{ $r['gender'] }}</div><div>ID: {{ $r['studentId'] }}</div></td>
                <td><div>Phone No.: {{ $r['phone'] }}</div><div>Telegram: {{ $r['telegram'] }}</div><div>Email: {{ $r['email'] }}</div></td>
                <td><div class="school-name">{{ $r['school'] }}</div><div>Type: {{ $r['schoolType'] }} &nbsp; Campus: {{ $r['campus'] }}</div><div>Grade: <strong>{{ $r['grade'] }}</strong></div></td>
                <td><div>Exam Center: {{ $r['center'] }}</div><div>Grade Contest: <strong class="contest-grade">{{ $r['contestGrade'] }}</strong> &nbsp; Campus Reg.: {{ $r['registeredCampus'] }}</div><div>Register by: {{ $r['registrar'] }}</div><div>Date: {{ $r['date'] }}</div></td>
            </tr>
        @endforeach
        @endforeach
        </tbody>
    </table>
    <table class="report-footer"><tr><td></td><td align="center">Page {{ $loop->iteration }} of {{ count($pages) }}</td><td align="right">@if($page['registrar'])Registered by: {{ $page['registrar'] }}@endif</td></tr></table>
</div>
@empty<div class="report-empty">{{ $emptyMessage??'No registrations match the selected filters.' }}</div>@endforelse
@if(empty($pdfExport))</body></html>@endif
