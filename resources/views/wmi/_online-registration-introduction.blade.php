@php
    $examYear=$setting->year;
    $examTime=collect([$examYear->exam_start,$examYear->exam_end])->filter()->map(fn($time)=>\Carbon\Carbon::parse($time)->format('h:i A'))->join(' - ');
@endphp
<details open class="online-card online-introduction" aria-labelledby="registration-introduction-title">
    <summary class="online-introduction-title"><span class="online-eyebrow">COMPETITION INFORMATION</span><h2 id="registration-introduction-title">WMI Preliminary Registration {{ $examYear->year }}</h2><span class="online-introduction-toggle"><span data-collapse-label>Collapse</span><span data-expand-label>Expand</span><span aria-hidden="true">&#8964;</span></span></summary>
    <p class="online-introduction-description">World Mathematics Invitational is an international competition founded in Taiwan in 2013. It offers students an opportunity to interact with other math-loving students around the world, expand their worldview, experience different cultures, and advance their individual development to face upcoming challenges.</p>
    <div class="online-introduction-grid">
        <div class="online-introduction-item"><h3>Who can join?</h3><p>The competition is open to students from Kindergarten (K3) to Grade 12.</p></div>
        <div class="online-introduction-item"><h3>Exam Date</h3><div class="online-period-badges"><div class="online-period-badge online-exam-date-badge"><span>{{ $examYear->contest_date?->format('F d, Y') ?? 'Date to be announced' }}</span><span class="online-period-divider" aria-hidden="true">|</span><span class="online-period-time">{{ $examTime ?: 'Time to be announced' }}</span></div></div><small>Cambodia time</small></div>
        <div class="online-introduction-item online-wide"><h3>Exam Centers</h3><div class="online-exam-centers">
            @forelse($centers as $center)
                @php
                    $campus=$center->registrationCampus;
                    $campusAddress=$campus?->address_en ?: $campus?->address;
                    $campusMap=$campus?->google_map_url;
                    $safeMap=$campusMap && filter_var($campusMap,FILTER_VALIDATE_URL) && in_array(strtolower(parse_url($campusMap,PHP_URL_SCHEME)??''),['https','http'],true);
                @endphp
                <div class="online-exam-center"><p><strong>{{ $center->name }}</strong></p><span class="online-exam-location-badge online-exam-location-{{ $loop->index % 3 }}">{{ $center->location }}</span><p>Address: {{ $campusAddress ?: 'To be announced' }}</p>@if($safeMap)<a class="online-map-link online-map-button online-map-color-{{ $loop->index % 3 }}" href="{{ $campusMap }}" target="_blank" rel="noopener noreferrer"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>View on Google Maps <span aria-hidden="true">&#8599;</span></a>@endif</div>
            @empty<p>Exam centers to be announced.</p>@endforelse
        </div></div>
        <div class="online-introduction-item online-fee-box"><div><h3>Fee (Preliminary Round)</h3><p class="online-registration-fee">$25.00</p><p class="online-fee-reminder"><strong>Important:</strong> Include the student's name in the payment remarks.</p><p class="online-fee-example">Example: <strong>SOK DARA</strong></p></div>
        @if($setting->payment_qr_path)
        <div class="online-payment-qr"><button type="button" class="online-payment-thumbnail" data-payment-open aria-haspopup="dialog"><img src="{{ route('wmi-public.payment-qr',$setting->public_token) }}" alt="Payment QR code for WMI {{ $examYear->year }}"><span>Tap to enlarge</span></button><a class="online-map-link" href="{{ route('wmi-public.payment-qr',['token'=>$setting->public_token,'download'=>1]) }}" download>Download Payment QR (JPG)</a></div>
        @endif
        </div>
        <div class="online-introduction-item"><h3>Registration Period</h3><div class="online-period-badges">
            @foreach(['opens_at'=>'From','closes_at'=>'To'] as $field=>$label)
                @php($periodDate=$setting->$field?->copy()->timezone('Asia/Phnom_Penh'))
                <div class="online-period-badge online-period-{{ $field }}"><span class="online-period-label">{{ $label }}</span><span>{{ $periodDate?->format('F d, Y') ?? 'To be announced' }}</span>@if($periodDate)<span class="online-period-divider" aria-hidden="true">|</span><span class="online-period-time">{{ $periodDate->format('h:i A') }}</span>@endif</div>
            @endforeach
        </div><small>Cambodia time</small></div>
    </div>
</details>

@if($setting->payment_qr_path)
<dialog class="online-payment-dialog" data-payment-dialog aria-labelledby="payment-qr-title"><div class="online-payment-dialog-heading"><h2 id="payment-qr-title">WMI {{ $examYear->year }} Payment QR</h2><button type="button" data-payment-close aria-label="Close payment QR preview">&times;</button></div><img src="{{ route('wmi-public.payment-qr',$setting->public_token) }}" alt="Payment QR code"><a href="{{ route('wmi-public.payment-qr',['token'=>$setting->public_token,'download'=>1]) }}" download>Download Payment QR (JPG)</a></dialog>
@endif
