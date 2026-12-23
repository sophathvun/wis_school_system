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
                <div class="d-flex flex-wrap gap-2 mb-3"><a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" href="{{ route('wmi-management.certificate-templates.preview',[$certificateYear,$type]) }}">View Template</a><a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" href="{{ route('wmi-management.certificate-templates.preview',['year'=>$certificateYear,'type'=>$type,'sample'=>1]) }}">Sample Preview</a></div>
                @endif
                <form action="{{ route('wmi-management.certificate-templates.save',[$certificateYear,$type]) }}" method="post" enctype="multipart/form-data" data-certificate-template-form>
                    @csrf<input type="hidden" name="version" value="{{ $template?->version??0 }}">
                    <fieldset @disabled(!\App\Support\WmiPermissions::current('settings.certificate-templates.update'))>
                        <label class="form-label" for="certificate-{{ $type }}">{{ $template?'Replace template (optional)':'Upload template' }}</label><input id="certificate-{{ $type }}" class="form-control mb-3" type="file" name="template" accept=".pdf,.png,.jpg,.jpeg,.webp" @required(!$template)>
                        <details class="mb-3"><summary class="fw-semibold">Student field positions</summary><div class="table-responsive mt-2"><table class="table table-sm"><thead><tr><th>Field</th><th>X (mm)</th><th>Y (mm)</th><th>Width (mm)</th><th>Font (pt)</th></tr></thead><tbody>
                        @foreach(\App\Support\WmiCertificates::FIELDS as $field=>$fieldLabel)<tr><td>{{ $fieldLabel }}</td>@foreach(['x','y','width','size'] as $property)<td><input type="number" class="form-control form-control-sm" style="min-width:64px" name="layout[{{ $field }}][{{ $property }}]" aria-label="{{ $label }} {{ $fieldLabel }} {{ $property }}" min="{{ in_array($property,['width','size'])?1:0 }}" max="{{ $property==='size'?72:500 }}" step=".1" value="{{ $layout[$field][$property] }}" required></td>@endforeach</tr>@endforeach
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
