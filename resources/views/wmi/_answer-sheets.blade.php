<div class="wmi-answer-workspace" data-wmi-answer-sheets>
@php($selectedKeyReady=$answerPaper&&$answerPaper->latestKey&&$answerPaper->latestKey->answers==$answerPaper->draft_answers&&$answerPaper->latestKey->points==$answerPaper->draft_points)
<section class="card mb-3">
    <div class="card-header"><h2 class="card-title mb-0"><i class="ti ti-filter me-2" aria-hidden="true"></i>Datas Filter</h2><button type="button" class="btn btn-icon btn-outline-light ms-auto" data-wmi-answer-filter-toggle aria-controls="wmiAnswerFilters" aria-expanded="true" aria-label="Collapse answer sheet filters"><i class="ti ti-chevron-up" aria-hidden="true"></i></button></div>
    <div class="card-body" id="wmiAnswerFilters"><form method="get" class="row g-3" data-answer-filters><input type="hidden" name="tab" value="answer-sheets">
        @if(request('grade'))<input type="hidden" name="grade" value="{{ request('grade') }}">@endif
        <div class="col-md-3 wmi-answer-field"><label class="form-label" for="wmi-answer-year">WMI Year</label><select id="wmi-answer-year" name="wmi_year_id" class="form-select" data-answer-filter="WMI Year">@foreach($answerYears as $year)<option value="{{ $year->id }}" @selected($answerYear?->id===$year->id)>WMI {{ $year->year }}</option>@endforeach</select></div>
        <div class="col-md-3 wmi-answer-field"><label class="form-label" for="wmi-answer-paper">Grade / Paper</label><select id="wmi-answer-paper" name="paper_id" class="form-select" data-answer-filter="Grade / Paper"><option value="">Select paper</option>@foreach($answerPapers as $paper)<option value="{{ $paper->id }}" @selected($answerPaper?->id===$paper->id)>Grade {{ $paper->grade }} · Set {{ $paper->set }}</option>@endforeach</select></div>
        <div class="col-md-3 wmi-answer-field"><label class="form-label" for="wmi-answer-center">Exam Center</label><select id="wmi-answer-center" name="wmi_exam_center_id" class="form-select" data-answer-filter="Exam Center"><option value="">All Exam Centers</option>@foreach($answerCenters as $center)<option value="{{ $center->id }}" @selected(request('wmi_exam_center_id')==$center->id)>{{ $center->name }}</option>@endforeach</select></div>
        <div class="col-md-3 wmi-answer-field"><label class="form-label" for="wmi-answer-room">Room</label><select id="wmi-answer-room" name="room_no" class="form-select" data-answer-filter="Room"><option value="">All Rooms</option>@foreach($answerRooms as $room)<option value="{{ $room }}" @selected(request('room_no')==$room)>Room {{ $room }}</option>@endforeach</select></div>
        <noscript><button class="btn btn-primary" type="submit">Filter</button></noscript>
    </form></div>
