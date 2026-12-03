<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>GEP Graduation Certificates</title>@vite(['resources/css/gepcCertificate.css','resources/js/gepcCertificate.js'])</head>
<body class="gepc-certificate-document gepc-certificate-browser {{ $showFrame?'':'gepc-content-only' }}">
<div class="gepc-print-toolbar"><button type="button" data-gepc-print>Print</button><button type="button" data-gepc-close>Close</button><span class="gepc-print-help">A4 portrait, Actual Size / 100%, no margins or browser headers. {{ $showFrame?'Framed certificate':'Content only for preprinted frame paper' }}.</span></div>
<main class="gepc-print-pages">@foreach($certificates as $certificate)<div class="gepc-screen-preview">@include('gep._certificate-page')</div>@endforeach</main>
</body></html>
