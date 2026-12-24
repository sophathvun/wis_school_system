<form class="support-document-upload mt-3" method="post" enctype="multipart/form-data" action="{{ route('student-discipline.cases.upload',$case) }}" data-case-document-upload>
    @csrf<input type="hidden" name="program" value="{{ $program }}">
    <h3>Upload Documents</h3>
    <div class="premium-document-dropzone" data-case-document-dropzone tabindex="0" role="group" aria-label="Browse, drop, or paste documents" aria-describedby="caseDocumentHint">
        <span class="document-upload-icon"><i class="ti ti-cloud-upload" aria-hidden="true"></i></span>
        <div class="fw-bold fs-3">Drop Files Here</div><div class="mt-1">or <span class="document-browse-link">Browse File</span></div>
        <div id="caseDocumentHint" class="document-upload-hint mt-3">Supports PDF, JPG, PNG, WebP &middot; Maximum 10 MB per file &middot; Up to 10 files</div>
        <div class="document-upload-hint mt-1">You can also copy and paste a file here</div>
        <div class="premium-document-file-list" data-case-document-list></div>
    </div>
    <input type="file" name="files[]" data-case-document-input accept=".pdf,.jpg,.jpeg,.png,.webp" multiple hidden>
    <div class="support-document-upload-footer"><span role="status" aria-live="polite" data-case-document-status>No files selected.</span><button class="btn btn-primary" type="submit" data-case-document-submit disabled><i class="ti ti-upload me-1" aria-hidden="true"></i>Upload Documents</button></div>
</form>
