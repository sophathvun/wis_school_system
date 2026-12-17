<section class="gep-dash-staff" aria-labelledby="gepDashboardStaffTitle">
    <div class="gep-dash-staff-sidebar">
    <div class="gep-dash-metric gep-dash-staff-total">
        <div class="gep-dash-metric-top"><span>GEP Staff</span><i class="ti ti-id-badge-2" aria-hidden="true"></i></div>
        <span class="gep-dash-staff-total-label">Total</span>
        <strong>{{ number_format($staffMetrics['total']) }}</strong>
        <div class="gep-dash-genders">M: <b>{{ number_format($staffMetrics['male']) }}</b><span>|</span> F: <b>{{ number_format($staffMetrics['female']) }}</b></div>
    </div>
    <section class="gep-dash-panel gep-dash-staff-campus-card" aria-labelledby="gepStaffCampusTitle">
        <h3 id="gepStaffCampusTitle"><i class="ti ti-building-community" aria-hidden="true"></i>Staff by Campus</h3>
        <div class="gep-dash-staff-campus-counts">
            @forelse($staffCampusRows as $counts)
                <div class="gep-dash-staff-campus-count"><span>{{ $counts['campus'] }}</span><div><strong>{{ number_format($counts['total']) }}</strong><span class="gep-dash-staff-gender-badge">M: {{ number_format($counts['male']) }}<span>|</span>F: {{ number_format($counts['female']) }}</span></div></div>
            @empty
                <p class="gep-dash-staff-campus-empty">No staff in this selection.</p>
            @endforelse
        </div>
        <div class="gep-dash-staff-campus-count is-total"><span>Total</span><div><strong>{{ number_format($staffMetrics['total']) }}</strong><span class="gep-dash-staff-gender-badge">M: {{ number_format($staffMetrics['male']) }}<span>|</span>F: {{ number_format($staffMetrics['female']) }}</span></div></div>
        @if($staffCampusRows->sum('total')>$staffMetrics['total'])<p class="gep-dash-staff-campus-note">Staff serving multiple campuses appear in each campus; the total counts each person once.</p>@endif
    </section>
    </div>
    <div class="gep-dash-panel gep-dash-staff-panel">
        <div class="gep-dash-heading"><div><span class="gep-dash-kicker">OUR TEAM</span><h2 id="gepDashboardStaffTitle">GEP Staff List</h2></div><span class="gep-dash-tag">{{ $campusLabel }}</span></div>
        <div class="gep-dash-staff-scroll" role="region" aria-label="GEP staff list" tabindex="0">
            <table class="table gep-dash-table gep-dash-staff-table">
                <thead><tr><th scope="col">No.</th><th scope="col">Photo</th><th scope="col">Staff</th><th scope="col">Position</th><th scope="col">Contact Number</th></tr></thead>
                <tbody>
                    @forelse($staffRows as $person)
                        <tr>
                            <td><span class="gep-dash-staff-number">{{ $loop->iteration }}</span></td>
                            <td>@if($person['photo_url'])<button type="button" class="gep-dash-staff-photo-trigger" data-staff-directory-photo="{{ $person['photo_url'] }}" data-staff-photo-title="{{ $person['name_en'] ?: $person['staff_code'] }}" title="Click to view photo" aria-label="View photo of {{ $person['name_en'] ?: $person['staff_code'] }}"><img class="gep-dash-staff-photo" src="{{ $person['photo_url'] }}" alt="Photo of {{ $person['name_en'] }}" loading="lazy"><span class="gep-dash-staff-photo-hint" aria-hidden="true"><i class="ti ti-zoom-in"></i></span></button>@else<span class="gep-dash-staff-photo is-placeholder"><i class="ti ti-user" aria-hidden="true"></i><span class="visually-hidden">No photo</span></span>@endif</td>
                            <td><div class="gep-dash-staff-code">{{ $person['staff_code'] ?: '—' }}</div><div class="school-profile-khmer gep-dash-staff-khmer" lang="km">{{ $person['name_kh'] ?: '—' }}</div><div>{{ $person['name_en'] ?: '—' }}</div></td>
                            <td><strong class="gep-dash-staff-position">{{ $person['position'] ?: '—' }}</strong><div class="gep-dash-staff-secondary">{{ $person['department'] ?: '—' }}</div><div class="gep-dash-staff-campus"><i class="ti ti-building" aria-hidden="true"></i>{{ $person['campus'] ?: '—' }}</div></td>
                            <td><div class="gep-dash-staff-contact"><div><i class="ti ti-phone" aria-hidden="true"></i><span class="visually-hidden">Phone:</span>@if($person['phone'])<a href="tel:{{ $person['phone'] }}">{{ $person['phone'] }}</a>@else<span>—</span>@endif</div><div><i class="ti ti-mail" aria-hidden="true"></i><span class="visually-hidden">Email:</span>@if($person['email'])<a href="mailto:{{ $person['email'] }}">{{ $person['email'] }}</a>@else<span>—</span>@endif</div></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="gep-dash-empty"><i class="ti ti-users" aria-hidden="true"></i>No GEP staff for this campus selection.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
