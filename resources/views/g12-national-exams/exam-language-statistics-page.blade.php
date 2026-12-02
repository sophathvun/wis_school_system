<section class="language-report-page {{ $page['type']==='all'?'language-report-wide':'' }}">
    <table class="language-report-letterhead"><tr><td class="language-report-logo">@if($logo)<img src="{{ $logo }}" alt="School logo">@else<span>សាលាវេស្ទើនអន្តរជាតិ</span>@endif</td><td class="language-report-motto">ព្រះរាជាណាចក្រកម្ពុជា<br>ជាតិ សាសនា ព្រះមហាក្សត្រ<div class="language-report-ornament">5</div></td></tr></table>
    <h1>{{ $page['custom_title'] }}@if($page['type']==='all') (ថ្នាក់ទី{{ \App\Support\G9CandidateReport::digits((string)($page['grade_level'] ?? 9)) }})@endif</h1>
    <div class="language-report-year">ឆ្នាំសិក្សា៖ {{ \App\Support\G9CandidateReport::digits($page['year']) }}</div>
    @foreach($page['tables'] as $table)
    @if($table['caption'])<h2>{{ $table['caption'] }}</h2>@endif
    <table class="language-report-table"><colgroup>@foreach($table['widths'] as $width)<col style="width:{{ $width/array_sum($table['widths'])*100 }}%">@endforeach</colgroup><thead>
        @foreach($table['headers'] as $header)<tr>@foreach($header as $cell)<th class="{{ $cell['style'] }}" colspan="{{ $cell['colspan'] }}" rowspan="{{ $cell['rowspan'] }}">{{ $cell['value'] }}</th>@endforeach</tr>@endforeach
    </thead><tbody>@foreach($table['rows'] as $row)@php($bodyColumn=0)<tr class="{{ !empty($row['total'])?'language-report-total':'' }}">@foreach($row['cells'] as $column=>$cell)<td width="{{ array_sum(array_slice($table['widths'],$bodyColumn,$cell['colspan']))/array_sum($table['widths'])*100 }}%" colspan="{{ $cell['colspan'] }}" rowspan="{{ $cell['rowspan'] }}" class="{{ $cell['style'] }}">{{ str_contains($cell['style'],'percent') ? ($cell['value']===null ? '?' : number_format($cell['value']*100,0).'%') : $cell['value'] }}</td>@php($bodyColumn+=$cell['colspan'])@endforeach</tr>@endforeach</tbody></table>
    @endforeach
    @foreach($page['notes'] as $note)<p class="language-report-note">{{ $note }}</p>@endforeach
    @if(!empty($page['campus_signatures']))<table class="language-report-signatures"><tr><td>ថ្ងៃទី.......... ខែ.......... ឆ្នាំ..........<br>រៀបចំដោយ<br><br><br>................................<br>មន្ត្រីការិយាល័យសិក្សា</td><td>ថ្ងៃទី.......... ខែ.......... ឆ្នាំ..........<br>អនុម័តដោយ<br><br><br>................................<br>នាយកសាលា {{ $page['tables'][0]['caption'] }}</td></tr></table>@endif
    @if($page['type']==='all')<div class="language-report-office"><strong>ការិយាល័យសិក្សា</strong><br>{{ $page['office_date'] }}</div>@endif
    <p class="language-report-page-number">ទំព័រ {{ \App\Support\G9CandidateReport::digits($page['page']) }} / {{ \App\Support\G9CandidateReport::digits($page['pages']) }}</p>
</section>
