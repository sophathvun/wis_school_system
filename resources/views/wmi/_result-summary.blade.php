@php($resultPercent=static fn($count,$total)=>$total>0?rtrim(rtrim(number_format($count/$total*100,1,'.',''),'0'),'.'):'0')
@php($resultMedalIcons=collect(['gold','silver','bronze'])->mapWithKeys(fn($tone)=>[$tone=>app(\App\Support\WmiMedalStatistics::class)->medalIcon($tone)]))
<div class="wmi-result-summary mb-3" aria-label="Result summary for all matching records">
    <section class="card wmi-result-metric wmi-result-metric-candidates">
        <div class="card-body">
            <div class="wmi-result-metric-title"><span class="wmi-result-metric-icon"><i class="ti ti-users" aria-hidden="true"></i></span><h3>Candidates</h3></div>
            <div class="wmi-result-metric-total"><span>Total: <strong>{{ number_format($resultSummary['total']) }}</strong></span></div>
            <div class="wmi-result-medal-split">
                @foreach($resultSummary['awards'] as $medal=>$data)
                <span><img class="wmi-result-medal-image" src="{{ $resultMedalIcons[$medal] }}" alt="" aria-hidden="true">{{ ucfirst($medal) }}: <b>{{ number_format($data['total']) }}</b> ({{ $resultPercent($data['total'],$resultSummary['total']) }}%)</span>
                @endforeach
                <span><i class="ti ti-rosette-discount-check wmi-award-icon wmi-award-icon-merit" aria-hidden="true"></i>Merit: <b>{{ number_format($resultSummary['merit']) }}</b> ({{ $resultPercent($resultSummary['merit'],$resultSummary['total']) }}%)</span>
                <span><i class="ti ti-certificate wmi-award-icon wmi-award-icon-participation" aria-hidden="true"></i>Participation: <b>{{ number_format($resultSummary['participation']) }}</b> ({{ $resultPercent($resultSummary['participation'],$resultSummary['total']) }}%)</span>
                <span class="text-danger"><i class="ti ti-user-off wmi-award-icon" aria-hidden="true"></i>Absent: <b>{{ number_format($resultSummary['absent']) }}</b> ({{ $resultPercent($resultSummary['absent'],$resultSummary['total']) }}%)</span>
            </div>
            <p class="wmi-result-metric-hint">Of filtered candidates with saved results</p>
        </div>
    </section>
    @foreach($resultSummary['awards'] as $medal=>$data)
    <section class="card wmi-result-metric wmi-result-metric-{{ $medal }}">
        <div class="card-body">
            <div class="wmi-result-metric-title"><span class="wmi-result-metric-icon"><img class="wmi-result-medal-image" src="{{ $resultMedalIcons[$medal] }}" alt="" aria-hidden="true"></span><h3>{{ ucfirst($medal) }} Awards</h3></div>
            <div class="wmi-result-metric-total"><span>Total: <strong>{{ number_format($data['total']) }}</strong> <small>({{ $resultPercent($data['total'],$resultSummary['total']) }}%)</small></span></div>
            <div class="wmi-result-grade-split">
                @foreach($data['grades'] as $grade=>$count)
                <span><b>{{ $grade==='K'?'K':'G'.$grade }}:</b> {{ number_format($count) }} <small>({{ $resultPercent($count,$data['total']) }}%)</small></span>
                @endforeach
            </div>
            <p class="wmi-result-metric-hint">Grade percentages of {{ $medal }} awards</p>
        </div>
    </section>
    @endforeach
</div>
