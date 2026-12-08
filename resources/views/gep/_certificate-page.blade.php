@php($values=$certificate->values)
<section class="gepc-certificate-page" data-gepc-values="{{ json_encode($values) }}">
@if($showFrame??false)<img class="gepc-certificate-frame" src="{{ asset('images/report-templates/gep-certificate/frame.jpg') }}" alt="GEP portrait certificate frame">@endif
@foreach($certificateLayout['fields'] as $fontKey=>$field)
    @if($fontKey==='photo')<div class="gepc-certificate-photo" data-gepc-layout-key="photo" data-gepc-x="{{ $field['x'] }}" data-gepc-y="{{ $field['y'] }}" data-gepc-width="{{ $field['width'] }}" data-gepc-height="{{ $field['height'] }}"></div>
    @elseif($fontKey==='qr')
        @if(($showFrame??false)||(($certificateShowQr??false)&&($certificate->certificate_qr_image??null)))
        <div class="gepc-certificate-qr" @if(!($certificateShowQr??false)) hidden @endif data-gepc-layout-key="qr" data-gepc-x="{{ $field['x'] }}" data-gepc-y="{{ $field['y'] }}" data-gepc-width="{{ $field['width'] }}">
            @if($certificate->certificate_qr_image??null)
                <div class="gepc-qr-frame"><img src="{{ $certificate->certificate_qr_image }}" alt="QR code to verify this GEP certificate" draggable="false"><a class="gepc-qr-verification-note" href="{{ $certificate->certificate_verification_url }}" target="_blank" rel="noopener noreferrer" aria-label="Verify this GEP certificate" draggable="false"><img class="gepc-qr-verification-tick" src="{{ asset('images/report-templates/g9-certificate/verified.svg') }}" alt="" aria-hidden="true" draggable="false"> Verify: {{ $certificate->certificate_verification_site }}</a></div><span class="gepc-qr-scan-note">Scan to Verify.</span>
            @else<span class="gepc-qr-placeholder">QR code<br>Assign certificate numbers to activate</span>@endif
        </div>
        @endif
    @else<div class="gepc-certificate-field" @include('gep._certificate-field-data')>
        @foreach(explode("\n",\App\Support\GepCertificateLayout::text($field['text']??'',$values)) as $line)<span class="gepc-certificate-line {{ $field['bold_first_line']&&$loop->first?'gepc-line-bold':'' }}">{{ $line }}</span>@endforeach
    </div>@endif
@endforeach
</section>
