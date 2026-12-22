@extends('layouts.app')
@section('title','Review WMI Online Application')
@section('content')
@vite(['resources/css/pages/wmi-management.css','resources/js/wmiManagement.js'])
<div class="container-xl py-3">
    <p class="text-secondary small">All application and review times are shown in Cambodia time (UTC+7).</p>
    <a href="{{ route('wmi-management.section',['section'=>'preliminary-round','tab'=>'online-applications','wmi_year_id'=>$application->wmi_year_id]) }}" class="btn btn-outline-secondary mb-3">Back to Online Applications</a>
    @include('wmi._online-alerts')
    @if($application->status==='pending_review' && data_get($application->information,'receipt_check.manual_review_requested'))
    <section class="alert alert-warning" role="alert"><h2 class="h4">Receipt Requires Manual Review</h2><p class="mb-0">Automatic checks could not recognize a bank transfer receipt. The applicant chose accountant review. Check the uploaded file and actual bank transaction before verifying payment.</p></section>
    @elseif($application->status==='pending_review' && data_get($application->information,'receipt_check.status')==='receipt_like')
    <div class="alert alert-info">Receipt text was detected automatically. This does not verify the payment. Check the actual bank transaction before approval.</div>
    @endif

    @if(!empty($duplicateMatches))
    <section class="alert alert-warning" role="alert"><h2 class="h4">Possible Duplicate Application</h2>
        <p>Another record in this WMI year has the same English name and date of birth. School names may differ. Compare the records before verifying payment or confirming registration.</p>
        <ul class="mb-0">@foreach($duplicateMatches as $match)<li>
            @if($match['type']==='application')<a href="{{ route('wmi-management.online.show',$match['id']) }}">{{ $match['reference'] }}</a> — {{ $match['school'] }} — {{ $statuses[$match['status']]??$match['status'] }}
            @else{{ $match['reference'] }} — Registered candidate @endif
        </li>@endforeach</ul>
    </section>
    @endif
    <div class="card mb-3"><div class="card-header"><div><div class="page-pretitle">WMI {{ $application->year->year }}</div><h1 class="card-title">{{ $application->information['student_name'] }}</h1><span class="text-secondary">{{ $application->reference }}</span></div><span class="badge bg-azure-lt ms-auto">{{ $statuses[$application->status] }}</span></div><div class="card-body"><div class="wmi-review-information"><div class="row g-3">
        @foreach(['student_source'=>'Student Source','student_code'=>'Western Student ID','student_name'=>'English Name','student_name_kh'=>'Khmer Name','gender'=>'Gender','date_of_birth'=>'Date of Birth','current_grade'=>'Current Grade / Class','grade_contest'=>'Contest Grade','school_name'=>'School','school_type'=>'School Type','campus_study'=>'Campus Study','phone_number'=>'Phone','telegram_number'=>'Telegram','email_address'=>'Email'] as $field=>$label)<div class="col-md-4"><div class="text-secondary small">{{ $label }}</div><strong>{{ $application->information[$field]??'—' }}</strong></div>@endforeach
        <div class="col-md-4"><div class="text-secondary small">Exam At / Center</div><strong>{{ $center?->location }} / {{ $center?->name }}</strong></div>
        <div class="col-md-4"><div class="text-secondary small">Payment Reference</div><strong>{{ $application->payment_reference }}</strong></div>
    </div>@include('wmi._payment-slip')</div></div></div>
    <div class="row g-3 mb-3">@foreach(['payment'=>'Accountant Payment Review','confirm'=>'IR Student Confirmation'] as $permission=>$label)<div class="col-md-6"><section class="card h-100"><div class="card-header"><h2 class="card-title">{{ $label }}</h2></div><div class="card-body">
        @if($permission==='payment')<p class="text-secondary">Verified by: {{ $application->verifier?->name??'—' }}<br>{{ $application->payment_verified_at?->copy()->timezone('Asia/Phnom_Penh')->format('d-M-Y H:i') }}</p>@else<p class="text-secondary">Confirmed by: {{ $application->confirmer?->name??'—' }}<br>{{ $application->confirmed_at?->copy()->timezone('Asia/Phnom_Penh')->format('d-M-Y H:i') }}</p>@endif
        @if(\App\Support\WmiPermissions::current('preliminary-round.online-applications.'.$permission)&&$application->status===($permission==='payment'?'pending_review':'payment_verified'))
        <form method="post" action="{{ route('wmi-management.online.review',$application) }}">@csrf<input type="hidden" name="stage" value="{{ $permission==='payment'?'accountant':'ir' }}"><label class="form-label" for="review-note-{{ $permission }}">Review note / correction reason (visible to applicant)</label><textarea class="form-control mb-3" id="review-note-{{ $permission }}" name="note" rows="3" maxlength="2000">{{ old('note') }}</textarea><div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" name="action" value="{{ $permission==='payment'?'verify':'confirm' }}">{{ $permission==='payment'?'Verify Payment':'Confirm Registration' }}</button><button class="btn btn-outline-warning" name="action" value="correction">Request Correction</button><button class="btn btn-outline-danger" name="action" value="reject">Reject</button></div></form>
        @else<p class="text-secondary mb-0">{{ $permission==='payment'&&$application->payment_verified_at?'Payment verified.':($permission==='confirm'&&$application->status==='confirmed'?'Registration confirmed.':($permission==='confirm'&&$application->status==='pending_review'?'Waiting for payment verification.':'No review action is available at this stage.')) }}</p>@endif
    </div></section></div>@endforeach</div>
    <section class="card"><div class="card-header"><h2 class="card-title">Application Activity History</h2></div><div class="table-responsive"><table class="table"><thead><tr><th>Action</th><th>Date / Time (Cambodia)</th><th>User</th><th>Note</th></tr></thead><tbody>@foreach($application->events->sortByDesc('id') as $event)<tr><td>{{ ucfirst(str_replace('_',' ',$event->action)) }}</td><td>{{ $event->created_at->copy()->timezone('Asia/Phnom_Penh')->format('d-M-Y H:i:s') }}</td><td>{{ $event->user?->name??'Online Applicant' }}</td><td>{{ $event->note??'—' }}</td></tr>@endforeach</tbody></table></div></section>
</div>
@endsection
