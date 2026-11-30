<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>GEP {{ $report==='detail'?'Student Attendance Detail':'Attendance Statistics' }}</title>
@unless($pdfExport??false)@vite(['resources/css/pages/gep-attendance-report-print.css','resources/js/printPage.js'])@endunless
</head><body data-print-mode="1">
<header class="gep-print-header">@if($logo)<img class="gep-print-logo" src="{{ $logo }}" alt="GEP Report Logo">@endif<h1>GEP {{ $report==='detail'?'Student Attendance Detail':'Attendance Statistics' }}</h1><p>{{ $termLabel }}</p><p>{{ $dateRange }}</p><p>{{ $scopeLabel?:'All permitted campuses and classes' }}</p></header>
@if($student)<table class="gep-print-student"><tr><td><strong>Student ID:</strong> {{ $student['code'] }}</td><td><strong>Gender:</strong> {{ $student['gender'] }}</td></tr><tr><td class="khmer">{{ $student['name_kh'] }}<br>{{ $student['name_en'] }}</td><td>{{ $student['campus'] }} / {{ $student['level'] }} / {{ $student['class'] }} / {{ $student['class_type'] }} / {{ $student['group'] }}</td></tr></table>@endif
<table class="gep-print-totals"><tr>@foreach(['P'=>'Present','T'=>'Tardy','E'=>'Excused','U'=>'Unexcused','absent'=>'Total Absent'] as $code=>$label)<td>{{ $label }}: <strong>{{ $code==='absent'?($summary['E']??0)+($summary['U']??0):($summary[$code]??0) }}</strong></td>@endforeach</tr></table>
@include('gep._attendance-report-table',['reportRows'=>$report==='detail'?$studentRecords:$statistics,'rowOffset'=>1,'printReport'=>true])
<p class="gep-print-note">{{ $report==='detail'?'Only E, U and T records are listed. Totals include all recorded statuses.':'Students with no recorded attendance are included with zero counts.' }} Total Absent = E + U. Missed sessions are not added to the number of absent days. Only dates in the selected range are included.</p>
</body></html>
