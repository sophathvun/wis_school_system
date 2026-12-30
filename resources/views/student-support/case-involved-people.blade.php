@php($homeroomContact=$case->referral_data['homeroom_teacher']??null)
@if($involvedPeople||$homeroomContact)
<section class="sd-involved-people" aria-labelledby="case-involved-heading">
    <h3 id="case-involved-heading">Involved Person</h3>
    <div class="sd-involved-grid">
        @foreach($involvedPeople as $person)
            <article class="sd-involved-card">
                <span class="sd-involved-photo">
                    @if($person['photo_url'])<img src="{{ $person['photo_url'] }}" alt="{{ $person['name_en']??'Staff photo' }}" loading="lazy" data-case-photo>@endif
                    <i class="ti ti-user" aria-hidden="true" data-case-photo-fallback @if($person['photo_url']) hidden @endif></i>
                </span>
                <div class="sd-involved-details">
                    <strong lang="km">{{ $person['name_kh']?:'Khmer name not recorded' }}</strong>
                    <span lang="en">{{ $person['name_en']?:'English name not recorded' }}</span>
                    <small>{{ $person['position']?:'Position not recorded' }}</small>
                    @if($person['manager'])<span class="badge bg-blue-lt">Case manager</span>@endif
                </div>
            </article>
        @endforeach
        @if($homeroomContact)
            <article class="sd-involved-card"><span class="sd-involved-photo"><i class="ti ti-school" aria-hidden="true"></i></span><div class="sd-involved-details"><strong>Homeroom Teacher</strong><span>{{ $homeroomContact['name'] }}</span><small><i class="ti ti-phone me-1" aria-hidden="true"></i>{{ $homeroomContact['phone'] }}</small></div></article>
        @endif
    </div>
</section>
@endif
