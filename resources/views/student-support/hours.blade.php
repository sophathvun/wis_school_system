<fieldset class="support-weekly-days">
    <legend>Available days</legend>
    <div class="support-day-options">
        @foreach([1=>['Mon','Monday'],2=>['Tue','Tuesday'],3=>['Wed','Wednesday'],4=>['Thu','Thursday'],5=>['Fri','Friday'],6=>['Sat','Saturday'],7=>['Sun','Sunday']] as $number=>[$day,$fullDay])
        <label class="support-day-choice"><input type="checkbox" name="days[]" value="{{ $number }}" aria-label="{{ $fullDay }}" @checked(in_array($number,$hours['days']))><span><i class="ti ti-check" aria-hidden="true"></i>{{ $day }}</span></label>
        @endforeach
    </div>
</fieldset>
<div class="support-hours-grid">
    <div class="support-setting-field"><label for="{{ $prefix }}-opens">Start time</label><div class="support-input-icon"><i class="ti ti-clock" aria-hidden="true"></i><input id="{{ $prefix }}-opens" class="form-control" type="time" name="opens" value="{{ $hours['opens'] }}" required></div></div>
    <div class="support-setting-field"><label for="{{ $prefix }}-closes">End time</label><div class="support-input-icon"><i class="ti ti-clock" aria-hidden="true"></i><input id="{{ $prefix }}-closes" class="form-control" type="time" name="closes" value="{{ $hours['closes'] }}" required></div></div>
</div>
<div class="support-schedule-summary" data-schedule-summary aria-live="polite"><i class="ti ti-calendar-check" aria-hidden="true"></i><span>{{ count($hours['days']) }} days per week &middot; {{ $hours['opens'] }} &ndash; {{ $hours['closes'] }}</span></div>
