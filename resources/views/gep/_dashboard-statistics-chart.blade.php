@php($chartPeak=max(4,(int)(ceil(max(array_column($points,'total')?:[0])/4)*4)))
@if(array_sum(array_column($points,'total')))
<div class="gep-dash-distribution">
    <div class="gep-dash-distribution-axis" aria-hidden="true">@foreach([4,3,2,1,0] as $tick)<span>{{ number_format($chartPeak*$tick/4) }}</span>@endforeach</div>
    <div class="gep-dash-distribution-scroll" tabindex="0" role="region" aria-label="Scrollable student distribution graph">
        <div class="gep-dash-distribution-plot" style="--point-count:{{ count($points) }}">
            @foreach($points as $point)
            <div class="gep-dash-distribution-point" tabindex="0" aria-label="{{ $point['label'] }}: {{ $point['total'] }} total students, {{ $point['new'] }} new students">
                <div class="gep-dash-distribution-bars"><span class="gep-dash-distribution-bar is-total" style="height:{{ $point['total']*100/$chartPeak }}%"><b>{{ $point['total'] }}</b></span><span class="gep-dash-distribution-bar is-new" style="height:{{ $point['new']*100/$chartPeak }}%"></span></div>
                <span class="gep-dash-distribution-label">{{ $point['label'] }}</span>
                <span class="gep-dash-distribution-tooltip" aria-hidden="true"><strong>{{ $point['label'] }}</strong><span>Total: {{ $point['total'] }}</span><span>New: {{ $point['new'] }}</span></span>
            </div>
            @endforeach
        </div>
    </div>
</div>
@else
<div class="gep-dash-distribution-empty"><i class="ti ti-chart-bar" aria-hidden="true"></i><strong>No students to chart</strong><span>Choose another term or campus to see the distribution.</span></div>
@endif
