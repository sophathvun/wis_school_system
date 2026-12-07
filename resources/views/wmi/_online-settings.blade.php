<section class="card">
    <div class="card-header gep-settings-header"><div><div class="page-pretitle">WMI Settings</div><h2 class="card-title mb-0">Online Registration</h2></div></div>
    <div class="card-body">
        @include('wmi._online-alerts')
        <form method="get" class="mb-4"><input type="hidden" name="tab" value="online-registration"><label class="form-label" for="online-year">WMI Year</label><div class="d-flex gap-2"><select class="form-select" name="wmi_year_id" id="online-year">@foreach($onlineYears as $year)<option value="{{ $year->id }}" @selected($onlineYear?->id===$year->id)>WMI {{ $year->year }}</option>@endforeach</select><button class="btn btn-outline-primary">Select Year</button></div></form>
        @if($onlineYear)
        <div class="row g-4"><div class="col-lg-8"><form method="post" action="{{ route('wmi-management.online.settings',$onlineYear) }}">@csrf @method('put')
            <fieldset @disabled(!\App\Support\WmiPermissions::current('settings.online-registration.update'))>
            <label class="form-label" for="online-enabled">Registration availability</label><select class="form-select mb-3" name="enabled" id="online-enabled"><option value="0">Closed</option><option value="1" @selected(old('enabled',$onlineSetting?->enabled))>Open for applications</option></select>
            <div class="row g-3 mb-3">@foreach(['opens_at'=>'Opening date / time','closes_at'=>'Closing date / time'] as $field=>$label)<div class="col-md-6"><label class="form-label" for="online-{{ $field }}">{{ $label }} (Cambodia time)</label><input class="form-control" type="datetime-local" name="{{ $field }}" id="online-{{ $field }}" value="{{ old($field,$onlineSetting?->$field?->copy()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i')) }}"></div>@endforeach</div>
            @foreach(['instructions'=>'Registration instructions','payment_instructions'=>'Payment instructions / bank details / fee'] as $field=>$label)<label class="form-label" for="online-{{ $field }}">{{ $label }}</label><textarea class="form-control mb-3" id="online-{{ $field }}" name="{{ $field }}" rows="4" maxlength="5000">{{ old($field,$onlineSetting?->$field) }}</textarea>@endforeach
            <button class="btn btn-primary">Save Settings</button></fieldset>
        </form></div><div class="col-lg-4"><div class="border rounded p-3 text-center">
            @if($onlineSetting)
                <img src="{{ route('wmi-management.online.qr',$onlineSetting) }}" alt="QR code for WMI {{ $onlineYear->year }} online registration" class="img-fluid" style="max-width:220px">
                <label class="form-label mt-3" for="online-public-link">Public registration link</label><input class="form-control" id="online-public-link" readonly value="{{ route('wmi-public.form',$onlineSetting->public_token) }}">
                <div class="d-flex gap-2 justify-content-center mt-3"><a class="btn btn-outline-primary" href="{{ route('wmi-public.form',$onlineSetting->public_token) }}" target="_blank" rel="noopener">Open Form</a><a class="btn btn-outline-secondary" href="{{ route('wmi-management.online.qr',$onlineSetting) }}" download="WMI-{{ $onlineYear->year }}-registration-QR.svg">Download QR</a></div>
                <p class="small text-secondary mt-3 mb-0">One QR code serves Western and other-school students. Closing registration keeps existing private status links available.</p>
            @else<p class="text-secondary mb-0">Save settings to generate the public link and QR code.</p>@endif
        </div></div></div>
        @else<p>Create a WMI Year first.</p>@endif
    </div>
</section>
