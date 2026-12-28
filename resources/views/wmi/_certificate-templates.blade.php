<section class="card wmi-years-card" data-wmi-certificate-settings>
    <div class="card-header gap-3"><span class="wmi-content-icon"><i class="ti ti-certificate" aria-hidden="true"></i></span><h2 class="card-title mb-0">Certificate Templates</h2></div>
    <div class="card-body">
        <p class="text-secondary">Upload five certificate templates for each WMI year. Present candidates use the template matching their award. Templates from other years stay separate.</p>
        @if($certificateYears->isEmpty())
        <div class="alert alert-info">Create a WMI Year first.</div>
        @else
        <form method="get" class="mb-4" style="max-width:320px"><input type="hidden" name="tab" value="certificate-templates"><div class="wmi-filter-field premium-form-field wmi-schedule-year-field"><label class="form-label" for="wmiCertificateYear">WMI Year</label><select id="wmiCertificateYear" name="wmi_year_id" class="form-select" data-certificate-year>@foreach($certificateYears as $year)<option value="{{ $year->id }}" @selected($certificateYear->id===$year->id)>WMI {{ $year->year }}</option>@endforeach</select></div></form>
        <div class="alert alert-info">Use a blank single-page PDF, JPG, PNG, or WebP (up to 15 MB). The supplied 2025/2026 templates use Student, Category, and School fields. Adjust positions below in millimeters, then save and open Sample Preview to check alignment.</div>
        <div class="row g-4">
        @foreach(\App\Models\WmiCertificateTemplate::TYPES as $type=>$label)
            @php($template=$certificateTemplates->get($type))
            @php($layout=$template?->layout?:\App\Support\WmiCertificates::defaults())
            <div class="col-xl-6"><article class="card h-100"><div class="card-body">
                <div class="d-flex align-items-center justify-content-between mb-3"><h3 class="mb-0">{{ $label }} Certificate</h3><span class="badge bg-{{ $template?'green':'yellow' }}-lt">{{ $template?'Uploaded':'Template needed' }}</span></div>
                @if($template)
                <p class="text-secondary text-break mb-2">{{ $template->original_name }} · {{ number_format($template->width_mm, 1) }} × {{ number_format($template->height_mm, 1) }} mm</p>
                <div class="d-flex flex-wrap gap-2 mb-3"><a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" href="{{ route('wmi-management.certificate-templates.preview',[$certificateYear,$type]) }}" data-template-open>View Template</a><a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" href="{{ route('wmi-management.certificate-templates.preview',['year'=>$certificateYear,'type'=>$type,'sample'=>1]) }}">Sample Preview</a></div>
                @endif
                <form action="{{ route('wmi-management.certificate-templates.save',[$certificateYear,$type]) }}" method="post" enctype="multipart/form-data" data-certificate-template-form>
                    @csrf<input type="hidden" name="version" value="{{ $template?->version??0 }}">
                    <fieldset>
                        <div class="skipping-documents-upload wmi-template-upload mb-3" data-template-upload data-template-saved-url="{{ $template?route('wmi-management.certificate-templates.preview',[$certificateYear,$type]):'' }}" data-template-saved-mime="{{ $template?->mime }}" data-template-name="{{ $label }} Certificate" data-template-filename="WMI-{{ $certificateYear->year }}-{{ $type }}-Template">
                            <label class="wmi-template-upload-label" id="certificate-{{ $type }}Label" for="certificate-{{ $type }}">{{ $template?'Replace template (optional)':'Upload template' }}</label>
                            <input id="certificate-{{ $type }}" class="visually-hidden" type="file" name="template" accept=".pdf,.png,.jpg,.jpeg,.webp" tabindex="-1" data-template-file aria-describedby="certificate-{{ $type }}Hint certificate-{{ $type }}Status" @required(!$template) @disabled(!\App\Support\WmiPermissions::current('settings.certificate-templates.update'))>
                            <div class="premium-document-dropzone {{ !\App\Support\WmiPermissions::current('settings.certificate-templates.update')?'is-readonly':'' }}" data-template-dropzone role="group" tabindex="{{ \App\Support\WmiPermissions::current('settings.certificate-templates.update')?'0':'-1' }}" aria-label="{{ $label }} certificate template upload and preview" aria-describedby="certificate-{{ $type }}Hint">
                                <button type="button" class="wmi-template-preview" data-template-preview aria-label="View {{ $label }} certificate template" hidden><img alt="{{ $label }} certificate template preview" data-template-preview-image hidden><span data-template-preview-status>Loading template preview…</span><span class="wmi-template-preview-caption"><i class="ti ti-zoom-in me-1" aria-hidden="true"></i>Click to view and zoom</span></button>
                                <span class="document-upload-icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17H5a4 4 0 0 1-.8-7.9A7 7 0 0 1 18 7a5 5 0 0 1 1 9.9h-2M12 21V11m-4 4 4-4"/></svg></span>
                                <div class="fw-bold fs-3">Drop File Here</div><div class="mt-1">or <span class="document-browse-link">Browse File</span></div>
                                <div class="document-upload-hint mt-3" id="certificate-{{ $type }}Hint">Single-page PDF, JPG, PNG or WebP · Maximum 15 MB · One template</div>
                                <div class="document-upload-hint mt-1">You can also copy and paste a file here</div>
                            </div>
                            <div class="premium-document-file-list" data-template-file-list></div>
                            <div class="document-upload-hint mt-2" id="certificate-{{ $type }}Status" data-template-status role="status">{{ $template?'No replacement selected. Your saved template will be kept.':'No file selected.' }}</div>
                        </div>
                        <details class="mb-3"><summary class="fw-semibold">Student field positions</summary><div class="table-responsive mt-2"><table class="table table-sm"><thead><tr><th>Field</th><th>X (mm)</th><th>Y (mm)</th><th>Width (mm)</th><th>Font (pt)</th></tr></thead><tbody>
                        @foreach(\App\Support\WmiCertificates::FIELDS as $field=>$fieldLabel)<tr><td>{{ $fieldLabel }}</td>@foreach(['x','y','width','size'] as $property)<td><input type="number" class="form-control form-control-sm" style="min-width:64px" name="layout[{{ $field }}][{{ $property }}]" aria-label="{{ $label }} {{ $fieldLabel }} {{ $property }}" min="{{ in_array($property,['width','size'])?1:0 }}" max="{{ $property==='size'?72:500 }}" step=".1" value="{{ $layout[$field][$property] }}" required @disabled(!\App\Support\WmiPermissions::current('settings.certificate-templates.update'))></td>@endforeach</tr>@endforeach
                        </tbody></table></div></details>
                        @if(\App\Support\WmiPermissions::current('settings.certificate-templates.update'))<button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy me-2" aria-hidden="true"></i>Save {{ $label }} Template</button>@endif
                    </fieldset>
                </form>
            </div></article></div>
        @endforeach
        </div>
        @endif
    </div>
