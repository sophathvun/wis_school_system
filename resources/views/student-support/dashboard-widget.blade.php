@php
    $key = substr($disciplineCode, strlen('discipline_'));
    $metricCards = [
        'open' => ['Open cases','ti-folders','blue'],
        'today_cases' => ["Today's Cases",'ti-calendar-check','green'],
        'students' => ['Students receiving support','ti-users','green'],
        'overdue' => ['Overdue case reviews','ti-clock-exclamation','pink'],
        'today' => ["Today's appointments",'ti-calendar-event','purple'],
    ];
@endphp
<div class="support-workspace discipline-dashboard-widget {{ isset($metricCards[$key])?'support-metrics':'' }}" data-discipline-widget="{{ $key }}">
    @if($campuses->isEmpty())
        <section class="support-overview-card p-4"><h2>{{ $widget->name??'Discipline & Counselling' }}</h2><p class="text-secondary mb-0">No permitted campuses are available for the selected academic year and campus.</p></section>
    @elseif(isset($metricCards[$key]))
        @php([$label,$icon,$tone]=$metricCards[$key])
        @php($value=$stats[$key]??0)
        @include('student-support.overview-metric-card')
    @elseif($key==='upcoming')
        @include('student-support.upcoming-appointments')
    @elseif(in_array($key,['start','care','appointments','staff_total','staff_campuses','directory'],true))
        @include('student-support.overview-'.str_replace('_','-',$key))
    @endif
</div>
