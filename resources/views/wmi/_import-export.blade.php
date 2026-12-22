<section class="card" data-wmi-registration-tools data-import-url="{{ route('wmi-management.registrations.import-ids',[],false) }}" data-student-import-url="{{ route('wmi-management.students.import',[],false) }}">
    <div class="card-header gap-3"><span class="wmi-content-icon"><i class="ti ti-file-import" aria-hidden="true"></i></span><div><div class="page-pretitle">WMI Management</div><h2 class="card-title mb-0">Import/Export Data</h2></div></div>
    <div class="card-body">
        @if(\App\Support\WmiPermissions::current('preliminary-round.scoring.update'))
        <h3>Import Scores &amp; Results</h3>
        <p class="text-secondary">Upload the WMI Committee's Score A, Score B, Award and Top Scorer results. Download the CSV template with two sample rows in the import form. Imported results remain editable in Scoring.</p>
        <button type="button" class="btn btn-primary mb-3" data-bs-toggle="modal" data-bs-target="#wmiScoreImportModal" @disabled($registrationYears->isEmpty())><i class="ti ti-file-import me-2" aria-hidden="true"></i>Import Scores &amp; Results</button>
        <hr>
        @endif
        <h3>Import/Export Students</h3>
        <p class="text-secondary">Import historical WMI registrations from the old system. Download the CSV template with two sample records, replace the samples with your data, and import one WMI year at a time.</p>
        <form method="GET" action="{{ route('wmi-management.students.export') }}" class="wmi-registration-filters mb-3" data-tools-export>
            <div><label class="visually-hidden" for="wmiStudentExportYear">WMI Year</label><select class="form-select" id="wmiStudentExportYear" name="wmi_year_id" data-tool-picker="WMI Year"><option value="">All WMI Years</option>@foreach($registrationYears as $year)<option value="{{ $year->id }}">WMI {{ $year->year }}</option>@endforeach</select></div>
            <div><label class="visually-hidden" for="wmiStudentExportCenter">Exam Center</label><select class="form-select" id="wmiStudentExportCenter" name="wmi_exam_center_id" data-tool-picker="Exam Center"><option value="">All Exam Centers</option>@foreach($registrationCenters as $center)<option value="{{ $center->id }}" data-year="{{ $center->wmi_year_id }}">{{ $center->name }}</option>@endforeach</select></div>
            <button class="btn btn-primary" type="submit" @disabled(!\App\Support\WmiPermissions::current('import-export.export-students'))><i class="ti ti-download me-2" aria-hidden="true"></i>Export Students CSV</button>
            @if(\App\Support\WmiPermissions::current('import-export.import-students'))<button class="btn btn-outline-primary" type="submit" formaction="{{ route('wmi-management.students.template') }}">CSV Template (2 Samples)</button>@endif
        </form>
        <button type="button" class="btn btn-primary mb-3" data-bs-toggle="modal" data-bs-target="#wmiStudentImportModal" @disabled($registrationYears->isEmpty()||!\App\Support\WmiPermissions::current('import-export.import-students'))><i class="ti ti-upload me-2" aria-hidden="true"></i>Import Student History</button>
        <p class="form-hint">Set up WMI years, exam centers, schools and campuses first. Keep IDs and phone numbers as text. Imports preserve historical student details without creating or changing Student Enrollment. Matching references are skipped only when their data is unchanged; conflicts stop the entire import.</p>
        <hr>
        <h3>Export Candidates</h3><p class="text-secondary">Download an Excel-compatible CSV for the WMI Committee. Fill in WMI IDs and keep each registration reference unchanged.</p>
        <form method="GET" action="{{ route('wmi-management.registrations.export') }}" class="wmi-registration-filters mb-4" data-tools-export>
            <div><label class="visually-hidden" for="wmiExportYear">WMI Year</label><select class="form-select" id="wmiExportYear" name="wmi_year_id" data-tool-picker="WMI Year"><option value="">All WMI Years</option>@foreach($registrationYears as $year)<option value="{{ $year->id }}">WMI {{ $year->year }}</option>@endforeach</select></div>
            <div><label class="visually-hidden" for="wmiExportCenter">Exam Center</label><select class="form-select" id="wmiExportCenter" name="wmi_exam_center_id" data-tool-picker="Exam Center"><option value="">All Exam Centers</option>@foreach($registrationCenters as $center)<option value="{{ $center->id }}" data-year="{{ $center->wmi_year_id }}">{{ $center->name }} · WMI {{ $registrationYears->firstWhere('id',$center->wmi_year_id)?->year }}</option>@endforeach</select></div>
            <button class="btn btn-primary" type="submit" @disabled(!\App\Support\WmiPermissions::current('import-export.export-candidates'))><i class="ti ti-download me-2" aria-hidden="true"></i>Export Candidates</button>
        </form>
        <hr><h3>Import Committee WMI IDs</h3><p class="text-secondary">Upload the completed CSV or XLSX file to update committee IDs. The import validates every row before saving and protects existing IDs.</p>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#wmiIdImportModal" @disabled($registrationYears->isEmpty()||!\App\Support\WmiPermissions::current('import-export.import-ids'))><i class="ti ti-upload me-2" aria-hidden="true"></i>Import WMI IDs</button>
    </div>
</section>
