<section class="card wmi-years-card">
    <div class="card-header gap-3"><span class="wmi-content-icon"><i class="ti ti-calendar-time" aria-hidden="true"></i></span><div><div class="page-pretitle">Settings</div><h2 class="card-title mb-0">Assign Date/Time</h2></div></div>
    <div class="card-body">
        <p class="text-secondary">Set the contest date, candidates list date, issue exam result date, and exam time for each WMI year. Candidate reports use these saved settings automatically.</p>
        @if(session('wmi_date_time_saved'))<div class="alert alert-success" role="status" data-wmi-date-time-feedback="success" data-message="{{ session('wmi_date_time_saved') }}">{{ session('wmi_date_time_saved') }}</div>@endif
        @if(isset($errors) && $errors->any())<div class="alert alert-danger" role="alert" data-wmi-date-time-feedback="error" data-message="{{ implode(' ', $errors->all()) }}">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
        @if($scheduleYears->isEmpty())
            <div class="alert alert-info mb-0">Create a WMI year in Settings &gt; WMI Year first.</div>
        @else
            <form method="get" action="{{ route('wmi-management.section','settings') }}" class="mb-4" style="max-width:320px">
                <input type="hidden" name="tab" value="date-time">
                <div class="wmi-filter-field premium-form-field wmi-schedule-year-field">
                <label class="form-label" for="wmiScheduleYear">WMI Year</label>
                <select class="form-select" id="wmiScheduleYear" name="wmi_year_id" data-wmi-schedule-year>
                    @foreach($scheduleYears as $year)<option value="{{ $year->id }}" @selected($scheduleYear?->id===$year->id)>{{ $year->year }}</option>@endforeach
                </select>
                </div>
                <noscript><button class="btn btn-primary mt-2">Select Year</button></noscript>
            </form>
            <form method="post" action="{{ route('wmi-management.date-time.update',$scheduleYear) }}" data-wmi-date-time>
                @csrf @method('PUT')
                <fieldset @disabled(!\App\Support\WmiPermissions::current('settings.date-time.update'))>
                    <div class="row g-3">
                        <div class="col-md-6">@include('wmi._setting-date',['name'=>'contest_date','label'=>'Contest Date','value'=>old('contest_date',$scheduleYear->contest_date?->format('Y-m-d'))])</div>
                        <div class="col-md-6">@include('wmi._setting-date',['name'=>'candidates_list_date','label'=>'Candidates List Date','value'=>old('candidates_list_date',$scheduleYear->candidates_list_date?->format('Y-m-d'))])</div>
                        <div class="col-md-6">@include('wmi._setting-date',['name'=>'issue_exam_result_date','label'=>'Issue Exam Result Date','value'=>old('issue_exam_result_date',$scheduleYear->issue_exam_result_date?->format('Y-m-d')),'required'=>false])</div>
                        <div class="col-md-6">@include('wmi._setting-time',['id'=>'wmiExamStart','name'=>'exam_start','label'=>'Exam Start Time','value'=>old('exam_start',substr($scheduleYear->exam_start??'',0,5))])</div>
                        <div class="col-md-6">@include('wmi._setting-time',['id'=>'wmiExamEnd','name'=>'exam_end','label'=>'Exam End Time','value'=>old('exam_end',substr($scheduleYear->exam_end??'',0,5))])</div>
                        <div class="col-12"><div class="wmi-exam-duration" data-wmi-exam-duration role="status" aria-live="polite"></div></div>
                    </div>
                    @if(\App\Support\WmiPermissions::current('settings.date-time.update'))<button class="btn btn-primary mt-4" type="submit"><i class="ti ti-device-floppy me-2" aria-hidden="true"></i>Save Date/Time</button>@endif
                </fieldset>
            </form>
        @endif
    </div>
</section>
