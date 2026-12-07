<div class="wmi-time-field" data-wmi-time-picker>
    <label for="{{ $id }}" class="wmi-time-label">{{ $label }} @if($required ?? true)<span class="text-danger">*</span>@endif</label>
    <div class="wmi-time-control">
        <span class="wmi-time-leading"><i class="ti ti-clock" aria-hidden="true"></i></span>
        <input class="form-control" type="text" id="{{ $id }}" autocomplete="off" placeholder="09:00 AM" data-time-display @required($required ?? true) aria-describedby="{{ $id }}Hint {{ $id }}Error">
        <input type="hidden" name="{{ $name }}" value="{{ $value }}" data-time-value>
        <button class="wmi-time-toggle" type="button" data-time-toggle aria-label="Choose {{ $label }}" aria-haspopup="dialog" aria-controls="{{ $id }}Panel" aria-expanded="false"><i class="ti ti-chevron-down" aria-hidden="true"></i></button>
    </div>
    <small class="wmi-time-hint" id="{{ $id }}Hint">Type a time or select using the clock.</small>
    <small class="wmi-time-error" id="{{ $id }}Error" data-time-error role="status" hidden></small>
    <div class="wmi-time-popover" id="{{ $id }}Panel" role="dialog" aria-label="Choose {{ $label }}" hidden>
        <div class="wmi-time-popover-heading"><span>{{ $label }}</span><strong data-time-preview></strong></div>
        <div class="wmi-time-selectors">
            <label>Hour<select data-time-hour aria-label="{{ $label }} hour">@for($hour=1;$hour<=12;$hour++)<option value="{{ $hour }}">{{ sprintf('%02d',$hour) }}</option>@endfor</select></label>
            <span class="wmi-time-colon">:</span>
            <label>Minute<select data-time-minute aria-label="{{ $label }} minute">@for($minute=0;$minute<60;$minute++)<option value="{{ $minute }}">{{ sprintf('%02d',$minute) }}</option>@endfor</select></label>
        </div>
        <div class="wmi-time-period" role="group" aria-label="{{ $label }} AM or PM"><button type="button" data-time-period="AM" aria-pressed="true">AM</button><button type="button" data-time-period="PM" aria-pressed="false">PM</button></div>
        <div class="wmi-time-popover-footer"><button type="button" class="btn btn-ghost-secondary" data-time-cancel>Cancel</button><button type="button" class="btn btn-primary" data-time-apply>Apply Time</button></div>
    </div>
</div>
