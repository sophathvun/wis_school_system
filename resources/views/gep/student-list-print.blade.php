<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>GEP {{ $reportLabel??'Student List' }}</title>
@unless($pdfExport??false)@vite(['resources/css/pages/gep-attendance-report-print.css','resources/js/printPage.js'])@endunless
@unless($pdfExport??false)<style>{!! file_get_contents(resource_path('css/pages/gep-student-list-print.css')) !!}</style>@endunless
</head><body data-print-mode="1" class="{{ ($contactList??false)?'gep-contact-print':'' }}">
@php
    $classRosters=$records->groupBy(fn($record)=>implode(':',[$record->campus_id,$record->level_id,$record->class_id,$record->class_type_id,$record->group_id]))->values();
    if($classRosters->isEmpty())$classRosters=collect([collect()]);
@endphp
@foreach($classRosters as $classRecords)
@php
    $levelClassLabels=$classRecords->map(fn($record)=>collect([$record->level?->level_name,$record->schoolClass?->class_name])->filter()->implode(' - '))->filter()->unique()->implode(', ');
    $sessionLabels=$classRecords->map(function($record){
        $name=trim((string)$record->group?->session_name);
        $code=['Morning'=>'M','Afternoon'=>'A','Evening'=>'E'][$name]??$record->group?->group_code;
        return $name!==''?$name.($code?' ('.$code.')':''):null;
    })->filter()->unique()->implode(', ');
    $printTerm=$term?$term->academicYear->academic_year.' - '.$term->term->term_name:$termLabel;
    $classTypeLabels=$classRecords->map(fn($record)=>$record->classType?->type_name)->filter()->unique()->implode(', ');
@endphp
@foreach($classRecords->values()->chunk(26)->whenEmpty(fn($chunks)=>collect([collect()])) as $recordPage)
<section class="gep-student-print-page">
@if($loop->first)<header class="gep-print-header">@if($logo)<img class="gep-print-logo" src="{{ $logo }}" alt="GEP Report Logo">@endif<h1>{{ $reportLabel??'Student List' }} of {{ $levelClassLabels?:'All Levels - All Classes' }}</h1><p>{{ $printTerm }}</p><p>Session: {{ $sessionLabels?:'All sessions' }} | Class Type: {{ $classTypeLabels?:'All class types' }}</p></header>@endif
<table class="gep-report-table gep-student-print-table">
    <colgroup>@foreach(($contactList??false)?[4,10,17,18,6,6,11,11,11,6]:[6,15,23,24,8,10,14] as $width)<col style="width:{{ $width }}%">@endforeach</colgroup>
    <thead><tr><th align="center">No.</th><th align="center">Student ID</th><th align="center">Student Name</th><th align="center" class="school-profile-khmer">នាមត្រកូល និងនាមខ្លួន</th><th align="center">Gender</th><th align="center">Group</th>@if($contactList??false)<th align="center">Home Phone</th><th align="center">Mother Phone</th><th align="center">Father Phone</th>@endif<th align="center">Remarks</th></tr></thead>
    <tbody>@forelse($recordPage as $enrollment)
        @php($profile=$enrollment->gepStudent->profile??[])
        <tr><td align="center">{{ ($loop->parent->iteration-1)*26+$loop->iteration }}</td><td align="center">{{ $enrollment->gepStudent->student_identifier }}</td><td align="left">{{ $profile['full_name_en']??'' }}</td><td align="left" class="school-profile-khmer">{{ $profile['full_name_kh']??'' }} @if($enrollment->student_type==='new')<span class="badge">New</span>@endif</td><td align="center">{{ $profile['gender']??'' }}</td><td align="center">{{ $enrollment->group?->group_code?:$enrollment->group?->session_name }}</td>@if($contactList??false)@foreach(['home','mother','father'] as $phone)<td align="center" class="gep-contact-phone">{{ $enrollment->contact_phones[$phone]??'' }}</td>@endforeach
@endif<td></td></tr>
    @empty<tr><td colspan="{{ ($contactList??false)?10:7 }}" align="center">No students match the selected filters.</td></tr>@endforelse</tbody>
</table>
@if($loop->last)<p class="gep-student-print-date" style="text-align:right;margin-top:5mm">{{ now('Asia/Bangkok')->locale('en')->translatedFormat('F d, Y') }}</p>@endif
</section>
@endforeach
@endforeach
</body></html>
