<div class="scholarship-field date-picker transfer-date-picker" data-premium-date-picker data-premium-date-format="DD-MMM-YYYY" data-premium-date-portal="true" data-premium-date-validation="inline">
    <label for="graduation-date">Graduation Date *</label><input type="text" class="form-control" id="graduation-date" required autocomplete="off" data-premium-date-input aria-label="Graduation date, for example 29-Nov-2026">
    <input type="hidden" name="graduation_date" data-premium-date-value value="{{ old('graduation_date',now('Asia/Phnom_Penh')->toDateString()) }}">
    <button type="button" class="date-picker-trigger transfer-calendar-toggle" data-premium-date-toggle aria-label="Open Graduation Date calendar" aria-expanded="false" aria-controls="graduation-calendar"><i class="ti ti-calendar"></i></button>
    <div id="graduation-calendar" class="date-picker-popup d-none" role="dialog" aria-label="Choose Graduation Date">
        <div class="date-picker-header"><button type="button" class="date-picker-nav" data-premium-date-prev aria-label="Previous month"><i class="ti ti-chevron-left"></i></button><button type="button" class="date-picker-year-toggle" aria-label="Choose year"></button><button type="button" class="date-picker-nav" data-premium-date-next aria-label="Next month"><i class="ti ti-chevron-right"></i></button></div>
        <div class="date-picker-year-popup d-none"><div class="date-picker-years"></div></div>
        <div class="date-picker-grid"><div class="date-picker-weekdays"><span>SU</span><span>MO</span><span>TU</span><span>WE</span><span>TH</span><span>FR</span><span>SA</span></div><div class="date-picker-days"></div></div>
        <div class="transfer-calendar-footer"><button type="button" class="btn btn-sm btn-primary" data-premium-date-today>Today</button></div>
    </div>
</div>
