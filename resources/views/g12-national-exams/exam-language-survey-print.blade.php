<!doctype html>
<html lang="km">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Grade 12 — Survey Forms — {{ $year }}</title>
    <style>
        @font-face{font-family:language-body;src:url('data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/khmer/KhmerOSsiemreap.ttf'))) }}') format('truetype');font-weight:400;font-display:block}
        @font-face{font-family:language-heading;src:url('data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/khmer/KhmerOSmuollight.ttf'))) }}') format('truetype');font-weight:400;font-display:block}
        @font-face{font-family:language-ornament;src:url('data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/khmer/Tacteing.ttf'))) }}') format('truetype');font-display:block}
        {!! file_get_contents(resource_path('css/pages/g9-exam-language-print.css')) !!}
        {!! file_get_contents(resource_path('css/pages/g12-exam-language-survey-print.css')) !!}
    </style>
</head>
<body>
<header class="language-toolbar">
    <div><strong>Print Survey Form</strong><span>Grade 12 · {{ $year }} · {{ count($pages) }} form(s)</span></div>
    <div>@if($pages)<button type="button" data-language-print>Print Survey Forms ({{ count($pages) }})</button>@endif<button type="button" data-language-close>Close</button></div>
    <small>A4 portrait · Scale 100% · Turn off browser headers and footers. Choices and signatures remain blank for students to complete.</small>
    @if($unsupported)
    <div class="survey-notice" role="alert"><strong>{{ count($unsupported) }} student(s) not included</strong><p>These enrollments do not match one of the three survey forms. Check Student Enrollment: Group A/M + Science-English, or Group III + Science-Khmer / Social Science-Khmer.</p>
        <details><summary>View students needing correction</summary><ul>@foreach($unsupported as $student)<li>{{ $student['student_code'] }} · {{ $student['name'] }} · Group: {{ $student['group'] ?: 'Not assigned' }} · Track: {{ $student['track'] ?: 'Not assigned' }}</li>@endforeach</ul></details>
    </div>
    @endif