</section>
<div class="modal fade" id="wmiTemplateViewer" tabindex="-1" aria-labelledby="wmiTemplateViewerTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered"><div class="modal-content">
        <header class="modal-header"><h2 class="modal-title" id="wmiTemplateViewerTitle" data-template-viewer-title>Certificate Template</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close template preview"></button></header>
        <div class="wmi-receipt-toolbar"><div class="btn-group" role="group" aria-label="Template zoom"><button type="button" class="btn btn-outline-secondary" data-template-zoom="out" aria-label="Zoom out" disabled><i class="ti ti-minus" aria-hidden="true"></i></button><button type="button" class="btn btn-outline-secondary" data-template-zoom="reset" aria-label="Fit template" disabled><span data-template-zoom-label>100%</span></button><button type="button" class="btn btn-outline-secondary" data-template-zoom="in" aria-label="Zoom in" disabled><i class="ti ti-plus" aria-hidden="true"></i></button></div><button type="button" class="btn btn-primary ms-auto" data-template-jpg disabled><i class="ti ti-download me-1" aria-hidden="true"></i>Download High-Quality JPG</button></div>
        <div class="wmi-template-viewer-status text-secondary small" data-template-viewer-status role="status">Loading template…</div>
        <div class="wmi-template-viewer-stage" data-template-viewer-stage><img data-template-viewer-image alt="Certificate template enlarged" hidden></div>
    </div></div>
</div>
