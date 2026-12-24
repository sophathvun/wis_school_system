<!doctype html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $reportTitle ?? 'WIS Scholarship Answer Sheets' }}</title>
<style>@page{size:A4 portrait;margin:0}*{box-sizing:border-box}body{margin:0;background:#e7edf5;font-family:Arial,sans-serif}.answer-print-tools{padding:12px;text-align:center}.answer-print-page{width:210mm;height:297mm;margin:12px auto;background:white;break-after:page;page-break-after:always;overflow:hidden}.answer-print-page:last-child{break-after:auto;page-break-after:auto}.answer-print-page svg{display:block;width:210mm;height:297mm}@media print{body{background:white}.answer-print-tools{display:none}.answer-print-page{margin:0}}@media screen and (max-width:800px){.answer-print-page{margin-left:0}}</style></head><body>
<div class="answer-print-tools"><button type="button" onclick="window.print()">Print / Save as PDF</button><p>A4 · Portrait · Actual size / 100% · Margins: None · Turn browser headers and footers off.</p></div>
@if($duplex??false)
<div class="answer-print-tools"><strong>Double-sided: Set A on the front, Set B on the back.</strong><p>Print on both sides and select Flip on long edge. Pages are paired for each student in room and seat order. Use one page per side.</p></div>
@endif
@foreach($pages as $svg)<section class="answer-print-page">{!! $svg !!}</section>@endforeach
<script>
    const fitStudentNames=()=>document.querySelectorAll('[data-answer-student-name], [data-answer-fit-text]').forEach(name=>{
        const maximum=Number(name.dataset.maxFontSize),available=Number(name.dataset.fitWidth)-1;
        name.setAttribute('font-size',maximum);
        const measured=name.getComputedTextLength();
        if(measured>available)name.setAttribute('font-size',maximum*available/measured);
    });
    fitStudentNames();
    document.fonts.ready.then(fitStudentNames);
    window.addEventListener('beforeprint',fitStudentNames);
</script>
</body></html>
