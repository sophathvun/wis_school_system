<div class="premium-form-field has-value mb-3">
    <label class="form-label" for="{{ $role }}_date_display">Date</label>
    <div class="date-picker" data-premium-date-picker data-premium-date-format="DD-MMM-YYYY" data-premium-date-portal="true">
        <input class="form-control" id="{{ $role }}_date_display" type="text" placeholder="DD-MMM-YYYY" autocomplete="off" data-premium-date-input>
        <input type="hidden" name="{{ $role }}_date" value="{{ old($role.'_date',$settings[$role.'_date']??'') }}" data-premium-date-value>
        <button type="button" class="signoff-calendar-toggle" data-premium-date-toggle aria-label="Open {{ $role }} date calendar" aria-expanded="false" aria-controls="{{ $role }}_calendar"><i class="ti ti-calendar" aria-hidden="true"></i></button>
        <div class="date-picker-popup d-none" id="{{ $role }}_calendar" role="dialog" aria-label="Choose {{ $role }} date">
            <div class="date-picker-header"><button type="button" class="date-picker-nav" data-premium-date-prev aria-label="Previous month"><i class="ti ti-chevron-left"></i></button><button type="button" class="date-picker-year-toggle" aria-label="Choose year"></button><button type="button" class="date-picker-nav" data-premium-date-next aria-label="Next month"><i class="ti ti-chevron-right"></i></button></div>
            <div class="date-picker-year-popup d-none"><div class="date-picker-years"></div></div>
            <div class="date-picker-grid"><div class="date-picker-weekdays"><span>SU</span><span>MO</span><span>TU</span><span>WE</span><span>TH</span><span>FR</span><span>SA</span></div><div class="date-picker-days"></div></div>
            <div class="p-2 text-end"><button type="button" class="btn btn-sm btn-primary" data-premium-date-today>Today</button></div>
        </div>
    </div>
</div>
