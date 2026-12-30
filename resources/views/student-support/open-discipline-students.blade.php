<div class="support-summary-student-cell">
<b class="support-summary-student-total">{{ number_format($summary['students']) }}</b>
<div class="support-summary-gender-badges" aria-label="Student gender breakdown">
    <span class="badge bg-blue-lt">M: {{ number_format($summary['male']) }} ({{ $summary['male_percentage'] }}%)</span>
    <span aria-hidden="true">|</span>
    <span class="badge bg-pink-lt">F: {{ number_format($summary['female']) }} ({{ $summary['female_percentage'] }}%)</span>
</div>
@if($summary['unknown_gender'])<small class="support-summary-unknown">Unspecified: {{ number_format($summary['unknown_gender']) }}</small>@endif
</div>
