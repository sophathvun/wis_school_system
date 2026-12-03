<section class="moeys-page">
    @if($page['show_heading']??true)
    <div class="moeys-motto">{{ $page['heading'][0] }}<br>{{ $page['heading'][1] }}</div>
    <div class="moeys-ornament">5</div>
    <div class="moeys-school">{{ $page['heading'][2] }}<br>{{ $page['heading'][3] }}@if($page['heading'][4])<br>{{ $page['heading'][4] }}@endif</div>
    <h1 @class(['moeys-title-muol'=>($page['title_font']??'')==='moeysheading'])>{{ $page['heading'][5] }}</h1>
    @if(!empty($page['subtitle']))<div class="moeys-list-subtitle">{{ $page['subtitle'] }}</div>@endif
    @endif
    <table class="moeys-list"><thead><tr>@foreach($page['headers'] as $header)<th width="{{ [10,32,9,20,10,19][$loop->index] }}%">{{ $header }}</th>@endforeach</tr></thead>
        <tbody>@foreach($page['rows'] as $row)<tr>@foreach($row as $value)<td class="{{ $loop->index===1?'moeys-name':'moeys-center' }}">{{ $value }}</td>@endforeach</tr>@endforeach</tbody>
    </table>
    @if($page['footer'])<div class="moeys-footer">@foreach($page['footer'] as $line)<div>{{ $line }}</div>@endforeach</div>@endif
</section>
