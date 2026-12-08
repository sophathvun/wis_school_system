@if($legacyWithdrawals->total())
<section class="card mt-3"><header class="card-header"><div><h2 class="card-title">IMPORTED WITHDRAWALS</h2><small class="text-secondary">Previously withdrawn enrollments without a withdrawal history event. Add the actual date and reason here.</small></div></header>
<div class="table-responsive"><table class="table table-vcenter card-table"><thead><tr><th>Student ID / Name</th><th>Campus / Term / Class</th><th>Withdrawn Date</th><th>Reason</th><th>Actions</th></tr></thead><tbody>
@foreach($legacyWithdrawals as $withdrawal)
<tr><td><strong class="text-primary">{{ $withdrawal->gepStudent?->student_identifier }}</strong><div>{{ $withdrawal->gepStudent?->profile['full_name_en']??'' }}</div></td>
<td>{{ $withdrawal->campus?->campus_name_en }} / {{ $withdrawal->termAssignment?->academicYear?->academic_year }} / {{ $withdrawal->termAssignment?->term?->term_name }}<small class="d-block text-secondary">{{ $withdrawal->level?->level_name }} / {{ $withdrawal->schoolClass?->class_name }}</small></td>
<td>{{ $withdrawal->withdrawn_on?->format('d-M-Y')??'-' }}</td><td>{{ $withdrawal->withdrawal_reason?:'-' }}</td><td>
@if(\App\Support\GepWithdrawalPermissions::allows(auth()->user(),'edit',(int)$withdrawal->campus_id))
@include('gep._withdrawal-edit-button',['editSource'=>'enrollment','editId'=>$withdrawal->id,'editVersion'=>\App\Http\Controllers\GepWithdrawalDetailsController::version($withdrawal),'editStudent'=>$withdrawal->gepStudent?->student_identifier.' / '.($withdrawal->gepStudent?->profile['full_name_en']??''),'editDate'=>$withdrawal->withdrawn_on?->toDateString(),'editReason'=>$withdrawal->withdrawal_reason,'editNotes'=>$withdrawal->withdrawal_notes])
@else<span class="text-secondary">View only</span>@endif</td></tr>
@endforeach
</tbody></table></div><footer class="card-footer">{{ $legacyWithdrawals->links() }}</footer></section>
@endif