</section>
<section class="card mb-3">
    <div class="card-header d-flex flex-wrap gap-2"><h2 class="card-title mb-0"><i class="ti ti-file-check me-2" aria-hidden="true"></i>Answer Sheets</h2><div class="ms-auto d-flex flex-wrap gap-2">
        @if($answerYear&&\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.setup'))<button type="button" class="btn btn-sm btn-outline-light" data-bs-toggle="modal" data-bs-target="#wmiAnswerSetup"><i class="ti ti-settings me-1" aria-hidden="true"></i>Paper Setup</button>@endif
        @if($answerPaper&&$answerKeyEditable)<button type="button" class="btn btn-sm btn-outline-light" data-bs-toggle="modal" data-bs-target="#wmiAnswerKey"><i class="ti ti-key me-1" aria-hidden="true"></i>Answer Key</button>@endif
        @if($answerPaper&&\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.print'))<button type="button" class="btn btn-sm btn-outline-light" data-bs-toggle="modal" data-bs-target="#wmiAnswerPrint" @disabled(!$selectedKeyReady)><i class="ti ti-printer me-1" aria-hidden="true"></i>Print Sheets</button>@endif
    </div></div>
    <div class="card-body">
        @if($answerPaper)
            <div class="d-flex flex-wrap gap-3 align-items-center"><strong>Grade {{ $answerPaper->grade }} · Set {{ $answerPaper->set }}</strong><span>{{ $answerPaper->question_count }} questions</span><span>Choices: {{ implode(' / ',$answerPaper->choices) }}</span><span>Total points: {{ array_sum($answerPaper->draft_points??[]) }}</span><span class="badge bg-{{ $selectedKeyReady?'green':'yellow' }}-lt">{{ $selectedKeyReady?'Approved key - Revision '.$answerPaper->latestKey->revision:($answerPaper->latestKey?'Key changes pending approval':'Answer key not approved') }}</span></div>
            <p class="text-secondary mt-3 mb-0">Assign rooms and seats and approve the current key before printing A4 at 100% / Actual size. Set A updates Score A; Set B updates Score B. Every scan requires staff verification.</p>
        @else
            <p class="text-secondary mb-0">{{ $answerPapers->isEmpty()?'No papers yet. Use Paper Setup to create Set A and Set B for each contest grade.':'Select a paper to manage its answer key, print sheets, or upload scans. Each grade has Set A and Set B.' }}</p>
        @endif
    </div>
</section>
<section class="card mb-3" id="wmiAnswerPaperList" data-wmi-answer-list>
    <div class="card-header d-flex flex-wrap gap-2"><h2 class="card-title mb-0"><i class="ti ti-list-details me-2" aria-hidden="true"></i>Answer Sheet List</h2><button type="button" class="btn btn-sm btn-outline-light ms-auto" data-wmi-answer-fullscreen aria-pressed="false" aria-controls="wmiAnswerPaperList"><i class="ti ti-maximize me-1" aria-hidden="true"></i><span>Full Screen</span></button></div>
    <div class="table-responsive"><table class="table table-vcenter" data-answer-paper-list><thead><tr><th>No.</th><th>Grade</th><th>Paper</th><th>Questions / Choices</th><th>Key Status</th><th>Student Links</th><th>Actions</th></tr></thead><tbody>
        @forelse($answerPapers as $paper)
            @php($keyReady=$paper->latestKey&&$paper->latestKey->answers==$paper->draft_answers&&$paper->latestKey->points==$paper->draft_points)
            @php($paperUrl=route('wmi-management.section',['section'=>'preliminary-round','tab'=>'answer-sheets','wmi_year_id'=>$answerYear->id,'paper_id'=>$paper->id]))
            <tr class="{{ $answerPaper?->id===$paper->id?'bg-azure-lt':'' }}"><td>{{ $loop->iteration }}</td><td><strong>Grade {{ $paper->grade }}</strong></td><td>Set {{ $paper->set }}</td><td>{{ $paper->question_count }} questions<div class="small text-secondary">{{ implode(', ',$paper->choices) }} · {{ array_sum($paper->draft_points??[]) }} points</div></td><td><span class="badge bg-{{ $keyReady?'green':'yellow' }}-lt">{{ $keyReady?'Approved · Rev. '.$paper->latestKey->revision:($paper->latestKey?'Pending revision':($paper->draft_answers?'Draft key':'No answer key')) }}</span></td><td><span class="badge bg-{{ $paper->sheets_count?'blue':'secondary' }}-lt">{{ $paper->sheets_count?'Linked':'Not linked' }}</span><div class="small mt-1">{{ $paper->sheets_count }} sheet(s)</div></td><td><div class="d-flex flex-wrap gap-2 wmi-answer-actions">
                <button type="button" class="btn btn-sm btn-outline-primary" data-wmi-answer-preview="{{ route('wmi-management.answer-sheets.preview',$paper) }}"><i class="ti ti-eye me-1" aria-hidden="true"></i>View</button>
                @if($answerKeyEditable)<a class="btn btn-sm btn-outline-primary" href="{{ $paperUrl.'&panel=key' }}"><i class="ti ti-key me-1" aria-hidden="true"></i>Answer Key</a>@endif
                @if(\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.print'))
                <form method="post" action="{{ route('wmi-management.answer-sheets.link',$paper) }}" data-answer-api-form data-answer-confirm-title="Link Students" data-answer-confirm="Link all candidates in this paper's grade? All candidates must have rooms and seats.">@csrf<input type="hidden" name="version" value="{{ $paper->version }}"><button type="submit" class="btn btn-sm btn-outline-primary" @disabled(!$keyReady)><i class="ti ti-user-plus me-1" aria-hidden="true"></i>Link Students</button></form>
                @if(\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.setup'))<form method="post" action="{{ route('wmi-management.answer-sheets.unlink',$paper) }}" data-answer-api-form data-answer-confirm-title="Unlink Students" data-answer-confirm="Remove student links? Old printed sheets will become invalid. Scans and recorded scores prevent unlinking.">@csrf<input type="hidden" name="version" value="{{ $paper->version }}"><button type="submit" class="btn btn-sm btn-outline-warning" @disabled(!$paper->sheets_count||$paper->scans_exists||$paper->recorded_scores||$paper->recorded_scores)><i class="ti ti-user-minus me-1" aria-hidden="true"></i>Unlink Students</button></form>@endif
                @endif
                @if(\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.setup'))
                <a class="btn btn-sm btn-outline-primary {{ ($paper->sheets_count||$paper->recorded_scores)?'disabled':'' }}" href="{{ $paperUrl.'&panel=setup' }}" @if($paper->sheets_count||$paper->recorded_scores) aria-disabled="true" tabindex="-1" @endif><i class="ti ti-edit me-1" aria-hidden="true"></i>Edit</a>
                <form method="post" action="{{ route('wmi-management.answer-sheets.remove',$paper) }}" data-answer-api-form data-answer-confirm-title="Delete Paper" data-answer-confirm="Delete this unlinked paper and its unused keys? This cannot be undone.">@csrf<input type="hidden" name="version" value="{{ $paper->version }}"><button type="submit" class="btn btn-sm btn-outline-danger" @disabled($paper->sheets_count||$paper->scans_exists||$paper->recorded_scores)><i class="ti ti-trash me-1" aria-hidden="true"></i>Delete</button></form>
                @endif
            </div></td></tr>
        @empty
            <tr><td colspan="7" class="text-center text-secondary py-4">No answer-sheet papers for this WMI year.</td></tr>
        @endforelse
    </tbody></table></div>
    <div class="card-footer small text-secondary">Link Students links the grade without printing. Before any scan or recorded score, Unlink Students removes links so setup can be edited. Link again and print new sheets afterward. Linked setups stay protected.</div>
</section>
@if($answerPaper&&\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.scan'))
<section class="card mb-3" data-answer-upload-panel><div class="card-header"><h2 class="card-title mb-0"><i class="ti ti-camera me-2" aria-hidden="true"></i>Scan &amp; Upload</h2></div><div class="card-body">
        <p class="text-secondary mt-3">Choose a JPG, PNG or WebP photo (up to 10 MB / 24 MP). The four corner squares are aligned automatically. If needed, click the centers of the four squares in order: top-left, top-right, bottom-right, bottom-left. This uploads one sheet at a time.</p>
        <label class="form-label" for="wmi-answer-image">Answer Sheet Photo</label><input class="form-control" id="wmi-answer-image" type="file" accept="image/jpeg,image/png,image/webp" data-answer-photo>
        <p class="mt-2" role="status" data-answer-align-status></p><canvas class="wmi-answer-align-canvas" data-answer-align hidden></canvas>
        <div class="d-flex gap-2 mt-2"><button type="button" class="btn btn-outline-primary" data-answer-reset-corners disabled>Select Corners Again</button><button type="button" class="btn btn-primary" data-answer-upload="{{ route('wmi-management.answer-sheets.upload',$answerPaper) }}" disabled>Upload for Review</button></div>
    </div></section>
@endif
<section class="card mb-3"><div class="card-header"><h2 class="card-title mb-0">Scan History</h2></div><div class="table-responsive"><table class="table table-vcenter"><thead><tr><th>No.</th><th>Student</th><th>Paper / Key</th><th>Status</th><th>Flagged</th><th>Actions</th></tr></thead><tbody>
    @forelse($answerScans as $scan)
    <tr><td>{{ $answerScans->firstItem()+$loop->index }}</td><td>{{ $scan->sheet->registration->student_name }}<div class="small text-secondary">Room {{ $scan->sheet->registration->room_no }} / Seat {{ $scan->sheet->registration->seat_no }}</div></td><td>Grade {{ $scan->sheet->paper->grade }} · Set {{ $scan->sheet->paper->set }}<div class="small text-secondary">Key revision {{ $scan->key->revision }}</div></td><td><span class="badge bg-{{ $scan->status==='accepted'?'green':'yellow' }}-lt">{{ ucfirst($scan->status) }}</span>@if($scan->score!==null)<div class="small mt-1">Score: {{ $scan->score }}</div>@endif</td><td>{{ count($scan->flags??[]) }}</td><td>@if(\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.verify'))<button type="button" class="btn btn-sm btn-outline-primary" data-answer-review="{{ route('wmi-management.answer-sheets.detail',$scan) }}">{{ $scan->status==='accepted'?'View':'Review' }}</button>@endif</td></tr>
    @empty
    <tr><td colspan="6" class="text-center text-secondary py-4">No scans for these filters.</td></tr>
    @endforelse
</tbody></table></div><div class="card-footer">{{ $answerScans->links() }}</div></section>
</div>
@if($answerYear&&\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.setup'))
<div class="modal fade" id="wmiAnswerSetup" tabindex="-1" aria-labelledby="wmiAnswerSetupTitle" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
    <form method="post" class="modal-content" action="{{ route('wmi-management.answer-sheets.paper') }}" data-answer-api-form data-answer-setup>
        <div class="modal-header"><h3 class="modal-title" id="wmiAnswerSetupTitle">Paper Setup</h3><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body"><p class="text-secondary mb-3">WMI {{ $answerYear->year }} &middot; Configure a paper or copy its setup to another grade or set.</p><div class="row g-3">
        @csrf<input type="hidden" name="wmi_year_id" value="{{ $answerYear->id }}"><input type="hidden" name="version" value="{{ $answerPaper?->version??0 }}">
        <div class="col-sm-6"><label class="form-label" for="wmiSetupGrade">Contest Grade</label><select id="wmiSetupGrade" class="form-select" name="grade" data-answer-setup-picker="Contest Grade" data-picker-popover data-original="{{ $answerPaper?->grade }}">@foreach(\App\Http\Controllers\WmiRegistrationController::GRADES as $grade)<option value="{{ $grade }}" @selected(($answerPaper?->grade??request('grade','1'))===$grade)>Grade {{ $grade }}</option>@endforeach</select></div>
        <div class="col-sm-6"><label class="form-label" for="wmiSetupSet">Set</label><select id="wmiSetupSet" class="form-select" name="set" data-answer-setup-picker="Set" data-picker-popover data-original="{{ $answerPaper?->set }}"><option value="A" @selected($answerPaper?->set==='A')>Set A → Score A</option><option value="B" @selected($answerPaper?->set==='B')>Set B → Score B</option></select></div>
        <div class="col-sm-6"><label class="form-label">Questions</label><input name="question_count" class="form-control" type="number" min="1" max="100" value="{{ $answerPaper?->question_count??20 }}" required></div>
        <div class="col-sm-6"><label class="form-label">Default Points / Question</label><input name="points" class="form-control" type="number" min="0.01" max="100" step=".01" value="{{ $answerPaper?->draft_points[0]??5 }}" required></div>
        <div class="col-sm-6"><label class="form-label" for="wmiSetupChoices">Choice Labels</label><select id="wmiSetupChoices" class="form-select" name="choice_style" data-answer-setup-picker="Choice Labels" data-picker-popover><option value="letters">Letters (A, B, C…)</option><option value="numbers" @selected(($answerPaper?->choices[0]??'A')==='1')>Numbers (1, 2, 3…)</option></select></div>
        <div class="col-sm-6"><label class="form-label">Choice Count</label><input name="choice_count" class="form-control" type="number" min="2" max="6" value="{{ count($answerPaper?->choices??['A','B','C','D','E']) }}" required></div>
        <div class="col-12 form-hint">Maximum 100 points per set. To copy a setup, choose another grade or set and save; its answer key must be entered and approved separately. Existing issued setups are protected.</div>
        </div></div>
        <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy me-1" aria-hidden="true"></i>Save Paper Setup</button></div>
    </form>
</div></div>
@endif

<div class="modal fade" id="wmiAnswerReview" tabindex="-1" aria-labelledby="wmiAnswerReviewTitle" aria-hidden="true"><div class="modal-dialog modal-xl modal-dialog-scrollable"><form class="modal-content" data-answer-review-form>
    <div class="modal-header"><h3 class="modal-title" id="wmiAnswerReviewTitle">Review WMI Answer Sheet</h3><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
    <div class="modal-body"><p class="fw-bold" data-answer-review-name></p><p class="text-warning" data-answer-review-status></p>
        <div class="row g-3"><div class="col-lg-6"><a data-answer-original target="_blank" rel="noopener">Open Full Image</a><img class="img-fluid mt-2" data-answer-review-image alt="Scanned answer sheet"></div><div class="col-lg-6"><fieldset data-answer-review-fields>
            <div class="wmi-answer-response-grid" data-answer-response-grid></div>
            <label class="form-label mt-3" for="wmi-review-attendance">Attendance</label><select class="form-select" name="attendance" id="wmi-review-attendance"><option value="present">Present</option><option value="absent">Absent (A / A, total 0)</option></select>
            <label class="form-label mt-3" for="wmi-review-reason">Reason for corrections / replacement / attendance change</label><textarea class="form-control" name="reason" id="wmi-review-reason" maxlength="2000" rows="3"></textarea>
            @if(\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.replace'))<label class="form-check mt-3"><input type="checkbox" class="form-check-input" name="replace" value="1"><span class="form-check-label">Replace an existing score or change attendance</span></label>@endif
            <label class="form-check mt-3"><input type="checkbox" class="form-check-input" name="reviewed" value="1" required><span class="form-check-label">I checked the image, all responses, and attendance.</span></label>
        </fieldset></div></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-outline-primary" data-answer-recheck>Recheck Current Key / Scores</button>
        @if(\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.verify')&&\App\Support\WmiPermissions::current('preliminary-round.scoring.update'))<button type="submit" class="btn btn-primary" data-answer-accept>Accept &amp; Save Score</button>@endif
        <button class="btn" type="button" data-bs-dismiss="modal">Close</button>
    </div>
</form></div></div>
@if($answerPaper&&$answerKeyEditable)
<div class="modal fade" id="wmiAnswerKey" tabindex="-1" aria-labelledby="wmiAnswerKeyTitle" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h3 class="modal-title" id="wmiAnswerKeyTitle">Answer Key · Grade {{ $answerPaper->grade }} · Set {{ $answerPaper->set }}</h3><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body">
        <form id="wmiAnswerKeyDraftForm" method="post" action="{{ route('wmi-management.answer-sheets.key',$answerPaper) }}" data-answer-api-form data-key-saved-complete="{{ count($answerPaper->draft_answers??[])===$answerPaper->question_count&&count($answerPaper->draft_points??[])===$answerPaper->question_count?'1':'0' }}" data-key-approved="{{ $selectedKeyReady?'1':'0' }}">
            @csrf<input type="hidden" name="version" value="{{ $answerPaper->version }}">
            <p class="text-secondary mt-3">Save a draft, then approve it. Approved revisions remain linked to their scans. A new revision requires pending scans to be rechecked.</p>
            <fieldset @disabled(!\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.key'))>
            <div class="d-flex flex-wrap align-items-end gap-2 mb-3"><div><label class="form-label" for="wmiKeyFillPoints">Fill Question Scores</label><input class="form-control" id="wmiKeyFillPoints" type="number" min=".01" max="100" step=".01" value="{{ $answerPaper->draft_points[0]??1 }}" data-wmi-key-fill-points></div><button type="button" class="btn btn-outline-primary" data-wmi-key-fill>Apply to All Questions</button></div>
            <p class="small fw-semibold" data-wmi-key-total role="status" aria-live="polite"></p>
            <div class="table-responsive"><table class="table table-vcenter"><thead><tr><th>Question</th><th>Correct Answer</th><th>Score</th></tr></thead><tbody>
                @for($i=0;$i<$answerPaper->question_count;$i++)
                <tr><td>Q{{ $i+1 }}</td><td><select class="form-select" name="answers[]" aria-label="Correct answer for question {{ $i+1 }}" required><option value="">Select Answer</option>@foreach($answerPaper->choices as $choice)<option value="{{ $choice }}" @selected(($answerPaper->draft_answers[$i]??null)===$choice)>{{ $choice }}</option>@endforeach</select></td><td><input class="form-control" type="number" name="points[]" aria-label="Score for question {{ $i+1 }}" min=".01" max="100" step=".01" value="{{ $answerPaper->draft_points[$i]??1 }}" required></td></tr>
                @endfor
            </tbody></table></div>
            </fieldset>
        </form>
        @if(\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.approve'))
        <form id="wmiAnswerKeyApproveForm" method="post" action="{{ route('wmi-management.answer-sheets.approve',$answerPaper) }}" data-answer-api-form data-answer-confirm="Approve this answer key and question points?">@csrf<input name="version" type="hidden" value="{{ $answerPaper->version }}"></form>
        @endif
    </div><div class="modal-footer"><p class="w-100 small mb-1" data-wmi-key-save-state role="status" aria-live="polite">Save Draft Key before approving the answers and scores.</p><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
        @if(\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.key'))<button class="btn btn-outline-primary" type="submit" form="wmiAnswerKeyDraftForm">Save Draft Key</button>@endif
        @if(\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.approve'))<button class="btn btn-primary" type="submit" form="wmiAnswerKeyApproveForm" @disabled(count($answerPaper->draft_answers??[])!==$answerPaper->question_count||$selectedKeyReady)>Approve Saved Key</button>@endif
    </div></div></div></div>
@endif
@if($answerPaper&&\App\Support\WmiPermissions::current('preliminary-round.answer-sheets.print'))
<div class="modal fade" id="wmiAnswerPrint" tabindex="-1" aria-labelledby="wmiAnswerPrintTitle" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h3 class="modal-title" id="wmiAnswerPrintTitle">Print Answer Sheets</h3><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body">    <form action="{{ route('wmi-management.answer-sheets.issue',$answerPaper) }}" data-answer-api-form data-answer-print>
        @csrf<input type="hidden" name="version" value="{{ $answerPaper->version }}">
        <input type="hidden" name="wmi_exam_center_id" value="{{ request('wmi_exam_center_id') }}"><input type="hidden" name="room_no" value="{{ request('room_no') }}">
        <div class="row g-3 mb-3">
            <div class="col-sm-6"><label class="form-label" for="wmiPrintSets">Answer Sheets</label><select class="form-select" id="wmiPrintSets" name="sets"><option value="both">Set A + Set B (double-sided)</option><option value="selected">Set {{ $answerPaper->set }} only</option><option value="multiple">Select multiple grades / papers</option></select></div>
            <div class="col-sm-6"><label class="form-label" for="wmiPrintScope">Print Scope</label><select class="form-select" id="wmiPrintScope" name="scope"><option value="all">All students matching filters</option><option value="selected">Selected students on this page</option></select></div>
        </div>
        <div class="border rounded-3 p-3 mb-3" data-wmi-multiple-papers hidden data-summary-url="{{ route('wmi-management.answer-sheets.print-summary',$answerPaper) }}">
            <label class="form-label" for="wmiPrintPaperSearch">Select Grade / Set</label><input class="form-control mb-2" type="search" id="wmiPrintPaperSearch" placeholder="Search grade or set" autocomplete="off" data-wmi-print-paper-search>
            <div class="d-flex flex-wrap gap-2 mb-2"><button type="button" class="btn btn-sm btn-outline-primary" data-wmi-print-paper-all>Select All Papers</button><button type="button" class="btn btn-sm btn-outline-secondary" data-wmi-print-paper-clear>Clear</button></div>
            <div class="wmi-print-paper-options">
                @foreach($answerPrintPapers as $printPaper)
                @php($printReady=$printPaper->latestKey&&$printPaper->latestKey->answers==$printPaper->draft_answers&&$printPaper->latestKey->points==$printPaper->draft_points)
                <label class="form-check border rounded-3 p-2 ps-5 mb-0" data-wmi-print-paper-option><input type="checkbox" class="form-check-input" name="paper_ids[]" value="{{ $printPaper->id }}" data-grade="{{ $printPaper->grade }}" data-set="{{ $printPaper->set }}" @checked($printPaper->grade===$answerPaper->grade)><span class="form-check-label">Grade {{ $printPaper->grade }} · Set {{ $printPaper->set }}<small class="d-block {{ $printReady?'text-success':'text-warning' }}">{{ $printReady?'Approved':'Approval required' }}</small></span></label>
                <input type="hidden" name="paper_versions[{{ $printPaper->id }}]" value="{{ $printPaper->version }}">
                @endforeach
            </div>
            <p class="small text-secondary mt-2 mb-0">Mixed-grade room: select both sets for every grade, for example Grade 1 Set A/B and Grade 2 Set A/B. Each student receives only their own grade's papers, in seat order. To print one side only, select the same single set for every grade.</p>
            <p class="small mt-2 mb-0" role="status" aria-live="polite" data-wmi-print-paper-status></p>
        </div>
        <p class="small text-secondary">Uses the selected exam center and room filters. For double-sided printing, pages are paired by student using their contest grade: Set A (front), then Set B (back). Choose double-sided printing and <strong>Flip on long edge</strong> in the printer dialog. Every selected answer key must be approved.</p>
        <div class="border rounded-3 mb-3" data-wmi-print-matching>
          <div data-wmi-print-original-summary>
            <div class="d-flex flex-wrap justify-content-between gap-2 p-3 bg-blue-lt rounded-top"><strong>Matching Students</strong><span>Number of Candidates: <strong>{{ number_format($answerCandidates->total()) }}</strong></span></div>
            <div class="table-responsive"><table class="table table-sm mb-0"><thead><tr><th>Exam Center</th><th>Room</th><th>Grade</th><th class="text-end">Number of Candidates</th></tr></thead><tbody>
                @forelse($answerPrintRooms as $room)
                <tr><td>{{ $answerCenters->firstWhere('id',$room->wmi_exam_center_id)?->name??'Unknown center' }}</td><td>{{ $room->room_no?'Room '.$room->room_no:'Unassigned' }}</td><td>Grade {{ $room->grade_contest }}</td><td class="text-end fw-semibold">{{ number_format($room->candidate_count) }}</td></tr>
                @empty
                <tr><td colspan="4" class="text-center text-secondary">No candidates match the selected filters.</td></tr>
                @endforelse
            </tbody><tfoot><tr class="bg-blue-lt fw-bold"><td colspan="3">Total Candidates</td><td class="text-end">{{ number_format($answerCandidates->total()) }}</td></tr></tfoot></table></div>
          </div>
          <div data-wmi-print-multiple-summary hidden></div>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center mb-2"><h3 class="mb-0">Matching Candidates</h3><button class="btn btn-primary ms-auto" type="submit"><i class="ti ti-printer me-1" aria-hidden="true"></i>Open A4 Print Preview</button></div>
        <div class="table-responsive" data-wmi-print-students hidden><table class="table"><thead><tr><th><input type="checkbox" class="form-check-input" data-answer-select-all aria-label="Select candidates on this page"></th><th>Student</th><th>Center</th><th>Room</th><th>Seat</th></tr></thead><tbody>
        @forelse($answerCandidates as $candidate)<tr><td><input class="form-check-input" type="checkbox" name="candidate_ids[]" value="{{ $candidate->id }}" aria-label="Select {{ $candidate->student_name }}" @disabled(!$candidate->room_no||!$candidate->seat_no)></td><td>{{ $candidate->student_name }}<div class="text-secondary">{{ $candidate->student_code }}</div></td><td>{{ $candidate->center->name }}</td><td>{{ $candidate->room_no??'Unassigned' }}</td><td>{{ $candidate->seat_no??'Unassigned' }}</td></tr>@empty<tr><td colspan="5" class="text-secondary">No candidates match this paper and filters.</td></tr>@endforelse
        </tbody></table></div>
    </form>
    @include('wmi._center-pagination',['records'=>$answerCandidates,'defaultPageSize'=>'25','pageSizes'=>['all','25','50','75','100']])
</div></div></div></div>
@endif
<div class="modal fade" id="wmiAnswerPreview" tabindex="-1" aria-labelledby="wmiAnswerPreviewTitle" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h3 class="modal-title" id="wmiAnswerPreviewTitle">Answer Sheet Preview</h3><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body"><p data-wmi-answer-preview-title></p><div data-wmi-answer-preview-image></div><p class="small text-secondary mt-2">Layout preview only. Use Print Sheets to issue personalized sheets with valid student identification.</p></div></div></div></div>
