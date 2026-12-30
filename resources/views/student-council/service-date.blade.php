<div class="council-field council-service-picker date-picker" data-council-date="{{ $name }}" data-premium-date-format="DD-MMM-YYYY" data-premium-date-placement="auto" data-premium-date-portal="true">
    <label class="form-label" for="{{ $id }}">{{ $label }}</label>
    <input id="{{ $id }}" type="text" class="form-control" placeholder="DD-MMM-YYYY" autocomplete="off" data-premium-date-input aria-label="{{ $label }} in DD-MMM-YYYY format" required>
    <input type="hidden" name="{{ $name }}" data-premium-date-value>
    <button type="button" class="date-picker-trigger council-calendar-toggle" data-premium-date-toggle aria-label="Open {{ $label }} calendar" aria-expanded="false" aria-controls="{{ $id }}Calendar"><i class="ti ti-calendar" aria-hidden="true"></i></button>
    <div class="date-picker-popup d-none" id="{{ $id }}Calendar" role="dialog" aria-label="Choose {{ $label }}">
        <div class="date-picker-header"><button type="button" class="date-picker-nav" data-premium-date-prev aria-label="Previous month"><i class="ti ti-chevron-left" aria-hidden="true"></i></button><button type="button" class="date-picker-year-toggle" aria-label="Choose year"></button><button type="button" class="date-picker-nav" data-premium-date-next aria-label="Next month"><i class="ti ti-chevron-right" aria-hidden="true"></i></button></div>
        <div class="date-picker-year-popup d-none"><div class="date-picker-years"></div></div>
        <div class="date-picker-grid"><div class="date-picker-weekdays"><span>SU</span><span>MO</span><span>TU</span><span>WE</span><span>TH</span><span>FR</span><span>SA</span></div><div class="date-picker-days"></div></div>
        <div class="council-calendar-footer"><button type="button" class="btn btn-sm btn-primary" data-premium-date-today>Today</button></div>
    </div>
</div>