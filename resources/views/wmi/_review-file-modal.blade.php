<div class="modal fade" id="{{ $viewerId }}" tabindex="-1" aria-labelledby="{{ $viewerId }}Title" aria-hidden="true" data-wmi-receipt-viewer>
    <div class="modal-dialog modal-dialog-centered wmi-receipt-dialog"><div class="modal-content">
        <div class="modal-header"><h2 class="modal-title" id="{{ $viewerId }}Title">{{ $viewerTitle }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="wmi-receipt-toolbar">
            @unless($receiptPdf)<div class="btn-group" role="group" aria-label="Image zoom"><button class="btn btn-outline-secondary" type="button" data-receipt-zoom="out" aria-label="Zoom out"><i class="ti ti-minus"></i></button><button class="btn btn-outline-secondary" type="button" data-receipt-zoom="reset" aria-label="Fit payment slip"><span data-receipt-scale>100%</span></button><button class="btn btn-outline-secondary" type="button" data-receipt-zoom="in" aria-label="Zoom in"><i class="ti ti-plus"></i></button></div>@endunless
            <button type="button" class="btn btn-outline-secondary ms-auto" data-receipt-fullscreen aria-label="Full screen preview" aria-pressed="false"><i class="ti ti-maximize" aria-hidden="true"></i><span data-receipt-fullscreen-label>Full screen</span></button>
            <a class="btn btn-primary" href="{{ $receiptDownload }}"><i class="ti ti-download me-1" aria-hidden="true"></i>{{ $receiptPdf?'Download PDF':'Download JPG' }}</a>
        </div>
        <div class="wmi-receipt-stage" data-receipt-stage>@if($receiptPdf)<iframe src="{{ $receiptPreview }}" title="Payment slip PDF"></iframe>@else<img src="{{ $receiptPreview }}" alt="Payment slip enlarged" data-receipt-image>@endif</div>
    </div></div>
</div>
