<table class="wmi-report-summary" aria-label="Registration summary"><tr>
    <td class="wmi-summary-card"><strong class="wmi-summary-title">Candidates</strong><div>Total: <b>{{ number_format($summary['total']) }}</b></div><div>M: <b>{{ number_format($summary['male']) }}</b> &nbsp; | &nbsp; F: <b>{{ number_format($summary['female']) }}</b></div></td>
    <td class="wmi-summary-card"><strong class="wmi-summary-title">Registration</strong><div>Online: <b>{{ number_format($summary['online']) }}</b> ({{ $summary['onlinePercent'] }}%)</div><div>Onsite: <b>{{ number_format($summary['onsite']) }}</b> ({{ $summary['onsitePercent'] }}%)</div></td>
    <td class="wmi-summary-card"><strong class="wmi-summary-title">Schools</strong><div>Total: <b>{{ number_format($summary['schools']) }}</b></div><div>Private: <b>{{ $summary['private'] }}</b> ({{ $summary['privatePercent'] }}%) &nbsp; | &nbsp; Public: <b>{{ $summary['public'] }}</b> ({{ $summary['publicPercent'] }}%)</div></td>
</tr></table>
