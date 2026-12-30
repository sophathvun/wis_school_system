@php
    $photo=$record->student_photo?:($program==='wis'?$casePlacement?->student?->photo_path:($casePlacement?->gepStudent?->photo_path?:$casePlacement?->gepStudent?->student?->photo_path));
    $group=$program==='wis'?($casePlacement?->session?->session_short_name?:$casePlacement?->schoolGroup?->group_name):($casePlacement?->group?->group_code?:$casePlacement?->group?->session_name);
    $placement=implode(' - ',array_filter([$caseCampus?->campus_name_en,preg_replace('/\s+/u','',$record->class_label??''),$group]));
    $intake=$record->referral_data??[];
    $logoSrc=$pdfImage($branding?->report_logo_1_path);
    $photoSrc=$pdfImage($photo);
@endphp
<html><head><meta charset="utf-8"><style>
body{font-family:dejavusans;font-size:10pt;color:#233749;line-height:1.55}h1{text-align:center;color:#145343;font-size:20pt;margin:5mm 0 1mm}.reference{text-align:center;color:#516575;margin:0 0 7mm;font-size:11pt}.logo{max-width:65mm;max-height:22mm}.student-card{width:100%;border-collapse:collapse;background:#f7fbf9;border:1px solid #ccdcd7;margin-bottom:6mm;table-layout:fixed}.student-card td{vertical-align:top;padding:5mm;word-wrap:break-word}.student-card .photo-cell{width:25mm;padding-right:0}.photo{width:25mm;height:32mm}.photo-empty{background:#edf3ef;border:1px solid #d8e4df;padding:12mm 1mm;text-align:center;color:#718077;font-size:8pt}.student-card .enrollment{border-left:1px solid #d5e2dc}.label{font-size:8pt;color:#667b75}.card-heading{font-size:9pt;color:#326452;text-transform:uppercase;font-weight:bold;margin-bottom:2mm}.khmer{font-family:casekhmer;font-size:11pt}.section-title{font-size:11pt;color:#245b47;padding:2mm 3mm;background:#eaf3ef;border-left:3px solid #327b61;margin:5mm 0 3mm}h3{font-size:12pt;margin:0 0 3mm}.details{width:100%;border-collapse:collapse;table-layout:fixed}.details td{width:50%;vertical-align:top;padding:0 5mm 2mm 0}.tag{font-size:9pt;color:#326452}.prose{line-height:1.7;word-wrap:break-word}.prepared{border-top:1px solid #d9e1df;margin-top:8mm;padding-top:3mm;color:#687b73;font-size:8pt}
</style></head><body>
@if($logoSrc)<img class="logo" src="{{ $logoSrc }}">@endif
<h1>Case Summary</h1><p class="reference">(Case #: {{ $record->id }})</p>
<table class="student-card"><tr><td class="photo-cell">@if($photoSrc)<img class="photo" src="{{ $photoSrc }}">@else<div class="photo-empty">No photo</div>@endif</td><td><div class="card-heading">Student Information</div><span class="label">Student ID</span><br><b>{{ $record->student_code }}</b><br><span class="khmer">{{ $record->student_name_kh?:'Khmer name not recorded' }}</span><br><b>{{ $record->student_name }}</b></td><td class="enrollment"><div class="card-heading">Enrollment</div><span class="label">Academic Year</span><br><b>{{ $record->academic_label?:'Not recorded' }}</b><br><span class="label">Campus - Grade - Group</span><br><b>{{ $placement?:'Not recorded' }}</b></td></tr></table>
<h2 class="section-title">Case Overview</h2><h3>{{ $record->title }}</h3>
<table class="details"><tr><td><span class="label">Case category</span><br>{{ $intake['category']['name_en']??$record->category }}</td><td><span class="label">Date of concern</span><br>{{ $record->occurred_on?->format('d M Y') }}</td></tr><tr><td><span class="label">Status / Priority</span><br>{{ ucfirst(str_replace('_',' ',$record->status)) }} / {{ ucfirst($record->priority) }}</td><td><span class="label">Referred by</span><br>{{ $record->creator?->name??'Not recorded' }}</td></tr><tr><td><span class="label">Assigned staff</span><br>{{ $record->assignee?->name??'Awaiting assignment' }}</td><td><span class="label">Review date</span><br>{{ $record->review_on?->format('d M Y')??'Not set' }}</td></tr></table>
@if($intake['meeting_with']??[])<span class="label">Meeting with</span><p>{{ collect($intake['meeting_with'])->map(fn($role)=>ucfirst($role))->implode(', ') }}</p>@endif
@include('student-support.meeting-contacts')
@if($intake['issues']??[])<span class="label">Issues</span><p class="tag">{{ collect($intake['issues'])->map(fn($issue)=>$issue['name_en']??$issue['name_kh']??'')->implode(' / ') }}</p>@endif
<h2 class="section-title">Issue Description</h2><div class="prose">{!! nl2br(e($record->description)) !!}</div>
@if(filled($intake['additional_comment']??null))<h2 class="section-title">Additional Comment</h2><div class="prose">{!! nl2br(e($intake['additional_comment'])) !!}</div>@endif
@if($record->closure_summary)<h2 class="section-title">Closure Summary</h2><div class="prose">{!! nl2br(e($record->closure_summary)) !!}</div>@endif
<div class="prepared">Prepared {{ now()->timezone(\App\Services\StudentSupport::TIMEZONE)->format('d M Y H:i') }} &middot; {{ $r->user()->name }}<br>Private school record. Share only with authorized recipients.</div>
</body></html>
