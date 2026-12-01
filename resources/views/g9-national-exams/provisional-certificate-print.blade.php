@php($certificates = $certificates ?? [$certificate])
<!doctype html>
<html lang="km">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>G9 Provisional Certificate - {{ count($certificates) > 1 ? count($certificates).' certificates' : $certificates[0]['student_code'] }}</title>
    @vite('resources/js/khmer-calendar.js')
    <style>
        @font-face{font-family:certificate-body;src:url('data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/khmer/KhmerOSsiemreap.ttf'))) }}') format('truetype');font-weight:400;font-display:block}
        @font-face{font-family:certificate-heading;src:url('data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/khmer/KhmerOSmuollight.ttf'))) }}') format('truetype');font-weight:400;font-display:block}
        @font-face{font-family:certificate-ornament;src:url('data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/khmer/Tacteing.ttf'))) }}') format('truetype');font-weight:400;font-display:block}
        {!! file_get_contents(resource_path('css/pages/g9-provisional-certificate-print.css')) !!}
    </style>
</head>
<body>
    <header class="certificate-toolbar">
        <div><strong>G9 Provisional Certificate</strong><span>{{ count($certificates) }} certificate(s) · One student per page</span></div>
        <div class="certificate-toolbar-actions"><button type="button" data-certificate-print>Print Cert.</button><button type="button" data-certificate-close>Close</button></div>
        <small>A4 portrait · Scale 100% · Turn off browser headers and footers.</small>
    </header>
    @foreach($certificates as $certificate)
    <main class="certificate-preview" aria-label="Certificate print preview">
        <article class="certificate-sheet">
            @if($certificate['watermark'])<img class="certificate-watermark" src="{{ $certificate['watermark'] }}" alt="" aria-hidden="true">@endif
            <div class="certificate-content">
                <div class="certificate-motto">ព្រះរាជាណាចក្រកម្ពុជា<br>ជាតិ សាសនា ព្រះមហាក្សត្រ</div>
                <div class="certificate-ornament certificate-motto-ornament" aria-hidden="true">5</div>
                <div class="certificate-authority">
                    <div class="certificate-location">{{ \App\Support\G9ProvisionalCertificate::locationHeading($certificate['location']) }}</div>
                    <div>{{ $certificate['school'] }}</div>
                    <div class="certificate-reference">លេខ: {{ $certificate['number'] ? \App\Support\G9CandidateReport::digits($certificate['number']) : '……………………' }} ស.វ.អ.</div>
                </div>
                <h1>វិញ្ញាបនបត្របណ្ដោះអាសន្នមធ្យមសិក្សា បឋមភូមិ</h1>
                <div class="certificate-ornament certificate-title-ornament" aria-hidden="true">5</div>
                <p class="certificate-introduction">នាយក{{ $certificate['school'] }} បញ្ជាក់ថា:</p>
                <div class="certificate-student-layout">
                    <div class="certificate-photo-frame">
                        @if($certificate['photo'])<img src="{{ $certificate['photo'] }}" alt="Student photo">@else<div class="certificate-photo-empty">រូបថត</div>@endif
                    </div>
                    <div class="certificate-student-details">
                        <div class="certificate-identity-row certificate-name-row"><span>ឈ្មោះ:</span><strong>{{ $certificate['name'] }}</strong><span class="certificate-inline-detail"><span>ភេទ:</span> {{ $certificate['gender'] }}</span></div>
                        <div class="certificate-birth-row"><span>កើតថ្ងៃទី:</span><span>{{ $certificate['dob'] }}</span><span class="certificate-inline-detail"><span>នៅ</span> {{ $certificate['birthplace'] }}</span></div>
                        <div class="certificate-parent-row"><span>ឪពុកឈ្មោះ:</span><span>{{ $certificate['father'] }}</span><span class="certificate-inline-detail"><span>ម្តាយឈ្មោះ:</span> {{ $certificate['mother'] }}</span></div>
                        <p class="certificate-result">បានប្រឡងជាប់សញ្ញាបត្រមធ្យមសិក្សា បឋមភូមិ</p>
                        <div class="certificate-exam-date">សម័យប្រឡង: <span>{{ $certificate['exam_date'] }}</span> នៅមណ្ឌល: <span>{{ $certificate['exam_center'] }}</span></div>
                        <div class="certificate-exam-row"><span>បន្ទប់លេខ: <b class="certificate-number-value">{{ $certificate['room'] }}</b></span><span>លេខតុ: <b class="certificate-number-value">{{ $certificate['seat'] }}</b></span><span>និទ្ទេស: <b class="certificate-grade-value">{{ $certificate['mention'] }}</b></span></div>
                        <p class="certificate-attestation">វិញ្ញាបនបត្រនេះ បានចេញជូនសាមីខ្លួន ដើម្បីប្រើប្រាស់តាមផ្លូវការដែលអាចប្រើបាន។</p>
                    </div>
                </div>
                <div class="certificate-signing">
                    <div class="certificate-dates"><div data-certificate-lunar data-issue-date="{{ $certificate['issue_date'] ?? '' }}" @if(empty($certificate['lunar'])) hidden @endif>{{ $certificate['lunar'] }}</div><div>{{ $certificate['solar'] ?: 'ថ្ងៃទី………… ខែ………… ឆ្នាំ…………' }}</div><strong>នាយកសាលា</strong></div>
                </div>
                <aside class="certificate-notes"><div>កំណត់សម្គាល់:</div>@foreach($certificate['notes'] as $note)<p>- {{ $note }}</p>@endforeach</aside>
            </div>
        </article>
    </main>
    @endforeach
    <script>
        const previews=[...document.querySelectorAll('.certificate-preview')];
        const fillLunarDate=()=>{document.querySelectorAll('[data-certificate-lunar]').forEach(lunar=>{if(!lunar.textContent.trim()&&/^\d{4}-\d{2}-\d{2}$/.test(lunar.dataset.issueDate)&&typeof window.formatKhmerLunarDate==='function'){lunar.textContent=window.formatKhmerLunarDate(lunar.dataset.issueDate);lunar.hidden=!lunar.textContent.trim();}});};
        document.addEventListener('DOMContentLoaded',()=>{fillLunarDate();document.fonts.ready.then(fit);});
        const fitExamCenter=()=>{document.querySelectorAll('.certificate-exam-date').forEach(line=>{line.style.removeProperty('font-size');if(line.scrollWidth>line.clientWidth){const size=parseFloat(getComputedStyle(line).fontSize);line.style.fontSize=`${size*line.clientWidth/line.scrollWidth*.99}px`;}});};
        const fit=()=>{fitExamCenter();previews.forEach(preview=>{const sheet=preview.querySelector('.certificate-sheet');const scale=Math.min(1,Math.max(0.25,(innerWidth-32)/sheet.offsetWidth));preview.style.setProperty('--preview-scale',scale);preview.style.width=`${sheet.offsetWidth*scale}px`;preview.style.height=`${sheet.offsetHeight*scale}px`;});};
        document.querySelector('[data-certificate-print]').addEventListener('click',async()=>{fillLunarDate();await document.fonts.ready;await Promise.all([...document.images].map(image=>image.decode?.().catch(()=>{})||Promise.resolve()));fitExamCenter();window.print();});
        document.querySelector('[data-certificate-close]').addEventListener('click',()=>window.close());
        window.addEventListener('resize',fit);window.addEventListener('beforeprint',fitExamCenter);window.addEventListener('load',fit);document.fonts.ready.then(fit);fit();
    </script>
</body>
</html>
