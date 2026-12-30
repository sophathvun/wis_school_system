<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Specific Issue List</title>
<style>
@unless($pdf)
@font-face{font-family:casekhmer;src:url('{{ asset('fonts/khmer/KhmerOSsiemreap.ttf') }}')}
@font-face{font-family:casemuol;src:url('{{ asset('fonts/khmer/KhmerOSmuollight.ttf') }}')}
@page{size:A4 portrait;margin:12.7mm 10.16mm;@bottom-center{content:"Page " counter(page) " of " counter(pages);font:8pt Arial,sans-serif;color:#687b73}}
@endunless
body{margin:0;background:{{ $pdf?'white':'#edf1f5' }};color:#000;font:10pt/1.6 casekhmer,Arial,sans-serif}
.sheet{background:white;@unless($pdf)box-sizing:border-box;width:210mm;min-height:297mm;margin:0 auto 24px;padding:12.7mm 10.16mm;@endunless}
.report-logo{width:55mm;height:auto;max-height:22mm;object-fit:contain}.report-brand{height:25mm}
h1{font-family:casemuol,serif;text-align:center;font-size:16pt;font-weight:normal;margin:0;line-height:1.8}h2{text-align:center;font-size:14pt;line-height:1.6;margin:0 0 4mm;font-weight:bold}
table{border-collapse:collapse;table-layout:fixed;width:100%}thead{display:table-header-group}th{background:#243957;color:#fff;font-size:11pt;font-weight:bold;text-align:center;padding:2.5mm 1.5mm;border:1px solid #243957}
td{padding:2mm 1.5mm;vertical-align:middle;border:1px solid #9ca4ae;overflow-wrap:anywhere;word-wrap:break-word}td p{margin:0;white-space:pre-wrap}td.number{text-align:center}
.category-heading td{background:#e9edf2;font-size:11pt;font-weight:bold;text-align:left;padding:1.8mm 2mm}.issue-kh td:not(.number){border-bottom:0;padding-bottom:1mm}.issue-en td{border-top:0;padding-top:0}
tbody.issue-pair{break-inside:avoid;page-break-inside:avoid}.category-heading{break-after:avoid;page-break-after:avoid}tr{break-inside:avoid;page-break-inside:avoid}
.toolbar{text-align:center;padding:18px}.toolbar button{padding:10px 24px;border:0;border-radius:8px;background:#243957;color:white;cursor:pointer}
@unless($pdf)@media print{body{background:white}.toolbar{display:none}.sheet{width:auto;min-height:0;margin:0;padding:0}th,.category-heading td{-webkit-print-color-adjust:exact;print-color-adjust:exact}}@media screen and (max-width:800px){body{overflow-x:auto}.sheet{margin-left:0}}@endunless
</style></head><body>
@unless($pdf)<div class="toolbar"><button type="button" onclick="window.print()">Print A4 Report</button> <button type="button" onclick="window.close()">Close</button></div>@endunless
<main class="sheet"><div class="report-brand">@if($branding?->report_logo_1_path)@php($logo=$pdf?$pdfImage($branding->report_logo_1_path):asset('storage/'.$branding->report_logo_1_path))@if($logo)<img class="report-logo" src="{{ $logo }}" alt="School Logo 1">@endif @endif</div>
<h1 lang="km">តារាងបញ្ហាលម្អិត</h1><h2>Specific Issue List</h2>
<table><thead><tr><th style="width:9.2%">Number</th><th style="width:34.9%">Specific Issue</th><th style="width:55.9%">Description</th></tr></thead>
@forelse($categories->groupBy('parent_id') as $issues)
    @php($categoryNumber=$loop->iteration)
    <tbody><tr class="category-heading"><td colspan="3">{{ $categoryNumber }} - <span lang="km">{{ $issues->first()->category_name_kh }}</span>{{ $issues->first()->category_name_kh&&$issues->first()->category_name_en?' | ':'' }}{{ $issues->first()->category_name_en }}</td></tr></tbody>
    @foreach($issues as $issue)
    <tbody class="issue-pair"><tr class="issue-kh"><td class="number" rowspan="2">{{ $categoryNumber }}.{{ $loop->iteration }}</td><td lang="km"><p>{{ $issue->name_kh }}</p></td><td lang="km"><p>{{ $issue->description_kh??'' }}</p></td></tr><tr class="issue-en"><td lang="en"><p>{{ $issue->name_en }}</p></td><td lang="en"><p>{{ $issue->description }}</p></td></tr></tbody>
    @endforeach
@empty<tbody><tr><td colspan="3">No specific issues configured.</td></tr></tbody>@endforelse
</table></main></body></html>
