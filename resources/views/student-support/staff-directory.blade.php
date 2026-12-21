<section class="support-team-layout" aria-label="Discipline and school counselling team">
    <aside class="support-team-summaries" aria-label="Staff statistics">
        <section class="support-team-summary support-team-total">
            <div class="support-team-summary-title"><span><i class="ti ti-users" aria-hidden="true"></i></span><h2>Staff</h2></div>
            <p class="support-team-summary-caption">Discipline &amp; school counselling</p>
            <div class="support-team-total-number"><span>Total staff</span><strong>{{ number_format($staffTotals['total']) }}</strong></div>
            <div class="support-team-genders"><span>M: <strong>{{ number_format($staffTotals['male']) }}</strong></span><span aria-hidden="true">|</span><span>F: <strong>{{ number_format($staffTotals['female']) }}</strong></span></div>
            <span class="support-team-campus-pill"><i class="ti ti-building" aria-hidden="true"></i>All campuses</span>
            @if($staffTotals['total']>$staffTotals['male']+$staffTotals['female'])<p class="support-team-gender-note">Gender not recorded: {{ $staffTotals['total']-$staffTotals['male']-$staffTotals['female'] }}</p>@endif
        </section>
        <section class="support-team-summary support-team-campus-summary">
            <div class="support-team-summary-title"><span><i class="ti ti-building-community" aria-hidden="true"></i></span><h2>Staff by campus</h2></div>
            @foreach($staffByCampus as $campusName=>$campusTotal)
            <div class="support-team-campus-inline"><span>{{ $campusName }}:</span><span class="support-team-campus-breakdown"><strong class="support-team-campus-value">{{ number_format($campusTotal['total']) }}</strong> (M: <strong>{{ $campusTotal['male'] }}</strong> <span aria-hidden="true">|</span> F: <strong>{{ $campusTotal['female'] }}</strong>)</span></div>
            @endforeach
            <div class="support-team-campus-inline support-team-campus-inline-total"><strong>Total:</strong><span class="support-team-campus-breakdown"><strong class="support-team-campus-value">{{ number_format($staffTotals['total']) }}</strong> (M: <strong>{{ $staffTotals['male'] }}</strong> <span aria-hidden="true">|</span> F: <strong>{{ $staffTotals['female'] }}</strong>)</span></div>
        </section>
    </aside>
    <section class="support-team-directory" aria-labelledby="support-team-heading">
        <div class="support-team-directory-heading">
            <div class="support-overview-heading"><span class="support-team-header-icon"><i class="ti ti-address-book" aria-hidden="true"></i></span><div><span class="support-team-eyebrow">School Counselling Department</span><h2 id="support-team-heading">Discipline &amp; School Counselling Staff</h2><p>All campuses &middot; Campus, position and name in ascending order</p></div></div>
            <span class="support-team-header-count">{{ number_format($staffTotals['total']) }} staff</span>
        </div>
        @if($directory->isNotEmpty())
        <div class="support-team-table-wrap">
            <table class="support-team-table">
                <thead><tr><th scope="col"><span class="visually-hidden">Number</span>#</th><th scope="col">Photo</th><th scope="col">Staff information</th><th scope="col">Position</th><th scope="col">Contact information</th></tr></thead>
                <tbody>
                    @foreach($directory as $person)
                    <tr>
                        <td class="support-team-number-cell"><span class="support-team-number">{{ $loop->iteration }}</span></td>
                        <td class="support-team-photo-cell">@if($person->photo_path)<img class="support-team-photo" src="{{ asset('storage/'.$person->photo_path) }}" alt="{{ $person->name_en }}" width="400" height="400" loading="lazy">@else<span class="support-team-photo support-team-photo-fallback" role="img" aria-label="No photo for {{ $person->name_en }}"><i class="ti ti-user" aria-hidden="true"></i></span>@endif</td>
                        <td class="support-team-person"><span class="support-team-code">{{ $person->staff_code?:'Staff ID not recorded' }}</span>@if($person->name_kh)<strong class="support-team-khmer" lang="km">{{ $person->name_kh }}</strong>@endif<strong class="support-team-name">{{ $person->name_en }}</strong></td>
                        <td class="support-team-position" data-label="Position"><strong>{{ $person->position?->name?:'Position not recorded' }}</strong><span>{{ $person->department?->name?:'Department not recorded' }}</span><span class="support-team-campus-tag"><i class="ti ti-building" aria-hidden="true"></i>{{ $person->directory_campus }}</span></td>
                        <td class="support-team-contact" data-label="Contact information">
                            @if($person->phone)<a href="tel:{{ preg_replace('/[^0-9+]/','',$person->phone) }}"><i class="ti ti-phone" aria-hidden="true"></i><span>{{ $person->phone }}</span></a>@else<span><i class="ti ti-phone" aria-hidden="true"></i>Phone not recorded</span>@endif
                            @php($contactEmail=$person->work_email?:$person->email)
                            @if($contactEmail)<a href="mailto:{{ $contactEmail }}"><i class="ti ti-mail" aria-hidden="true"></i><span>{{ $contactEmail }}</span></a>@else<span><i class="ti ti-mail" aria-hidden="true"></i>Email not recorded</span>@endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @else
        <div class="support-overview-empty"><span class="support-overview-empty-icon"><i class="ti ti-users" aria-hidden="true"></i></span><h3>No support staff listed</h3><p>No active staff are listed in the School Counselling Department.</p></div>
        @endif
    </section>
</section>
