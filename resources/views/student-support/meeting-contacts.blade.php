@php($meetingContacts=\App\Support\StudentSupportMeetingContacts::from($intake??[]))
@if($meetingContacts)
<div class="support-meeting-contacts" style="margin:12px 0;">
    @foreach($meetingContacts as $contact)
        <div class="support-meeting-contact" style="border:1px solid #ccdcd7;border-radius:8px;padding:10px 12px;margin-bottom:8px;break-inside:avoid;page-break-inside:avoid;overflow-wrap:anywhere;">
            <div style="font-weight:bold;color:#245b47;margin-bottom:5px;">{{ $contact['role'] }}@if($contact['relationship']) &middot; {{ $contact['relationship'] }}@endif</div>
            <div><span style="color:#60716c;">Name:</span> {{ $contact['name_en']?:($contact['name_kh']?'':'Not recorded') }}@if($contact['name_kh']) <span lang="km" class="khmer">{{ $contact['name_kh'] }}</span>@endif</div>
            <div><span style="color:#60716c;">Phone:</span> {{ $contact['phone']?:'Not recorded' }}</div>
        </div>
    @endforeach
</div>
@endif
