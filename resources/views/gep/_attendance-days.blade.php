@php
    $attendanceSelected=\Carbon\CarbonImmutable::parse($filters['date']);
    $attendanceMonth=$attendanceSelected->startOfMonth();
    $attendanceWeekdays=$calendar['weekdays']??[1,2,3,4,5];
    $attendanceHolidays=$calendar['holidays']??[];
@endphp
<nav class="card gep-attendance-days" aria-label="Daily attendance dates">
    <div class="gep-attendance-days-heading"><div><strong>Attendance by Date</strong><span>{{ $attendanceSelected->format('F Y') }}</span></div>
        <div class="gep-attendance-inline-counts" aria-label="Attendance totals" aria-live="polite">
            @foreach(['P'=>'Present','T'=>'Tardy','E'=>'Excused Absent','U'=>'Unexcused Absent'] as $code=>$label)
            <span class="gep-attendance-count att-status-{{ $code }}">{{ $code }} · {{ $label }}: <b data-summary="{{ $code }}">{{ number_format($summary[$code]??0) }}</b></span>
            @endforeach
        </div>
        <div class="d-flex align-items-center gap-2">
        <button type="button" class="btn btn-icon btn-outline-secondary" data-attendance-date="{{ $attendanceSelected->subMonthNoOverflow()->toDateString() }}" aria-label="Previous month"><i class="ti ti-chevron-left"></i></button>
        <button type="button" class="btn btn-outline-primary" data-attendance-date="{{ now('Asia/Phnom_Penh')->toDateString() }}">Today</button>
        <button type="button" class="btn btn-icon btn-outline-secondary" data-attendance-date="{{ $attendanceSelected->addMonthNoOverflow()->toDateString() }}" aria-label="Next month"><i class="ti ti-chevron-right"></i></button>
    </div></div>
    <div class="gep-attendance-month-days">
        @for($day=1;$day<=$attendanceSelected->daysInMonth;$day++)
        @php
            $attendanceDay=$attendanceMonth->addDays($day-1);
            $attendanceIso=$attendanceDay->toDateString();
            $attendanceClosed=!in_array($attendanceDay->dayOfWeek,$attendanceWeekdays,true)||isset($attendanceHolidays[$attendanceIso]);
        @endphp
        <button type="button" class="gep-attendance-day {{ $attendanceIso===$filters['date']?'is-selected':'' }} {{ $attendanceClosed?'is-non-school-day':'' }}" data-attendance-date="{{ $attendanceIso }}" @if($attendanceIso===$filters['date']) aria-current="date" @endif aria-label="{{ $attendanceDay->format('l, d F Y') }}" @if($attendanceClosed) title="{{ $attendanceHolidays[$attendanceIso]??'Non-school day' }}" @endif><small>{{ $attendanceDay->format('D') }}</small><strong>{{ $attendanceDay->format('d') }}</strong></button>
        @endfor
    </div>
</nav>
