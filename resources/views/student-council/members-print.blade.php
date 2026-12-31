<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Student Leadership Members</title>
<style>
@unless($pdf)
@font-face{font-family:casekhmer;src:url('{{ asset('fonts/khmer/KhmerOSsiemreap.ttf') }}')}
@font-face{font-family:casemuol;src:url('{{ asset('fonts/khmer/KhmerOSmuollight.ttf') }}')}
@page{size:A4 portrait;margin:14mm}
@endunless
body{margin:0;font-family:dejavusans,Arial,sans-serif;color:#24364c;font-size:8.5pt;line-height:1.6;background:{{ $pdf?'white':'#edf1f5' }}}
.sheet{background:white;@unless($pdf)box-sizing:border-box;width:210mm;min-height:297mm;margin:0 auto 24px;padding:14mm;@endunless}
.khmer{font-family:casekhmer,Arial,sans-serif}.report-logo{width:50mm;height:auto;max-height:20mm;object-fit:contain}.report-brand{height:22mm;text-align:left}
h1{font-family:casemuol,serif;text-align:center;font-size:16pt;font-weight:normal;line-height:1.8;margin:5mm 0 1mm}h2{text-align:center;font-size:11pt;margin:0 0 2mm}.report-meta{text-align:center;color:#61718a;margin:0 0 5mm;font-size:8pt}
table{width:100%;border-collapse:collapse;table-layout:fixed}thead{display:table-header-group}th{padding:2.5mm 1.5mm;background:#293959;color:#fff;font-size:8pt;text-align:center}td{border:1px solid #d8e0e9;padding:2.5mm 1.5mm;vertical-align:middle;overflow-wrap:anywhere;word-wrap:break-word}tr{break-inside:avoid}td.number{text-align:center}.photo-cell,.grade-cell{text-align:center}.student-photo{border-radius:10px;width:15mm;height:20mm;object-fit:cover}.photo-placeholder{margin:0 auto;border-radius:10px;width:15mm;height:20mm;line-height:20mm;text-align:center;font-size:7pt;background:#f3f6f9;color:#7a8799}.student-id{font-weight:bold;color:#305d9a}.position-dates{font-size:7.5pt;margin-top:2mm}.muted{color:#64758b}
.toolbar{text-align:center;padding:18px}.toolbar button{padding:10px 22px;border:0;border-radius:8px;background:#293959;color:white;cursor:pointer}
@unless($pdf)@media print{body{background:white}.toolbar{display:none}.sheet{width:auto;min-height:0;margin:0;padding:0}th{-webkit-print-color-adjust:exact;print-color-adjust:exact}}@media screen and (max-width:800px){body{overflow-x:auto}.sheet{margin-left:0}}@endunless
</style></head><body>
@unless($pdf)<div class="toolbar"><button type="button" onclick="window.print()">Print A4 Report</button> <button type="button" onclick="window.close()">Close</button></div>@endunless
<main class="sheet">
    <div class="report-brand">@if($branding?->report_logo_1_path)@php($logo=$pdf?$pdfImage($branding->report_logo_1_path):asset('storage/'.$branding->report_logo_1_path))@if($logo)<img class="report-logo" src="{{ $logo }}" alt="School Logo 1">@endif @endif</div>
    <h1 lang="km">{{ \App\Support\StudentCouncilMemberReport::TITLE_KH }}</h1><h2>Student Leadership Members</h2>
    <p class="report-meta">{{ $yearLabel?'Academic Year: '.$yearLabel.' | ':'' }}Total: {{ $rows->count() }} member(s)</p>
    <table><thead><tr><th style="width:6%">No.</th><th style="width:12%">Student Photo</th><th style="width:27%">Student Information</th><th style="width:17%">Grade</th><th style="width:38%">Leadership Position</th></tr></thead><tbody>
    @forelse($rows as $row)
        <tr><td class="number">{{ $loop->iteration }}</td><td class="photo-cell">@php($photo=$row['photo_path']?($pdf?app(\App\Services\StudentCouncilReportImage::class)->photoUri($row['photo_path'],$row['photo_student']??null):($row['photo_url']??null)):null)@if($photo)<img class="student-photo" src="{{ $photo }}" alt="Student photo" @unless($pdf)onerror="this.style.display='none'"@endunless>@else<div class="photo-placeholder">No photo</div>@endif</td>
        <td><div class="student-id">{{ $row['student_id'] }}</div><div class="khmer" lang="km">{{ $row['name_kh'] }}</div><div>{{ $row['name_en'] }}</div></td>
        <td class="grade-cell"><div>{{ $row['campus'] }}</div><div>{{ $row['grade_group'] }}</div>@unless($yearLabel)<div class="muted">{{ $row['academic_year'] }}</div>@endunless</td>
        <td><div class="khmer" lang="km">{{ $row['position_kh'] }}</div><div>{{ $row['position_en'] }}</div><div class="position-dates">From: {{ $row['from'] }}<br>To: {{ $row['to'] }}</div></td></tr>
    @empty<tr><td colspan="5">No members match these filters.</td></tr>@endforelse
    </tbody></table>
</main></body></html>
