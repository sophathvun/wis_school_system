<section class="wmi-report-page exam-card-page">
@foreach($page['students'] as $student)
    @php($art=$examCardAssets['wmi-card-center-'.(int)$page['center']->id])
    <article class="exam-card wmi-card-center-{{ (int)$page['center']->id }}" aria-label="Exam card for {{ $student->student_name }}">
        <div class="exam-card-location">
            @if($art['map'])
                <div class="exam-card-map" role="img" aria-label="{{ $page['center']->name }} map"></div>
            @else
                <div class="exam-card-address"><strong>{{ $page['center']->name }}</strong><p>{{ $page['center']->location }}</p></div>
            @endif
            @if($art['qr'])
                <div class="exam-card-location-link"><div class="exam-card-qr" role="img" aria-label="Exam center location QR code"></div><p>Please scan<br>QR code<br>for the location</p></div>
            @else
                <p class="exam-card-location-note">{{ $page['center']->location }}</p>
            @endif
        </div>
        <div class="exam-card-details">
            <span class="exam-card-channel">{{ $student->campus_registered ?: 'Online' }}</span>
            <img class="exam-card-logo" src="{{ asset('images/wmi_logo.png') }}" alt="WMI">
            <h1>WMI {{ $page['year'] }}</h1>
            <h2>Preliminary Round (Cambodia)</h2>
            <h3>SCHEDULE</h3>
            <div class="exam-card-schedule">
                <p><strong>Contest Date:</strong> {{ $page['contestDate'] }}</p>
                <p><strong>Time:</strong> {{ $page['examTime'] }}</p>
                <p><strong>Exam Center:</strong> {{ $page['center']->name }}</p>
            </div>
            <div class="exam-card-fields">
                <div class="exam-card-field exam-card-school"><strong>School</strong><span>{{ $student->student_source==='western' ? 'WESTERN INTERNATIONAL SCHOOL' : $student->school?->name_en }}</span></div>
                <div class="exam-card-field"><strong>Campus</strong><span>{{ $student->campus_study }}</span></div>
                <div class="exam-card-field exam-card-name"><strong>Name</strong><span>{{ $student->student_name }}</span></div>
                <div class="exam-card-field"><strong>Grade</strong><span class="exam-card-number">{{ $student->grade_contest==='K' ? 'K (Grade 0)' : $student->grade_contest }}</span></div>
                <div class="exam-card-seating"><div class="exam-card-field"><strong>Room No.</strong><span class="exam-card-number">{{ $student->room_no ?? '—' }}</span></div><div class="exam-card-field"><strong>Seat No.</strong><span class="exam-card-number">{{ $student->seat_no ?? '—' }}</span></div></div>
            </div>
        </div>
    </article>
@endforeach
</section>
