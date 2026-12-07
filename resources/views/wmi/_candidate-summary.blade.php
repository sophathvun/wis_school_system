<div class="wmi-candidate-summary mb-3">
    <section class="card wmi-candidate-metric" aria-label="Total Candidate">
        <div class="card-body"><div class="wmi-candidate-metric-top"><span class="wmi-content-icon"><i class="ti ti-users" aria-hidden="true"></i></span><div><h3>Total Candidate</h3><div class="wmi-candidate-metric-number"><span>Total</span><strong>{{ number_format($registrationSummary->total) }}</strong></div></div></div>
        <div class="wmi-candidate-metric-badges">@foreach($candidateMetrics['locations'] as $location=>$count)<span class="wmi-metric-badge"><i class="ti ti-map-pin" aria-hidden="true"></i>{{ $location }}<strong>{{ number_format($count) }}</strong></span>@endforeach</div></div>
    </section>
    <section class="card wmi-candidate-metric" aria-label="Total Schools">
        <div class="card-body"><div class="wmi-candidate-metric-top"><span class="wmi-content-icon wmi-school-metric-icon"><i class="ti ti-school" aria-hidden="true"></i></span><div><h3>Total Schools</h3><div class="wmi-candidate-metric-number"><span>Total</span><strong>{{ number_format($candidateMetrics['schools']) }}</strong></div></div></div>
        <div class="wmi-candidate-metric-badges"><span class="wmi-metric-badge wmi-school-badge">Private<strong>{{ number_format($candidateMetrics['private']) }}</strong></span><span class="wmi-metric-badge wmi-school-badge">Public<strong>{{ number_format($candidateMetrics['public']) }}</strong></span></div></div>
    </section>
    <section class="card wmi-candidate-metric" aria-label="Exam Rooms">
        <div class="card-body"><div class="wmi-candidate-metric-top"><span class="wmi-content-icon"><i class="ti ti-door" aria-hidden="true"></i></span><div><h3>Exam Rooms</h3><div class="wmi-candidate-metric-number"><span>Total</span><strong>{{ number_format($candidateRoomMetrics['total']) }}</strong></div></div></div>
        <div class="wmi-candidate-metric-badges">@foreach($candidateRoomMetrics['locations'] as $location=>$count)<span class="wmi-metric-badge"><i class="ti ti-map-pin" aria-hidden="true"></i>{{ $location }}<strong>{{ number_format($count) }}</strong></span>@endforeach</div></div>
    </section>
</div>
