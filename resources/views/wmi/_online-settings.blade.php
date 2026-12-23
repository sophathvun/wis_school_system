<section class="card wmi-online-settings">
    <div class="card-header gep-settings-header"><div><div class="page-pretitle">WMI Settings</div><h2 class="card-title mb-0">Online Registration</h2></div></div>
    <div class="card-body">
        @include('wmi._online-alerts')
        <form method="get" class="mb-4"><input type="hidden" name="tab" value="online-registration"><div class="d-flex gap-2 align-items-center"><div class="premium-form-field flex-grow-1"><label class="form-label" for="online-year">WMI Year</label><select class="form-select" name="wmi_year_id" id="online-year">@foreach($onlineYears as $year)<option value="{{ $year->id }}" @selected($onlineYear?->id===$year->id)>WMI {{ $year->year }}</option>@endforeach</select></div><button class="btn btn-outline-primary text-nowrap">Select Year</button></div></form>
        @if($onlineYear)
        <div class="row g-4"><div class="col-lg-8"><form method="post" action="{{ route('wmi-management.online.settings',$onlineYear) }}" data-wmi-online-settings enctype="multipart/form-data">@csrf @method('put')
            <fieldset @disabled(!\App\Support\WmiPermissions::current('settings.online-registration.update'))>
            <div class="premium-form-field mb-3"><label class="form-label" for="online-enabled">Registration availability</label><select class="form-select" name="enabled" id="online-enabled"><option value="0">Closed</option><option value="1" @selected(old('enabled',$onlineSetting?->enabled))>Open for applications</option></select></div>
            <p class="form-hint mb-3">Opening and closing times use Cambodia time (UTC+7). Leave both fields blank for no date limit.</p>
            <div class="row g-3 mb-3">
                @foreach(['opens_at'=>'Opening','closes_at'=>'Closing'] as $field=>$label)
                    @php($dateTime = old($field, $onlineSetting?->$field?->copy()->timezone('Asia/Phnom_Penh')->format('Y-m-d\TH:i')))
                    <div class="col-md-6" data-online-schedule>
                        <div class="wmi-online-schedule-heading"><i class="ti ti-calendar-time" aria-hidden="true"></i>{{ $label }} Date &amp; Time</div>
                        @include('wmi._setting-date', ['name'=>$field.'_date','label'=>$label.' Date','value'=>substr($dateTime ?? '',0,10),'required'=>false])
                        <div class="mt-3">@include('wmi._setting-time', ['id'=>'online-'.$field.'-time','name'=>$field.'_time','label'=>$label.' Time','value'=>substr($dateTime ?? '',11,5),'required'=>false])</div>
                        <input type="hidden" name="{{ $field }}" value="{{ $dateTime }}" data-online-datetime>
                    </div>
                @endforeach
            </div>
            @foreach(['instructions'=>'Registration instructions','payment_instructions'=>'Payment instructions / bank details / fee'] as $field=>$label)<div class="premium-form-field mb-3"><label class="form-label" for="online-{{ $field }}">{{ $label }}</label><textarea class="form-control" id="online-{{ $field }}" name="{{ $field }}" rows="4" maxlength="5000">{{ old($field,$onlineSetting?->$field) }}</textarea></div>@endforeach
            <div class="premium-form-field mb-2"><label class="form-label" for="online-telegram-group">Telegram group invitation link</label><input type="url" class="form-control" id="online-telegram-group" name="telegram_group_url" maxlength="255" placeholder="https://t.me/+..." value="{{ old('telegram_group_url',$onlineSetting?->telegram_group_url) }}"></div>
            <p class="form-hint mb-3">Applicants see a Telegram invitation and QR code after submitting. Use an HTTPS t.me group link for this WMI year. Leave blank to skip this step.</p>
            @if($onlineSetting?->telegram_group_url)
            <div class="text-center border rounded p-3 mb-3"><img src="{{ $onlineSetting->telegramQr() }}" width="180" height="180" alt="WMI {{ $onlineYear->year }} Telegram group QR code"><div><a href="{{ $onlineSetting->telegram_group_url }}" target="_blank" rel="noopener noreferrer">Open Telegram invitation</a></div></div>
            @endif
            <div class="wmi-payment-upload mb-3" data-payment-drop>
                <label class="form-label" for="online-payment-qr">Payment QR Code</label>
                <label class="wmi-payment-drop" for="online-payment-qr"><i class="ti ti-cloud-upload" aria-hidden="true"></i><strong>Drag &amp; drop your payment QR image</strong><span>or click to browse ? JPG, PNG or WebP ? Up to 5 MB</span><input type="file" id="online-payment-qr" name="payment_qr" accept="image/jpeg,image/png,image/webp" data-payment-file></label>
                <p class="form-hint mt-2">Saved as WebP. Applicants download a JPG copy.</p>
                <p class="small text-danger mt-2" data-payment-error role="alert" hidden></p>
                <div class="wmi-payment-preview" data-payment-preview @if(!$onlineSetting?->payment_qr_path) hidden @endif><img data-payment-image @if($onlineSetting?->payment_qr_path) src="{{ route('wmi-public.payment-qr',$onlineSetting->public_token) }}" @endif alt="Payment QR preview"><span data-payment-filename>Current payment QR</span></div>
            </div>
            <button class="btn btn-primary">Save Settings</button></fieldset>
        </form></div><div class="col-lg-4"><div class="border rounded p-3 text-center">
            @if($onlineSetting)
                <img src="{{ route('wmi-management.online.qr',$onlineSetting) }}" alt="QR code for WMI {{ $onlineYear->year }} online registration" class="img-fluid" style="max-width:220px">
                <div class="premium-form-field mt-3"><label class="form-label" for="online-public-link">Public registration link</label><input class="form-control" id="online-public-link" readonly value="{{ route('wmi-public.form',$onlineSetting->public_token) }}"></div>
                <div class="d-flex gap-2 justify-content-center mt-3"><a class="btn btn-outline-primary" href="{{ route('wmi-public.form',$onlineSetting->public_token) }}" target="_blank" rel="noopener">Open Form</a><a class="btn btn-outline-secondary" href="{{ route('wmi-management.online.qr',$onlineSetting) }}" download="WMI-{{ $onlineYear->year }}-registration-QR.svg">Download QR</a></div>
                <p class="small text-secondary mt-3 mb-0">One QR code serves Western and other-school students. Closing registration keeps existing private status links available.</p>
            @else<p class="text-secondary mb-0">Save settings to generate the public link and QR code.</p>@endif
        </div></div></div>
        @else<p>Create a WMI Year first.</p>@endif
    </div>
</section>
