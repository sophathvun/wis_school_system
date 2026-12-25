@if($case->referral_data)
@php($intake=$case->referral_data)
<section class="support-panel sr-saved-intake"><div class="support-panel-heading"><div><span class="sd-kicker">Referral intake</span><h2>Issue &amp; meeting details</h2></div></div>
    <div class="sd-issue-tags">@foreach($intake['issues']??[] as $issue)<span>{{ $issue['name_en'] }}</span>@endforeach</div>
    <dl class="support-details"><dt>Meeting with</dt><dd>{{ collect($intake['meeting_with']??[])->map(fn($value)=>ucfirst($value))->implode(', ') }}</dd>
    @if($intake['guardian']??null)<dt>Guardian</dt><dd>{{ $intake['guardian']['name'] }} · {{ $intake['guardian']['relationship'] }} · {{ $intake['guardian']['phone'] }}</dd>@endif
    <dt>Issue level</dt><dd>{{ $intake['level']['name_en']??'Not selected' }}</dd><dt>Proposed consequence</dt><dd>{{ $intake['consequence']['name_en']??'None' }}@if($intake['consequence']??null)<small class="d-block text-secondary">Proposal only. Review and record any decision in Meetings &amp; Decisions.</small>@endif</dd>
    <dt>Involved roles</dt><dd>{{ collect($intake['roles']??[])->pluck('name_en')->implode(', ')?:'None selected' }}</dd></dl>
    <h3>Issue description</h3><div class="sr-rich-content">{!! $intake['description_html']??e($case->description) !!}</div>
    @if(($intake['additional_comment']??null)||($intake['additional_comment_html']??null))<h3>Additional comment</h3><div class="sr-rich-content">{!! ($intake['additional_comment_html']??'') ?: e($intake['additional_comment']??'') !!}</div>@endif
    @if($permissions['documents']&&($intake['files']??[]))<h3>Supporting documents</h3><ul>@foreach($intake['files'] as $file)<li><a href="{{ route('student-discipline.documents.download',$file['id']) }}">{{ $file['name'] }}</a> <small>{{ number_format($file['size']/1024,1) }} KB</small></li>@endforeach</ul>@endif
</section>
@endif
@include('student-support.editor-fonts')
