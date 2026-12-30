<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Student Council Certificates</title>
@if($pdfMode)
<link rel="stylesheet" href="{{ 'file://'.str_replace('\\','/',resource_path('css/g9Certificate.css')) }}"><link rel="stylesheet" href="{{ 'file://'.str_replace('\\','/',resource_path('css/g9CertificatePdf.css')) }}"><link rel="stylesheet" href="{{ 'file://'.str_replace('\\','/',resource_path('css/pages/student-council-certificates.css')) }}">
@else
@vite(['resources/css/g9Certificate.css','resources/css/pages/student-council-certificates.css','resources/js/studentCouncilCertificates.js'])
@endif
</head><body class="g9-certificate-document council-certificate-document {{ $includeFrame?'council-print-with-frame':'' }}">
@unless($pdfMode)<div class="g9-print-toolbar"><button type="button" data-council-certificate-print>Print</button><button type="button" onclick="window.close()">Close</button><span>A4 portrait, Actual Size / 100%, no margins or headers. {{ $includeFrame?'Frame included.':'Use preprinted certificate paper.' }}</span></div>@endunless
<main class="g9-print-pages">@foreach($values as $certificateValues)
@unless($pdfMode)<div class="g9-screen-preview council-certificate-preview">@endunless
@include('student-council.certificate-page',['showFrame'=>$includeFrame])
@unless($pdfMode)</div>@endunless
@endforeach</main></body></html>
