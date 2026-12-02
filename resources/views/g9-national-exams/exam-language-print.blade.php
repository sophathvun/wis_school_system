<!doctype html>
<html lang="km">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Grade 9 — Select Exam Language — {{ $year }}</title>
    <style>
        @font-face{font-family:language-body;src:url('data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/khmer/KhmerOSsiemreap.ttf'))) }}') format('truetype');font-weight:400;font-display:block}
        @font-face{font-family:language-heading;src:url('data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/khmer/KhmerOSmuollight.ttf'))) }}') format('truetype');font-weight:400;font-display:block}
        @font-face{font-family:language-ornament;src:url('data:font/ttf;base64,{{ base64_encode(file_get_contents(public_path('fonts/khmer/Tacteing.ttf'))) }}') format('truetype');font-display:block}
        {!! file_get_contents(resource_path('css/pages/g9-exam-language-print.css')) !!}
    </style>
</head>
<body>
<header class="language-toolbar"><div><strong>Select Exam Language</strong><span>Grade 9 · {{ $year }} · {{ count($pages) }} form(s)</span></div><div><button type="button" data-language-print>Print Forms</button><button type="button" data-language-close>Close</button></div><small>A4 portrait · Scale 100% · Turn off browser headers and footers. Leave choices blank for students to complete and sign.</small></header>
@foreach($pages as $form)
@php($gender = match(mb_strtolower(trim((string)($form['gender'] ?? '')))) { 'male','m','ប្រុស'=>'male', 'female','f','ស្រី'=>'female', default=>'' })
<main class="language-preview"><article class="language-sheet">
    <header class="language-letterhead">
        <div class="language-logo">@if($logo)<img src="{{ $logo }}" alt="Western International School">@else<strong>សាលាវេស្ទើនអន្តរជាតិ</strong><small>WESTERN INTERNATIONAL SCHOOL</small>@endif</div>
        <div class="language-motto">ព្រះរាជាណាចក្រកម្ពុជា<br>ជាតិ សាសនា ព្រះមហាក្សត្រ<div class="language-ornament" aria-hidden="true">5</div></div>
    </header>
    <h1>ពាក្យសុំប្រឡង<br>សញ្ញាបត្រមធ្យមសិក្សា បឋមភូមិ ថ្នាក់ជាតិ (ថ្នាក់ទី៩)</h1>
    <p class="language-year">ឆ្នាំសិក្សា: {{ \App\Support\G9CandidateReport::digits($year) }}</p>
    <section class="language-student" aria-label="Student information">
        <div class="language-info-row language-names"><span>ឈ្មោះសិស្ស: <b class="language-fill">{{ $form['name_kh'] ?? '' }}</b></span><span>ឈ្មោះឡាតាំង: <b class="language-fill language-latin">{{ $form['name_en'] ?? '' }}</b></span><span class="language-gender">ភេទ: <i class="language-small-box{{ $gender==='female'?' is-ticked':'' }}" aria-hidden="true"></i> ស្រី <i class="language-small-box{{ $gender==='male'?' is-ticked':'' }}" aria-hidden="true"></i> ប្រុស</span></div>
        <div class="language-info-row"><span>ថ្ងៃ-ខែ-ឆ្នាំកំណើត: <b class="language-fill">{{ $form['dob'] ?? '' }}</b></span><span>សញ្ជាតិ: <b class="language-fill">{{ $form['nationality'] ?? '' }}</b></span></div>
        <div class="language-info-row"><span>ទីកន្លែងកំណើត: <b class="language-fill">{{ $form['birthplace'] ?? '' }}</b></span></div>
        <div class="language-info-row language-address"><span>អាសយដ្ឋានបច្ចុប្បន្ន: ផ្ទះលេខ <b class="language-fill">{{ $form['house'] ?? '' }}</b></span><span>ផ្លូវលេខ <b class="language-fill">{{ $form['street'] ?? '' }}</b></span><span>ស/ក <b class="language-fill">{{ $form['commune'] ?? '' }}</b></span><span>ខ/ណ <b class="language-fill">{{ $form['district'] ?? '' }}</b></span><span>រាជធានី/ខេត្ត <b class="language-fill">{{ $form['province'] ?? '' }}</b></span></div>
        <div class="language-info-row"><span>អត្តលេខ: <b class="language-fill language-latin">{{ $form['student_code'] ?? '' }}</b></span><span>រៀនថ្នាក់ទី: <b class="language-fill language-latin">{{ $form['grade'] ?? '' }}</b></span><span>លេខទូរស័ព្ទទំនាក់ទំនង: <b class="language-fill language-latin">{{ $form['phone'] ?? '' }}</b></span></div>
        <div class="language-info-row"><span>ឪពុកឈ្មោះ: <b class="language-fill">{{ $form['father'] ?? '' }}</b></span><span>មុខរបរ: <b class="language-fill">{{ $form['father_occupation'] ?? '' }}</b></span></div>
        <div class="language-info-row"><span>ម្តាយឈ្មោះ: <b class="language-fill">{{ $form['mother'] ?? '' }}</b></span><span>មុខរបរ: <b class="language-fill">{{ $form['mother_occupation'] ?? '' }}</b></span></div>
    </section>
    <section class="language-declarations" aria-label="Student declarations">
        <div class="language-choice"><span class="language-checkbox" aria-hidden="true"></span><p>ខ្ញុំបាទ-នាងខ្ញុំដាក់ពាក្យប្រឡងសញ្ញាបត្រមធ្យមសិក្សា បឋមភូមិតាមរយៈសាលាវេស្ទើនអន្តរជាតិ ដោយជ្រើសរើស យក<strong>ភាសាខ្មែរ</strong> ជាភាសាជ្រើសរើសសម្រាប់ពេលប្រឡងគ្រប់មុខវិជ្ជា។</p></div>
        <div class="language-choice"><span class="language-checkbox" aria-hidden="true"></span><p>ខ្ញុំបាទ-នាងខ្ញុំដាក់ពាក្យប្រឡងសញ្ញាបត្រមធ្យមសិក្សា បឋមភូមិតាមរយៈសាលាវេស្ទើនអន្តរជាតិ ដោយជ្រើសរើស យក<strong>ភាសាអង់គ្លេស</strong> ជាភាសាជ្រើសរើសសម្រាប់ពេលប្រឡងគ្រប់មុខវិជ្ជាលើកលែងភាសាខ្មែរ។</p></div>
        <div class="language-choice"><span class="language-checkbox" aria-hidden="true"></span><p>ខ្ញុំបាទ-នាងខ្ញុំមិនដាក់ពាក្យប្រឡងសញ្ញាបត្រមធ្យមសិក្សា បឋមភូមិនៅសាលាវេស្ទើនអន្តរជាតិទេ ដោយខ្ញុំបាទ-នាងខ្ញុំសម្រេចចិត្តដាក់ពាក្យប្រឡងនៅសាលាមួយទៀត។</p></div>
        <div class="language-choice"><span class="language-checkbox" aria-hidden="true"></span><p>ខ្ញុំបាទ-នាងខ្ញុំមិនដាក់ពាក្យប្រឡងសញ្ញាបត្រមធ្យមសិក្សា បឋមភូមិនៅសាលាវេស្ទើនអន្តរជាតិទេ ដោយខ្ញុំបាទ-នាងខ្ញុំមានសញ្ញាបត្រមធ្យមសិក្សា បឋមភូមិហើយ ។</p></div>
        <div class="language-choice"><span class="language-checkbox" aria-hidden="true"></span><p>ខ្ញុំបាទ-នាងខ្ញុំមិនដាក់ពាក្យប្រឡងសញ្ញាបត្រមធ្យមសិក្សា បឋមភូមិនៅសាលាវេស្ទើនអន្តរជាតិទេ ដោយខ្ញុំបាទ-នាងខ្ញុំ ត្រូវទៅបន្តការសិក្សានៅក្រៅប្រទេស។</p></div>
    </section>
    <section class="language-signatures" aria-label="Signatures">
        <div class="language-student-signature"><p>ថ្ងៃទី<span class="language-dots"></span> ខែ<span class="language-dots"></span> ឆ្នាំ<span class="language-dots"></span></p><strong>ហត្ថលេខា និង ឈ្មោះសាមីខ្លួន</strong></div>
        <div class="language-guardian-signature"><p>ថ្ងៃទី<span class="language-dots"></span> ខែ<span class="language-dots"></span> ឆ្នាំ<span class="language-dots"></span></p><strong>ហត្ថលេខា និង ឈ្មោះអាណាព្យាបាល</strong></div>
        <div class="language-director-signature"><p>ថ្ងៃទី<span class="language-dots"></span> ខែ<span class="language-dots"></span> ឆ្នាំ<span class="language-dots"></span></p><strong>នាយកសាលា</strong></div>
    </section>
</article></main>
@endforeach
<script>
const previews=[...document.querySelectorAll('.language-preview')];
const fit=()=>previews.forEach(preview=>{const sheet=preview.querySelector('.language-sheet'),scale=Math.min(1,(innerWidth-24)/sheet.offsetWidth);preview.style.setProperty('--language-scale',scale);preview.style.width=sheet.offsetWidth*scale+'px';preview.style.height=sheet.offsetHeight*scale+'px';});
document.querySelector('[data-language-print]').addEventListener('click',async()=>{await document.fonts.ready;await Promise.all([...document.images].map(img=>img.decode?.().catch(()=>{})||Promise.resolve()));window.print();});
document.querySelector('[data-language-close]').addEventListener('click',()=>window.close());
window.addEventListener('resize',fit);window.addEventListener('load',fit);document.fonts.ready.then(fit);fit();
</script>
</body></html>
