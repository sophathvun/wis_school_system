<section class="online-card online-submission-success" aria-labelledby="telegram-confirmation-title" role="status">
    <span class="online-success-icon" aria-hidden="true"><svg viewBox="0 0 24 24" width="32" height="32" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg></span>
    <h2 id="telegram-confirmation-title">{{ $application->status==='pending_review'?'Application Submitted Successfully':'Application Saved' }}</h2>
    <p>Your application and payment receipt have been saved.</p>
    <div class="online-success-reference"><span>Application Reference</span><strong>{{ $application->reference }}</strong></div>
    <p class="online-success-next"><strong>Status:</strong> {{ $application->status==='pending_review'?'Awaiting payment verification and IR confirmation.':$statuses[$application->status] }}</p>
    <p class="online-success-next">Your submission is complete. Joining Telegram is optional.</p>
</section>
<section class="online-card online-telegram" aria-labelledby="telegram-title">
    <span class="online-eyebrow">KEEP UP WITH WMI</span>
    <h2 id="telegram-title">Stay Connected — WMI {{ $setting->year->year }} Preliminary Round</h2>
    <p>Scan the QR code or tap <strong>Join Telegram Group</strong> for examination schedules and important updates.</p>
    <img class="online-telegram-qr" src="{{ $setting->telegramQr() }}" width="280" height="280" alt="Scan to join the WMI {{ $setting->year->year }} Preliminary Round Telegram group">
    <a class="online-telegram-join" href="{{ $setting->telegram_group_url }}" target="_blank" rel="noopener noreferrer"><svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor" aria-hidden="true"><path d="m21 3-4 18-6-5-3 3 1-6L19 5 7 12 2 10z"/></svg>Join Telegram Group</a>
    <p class="online-hint">No need to return here after joining. Your application is already saved.</p>
    <div class="online-telegram-actions" data-invitation-actions>
        <button type="button" class="online-telegram-continue" data-invitation-save data-download-name="WMI-{{ $setting->year->year }}-{{ $application->reference }}">Save as JPG</button>
        <a class="online-telegram-continue" href="{{ route('wmi-public.status',$privateToken) }}">View Application Status <span aria-hidden="true">→</span></a>
    </div>
</section>
