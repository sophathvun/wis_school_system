        <section class="support-team-summary support-team-total">
            <div class="support-team-summary-title"><span><i class="ti ti-users" aria-hidden="true"></i></span><h2>Staff</h2></div>
            <p class="support-team-summary-caption">Discipline &amp; school counselling</p>
            <div class="support-team-total-number"><span>Total staff</span><strong>{{ number_format($staffTotals['total']) }}</strong></div>
            <div class="support-team-genders"><span>M: <strong>{{ number_format($staffTotals['male']) }}</strong></span><span aria-hidden="true">|</span><span>F: <strong>{{ number_format($staffTotals['female']) }}</strong></span></div>
            <span class="support-team-campus-pill"><i class="ti ti-building" aria-hidden="true"></i>{{ ($dashboardWidget??false)?'Selected campuses':'All campuses' }}</span>
            @if($staffTotals['total']>$staffTotals['male']+$staffTotals['female'])<p class="support-team-gender-note">Gender not recorded: {{ $staffTotals['total']-$staffTotals['male']-$staffTotals['female'] }}</p>@endif
        </section>
