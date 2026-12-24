<div class="support-month-range premium-form-field has-value" data-support-month-range>
    <label class="form-label" for="supportMonthRangeToggle">Month Range</label>
    <button type="button" id="supportMonthRangeToggle" class="form-control support-month-trigger" aria-haspopup="dialog" aria-expanded="false" aria-controls="supportMonthRangePopup"><span data-month-range-label>All months</span><i class="ti ti-calendar-month" aria-hidden="true"></i></button>
    <input type="hidden" name="month_from" value="{{ request('month_from') }}"><input type="hidden" name="month_to" value="{{ request('month_to') }}">
    <div id="supportMonthRangePopup" class="support-month-popup" role="dialog" aria-label="Select month range" popover="manual">
        <div class="support-month-heading"><button type="button" class="btn btn-sm" data-month-year-prev aria-label="Previous year"><i class="ti ti-chevron-left" aria-hidden="true"></i></button><strong data-month-year></strong><button type="button" class="btn btn-sm" data-month-year-next aria-label="Next year"><i class="ti ti-chevron-right" aria-hidden="true"></i></button></div>
        <p class="small text-secondary" data-month-range-summary role="status">Choose a start month, then an end month.</p>
        <div class="support-month-grid" data-month-grid></div>
        <div class="support-month-actions"><button type="button" class="btn btn-sm btn-ghost-secondary" data-month-clear>All months</button><button type="button" class="btn btn-sm btn-outline-secondary" data-month-cancel>Cancel</button><button type="button" class="btn btn-sm btn-primary" data-month-apply>Apply Range</button></div>
    </div>
</div>
