<section class="moeys-page {{ ($page['verification']??false)?'moeys-verification':'' }} {{ ($page['provincial']??false)?'moeys-provincial':'' }}">
    @if($page['show_heading']??true)
    <div class="moeys-motto">{{ $page['heading'][0] }}<br>{{ $page['heading'][1] }}</div>
    <div class="moeys-ornament">5</div>
    <div class="moeys-school"><span @if(($page['verification']??false)) class="moeys-ministry" @endif>{{ $page['heading'][2] }}<br>{{ $page['heading'][3] }}</span>@if($page['heading'][4])<br>{{ $page['heading'][4] }}@endif</div>
    <h1 @class(['moeys-title-muol'=>($page['title_font']??'')==='moeysheading']) @if($page['provincial']??false) style="font-size:8.5pt" @endif>
        @if(($page['verification']??false))
            @foreach(explode("\n",$page['heading'][5]) as $line)
                @if(!$loop->first)<br>@endif
                <span style="white-space:nowrap">{{ $line }}</span>
            @endforeach
        @else
            {{ $page['heading'][5] }}
        @endif
    </h1>
    @if(!empty($page['subtitle']))<div class="moeys-list-subtitle">{{ $page['subtitle'] }}</div>@endif
    @endif
    <table class="moeys-list"><thead><tr>@foreach($page['headers'] as $header)<th width="{{ ($page['widths']??[10,32,9,20,10,19])[$loop->index] }}%">{{ $header }}</th>@endforeach</tr></thead>
        <tbody>@foreach($page['rows'] as $row)<tr>@foreach($row as $value)<td class="{{ $loop->index===1?'moeys-name':'moeys-center' }}">{{ $value }}</td>@endforeach</tr>@endforeach</tbody>
    </table>
    @if(!empty($page['summary']))<div class="moeys-summary">{{ $page['summary'] }}</div>@endif
    @if($page['footer'])<div class="moeys-footer">@foreach($page['footer'] as $line)<div class="{{ ($page['verification']??false) && $loop->last?'moeys-signature-title':'' }}">{{ $line }}</div>@endforeach</div>@endif
</section>
