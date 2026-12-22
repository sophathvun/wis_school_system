<span class="badge wmi-online-status bg-{{ $application->status==='confirmed'?'green':($application->status==='rejected'?'red':'azure') }}-lt">
    @if($application->status==='payment_verified')
        <span class="text-green">Payment verified</span> | IR review
    @else
        {{ $onlineStatuses[$application->status] }}
    @endif
</span>
