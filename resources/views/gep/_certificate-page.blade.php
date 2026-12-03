@php($values=$certificate->values)
<section class="gepc-certificate-page" data-gepc-values="{{ json_encode($values) }}">
@if($showFrame??false)<img class="gepc-certificate-frame" src="{{ asset('images/report-templates/gep-certificate/frame.jpg') }}" alt="GEP portrait certificate frame">@endif
@foreach($certificateLayout['fields'] as $fontKey=>$field)
    @if($fontKey==='photo')<div class="gepc-certificate-photo" data-gepc-layout-key="photo" data-gepc-x="{{ $field['x'] }}" data-gepc-y="{{ $field['y'] }}" data-gepc-width="{{ $field['width'] }}" data-gepc-height="{{ $field['height'] }}"></div>
    @else<div class="gepc-certificate-field" @include('gep._certificate-field-data')>
        @foreach(explode("\n",\App\Support\GepCertificateLayout::text($field['text']??'',$values)) as $line)<span class="gepc-certificate-line {{ $field['bold_first_line']&&$loop->first?'gepc-line-bold':'' }}">{{ $line }}</span>@endforeach
    </div>@endif
@endforeach
</section>
