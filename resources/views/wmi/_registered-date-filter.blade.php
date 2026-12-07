<div class="wmi-filter-field premium-form-field date-picker wmi-registered-date-picker" data-premium-date-picker data-premium-date-format="DD-MMM-YYYY" data-premium-date-portal="true" data-premium-date-validation="inline">
    <label class="form-label" for="wmiRegisteredDateFilter">Registered Date</label>
    <input class="form-control" id="wmiRegisteredDateFilter" type="text" autocomplete="off" placeholder="DD-MMM-YYYY" data-premium-date-input>
    <input type="hidden" name="registered_date" value="{{ request('registered_date') }}" data-premium-date-value data-registration-date>
    <button type="button" class="date-picker-trigger" data-premium-date-toggle aria-label="Open Registered Date calendar" aria-expanded="false" aria-controls="wmiRegisteredDateCalendar"><i class="ti ti-calendar" aria-hidden="true"></i></button>
    <div class="date-picker-popup d-none" id="wmiRegisteredDateCalendar" role="dialog" aria-label="Choose Registered Date">
        <div class="date-picker-header"><button type="button" class="date-picker-nav" data-premium-date-prev aria-label="Previous month"><i class="ti ti-chevron-left"></i></button><button type="button" class="date-picker-year-toggle" aria-label="Choose year"></button><button type="button" class="date-picker-nav" data-premium-date-next aria-label="Next month"><i class="ti ti-chevron-right"></i></button></div>
        <div class="date-picker-year-popup d-none"><div class="date-picker-years"></div></div>
        <div class="date-picker-grid"><div class="date-picker-weekdays"><span>SU</span><span>MO</span><span>TU</span><span>WE</span><span>TH</span><span>FR</span><span>SA</span></div><div class="date-picker-days"></div></div>
        <div class="wmi-calendar-footer"><button type="button" class="btn btn-sm btn-primary" data-premium-date-today>Today</button></div>
    </div>
</div>
