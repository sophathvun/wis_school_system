@if($application->status==='confirmed')
    @if($application->confirmation_contact)
        <div class="mt-2"><span class="badge wmi-confirmation-contact-badge">{{ \App\Models\WmiOnlineApplication::CONTACT_METHODS[$application->confirmation_contact]??$application->confirmation_contact }}</span><div class="wmi-confirmation-contact-meta">by: {{ $application->contactRecorder?->name??'Unknown user' }}</div><div class="wmi-confirmation-contact-meta">{{ $application->confirmation_contact_at?->copy()->timezone('Asia/Phnom_Penh')->format('d-M-Y, g:i:sa') }}</div></div>
    @elseif(\App\Support\WmiPermissions::current('preliminary-round.online-applications.confirm'))
        <form class="wmi-confirmation-contact mt-2" action="{{ route('wmi-management.online.confirmation-contact',$application) }}" data-confirmation-contact>@csrf
            <label class="visually-hidden" for="contact-method-{{ $application->id }}">Confirmation contact for {{ $application->information['student_name'] }}</label>
            <select class="form-select form-select-sm" name="method" id="contact-method-{{ $application->id }}" required aria-label="Confirmation contact for {{ $application->information['student_name'] }}"><option value="">Select confirmation contact</option>@foreach(\App\Models\WmiOnlineApplication::CONTACT_METHODS as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
        </form>
    @endif
@endif
