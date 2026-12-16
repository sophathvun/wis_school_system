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
</aside>
<div class="modal fade" id="wmiPaymentSlipModal" tabindex="-1" aria-labelledby="wmiPaymentSlipTitle" aria-hidden="true" data-wmi-receipt-viewer>
    <div class="modal-dialog modal-xl modal-dialog-centered"><div class="modal-content">
        <div class="modal-header"><h2 class="modal-title" id="wmiPaymentSlipTitle">Payment Slip</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="wmi-receipt-toolbar">
            @unless($receiptPdf)<div class="btn-group" role="group" aria-label="Image zoom"><button class="btn btn-outline-secondary" type="button" data-receipt-zoom="out" aria-label="Zoom out"><i class="ti ti-minus"></i></button><button class="btn btn-outline-secondary" type="button" data-receipt-zoom="reset" aria-label="Fit payment slip"><span data-receipt-scale>100%</span></button><button class="btn btn-outline-secondary" type="button" data-receipt-zoom="in" aria-label="Zoom in"><i class="ti ti-plus"></i></button></div>@endunless
            <a class="btn btn-primary ms-auto" href="{{ $receiptDownload }}"><i class="ti ti-download me-1" aria-hidden="true"></i>{{ $receiptPdf?'Download PDF':'Download JPG' }}</a>
        </div>
        <div class="wmi-receipt-stage" data-receipt-stage>@if($receiptPdf)<iframe src="{{ $receiptPreview }}" title="Payment slip PDF"></iframe>@else<img src="{{ $receiptPreview }}" alt="Payment slip enlarged" data-receipt-image>@endif</div>
    </div></div>
</div>
