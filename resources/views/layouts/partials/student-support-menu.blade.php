@php
    $supportMenuUser=auth()->user();
    $supportMenuCampuses=$supportMenuUser?\App\Support\StudentSupportPermissions::campuses($supportMenuUser):[];
    $supportHelpActive=request()->routeIs('help.*')&&(request('category')==='student-support'||str_starts_with((string)request()->route('slug'),'discipline-'));
    $supportMenuActive=request()->routeIs('student-discipline.*');
    $supportMenuExpanded=$supportMenuActive||$supportHelpActive;
    $supportMenuCase=request()->route('case');
    $supportMenuAppointment=request()->route('appointment');
    $supportMenuCampus=(int)(($supportMenuCase instanceof \App\Models\StudentSupportCase?$supportMenuCase->campus_id:null)??($supportMenuAppointment instanceof \App\Models\StudentSupportAppointment?$supportMenuAppointment->campus_id:null)??request('campus_id')??$supportMenuUser?->active_campus_id??0);
    if(!in_array($supportMenuCampus,$supportMenuCampuses,true))$supportMenuCampus=$supportMenuCampuses[0]??0;
    $supportMenuCurrent=request()->input('section','dashboard');
    if($supportMenuCase instanceof \App\Models\StudentSupportCase)$supportMenuCurrent=$supportMenuCase->kind;
    elseif(request()->routeIs('student-discipline.meeting','student-discipline.appointments.*'))$supportMenuCurrent='appointments';
    $supportMenuSections=array_filter(\App\Support\StudentSupportPermissions::SECTIONS,
        fn($section)=>!$section[2]||\App\Support\StudentSupportPermissions::allows($supportMenuUser,$section[2],$supportMenuCampus));
@endphp
@if($supportMenuCampuses)
<li class="nav-item dropdown {{ $supportMenuExpanded?'active':'' }}">
    <a class="nav-link dropdown-toggle" href="#student-support-submenus" data-bs-toggle="dropdown" data-bs-auto-close="false" role="button" aria-expanded="{{ $supportMenuExpanded?'true':'false' }}" aria-controls="student-support-submenus" data-sidebar-label="Discipline &amp; Counselling">
        <span class="nav-link-icon"><i class="ti ti-shield-check" aria-hidden="true"></i></span>
        <span class="nav-link-title">Discipline &amp; Counselling</span>
    </a>
    <div class="dropdown-menu {{ $supportMenuExpanded?'show':'' }}" id="student-support-submenus" data-student-support-submenus>
        <div class="dropdown-menu-columns"><div class="dropdown-menu-column">
            @foreach($supportMenuSections as $supportSection=>[$supportLabel,$supportIcon])
            <a class="dropdown-item {{ $supportMenuActive&&$supportMenuCurrent===$supportSection?'active':'' }}" href="{{ route('student-discipline.index',['section'=>$supportSection,'campus_id'=>$supportMenuCampus]) }}" @if($supportMenuActive&&$supportMenuCurrent===$supportSection) aria-current="page" @endif><i class="ti {{ $supportIcon }} me-2" aria-hidden="true"></i>{{ $supportLabel }}</a>
            @endforeach
            <a class="dropdown-item {{ $supportHelpActive&&request()->routeIs('help.show')?'active':'' }}" href="{{ route('help.show','discipline-guide') }}" @if($supportHelpActive&&request()->routeIs('help.show')) aria-current="page" @endif><i class="ti ti-book me-2" aria-hidden="true"></i>Help Guide</a>
            <a class="dropdown-item {{ $supportHelpActive&&request()->routeIs('help.index')?'active':'' }}" href="{{ route('help.index',['category'=>'student-support']) }}" @if($supportHelpActive&&request()->routeIs('help.index')) aria-current="page" @endif><i class="ti ti-lifebuoy me-2" aria-hidden="true"></i>Help Center</a>
        </div></div>
    </div>
</li>
@endif
