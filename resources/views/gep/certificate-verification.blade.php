<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>Verify GEP Certificate | Western International School</title>@vite('resources/css/pages/g9-certificate-verification.css')</head><body>
<main class="certificate-verification"><header><p>Western International School</p><h1>Certificate Verification</h1></header><section aria-label="Verified certificate"><p class="verification-status">Verified GEP Certificate</p><h2>Certificate of Completion</h2><dl>
<div><dt>Certificate Number</dt><dd>{{ $certificate->certificate_number }}</dd></div>
<div><dt>Student Name</dt><dd>{{ $certificate->student?->profile['full_name_en']??$certificate->snapshot['name_en']??'' }}@if($certificate->student?->profile['full_name_kh']??$certificate->snapshot['name_kh']??'')<span class="khmer-name" lang="km">{{ $certificate->student?->profile['full_name_kh']??$certificate->snapshot['name_kh'] }}</span>@endif</dd></div>
<div><dt>Academic Year / Term</dt><dd>{{ $certificate->snapshot['display']['term']??'' }}</dd></div>
<div><dt>Campus</dt><dd>{{ $certificate->snapshot['display']['campus']??'' }}</dd></div>
<div><dt>Level / Class</dt><dd>{{ $certificate->snapshot['display']['level']??'' }} / {{ $certificate->snapshot['display']['class']??'' }}</dd></div>
<div><dt>Given Date</dt><dd>{{ $settings->given_date->format('d M Y') }}</dd></div>
</dl></section></main></body></html>
