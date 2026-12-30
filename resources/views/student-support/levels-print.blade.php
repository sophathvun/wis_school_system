<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>List of Disciplinary Level</title>
<style>
@unless($pdf)
@font-face{font-family:casekhmer;src:url('{{ asset('fonts/khmer/KhmerOSsiemreap.ttf') }}')}
@font-face{font-family:casemuol;src:url('{{ asset('fonts/khmer/KhmerOSmuollight.ttf') }}')}
@page{size:A4 portrait;margin:14mm 14mm 16mm;@bottom-center{content:"Page " counter(page) " of " counter(pages);font:8pt Arial,sans-serif;color:#687b73}}
@endunless
body{margin:0;background:{{ $pdf?'white':'#edf1f5' }};color:#000;font:10pt/1.6 casekhmer,Arial,sans-serif}
.sheet{background:white;@unless($pdf)box-sizing:border-box;width:210mm;min-height:297mm;margin:0 auto 24px;padding:14mm;@endunless}
.report-brand{height:25mm}.report-logo{width:55mm;height:auto;max-height:22mm;object-fit:contain}
h1{font-family:casemuol,serif;text-align:center;font-size:16pt;font-weight:normal;margin:0;line-height:1.8}h2{text-align:center;font-size:14pt;margin:0 0 5mm;font-weight:bold}
table{border-collapse:collapse;table-layout:fixed;width:100%}thead{display:table-header-group}th{background:#243957;color:white;text-align:center;padding:2.5mm 1.5mm;border:1px solid #243957;font-size:10pt}td{border:1px solid #9ca4ae;padding:2mm 1.5mm;vertical-align:middle;overflow-wrap:anywhere;word-wrap:break-word}td.number,td.level{text-align:center}.bilingual p{margin:0;white-space:pre-wrap}.consequence+.consequence{margin-top:3mm}tr{break-inside:avoid;page-break-inside:avoid}
.value-badge{display:inline-block;white-space:nowrap;font-size:8pt;line-height:1.8;color:#243957;background:#edf3ff;border:1px solid #d7e2f5;border-radius:5px;padding:1mm 1.5mm;overflow-wrap:normal;word-wrap:normal}
.consequence-values{white-space:nowrap}.consequence-values .value-badge{margin-right:1mm}
.toolbar{text-align:center;padding:18px}.toolbar button{padding:10px 24px;border:0;border-radius:8px;background:#243957;color:white;cursor:pointer}
@unless($pdf)@media print{body{background:white}.toolbar{display:none}.sheet{width:auto;min-height:0;margin:0;padding:0}th{-webkit-print-color-adjust:exact;print-color-adjust:exact}}@media screen and (max-width:800px){body{overflow-x:auto}.sheet{margin-left:0}}@endunless
</style></head><body>
@unless($pdf)<div class="toolbar"><button type="button" onclick="window.print()">Print A4 Report</button> <button type="button" onclick="window.close()">Close</button></div>@endunless
<main class="sheet"><div class="report-brand">@if($branding?->report_logo_1_path)@php($logo=$pdf?$pdfImage($branding->report_logo_1_path):asset('storage/'.$branding->report_logo_1_path))@if($logo)<img class="report-logo" src="{{ $logo }}" alt="School Logo 1">@endif @endif</div>
<h1 lang="km">តារាងកម្រិតនៃវិន័យ</h1><h2>List of Disciplinary Level</h2>
<table><thead><tr><th style="width:8%">Number</th><th style="width:19%">Level</th><th style="width:36%">Consequences</th><th style="width:37%">Description</th></tr></thead><tbody>
@forelse($categories as $level)
<tr><td class="number">{{ $loop->iteration }}</td><td class="level"><span class="value-badge"><span lang="km">{{ $level->name_kh }}</span>{{ $level->name_kh&&$level->name_en?' / ':'' }}<span lang="en">{{ $level->name_en }}</span></span></td><td class="consequence-values">
@foreach($level->assigned_consequences as $consequence)<span class="value-badge"><span lang="km">{{ $consequence->name_kh }}</span>{{ $consequence->name_kh&&$consequence->name_en?' / ':'' }}<span lang="en">{{ $consequence->name_en }}</span></span> @endforeach
</td><td class="bilingual"><p lang="km">{{ $level->description_kh??'' }}</p><p lang="en">{{ $level->description }}</p></td></tr>
@empty<tr><td colspan="4">No disciplinary levels configured.</td></tr>@endforelse
</tbody></table></main></body></html>
