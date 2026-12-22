<div class="modal modal-blur fade" id="wmiScoreImportModal" tabindex="-1" aria-labelledby="wmiScoreImportTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content wmi-year-modal">
        <div class="modal-header"><h2 class="modal-title" id="wmiScoreImportTitle">Import Scores &amp; Results</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <form action="{{ route('wmi-management.scoring.import') }}" method="post" enctype="multipart/form-data" data-score-import-form>
            @csrf
            <div class="modal-body">
                <p>Import the WMI Committee's results as CSV UTF-8. Existing results for matched candidates will be replaced; candidates outside the file remain unchanged.</p>
                <a class="btn btn-outline-primary mb-3" href="{{ route('wmi-management.scoring.template') }}"><i class="ti ti-download me-2" aria-hidden="true"></i>CSV template (2 sample rows)</a>
                <div class="wmi-modal-field mb-3"><label class="form-label" for="wmiScoreImportYear">WMI Year</label><select class="form-select" name="wmi_year_id" id="wmiScoreImportYear" required>@foreach($registrationYears as $year)<option value="{{ $year->id }}" @selected((int)request('wmi_year_id')===$year->id)>WMI {{ $year->year }}</option>@endforeach</select></div>
                <div class="mb-3"><label class="form-label" for="wmiScoreImportFile">Scores &amp; Results CSV</label><input type="file" class="form-control" id="wmiScoreImportFile" name="file" accept=".csv,text/csv" required></div>
                <div class="alert alert-info">Replace both sample rows with real registration references and matching English student names from Import / Export → Export Candidate Data. Score A and B: 0–100. Award: exact active Assign Award name, or blank for no award. Top Scorer: Yes/No. Joint Top Scorers must have equal totals. Total Score is calculated automatically.</div>
                <label class="form-check"><input class="form-check-input" type="checkbox" name="confirm" value="1" required><span class="form-check-label">Replace scores and results for candidates in this file.</span></label>
                <p class="small text-secondary mt-3 mb-0">All rows are validated before saving. Imported scores and awards can still be edited in the Scoring list. Marking Top Scorers requires Select Top Scorers permission.</p>
            </div>
            <div class="modal-footer"><button type="button" class="btn" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Import results</button></div>
        </form>
    </div></div>
</div>
