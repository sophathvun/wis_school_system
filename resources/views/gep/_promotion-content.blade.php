<div class="gep-promotion gep-promotion-form" data-success="{{ session('promotion_success') }}">
    @include('gep._promotion-history')
    <div class="modal modal-blur fade" id="gep-promotion-modal" tabindex="-1" aria-labelledby="gep-promotion-modal-title" aria-hidden="true" data-open="{{ !empty($openPromotion)?'true':'false' }}">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
            <div class="modal-header"><div><h2 class="modal-title" id="gep-promotion-modal-title">Student Promotion</h2><small class="text-secondary">Choose students and review their next GEP enrollment.</small></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
    @if($errors->any())<div class="alert alert-danger" role="alert"><strong>Promotion could not be saved.</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if(session('promotion_success'))<div class="alert alert-success" role="status">{{ session('promotion_success') }}</div>@endif
    <section class="promotion-panel transfer-step-card transfer-source-card" aria-labelledby="promotion-source-title">
        <div class="promotion-heading transfer-step-header"><div class="transfer-step-intro"><span class="transfer-step-number" aria-hidden="true">01</span><div><span class="transfer-step-eyebrow">SOURCE ENROLLMENT</span><h2 id="promotion-source-title">Find your students</h2><p>Select a source term to see active and completed enrollments.</p></div></div><span class="promotion-chip"><i class="ti ti-users" aria-hidden="true"></i><span data-match-count>{{ number_format($records->total()) }}</span> eligible</span></div>
        <form method="GET" data-source-filters><input type="hidden" name="open_promotion" value="1">
            <div class="promotion-grid">
                <div class="scholarship-field"><label for="sourceTerm">Source year / term</label><select id="sourceTerm" name="source_term" class="form-select"><option value="">Choose source term</option>@foreach($terms as $term)<option value="{{ $term->id }}" @selected(($filters['source_term']??'')==$term->id)>{{ $term->academicYear->academic_year }} · {{ $term->term->term_name }}</option>@endforeach</select></div>
                @foreach([['campus_id','Campus',$sourceOptions['campus_id'],'campus_name_en'],['level_id','Level',$sourceOptions['level_id'],'level_name'],['class_id','Class',$sourceOptions['class_id'],'class_name'],['group_id','Group',$sourceOptions['group_id'],'session_name']] as [$key,$label,$items,$name])
                    <div class="scholarship-field"><label for="filter-{{ $key }}">{{ $label }}</label><select id="filter-{{ $key }}" class="form-select" name="{{ $key }}"><option value="">All {{ strtolower($label) }}</option>@foreach($items as $item)<option value="{{ $item->id }}" @selected(($filters[$key]??'')==$item->id)>{{ $item->$name }}</option>@endforeach</select></div>
                @endforeach
                <div class="scholarship-field"><label for="filter-student_id">Student Name</label><select id="filter-student_id" name="student_ids[]" class="form-select" multiple @disabled(!$studentFilterReady)>@foreach($sourceOptions['students'] as $student)<option value="{{ $student->id }}" @selected(in_array($student->id,$filters['student_ids']??[]))>{{ $student->profile['full_name_en']??$student->student_identifier }} / {{ $student->student_identifier }}@if(!empty($student->profile['full_name_kh'])) / {{ $student->profile['full_name_kh'] }}@endif</option>@endforeach</select></div>
            </div>
        </form>
    </section>
    <form method="POST" action="{{ route('gep.promotions.store') }}" data-promotion-form>
        @csrf<input type="hidden" name="source_term" value="{{ $filters['source_term']??'' }}">
        <section class="promotion-panel transfer-step-card transfer-destination-card" aria-labelledby="promotion-destination-title">
            <div class="promotion-heading transfer-step-header"><div class="transfer-step-intro"><span class="transfer-step-number" aria-hidden="true">02</span><div><span class="transfer-step-eyebrow">NEXT ENROLLMENT</span><h2 id="promotion-destination-title">Destination enrollment</h2><p>Choose the next term and study settings for your selected students.</p></div></div><span class="transfer-step-icon" aria-hidden="true"><i class="ti ti-trending-up"></i></span></div>
            <div class="promotion-grid">
                <div class="scholarship-field"><label for="destinationTerm">Destination year / term *</label><select id="destinationTerm" name="term_assignment_id" class="form-select" required><option value="">Choose destination</option>@foreach($targetTerms as $term)<option value="{{ $term->id }}" data-state="{{ $term->lifecycle_status }}" @selected(old('term_assignment_id',$filters['destination_term']??null)==$term->id)>{{ $term->academicYear->academic_year }} · {{ $term->term->term_name }} · {{ ucfirst($term->lifecycle_status) }}</option>@endforeach</select></div>
                @foreach([['campus_id','Campus',$targetCampuses,'campus_name_en'],['level_id','Level',$levels,'level_name'],['class_id','Class',$classes,'class_name'],['class_type_id','Class type',$types,'type_name'],['group_id','Group',$groups,'session_name']] as [$key,$label,$items,$name])
                    <div class="scholarship-field"><label for="target-{{ $key }}">{{ $label }} *</label><select id="target-{{ $key }}" class="form-select" name="{{ $key }}" required><option value="">Choose {{ strtolower($label) }}</option>@foreach($items as $item)<option value="{{ $item->id }}" @selected(old($key)==$item->id)>{{ $item->$name }}</option>@endforeach</select></div>
                @endforeach
                <div class="scholarship-field date-picker transfer-date-picker" data-premium-date-picker data-premium-date-format="DD-MMM-YYYY" data-premium-date-portal="true" data-premium-date-validation="inline">
                    <label for="promotionDate">Enrollment date *</label>
                    <input type="text" class="form-control" id="promotionDate" required autocomplete="off" data-premium-date-input aria-label="Enrollment date, for example 12-Nov-2026">
                    <input type="hidden" name="enrolled_on" data-premium-date-value value="{{ old('enrolled_on',now('Asia/Phnom_Penh')->toDateString()) }}">
                    <button type="button" class="date-picker-trigger transfer-calendar-toggle" data-premium-date-toggle aria-label="Open Enrollment Date calendar" aria-expanded="false" aria-controls="promotion-date-calendar"><i class="ti ti-calendar" aria-hidden="true"></i></button>
                    <div id="promotion-date-calendar" class="date-picker-popup d-none" role="dialog" aria-label="Choose Enrollment Date">
                        <div class="date-picker-header">
                            <button type="button" class="date-picker-nav" data-premium-date-prev aria-label="Previous month"><i class="ti ti-chevron-left" aria-hidden="true"></i></button>
                            <button type="button" class="date-picker-year-toggle" aria-label="Choose year"></button>
                            <button type="button" class="date-picker-nav" data-premium-date-next aria-label="Next month"><i class="ti ti-chevron-right" aria-hidden="true"></i></button>
                        </div>
                        <div class="date-picker-year-popup d-none"><div class="date-picker-years"></div></div>
                        <div class="date-picker-grid"><div class="date-picker-weekdays"><span>SU</span><span>MO</span><span>TU</span><span>WE</span><span>TH</span><span>FR</span><span>SA</span></div><div class="date-picker-days"></div></div>
                        <div class="transfer-calendar-footer"><button type="button" class="btn btn-sm btn-primary" data-premium-date-today>Today</button></div>
                    </div>
                </div>
                <div class="scholarship-field promotion-note"><label for="promotionNotes">Promotion notes</label><input class="form-control" id="promotionNotes" name="notes" maxlength="2000" value="{{ old('notes') }}"></div>
            </div>
            <div class="promotion-info"><i class="ti ti-info-circle"></i><span data-destination-note>Started term: new enrollment is Active and the source becomes Completed. Upcoming term: new enrollment is Pending and the source status stays as saved.</span></div>
        </section>
        <section class="promotion-panel promotion-students transfer-step-card transfer-review-card" aria-labelledby="promotion-review-title" @if(empty($filters['student_ids']) && empty(old('enrollments',[]))) hidden @endif>
            <div class="promotion-heading transfer-step-header"><div class="transfer-step-intro"><span class="transfer-step-number" aria-hidden="true">03</span><div><span class="transfer-step-eyebrow">STUDENT REVIEW</span><h2 id="promotion-review-title">Select students</h2><p>Select up to 50 students on this page, then review their next enrollment.</p></div></div><span class="promotion-chip"><i class="ti ti-user-check" aria-hidden="true"></i><strong data-selection-count>0</strong> selected</span></div>
            <div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th><input type="checkbox" class="form-check-input" data-select-all aria-label="Select all students on this page" @disabled(!$canPromote || $records->isEmpty())></th><th>Student</th><th>Campus</th><th>Current level / class</th><th>Group</th><th>Status</th></tr></thead><tbody>
            @include('gep._promotion-rows')
            </tbody></table></div>
            <div class="p-3" data-promotion-pagination>{{ $records->links() }}</div>
            <footer class="promotion-action"><div><strong><span data-selection-count>0</span> students ready for review</strong><small>Student IDs and family information stay linked.</small></div><button class="btn btn-primary" type="submit" data-review @if($canPromote) data-promotion-allowed @endif @disabled(!$canPromote)><i class="ti ti-checklist me-2"></i>Review promotion</button></footer>
            <p class="text-secondary small px-4">Promotion is limited to students in your permitted campus and keeps them in the same campus. The GEP Stu. Promotion → Promote permission is required.</p>
            @unless($canPromote)<p class="text-secondary small px-4">You have view access only. Ask your administrator to enable Promote for your campus.</p>@endunless
        </section>
    </form>
            </div>
        </div></div>
    </div>
</div>
