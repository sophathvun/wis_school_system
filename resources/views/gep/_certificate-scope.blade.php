@foreach($filters['term_assignment_ids']??[] as $termId)<input type="hidden" name="term_assignment_ids[]" value="{{ $termId }}">@endforeach
@foreach($filters['student_ids']??[] as $studentId)<input type="hidden" name="student_ids[]" value="{{ $studentId }}">@endforeach
@foreach(['campus_id','level_class'] as $key)<input type="hidden" name="{{ $key }}" value="{{ $filters[$key]??'' }}">@endforeach
<input type="hidden" name="certificate_show_qr" value="{{ $filters['certificate_show_qr']??'0' }}">
