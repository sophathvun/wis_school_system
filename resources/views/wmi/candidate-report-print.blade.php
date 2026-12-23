@if(empty($pdfExport))
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>WMI - {{ $title }}</title>
<style>{!! file_get_contents(resource_path('css/pages/wmi-candidate-report.css')) !!}
@page { size: A4 {{ $orientation }}; margin: 8mm; }</style></head><body class="report-preview {{ $orientation }}">
@if($type==='exam-card')
@php($examCardAssets=app(\App\Support\WmiExamCards::class)->printAssets($pages))
<style>
@foreach($examCardAssets as $assetKey=>$art)
@if($art['map']).{{ $assetKey }} .exam-card-map{background-image:url("{!! $art['map'] !!}")}@endif
@if($art['qr']).{{ $assetKey }} .exam-card-qr{background-image:url("{!! $art['qr'] !!}")}@endif
@endforeach
</style>
@endif
<nav class="print-toolbar"><strong>WMI · {{ $title }}</strong><div><button onclick="window.print()">Print</button><button onclick="window.close()">Close</button></div></nav>
@endif
@forelse($pages as $page)
@if(!$loop->first)@if(!empty($pdfExport))<pagebreak />@else<div class="report-page-break"></div>@endif @endif
@if($type==='exam-card')
@include('wmi._exam-card-page')
@else
<section class="wmi-report-page {{ in_array($type,['attendance-cover','envelope','room-label'])?'framed':'' }} {{ $type }} {{ $page['unassigned']?'unassigned-room':'' }}">
    <table class="report-heading"><tr><td class="logo-cell">@if($schoolLogo)<img class="school-logo" src="{{ $schoolLogo }}" alt="Western International School">@else<strong>WESTERN<br>INTERNATIONAL SCHOOL</strong>@endif</td>
    <td class="heading-content">
        @if($type==='envelope')
        @elseif($type==='room-label')
            <h1 class="cover-year">WMI {{ $page['year'] }}</h1><h2 class="round-title">Preliminary Round - Cambodia</h2>
        @elseif($type==='attendance-cover')
            <h1>WMI {{ $page['year'] }}</h1><h1>Attendance List</h1>
        @elseif($type==='attendance')
            <h1 style="font-size:13pt">WMI {{ $page['year'] }} - PRELIMINARY ROUND - CAMBODIA</h1>
            <h2 style="font-size:11pt">ATTENDANCE LIST</h2><div style="font-size:10pt">CONTEST DATE: {{ strtoupper($page['contestDate']) }}</div><div style="font-size:10pt">EXAM CENTER: {{ strtoupper($page['center']) }}</div>
        @else
            <h1>WMI {{ $page['year'] }} - Preliminary Round - Cambodia</h1>
            <h2>{{ $title }} of WMI {{ $page['year'] }}</h2>
            <div>Contest Date: {{ $page['contestDate'] }}</div><div>Exam Center: {{ $page['center'] }}</div>
        @endif
    </td><td class="logo-cell right"><img class="wmi-logo" src="{{ $wmiLogo }}" alt="World Mathematics Invitational"></td></tr></table>
    @if($page['unassigned'])<div class="assignment-warning">Room / seat allocation pending</div>@endif
    @if($type==='attendance')
        <div class="room-heading">ROOM: {{ $page['room'] }} @if($page['parts']>1)<span>Part {{ $page['part'] }} / {{ $page['parts'] }}</span>@endif</div>
        <table class="candidate-grid attendance-grid"><thead><tr><th style="width:5%">NO.</th><th style="width:10%">SEAT NO.</th><th style="width:42%">NAME</th><th style="width:10%">GENDER</th><th style="width:10%">GRADE<br>CONTEST</th><th style="width:23%">SIGNATURE</th></tr></thead><tbody>
        @foreach($page['students'] as $student)<tr><td style="height:7.6mm;font-size:10pt">{{ $page['offset']+$loop->iteration }}</td><td style="font-size:10pt">{{ $student->seat_no ?? '-' }}</td><td class="student-name" style="font-size:10pt">{{ $student->student_name }}</td><td style="font-size:10pt">{{ $student->gender }}</td><td style="font-size:10pt">{{ $student->grade_contest }}</td><td></td></tr>@endforeach
        @foreach(['NUMBER OF ABSENT STUDENTS','INVIGILATOR’S SIGNATURE (1)','INVIGILATOR’S SIGNATURE (2)','CONTROLLER’S SIGNATURE'] as $label)
        <tr class="attendance-signature-row"><td colspan="5" style="text-align:right;background:#dce5f1;height:7mm;font-size:9pt">{{ $label }}@if(in_array($loop->index,[1,2])&&!empty($page['invigilators'][$loop->index-1]['name']))<br><span style="font-size:8pt">{{ $page['invigilators'][$loop->index-1]['name'] }}@if($page['invigilators'][$loop->index-1]['substitute']) (Substitute)@endif</span>@endif</td><td style="height:7mm"></td></tr>
        @endforeach
        </tbody></table>
    @elseif($type==='candidates')
        <div class="room-heading">Room: {{ $page['room'] }} @if($page['parts']>1)<span>Part {{ $page['part'] }} / {{ $page['parts'] }}</span>@endif</div>
        <table class="candidate-grid"><thead><tr><th style="width:4%">NO.</th><th style="width:6%">SEAT NO.</th><th style="width:25%">NAME</th><th style="width:7%">GENDER</th><th style="width:8%">CAMPUS</th><th style="width:{{ $type==='attendance'?'28':'42' }}%">SCHOOL</th><th style="width:8%">GRADE<br>CONTEST</th>@if($type==='attendance')<th style="width:7%">SIGNATURE</th><th style="width:7%">REMARK</th>@endif</tr></thead><tbody>
        @foreach($page['students'] as $student)<tr><td>{{ $page['offset']+$loop->iteration }}</td><td>{{ $student->seat_no ?? '—' }}</td><td class="student-name">{{ $student->student_name }}</td><td>{{ $student->gender }}</td><td>{{ $student->campus_study }}</td><td>{{ $student->student_source==='western'?'WESTERN INTERNATIONAL SCHOOL':$student->school?->name_en }}</td><td>{{ $student->grade_contest }}</td>@if($type==='attendance')<td></td><td></td>@endif</tr>@endforeach
        </tbody></table>
        <table class="report-footer"><tr><td style="width:65%">{{ $page['total'] }} students in room @if($page['parts']>1) ({{ $page['students']->count() }} on this page) @endif
        @if($type==='attendance')<br><span style="font-size:8pt">Present: ______ &nbsp; Absent: ______ &nbsp; Invigilator(s): ____________________</span>@endif
        </td><td style="text-align:center">Date: {{ $page['issueDate'] }}<br><strong>WMI Organizing Committee</strong></td></tr></table>
    @elseif($type==='attendance-cover')
        <div class="cover-details">Exam Center: {{ $page['center'] }}<br>Contest Date: {{ $page['contestDate'] }}</div>
        <div class="cover-room">Room: {{ $page['room'] }}</div><h2 class="cover-grade">Grade: {{ $page['grades'] }}</h2>
        <div class="cover-count">Number of Candidates: {{ $page['total'] }}<br>Absent Students: ______</div>
        @include('wmi._report-invigilators')
        <div class="bell-instructions"><h3>Meaning of the Bell Ringing</h3><ol><li>First Ring: The bell will ring in 5 minutes. A sign to allow students to enter the room.</li><li>Second Ring: The bell rings 3 times. A sign to start the exam.</li><li>Third Ring: The bell rings 1 time. A reminder that only 15 minutes remain.</li><li>Fourth Ring: The bell rings 3 times. Time is up; submit your papers.</li></ol></div>
    @elseif($type==='envelope')
        <h1 class="envelope-year">WMI {{ $page['year'] }}</h1><h2 class="envelope-round">Preliminary Round - Cambodia</h2>
        <div class="cover-details">Exam Center: {{ $page['center'] }}<br>Contest Date: {{ $page['contestDate'] }}<br>Time: {{ $page['examTime'] }}</div>
        <div class="cover-room">Room: {{ $page['room'] }}</div><h2 class="cover-grade">Grade: {{ $page['grades'] }}</h2>
        <div class="cover-count">Number of Candidates: {{ $page['total'] }}<br>Absent Students: ____</div>
        @include('wmi._report-invigilators')
        <div class="committee-heading">For central exam committee</div>
        <div class="committee-details">Number of exam papers received: ______<br><br>Received by &nbsp; Name: __________________ &nbsp; Signature: __________________</div>
    @else
        <div class="label-room"><span>ROOM:</span> {{ $page['room'] }}</div><div class="label-center">{{ $page['center'] }} &nbsp; · &nbsp; Grade: {{ $page['grades'] }}</div>
    @endif
</section>
@endif
@empty
<section class="wmi-report-page empty-report"><h1>No candidates found</h1><p>Choose a WMI year, exam center, or other filters with registered candidates.</p></section>
@endforelse
@if(empty($pdfExport))</body></html>@endif
