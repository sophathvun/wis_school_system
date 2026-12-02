<section class="language-report-page {{ $page['type']==='all'?'language-report-wide':'' }} {{ $page['type']==='campus'?'g9-campus-statistics':'' }}">
    <table class="language-report-letterhead"><tr><td class="language-report-logo">@if($logo)<img src="{{ $logo }}" alt="School logo" @if($page['type']==='campus') width="208" style="width:55mm;height:auto;max-height:32mm;object-fit:contain" @endif>@else<span>សាលាវេស្ទើនអន្តរជាតិ</span>@endif</td><td class="language-report-motto">ព្រះរាជាណាចក្រកម្ពុជា<br>ជាតិ សាសនា ព្រះមហាក្សត្រ<div class="language-report-ornament">5</div></td></tr></table>
    <h1>{{ $page['custom_title'] }}@if($page['type']==='all') (ថ្នាក់ទី៩)@endif</h1>
    <div class="language-report-year">ឆ្នាំសិក្សា៖ {{ \App\Support\G9CandidateReport::digits($page['year']) }}</div>
    @if($page['type']==='campus')<div class="language-report-year">ថ្នាក់ទី ៩</div>@endif
    @foreach($page['tables'] as $table)
    @if($table['caption'])<h2>{{ $table['caption'] }}</h2>@endif
    <table class="language-report-table"><colgroup>@foreach($table['widths'] as $width)<col style="width:{{ $width/array_sum($table['widths'])*100 }}%">@endforeach</colgroup><thead>
        @foreach($table['headers'] as $header)<tr>@foreach($header as $cell)<th class="{{ $cell['style'] }}" colspan="{{ $cell['colspan'] }}" rowspan="{{ $cell['rowspan'] }}">{{ $cell['value'] }}</th>@endforeach</tr>@endforeach
    </thead><tbody>@foreach($table['rows'] as $row)<tr class="{{ !empty($row['total'])?'language-report-total':'' }}">@foreach($row['cells'] as $column=>$cell)<td width="{{ $table['widths'][$column]/array_sum($table['widths'])*100 }}%" class="{{ $cell['style'] }}">{{ $cell['value'] }}</td>@endforeach</tr>@endforeach</tbody></table>
    @endforeach
    @foreach($page['notes'] as $note)<p class="language-report-note">{{ $note }}</p>@endforeach
    @if(!empty($page['campus_signatures']))@include('shared.exam-language-signatures')@endif
    @if($page['type']==='all')<div class="language-report-office"><strong>ការិយាល័យសិក្សា</strong><br>{{ $page['office_date'] }}</div>@endif
    <p class="language-report-page-number">ទំព័រ {{ \App\Support\G9CandidateReport::digits($page['page']) }} / {{ \App\Support\G9CandidateReport::digits($page['pages']) }}</p>
</section>
