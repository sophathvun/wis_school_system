<div class="premium-form-field date-picker" data-premium-date-picker data-premium-date-format="DD-MMM-YYYY" data-premium-date-portal="true" data-premium-date-validation="inline">
    <label class="form-label" for="wmiSchedule-{{ $name }}">{{ $label }} @if($required ?? true)<span class="text-danger">*</span>@endif</label>
    <input class="form-control" id="wmiSchedule-{{ $name }}" type="text" autocomplete="off" placeholder="DD-MMM-YYYY" data-premium-date-input @required($required ?? true)>
    <input type="hidden" name="{{ $name }}" value="{{ $value }}" data-premium-date-value>
    <button type="button" class="date-picker-trigger" data-premium-date-toggle aria-label="Open {{ $label }} calendar" aria-expanded="false" aria-controls="wmiScheduleCalendar-{{ $name }}"><i class="ti ti-calendar" aria-hidden="true"></i></button>
    <div class="date-picker-popup d-none" id="wmiScheduleCalendar-{{ $name }}" role="dialog" aria-label="Choose {{ $label }}">
        <div class="date-picker-header"><button type="button" class="date-picker-nav" data-premium-date-prev aria-label="Previous month"><i class="ti ti-chevron-left"></i></button><button type="button" class="date-picker-year-toggle" aria-label="Choose year"></button><button type="button" class="date-picker-nav" data-premium-date-next aria-label="Next month"><i class="ti ti-chevron-right"></i></button></div>
        <div class="date-picker-year-popup d-none"><div class="date-picker-years"></div></div>
        <div class="date-picker-grid"><div class="date-picker-weekdays"><span>SU</span><span>MO</span><span>TU</span><span>WE</span><span>TH</span><span>FR</span><span>SA</span></div><div class="date-picker-days"></div></div>
        <div class="wmi-calendar-footer"><button type="button" class="btn btn-sm btn-primary" data-premium-date-today>Today</button></div>
    </div>
</div>
