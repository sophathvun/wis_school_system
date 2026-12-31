@php
    $identityPhoto=$case->student_photo?:($program==='wis'?$casePlacement?->student?->photo_path:($casePlacement?->gepStudent?->photo_path?:$casePlacement?->gepStudent?->student?->photo_path));
    $identityGroup=$program==='wis'?($casePlacement?->session?->session_short_name?:$casePlacement?->schoolGroup?->group_name):($casePlacement?->group?->group_code?:$casePlacement?->group?->session_name);
    $identityClass=preg_replace('/\s+/u','',$case->class_label??'');
    if($program==='wis'&&preg_match('/^\d/',$identityClass))$identityClass='G'.$identityClass;
    $identityPlacement=implode(' | ',array_filter([$case->academic_label,$caseCampus?->campus_name_en,implode('-',array_filter([$identityClass,$identityGroup]))]));
    $identityIssues=$case->referral_data['issues']??[];
@endphp
<section class="sd-case-identity" aria-label="Student and discipline case information">
    @include('student-support.referral-card-wave')
    <header class="sd-case-identity-header"><span class="sd-case-identity-number"><i class="ti ti-shield-check" aria-hidden="true"></i>Case #{{ $case->id }}</span><span class="support-status status-{{ $case->status }}">{{ ucfirst(str_replace('_',' ',$case->status)) }}</span></header>
    <div class="sd-case-identity-body">
        <div class="sd-case-identity-photo">@if($identityPhoto)<img data-case-photo src="{{ $program==='wis'?app(\App\Services\StudentPhotoCloud::class)->pathUrl($identityPhoto):asset('storage/'.$identityPhoto) }}" alt="{{ $case->student_name }}" width="112" height="140">@endif<span class="sd-case-photo-fallback" data-case-photo-fallback @if($identityPhoto) hidden @endif><i class="ti ti-user" aria-hidden="true"></i><span>No photo</span></span></div>
        <div class="sd-case-identity-student"><h2>Student Information</h2><span class="sd-case-identity-id"><i class="ti ti-id" aria-hidden="true"></i>{{ $case->student_code }}</span><strong lang="km">{{ $case->student_name_kh?:'Khmer name not recorded' }}</strong><strong lang="en">{{ $case->student_name }}</strong><p class="sd-case-identity-placement"><i class="ti ti-school" aria-hidden="true"></i><span>{{ $identityPlacement }}</span></p></div>
        <div class="sd-case-identity-issue"><h2>Issue</h2><h1>{{ $case->title }}</h1><dl><dt>Case</dt><dd>{{ $case->referral_data['category']['name_en']??$case->category }}</dd><dt>Issue</dt><dd><div class="sd-case-identity-subcases">@forelse($identityIssues as $issue)<span>{{ $issue['name_en']??$issue['name_kh']??'Specific issue' }}</span>@empty<span class="sd-case-identity-empty">No issues recorded</span>@endforelse</div></dd></dl></div>
    </div>
</section>
