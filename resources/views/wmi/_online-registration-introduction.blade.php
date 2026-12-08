@php
    $examYear=$setting->year;
    $examTime=collect([$examYear->exam_start,$examYear->exam_end])->filter()->map(fn($time)=>\Carbon\Carbon::parse($time)->format('h:i A'))->join(' - ');
@endphp
<details open class="online-card online-introduction" aria-labelledby="registration-introduction-title">
    <summary class="online-introduction-title"><span class="online-eyebrow">COMPETITION INFORMATION</span><h2 id="registration-introduction-title">WMI Preliminary Registration {{ $examYear->year }}</h2><span class="online-introduction-toggle"><span data-collapse-label>Collapse</span><span data-expand-label>Expand</span><span aria-hidden="true">&#8964;</span></span></summary>
    <p class="online-introduction-description">World Mathematics Invitational is an international competition founded in Taiwan in 2013. It offers students an opportunity to interact with other math-loving students around the world, expand their worldview, experience different cultures, and advance their individual development to face upcoming challenges.</p>
    <div class="online-introduction-grid">
        <div class="online-introduction-item"><h3>Who can join?</h3><p>The competition is open to students from Kindergarten (K3) to Grade 12.</p></div>
        <div class="online-introduction-item"><h3>Exam Date</h3><p>{{ $examYear->contest_date?->format('F d, Y') ?? 'Date to be announced' }} <span class="online-introduction-divider">|</span> {{ $examTime ?: 'Time to be announced' }}</p><small>Cambodia time</small></div>
        <div class="online-introduction-item online-wide"><h3>Exam Centers</h3><div class="online-exam-centers">
            @forelse($centers as $center)
                @php
                    $campus=$center->registrationCampus;
                    $campusAddress=$campus?->address_en ?: $campus?->address;
                    $campusMap=$campus?->google_map_url;
                    $safeMap=$campusMap && filter_var($campusMap,FILTER_VALIDATE_URL) && in_array(strtolower(parse_url($campusMap,PHP_URL_SCHEME)??''),['https','http'],true);
                @endphp
                <div class="online-exam-center"><p><strong>{{ $center->name }}</strong></p><small>{{ $center->location }}</small><p>Address: {{ $campusAddress ?: 'To be announced' }}</p>@if($safeMap)<a class="online-map-link" href="{{ $campusMap }}" target="_blank" rel="noopener noreferrer">View on Google Maps <span aria-hidden="true">&#8599;</span></a>@endif</div>
            @empty<p>Exam centers to be announced.</p>@endforelse
        </div></div>
        <div class="online-introduction-item online-fee-box"><div><h3>Fee (Preliminary Round)</h3><p class="online-registration-fee">$25.00</p></div>
        @if($setting->payment_qr_path)
        <div class="online-payment-qr"><button type="button" class="online-payment-thumbnail" data-payment-open aria-haspopup="dialog"><img src="{{ route('wmi-public.payment-qr',$setting->public_token) }}" alt="Payment QR code for WMI {{ $examYear->year }}"><span>Tap to enlarge</span></button><a class="online-map-link" href="{{ route('wmi-public.payment-qr',['token'=>$setting->public_token,'download'=>1]) }}" download>Download Payment QR (JPG)</a></div>
        @endif
        </div>
        <div class="online-introduction-item"><h3>Registration Period</h3><p>{{ $setting->opens_at?->timezone('Asia/Phnom_Penh')->format('F d, Y \a\t h:i A') ?? 'Opening date to be announced' }}<br><span class="online-period-to">to</span> {{ $setting->closes_at?->timezone('Asia/Phnom_Penh')->format('F d, Y \a\t h:i A') ?? 'Closing date to be announced' }}</p><small>Cambodia time</small></div>
    </div>
</details>

@if($setting->payment_qr_path)
<dialog class="online-payment-dialog" data-payment-dialog aria-labelledby="payment-qr-title"><div class="online-payment-dialog-heading"><h2 id="payment-qr-title">WMI {{ $examYear->year }} Payment QR</h2><button type="button" data-payment-close aria-label="Close payment QR preview">&times;</button></div><img src="{{ route('wmi-public.payment-qr',$setting->public_token) }}" alt="Payment QR code"><a href="{{ route('wmi-public.payment-qr',['token'=>$setting->public_token,'download'=>1]) }}" download>Download Payment QR (JPG)</a></dialog>
@endif
