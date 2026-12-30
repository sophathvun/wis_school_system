@php
    $specificIssues=$specificIssues??false;
    $consequences=$consequences??false;
    $title=$specificIssues?'Specific Issue List':'Case Categories';
    $titleKh=$specificIssues?'តារាងបញ្ហាលម្អិត':'តារាងប្រភេទនៃបញ្ញា';
    if($consequences){$title='List of Consequences';$titleKh=null;}
    $logoPath=$branding?->report_logo_1_path;
@endphp
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $title }}</title>
<style>
@if(!$pdf)@font-face{font-family:casekhmer;src:url('{{ asset('fonts/khmer/KhmerOSsiemreap.ttf') }}')}@endif
@if(!$pdf)@font-face{font-family:casemuol;src:url('{{ asset('fonts/khmer/KhmerOSmuollight.ttf') }}') format('truetype');font-weight:normal;font-style:normal}@endif
@unless($pdf)@page{size:A4 portrait;margin:14mm 14mm 16mm;@if($consequences)@bottom-center{content:"Page " counter(page) " of " counter(pages);font:8pt Arial,sans-serif;color:#687b73}@endif}@endunless
body{font-family:dejavusans,Arial,sans-serif;font-size:10pt;line-height:1.6;color:#24364c;margin:0;background:{{ $pdf?'#fff':'#edf1f5' }}}
.sheet{background:#fff;@if(!$pdf)box-sizing:border-box;width:210mm;min-height:297mm;margin:0 auto 24px;padding:14mm;@endif}
.khmer{font-family:casekhmer,Arial,sans-serif}.school-logo{max-width:65mm;max-height:22mm;object-fit:contain}header{min-height:22mm;text-align:left}
h1{text-align:center;font-size:18pt;font-weight:normal;margin:7mm 0 1mm}h2{text-align:center;font-size:13pt;margin:0 0 7mm}
h1.khmer{font-family:casemuol,'Khmer OS Muol Light',serif}
.number-badge{display:inline-block;min-width:14px;padding:2px 7px;border:1px solid #d5e1f4;border-radius:7px;background:#edf3ff;color:#345b9b;font-weight:bold}.category-group{background:#f4f7fc}.group-start td{border-top:2px solid #aebfd8}
table{width:100%;border-collapse:collapse;table-layout:fixed}thead{display:table-header-group}th{background:#263c5c;color:white;padding:3mm;text-align:left;font-size:9pt}td{padding:3mm;border:1px solid #d6dde7;vertical-align:top;overflow-wrap:anywhere;word-wrap:break-word}td.number{text-align:center}td p{margin:0;white-space:pre-wrap}tr{break-inside:avoid}small{font-size:9pt}.toolbar{text-align:center;padding:18px}.toolbar button{border:0;border-radius:8px;padding:10px 24px;background:#263c5c;color:#fff;font-size:11pt;cursor:pointer}
@unless($pdf)
@media print{body{background:white}.toolbar{display:none}.sheet{width:auto;min-height:0;margin:0;padding:0}th{-webkit-print-color-adjust:exact;print-color-adjust:exact}}
@media screen and (max-width:800px){.sheet{width:100%;padding:5vw}}
@endunless
</style></head><body>
@unless($pdf)<div class="toolbar"><button type="button" onclick="window.print()">Print A4 Report</button> <button type="button" onclick="window.close()">Close</button></div>@endunless
<div class="sheet">
    <header>@if($logoPath)@php($logo=$pdf?$pdfImage($logoPath):asset('storage/'.$logoPath))@if($logo)<img class="school-logo" style="width:55mm;height:auto" src="{{ $logo }}" alt="School Logo 1">@endif @endif</header>
    @if($titleKh)<h1 class="khmer" lang="km">{{ $titleKh }}</h1>@endif<h2>{{ $title }}</h2>
    <table><thead><tr><th style="width:9%">Number</th>@if($specificIssues)<th style="width:25%">Categories</th><th style="width:30%">Specific Issue</th><th style="width:36%">Description</th>@else<th style="width:36%">{{ $consequences?'Consequence Name':'Case Category Name' }}</th><th style="width:55%">Description</th>@endif</tr></thead><tbody>
        @if($specificIssues)
            @forelse($categories->groupBy('parent_id') as $issues)
                @foreach($issues as $category)
                    <tr @if($loop->first) class="group-start" @endif><td class="number"><span class="number-badge">{{ $loop->iteration }}</span></td>
                        @if($loop->first)<td class="category-group" rowspan="{{ $issues->count() }}">@if($category->category_name_kh)<div class="khmer" lang="km">{{ $category->category_name_kh }}</div>@endif<div>{{ $category->category_name_en }}</div></td>@endif
                        <td>@if($category->name_kh)<div class="khmer" lang="km">{{ $category->name_kh }}</div>@endif<div>{{ $category->name_en }}</div></td><td class="khmer">@if(filled($category->description_kh??null))<p lang="km">{{ $category->description_kh }}</p>@endif<p lang="en">{{ $category->description }}</p></td>
                    </tr>
                @endforeach
            @empty<tr><td colspan="4">No specific issues configured.</td></tr>@endforelse
        @else
            @forelse($categories as $category)
                <tr><td class="number"><span class="number-badge">{{ $loop->iteration }}</span></td><td>@if($category->name_kh)<div class="khmer" lang="km">{{ $category->name_kh }}</div>@endif<div lang="en">{{ $category->name_en }}</div></td><td class="khmer">@if($consequences&&filled($category->description_kh??null))<p lang="km">{{ $category->description_kh }}</p>@endif<p lang="en">{{ $category->description }}</p></td></tr>
            @empty<tr><td colspan="3">{{ $consequences?'No consequences configured.':'No case categories configured.' }}</td></tr>@endforelse
        @endif
    </tbody></table>
</div></body></html>
