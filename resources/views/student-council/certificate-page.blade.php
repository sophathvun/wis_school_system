<section class="g9-certificate-page council-certificate-page" data-g9-values="{{ json_encode($certificateValues) }}" data-g9-page-width="210" data-g9-page-height="297">
    @if($showFrame??false)<img class="g9-certificate-frame" src="{{ ($pdfMode??false)?'file://'.str_replace('\\','/',public_path('images/scholarship/certificates/frame.jpg')):asset('images/scholarship/certificates/frame.jpg') }}" alt="Scholarship portrait certificate frame">@endif
    @foreach($layout['fields'] as $fontKey=>$field)
        <div class="g9-certificate-field council-certificate-field council-field-{{ $fontKey }}" @include('reports._g9-certificate-field-data')>
        @foreach(explode("\n",\App\Support\StudentCouncilCertificateLayout::text($field['text']??'',$certificateValues)) as $line)<span class="g9-certificate-line {{ $field['bold_first_line']&&$loop->first?'g9-line-bold':'' }}">{{ $line }}</span>@endforeach
        </div>
    @endforeach
</section>
