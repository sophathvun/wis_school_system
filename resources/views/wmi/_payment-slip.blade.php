@php
    $receiptPdf=strtolower(pathinfo($application->receipt_path,PATHINFO_EXTENSION))==='pdf';
    $receiptPreview=route('wmi-management.online.receipt',[$application,'preview'=>1]);
    $receiptDownload=route('wmi-management.online.receipt',[$application,...($receiptPdf?[]:['format'=>'jpg'])]);
@endphp
<aside class="wmi-review-slip" aria-label="Payment slip">
    <h2>Payment Slip</h2>
    <button type="button" class="wmi-review-slip-preview" data-bs-toggle="modal" data-bs-target="#wmiPaymentSlipModal" aria-label="View payment slip">
        @if($receiptPdf)<i class="ti ti-file-type-pdf" aria-hidden="true"></i><span>View PDF payment slip</span>@else<img src="{{ $receiptPreview }}" alt="Uploaded payment slip"><span><i class="ti ti-zoom-in" aria-hidden="true"></i> Click to view</span>@endif
    </button>
    <a class="btn btn-outline-primary btn-sm w-100 mt-2" href="{{ $receiptDownload }}"><i class="ti ti-download me-1" aria-hidden="true"></i>{{ $receiptPdf?'Download PDF':'Download JPG' }}</a>
    @if(!empty($application->information['reference_documents']))
    <div class="wmi-review-documents mt-3 pt-3 border-top"><h2>Attached Documents</h2>
        @foreach($application->information['reference_documents'] as $index=>$document)
            @php
                $documentPdf=strtolower(pathinfo($document['path'],PATHINFO_EXTENSION))==='pdf';
                $documentPreview=route('wmi-management.online.reference-document',[$application,$index,'preview'=>1]);
                $documentDownload=route('wmi-management.online.reference-document',[$application,$index,...($documentPdf?[]:['format'=>'jpg'])]);
            @endphp
            <div class="mb-3">
                <button type="button" class="wmi-review-slip-preview" data-bs-toggle="modal" data-bs-target="#wmiReferenceDocument{{ $index }}" aria-label="Preview {{ $document['name'] }}">
                    @if($documentPdf)<i class="ti ti-file-type-pdf" aria-hidden="true"></i>@else<img src="{{ $documentPreview }}" alt="{{ $document['name'] }}" loading="lazy">@endif
                    <span>{{ $document['name'] }}</span>
                </button>
                <a class="btn btn-outline-primary btn-sm w-100 mt-2" href="{{ $documentDownload }}"><i class="ti ti-download me-1" aria-hidden="true"></i>{{ $documentPdf?'Download PDF':'Download JPG' }}</a>
            </div>
        @endforeach
    </div>
    @endif
</aside>
@include('wmi._review-file-modal',['viewerId'=>'wmiPaymentSlipModal','viewerTitle'=>'Payment Slip'])
@foreach($application->information['reference_documents']??[] as $index=>$document)
    @include('wmi._review-file-modal',[
        'viewerId'=>'wmiReferenceDocument'.$index,'viewerTitle'=>$document['name'],
        'receiptPdf'=>strtolower(pathinfo($document['path'],PATHINFO_EXTENSION))==='pdf',
        'receiptPreview'=>route('wmi-management.online.reference-document',[$application,$index,'preview'=>1]),
        'receiptDownload'=>route('wmi-management.online.reference-document',[$application,$index,...(strtolower(pathinfo($document['path'],PATHINFO_EXTENSION))==='pdf'?[]:['format'=>'jpg'])]),
    ])
@endforeach