</header>
@foreach($pages as $form)
@php($partTime = $form['type']==='pt_science')
@php($social = $form['type']==='ft_social_science')
@php($gender = match(mb_strtolower(trim((string)($form['gender'] ?? '')))) { 'male','m','ប្រុស'=>'male', 'female','f','ស្រី'=>'female', default=>'' })
<main class="language-preview"><article class="language-sheet g12-survey-sheet{{ $partTime?' is-part-time':'' }}" data-survey-type="{{ $form['type'] }}" aria-label="{{ $form['type_label'] }}">
    <header class="language-letterhead">
        <div class="language-logo">@if($logo)<img src="{{ $logo }}" alt="Western International School">@else<strong>សាលាវេស្ទើនអន្តរជាតិ</strong><small>WESTERN INTERNATIONAL SCHOOL</small>@endif</div>
        <div class="language-motto">ព្រះរាជាណាចក្រកម្ពុជា<br>ជាតិ សាសនា ព្រះមហាក្សត្រ<div class="language-ornament" aria-hidden="true">5</div></div>
    </header>
    <h1>ពាក្យសុំប្រឡង<br>សញ្ញាបត្រមធ្យមសិក្សាទុតិយភូមិ (ថ្នាក់ទី ១២)</h1>
    <p class="language-year">ឆ្នាំសិក្សា: {{ \App\Support\G9CandidateReport::digits($year) }}</p>
    <h2 class="survey-subtitle">({{ $partTime?'សម្រាប់ថ្នាក់វិទ្យាសាស្ត្រ សិក្សាមួយពេល ព្រឹក ឬរសៀល':($social?'សម្រាប់ថ្នាក់វិទ្យាសាស្ត្រសង្គម សិក្សាពេញមួយថ្ងៃ':'សម្រាប់ថ្នាក់វិទ្យាសាស្ត្រ សិក្សាពេញមួយថ្ងៃ') }})</h2>
    <section class="language-student" aria-label="Student information">
        <div class="language-info-row language-names"><span>ឈ្មោះសិស្ស: <b class="language-fill">{{ $form['name_kh'] ?? '' }}</b></span><span>ឈ្មោះឡាតាំង: <b class="language-fill language-latin">{{ $form['name_en'] ?? '' }}</b></span><span class="language-gender">ភេទ: <i class="language-small-box{{ $gender==='female'?' is-ticked':'' }}" aria-hidden="true"></i> ស្រី <i class="language-small-box{{ $gender==='male'?' is-ticked':'' }}" aria-hidden="true"></i> ប្រុស</span></div>
        <div class="language-info-row survey-birth"><span>ថ្ងៃ-ខែ-ឆ្នាំកំណើត: <b class="language-fill">{{ $form['dob'] ?? '' }}</b></span><span>សញ្ជាតិ: <b class="language-fill">{{ $form['nationality'] ?? '' }}</b></span><span>ទីកន្លែងកំណើត: <b class="language-fill">{{ $form['birthplace'] ?? '' }}</b></span></div>
        <div class="language-info-row"><span>អត្តលេខ: <b class="language-fill language-latin">{{ $form['student_code'] ?? '' }}</b></span><span>រៀនថ្នាក់ទី: <b class="language-fill language-latin">{{ $form['grade'] ?? '' }}</b> ថ្នាក់ <strong>{{ $social?'វិទ្យាសាស្ត្រសង្គម':'វិទ្យាសាស្ត្រ' }}</strong></span><span>លេខទូរស័ព្ទទំនាក់ទំនង: <b class="language-fill language-latin">{{ $form['phone'] ?? '' }}</b></span></div>
        <div class="language-info-row language-address"><span>អាសយដ្ឋានបច្ចុប្បន្ន: ផ្ទះលេខ <b class="language-fill">{{ $form['house'] ?? '' }}</b></span><span>ផ្លូវលេខ <b class="language-fill">{{ $form['street'] ?? '' }}</b></span><span>ស/ក <b class="language-fill">{{ $form['commune'] ?? '' }}</b></span><span>ខ/ណ <b class="language-fill">{{ $form['district'] ?? '' }}</b></span><span>រាជធានី/ខេត្ត <b class="language-fill">{{ $form['province'] ?? '' }}</b></span></div>
        <div class="language-info-row"><span>ឪពុកឈ្មោះ: <b class="language-fill">{{ $form['father'] ?? '' }}</b></span><span>មុខរបរ: <b class="language-fill">{{ $form['father_occupation'] ?? '' }}</b></span></div>
        <div class="language-info-row"><span>ម្តាយឈ្មោះ: <b class="language-fill">{{ $form['mother'] ?? '' }}</b></span><span>មុខរបរ: <b class="language-fill">{{ $form['mother_occupation'] ?? '' }}</b></span></div>
    </section>
    <section class="survey-g9" aria-label="G9 exam history">
        <strong>ខ្ញុំបាទ/នាងខ្ញុំបានប្រឡងជាប់សញ្ញាបត្រមធ្យមសិក្សាបឋមភូមិ</strong>
        <div class="language-info-row"><span>សម័យប្រឡង: <b class="language-fill">{{ filled($form['g9']['exam_date'])?\App\Support\G9CandidateReport::khmerDate($form['g9']['exam_date']):'' }}</b></span><span>មណ្ឌលប្រឡង: <b class="language-fill">{{ $form['g9']['exam_center'] }}</b></span><span>លេខបន្ទប់: <b class="language-fill language-latin">{{ $form['g9']['room_number'] }}</b></span><span>លេខតុ: <b class="language-fill language-latin">{{ $form['g9']['seat_number'] }}</b></span></div>
    </section>
    <section class="language-declarations" aria-label="Student declarations">
        <div class="language-choice"><span class="language-checkbox" aria-hidden="true"></span><p>ខ្ញុំបាទ-នាងខ្ញុំដាក់ពាក្យប្រឡងសញ្ញាបត្រមធ្យមសិក្សាទុតិយភូមិតាមរយៈសាលាវេស្ទើនអន្តរជាតិ ដោយជ្រើសរើសយក <strong>ភាសាខ្មែរ</strong> {{ $partTime?'សម្រាប់ពេលប្រឡងគ្រប់មុខវិជ្ជា និងប្រឡងថ្នាក់':'ជាភាសាជ្រើសរើសសម្រាប់ពេលប្រឡងគ្រប់មុខវិជ្ជា និងប្រឡងថ្នាក់' }} @if($partTime)<span class="survey-stream-choice"><i class="language-small-box" aria-hidden="true"></i> <strong>វិទ្យាសាស្ត្រ</strong></span> <span class="survey-stream-choice"><i class="language-small-box" aria-hidden="true"></i> <strong>វិទ្យាសាស្ត្រសង្គម</strong></span>@else<strong>{{ $social?'វិទ្យាសាស្ត្រសង្គម':'វិទ្យាសាស្ត្រ' }}</strong>@endif។</p></div>
        @if($partTime)
        <div class="language-choice"><span class="language-checkbox" aria-hidden="true"></span><p>ខ្ញុំបាទ-នាងខ្ញុំដាក់ពាក្យប្រឡងសញ្ញាបត្រមធ្យមសិក្សាទុតិយភូមិតាមរយៈសាលាវេស្ទើនអន្តរជាតិ ដោយជ្រើសរើសប្រឡងថ្នាក់<strong>វិទ្យាសាស្ត្រ</strong> និងយក <strong>ភាសាអង់គ្លេស</strong> ជាភាសាជ្រើសរើសសម្រាប់ពេលប្រឡងគ្រប់មុខវិជ្ជាលើកលែងភាសាខ្មែរ។</p></div>
        @endif
        <div class="language-choice"><span class="language-checkbox" aria-hidden="true"></span><p>ខ្ញុំបាទ-នាងខ្ញុំមិនដាក់ពាក្យប្រឡងសញ្ញាបត្រមធ្យមសិក្សាទុតិយភូមិនៅសាលាវេស្ទើនអន្តរជាតិទេ ដោយខ្ញុំបាទ-នាងខ្ញុំ សម្រេចចិត្តដាក់ពាក្យប្រឡងនៅសាលាមួយទៀត។</p></div>
        <div class="language-choice"><span class="language-checkbox" aria-hidden="true"></span><p>ខ្ញុំបាទ-នាងខ្ញុំមិនដាក់ពាក្យប្រឡងសញ្ញាបត្រមធ្យមសិក្សាទុតិយភូមិនៅសាលាវេស្ទើនអន្តរជាតិទេ ដោយខ្ញុំបាទ-នាងខ្ញុំ មានសញ្ញាបត្រមធ្យមសិក្សាទុតិយភូមិហើយ។</p></div>
        <div class="language-choice"><span class="language-checkbox" aria-hidden="true"></span><p>ខ្ញុំបាទ-នាងខ្ញុំមិនដាក់ពាក្យប្រឡងសញ្ញាបត្រមធ្យមសិក្សាទុតិយភូមិនៅសាលាវេស្ទើនអន្តរជាតិទេ ដោយខ្ញុំបាទ-នាងខ្ញុំត្រូវទៅបន្តការសិក្សានៅក្រៅប្រទេស។</p></div>
    </section>
    <section class="language-signatures" aria-label="Signatures">
        <div class="language-student-signature"><p>រាជធានីភ្នំពេញ ថ្ងៃទី<span class="language-dots"></span> ខែ<span class="language-dots"></span> ឆ្នាំ<span class="language-dots"></span></p><strong>ហត្ថលេខាសាមីខ្លួន</strong></div>
        <div class="language-guardian-signature"><p>ថ្ងៃទី<span class="language-dots"></span> ខែ<span class="language-dots"></span> ឆ្នាំ<span class="language-dots"></span></p><strong>ហត្ថលេខា និង ឈ្មោះ មាតាបិតា ឬអាណាព្យាបាល</strong></div>
        <div class="language-director-signature"><p>ថ្ងៃទី<span class="language-dots"></span> ខែ<span class="language-dots"></span> ឆ្នាំ<span class="language-dots"></span></p><strong>នាយកសាលា</strong></div>
    </section>
</article></main>
@endforeach
<script>
const previews=[...document.querySelectorAll('.language-preview')];
const fit=()=>previews.forEach(preview=>{const sheet=preview.querySelector('.language-sheet'),scale=Math.min(1,(innerWidth-24)/sheet.offsetWidth);preview.style.setProperty('--language-scale',scale);preview.style.width=sheet.offsetWidth*scale+'px';preview.style.height=sheet.offsetHeight*scale+'px';});
document.querySelector('[data-language-print]')?.addEventListener('click',async()=>{await document.fonts.ready;await Promise.all([...document.images].map(img=>img.decode?.().catch(()=>{})||Promise.resolve()));window.print();});
document.querySelector('[data-language-close]').addEventListener('click',()=>window.close());
window.addEventListener('resize',fit);window.addEventListener('load',fit);document.fonts.ready.then(fit);fit();
</script>
</body></html>
