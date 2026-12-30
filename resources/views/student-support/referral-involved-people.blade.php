@if(($intake['involved_staff']??[])||($intake['homeroom_teacher']??null))
<div style="margin:12px 0">
    <strong>Involved Person</strong>
    @foreach($intake['involved_staff']??[] as $person)
        <div style="border:1px solid #dce3ee;border-radius:10px;padding:8px 10px;margin-top:6px">
            @if($person['name_kh']??null)<span lang="km" class="khmer-text">{{ $person['name_kh'] }}</span><br>@endif
            {{ $person['name_en']??'Name not recorded' }}@if($person['position']??null)<br><small>{{ $person['position'] }}</small>@endif
        </div>
    @endforeach
    @if($contact=$intake['homeroom_teacher']??null)
        <div style="border:1px solid #dce3ee;border-radius:10px;padding:8px 10px;margin-top:6px"><strong>Homeroom Teacher</strong><br>{{ $contact['name'] }}<br>Phone: {{ $contact['phone'] }}</div>
    @endif
</div>
@endif
