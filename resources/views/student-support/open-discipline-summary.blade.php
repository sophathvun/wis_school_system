@php($consequences=$openDisciplineSummary['consequences'])
<div class="support-open-summary-scroll" role="region" aria-label="{{ $summaryLabel??'Open discipline cases by campus' }}" tabindex="0">
    <table class="support-open-summary-table">
        <colgroup>
            <col class="support-summary-campus-column">
            <col class="support-summary-cases-column">
            <col class="support-summary-students-column">
            @for($column=0;$column<max(1,$consequences->count());$column++)<col>@endfor
        </colgroup>
        <thead>
            <tr>
                <th rowspan="2" scope="col">Campus</th>
                <th rowspan="2" scope="col"><span lang="km" class="support-summary-kh">ចំនួនករណីសរុប</span><span>Cases/Issues Dealing</span></th>
                <th rowspan="2" scope="col"><span lang="km" class="support-summary-kh">សិស្សសរុប</span><span># of Student</span></th>
                <th colspan="{{ max(1,$consequences->count()) }}" scope="colgroup">Applied Consequence</th>
            </tr>
            <tr>
                @forelse($consequences as $consequence)
                    <th scope="col" title="{{ $consequence->name_en }}{{ $consequence->active?'':' (inactive)' }}">{{ $consequence->code }}</th>
                @empty
                    <th scope="col">No active settings</th>
                @endforelse
            </tr>
        </thead>
        <tbody>
            @foreach($openCaseCampuses as $campusCount)
                <tr @if($campusCount['url'])data-support-campus-row="{{ $campusCount['url'] }}"@endif>
                    <th scope="row">
                        @if($campusCount['url'])<a class="support-open-campus" href="{{ $campusCount['url'] }}">@else<span class="support-open-campus">@endif
                            <span class="support-open-campus-name"><span class="support-campus-number">{{ $loop->iteration }}</span>{{ $campusCount['name'] }}</span>
                        @if($campusCount['url'])</a>@else</span>@endif
                    </th>
                    <td><b>{{ number_format($campusCount['total']) }}</b><small class="support-summary-case-share">({{ $campusCount['percentage'] }}%)</small></td>
                    <td>@include('student-support.open-discipline-students',['summary'=>$campusCount])</td>
                    @forelse($consequences as $consequence)
                        <td>{{ number_format($campusCount['consequences'][$consequence->id]??0) }}</td>
                    @empty<td>&mdash;</td>@endforelse
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <th scope="row">Total Cases</th>
                <td><b>{{ number_format($openDisciplineSummary['totals']['cases']) }}</b></td>
                <td>@include('student-support.open-discipline-students',['summary'=>$openDisciplineSummary['totals']])</td>
                @forelse($consequences as $consequence)
                    <td><b>{{ number_format($openDisciplineSummary['totals']['consequences'][$consequence->id]??0) }}</b></td>
                @empty<td>&mdash;</td>@endforelse
            </tr>
        </tfoot>
    </table>
</div>
<p class="support-open-summary-note">Students are counted once per campus; the overall student total counts each student once. Consequences count {{ $summaryCaseScope??'open cases' }} with applied decisions, once per code. Inactive codes remain visible when used. Unspecified genders are included in student totals.</p>
