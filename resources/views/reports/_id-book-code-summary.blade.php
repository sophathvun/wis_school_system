@php
    $bookRows=collect($enrollments??[]);
    $bookCodes=$bookRows->pluck('id_book_list_no')->filter(fn($code)=>filled($code))->sort()->values();
    $bookCanRegenerate=\App\Support\StudentIdBookCodes::canRegenerate(auth()->user(),(int)($filters['campus_id']??0));
    $bookCanGenerate=\App\Support\StudentIdBookCodes::canGenerate(auth()->user(),(int)($filters['campus_id']??0));
@endphp
<div class="report-summary-card report-id-book-code-range" data-id-book-range data-code-version="{{ \App\Support\StudentIdBookCodes::version($bookRows) }}" data-row-count="{{ $bookRows->count() }}" data-coded-count="{{ $bookCodes->count() }}" data-can-generate="{{ $bookCanGenerate?'1':'0' }}" data-can-regenerate="{{ $bookCanRegenerate?'1':'0' }}" aria-label="Saved list code range">
    <span class="id-book-range-icon" aria-hidden="true"><i class="ti ti-list-numbers"></i></span>
    <div class="id-book-range-content">
        <span class="id-book-range-label">LIST CODE RANGE</span>
        <div class="id-book-range-values"><span><small>From</small><strong>{{ $bookCodes->first()??'—' }}</strong></span><i class="ti ti-arrow-right" aria-hidden="true"></i><span><small>To</small><strong>{{ $bookCodes->last()??'—' }}</strong></span></div>
        <small class="id-book-range-status">{{ number_format($bookCodes->count()) }} of {{ number_format($bookRows->count()) }} students assigned</small>
    </div>
</div>
