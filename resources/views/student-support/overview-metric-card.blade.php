            @php($campusCard=in_array($label,['Open cases',"Today's Cases"]))
            <article class="support-metric-card metric-{{ $tone }} {{ $campusCard?'support-open-card support-open-summary-card':'' }}">
                <svg class="support-metric-wave" viewBox="0 0 400 100" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path class="support-metric-wave-back" d="M0 60 C95 95 185 85 275 65 C330 53 370 48 400 53 V100 H0 Z"/><path class="support-metric-wave-front" d="M0 22 C90 15 135 85 235 96 C295 104 350 95 400 87 V100 H0 Z"/></svg>
                <span class="support-metric-icon"><i aria-hidden="true" class="ti {{ $icon }}"></i></span>
                <div class="support-metric-content">
                    @if($campusCard)
                        <span class="support-metric-label">{{ $label==='Open cases'?'Open Discipline Cases':"Today's Discipline Cases" }}</span>
                        @if($label==='Open cases')
                            @include('student-support.open-discipline-summary')
                        @else
                            @include('student-support.open-discipline-summary',['openDisciplineSummary'=>$todayDisciplineSummary,'openCaseCampuses'=>$todayCaseCampuses,'summaryLabel'=>"Today's discipline cases by campus",'summaryCaseScope'=>"today's cases"])
                        @endif
                    @else
                        <strong>{{ number_format($value) }}</strong><span class="support-metric-label">{{ $label }}</span><small>Within your permitted records</small>
                    @endif
                </div>
            </article>
