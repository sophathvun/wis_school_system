        <section class="support-team-summary support-team-campus-summary">
            <div class="support-team-summary-title"><span><i class="ti ti-building-community" aria-hidden="true"></i></span><h2>Staff by campus</h2></div>
            @foreach($staffByCampus as $campusName=>$campusTotal)
            <div class="support-team-campus-inline"><span>{{ $campusName }}:</span><span class="support-team-campus-breakdown"><strong class="support-team-campus-value">{{ number_format($campusTotal['total']) }}</strong> (M: <strong>{{ $campusTotal['male'] }}</strong> <span aria-hidden="true">|</span> F: <strong>{{ $campusTotal['female'] }}</strong>)</span></div>
            @endforeach
            <div class="support-team-campus-inline support-team-campus-inline-total"><strong>Total:</strong><span class="support-team-campus-breakdown"><strong class="support-team-campus-value">{{ number_format($staffTotals['total']) }}</strong> (M: <strong>{{ $staffTotals['male'] }}</strong> <span aria-hidden="true">|</span> F: <strong>{{ $staffTotals['female'] }}</strong>)</span></div>
        </section>
