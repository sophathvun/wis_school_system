<section class="moeys-page moeys-statistics {{ ($page['grade_level']??12)===9?'moeys-statistics-grade9':'' }}">
    <div class="moeys-motto">{{ $page['heading'][0] }}<br>{{ $page['heading'][1] }}</div>
    <div class="moeys-ornament">5</div>
    <div class="moeys-school">{{ $page['heading'][2] }}<br>{{ $page['heading'][3] }}<br>{{ $page['heading'][4] }}</div>
    <h1>{{ $page['heading'][5] }}</h1>
    <div class="moeys-statistics-year">{{ $page['heading'][6] }}</div>
    <table class="moeys-statistics-table"><thead>
        @if(!empty($page['caption']))
            <tr><th colspan="{{ count($page['counts']) }}" class="moeys-statistics-caption">{{ $page['caption'] }}</th></tr>
        @endif
        @foreach($page['headers'] as $header)<tr>@foreach($header as $cell)<th colspan="{{ $cell['colspan'] }}" rowspan="{{ $cell['rowspan'] }}" width="{{ $cell['colspan']/count($page['counts'])*100 }}%">{!! nl2br(e($cell['value'])) !!}</th>@endforeach</tr>@endforeach
    </thead><tbody><tr>@foreach($page['counts'] as $count)<td width="{{ 100/count($page['counts']) }}%">{{ $count }}</td>@endforeach</tr></tbody></table>
    <div class="moeys-statistics-footer">@foreach($page['footer'] as $line)<div>{{ $line }}</div>@endforeach</div>
</section>
