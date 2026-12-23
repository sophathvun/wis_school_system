@php
    $awardName=(string)($awardName??'');
    $awardType=preg_match('/\bgold\b/i',$awardName)?'gold':(preg_match('/\bsilver\b/i',$awardName)?'silver':(preg_match('/\bbronze\b/i',$awardName)?'bronze':(preg_match('/\bmerit\b/i',$awardName)?'merit':(preg_match('/\bpa(?:rt|t)icipation\b/i',$awardName)?'participation':'other'))));
    $awardIcon=match($awardType){'merit'=>'ti-rosette-discount-check','participation'=>'ti-certificate',default=>'ti-medal'};
@endphp
@if($awardName!=='')
<span class="badge wmi-result-award wmi-result-award-{{ $awardType }}">
    @if(in_array($awardType,['gold','silver','bronze'],true))
    <img class="wmi-result-medal-image wmi-award-icon-{{ $awardType }}" src="{{ app(\App\Support\WmiMedalStatistics::class)->medalIcon($awardType) }}" alt="" aria-hidden="true">
    @else
    <i class="ti {{ $awardIcon }} wmi-award-icon wmi-award-icon-{{ $awardType }}" aria-hidden="true"></i>
    @endif
    <span>{{ $awardName }}</span>
</span>
@else
<span class="text-secondary">—</span>
@endif
