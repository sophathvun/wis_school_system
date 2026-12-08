@php
    $editorLayout = $certificateLayout ?? \App\Support\GepCertificateLayout::defaults();
    $editorFonts = \App\Support\GepCertificateTypography::fonts();
@endphp
@if($canManageCertificateTemplate??false)
<form method="post" action="{{ route('gep.reports.certificates.template') }}" class="gepc-template-editor" data-gepc-template-editor data-gepc-layout="{{ json_encode($editorLayout) }}" data-gepc-default-layout="{{ json_encode(\App\Support\GepCertificateLayout::defaults()) }}">
    @csrf
    @include('gep._certificate-scope')
    <input type="hidden" name="template_data" data-gepc-template-data>
    <input type="hidden" name="template_version" value="{{ $certificateTemplateVersion??0 }}">
    <div class="gepc-editor-actions">
        <button type="button" class="btn btn-outline-primary" data-gepc-edit-toggle aria-pressed="false">Edit Template</button>
        <button type="submit" class="btn btn-primary" data-gepc-save-template disabled>Save Template</button>
        <button type="button" class="btn btn-outline-secondary" data-gepc-undo disabled>Discard Changes</button>
        <button type="button" class="btn btn-outline-secondary" data-gepc-reset>Restore Original Layout</button>
        <span class="gepc-editor-status" data-gepc-editor-status role="status" aria-live="polite">Saved template</span>
    </div>
    <p class="gepc-certificate-note">Save Template applies the layout to GEP certificates in all terms. Student details, certificate numbers, course, and issue date fill automatically. The preprinted frame stays fixed.</p>
    <div class="gepc-editor-tools" data-gepc-editor-tools hidden>
        <label class="gepc-editor-block">Selected Block<select class="form-select" data-gepc-select-block>
            @foreach(\App\Support\GepCertificateTypography::fields() as $key=>$definition)<option value="{{ $key }}">{{ $definition['label'] }}</option>@endforeach
            <option value="photo">Photo Box</option>
            <option value="qr">QR Code</option>
        </select></label>
        <label data-gepc-text-tool>Font<select class="form-select" data-gepc-property="font">
            @foreach($editorFonts as $key=>$font)<option value="{{ $key }}" data-font-family="{{ $font['family'] }}">{{ $font['label'] }}</option>@endforeach
        </select></label>
        <label data-gepc-text-tool>Size (pt)<input class="form-control" type="number" min="6" max="60" step="0.5" data-gepc-property="size"></label>
        <label data-gepc-text-tool>Color<input class="form-control form-control-color" type="color" data-gepc-property="color"></label>
        <label class="gepc-editor-curve" data-gepc-title-tool hidden>Curve (°)
            <span class="gepc-curve-inputs">
                <input class="form-range" type="range" min="0" max="90" step="1" data-gepc-property="curve" aria-label="Title curve">
                <input class="form-control" type="number" min="0" max="90" step="1" data-gepc-property="curve" aria-label="Title curve in degrees">
            </span>
            <span class="gepc-curve-help">0 = straight; increase for a deeper arch.</span>
        </label>
        <label data-gepc-text-tool>Alignment<select class="form-select" data-gepc-property="align"><option value="left">Left</option><option value="center">Center</option><option value="right">Right</option></select></label>
        <label>Left (mm)<input class="form-control" type="number" min="0" max="210" step="0.1" data-gepc-property="x"></label>
        <label>Top (mm)<input class="form-control" type="number" min="0" max="282" step="0.1" data-gepc-property="y"></label>
        <label>Width (mm)<input class="form-control" type="number" min="0" max="210" step="0.1" data-gepc-property="width"></label>
        <label data-gepc-photo-tool hidden>Height (mm)<input class="form-control" type="number" min="0" max="118.8" step="0.1" data-gepc-property="height"></label>
        <div class="gepc-editor-qr-move" data-gepc-qr-tool hidden><span>Move QR (1 mm)</span><div class="gepc-qr-move-buttons">@foreach(['left'=>'arrow-left','up'=>'arrow-up','down'=>'arrow-down','right'=>'arrow-right'] as $direction=>$icon)<button type="button" class="btn btn-outline-secondary" data-gepc-qr-nudge="{{ $direction }}" aria-label="Move QR {{ $direction }}"><i class="ti ti-{{ $icon }}" aria-hidden="true"></i></button>@endforeach</div></div>
        <label class="gepc-editor-check" data-gepc-text-tool><input type="checkbox" data-gepc-property="bold"> Bold</label>
        <label class="gepc-editor-check" data-gepc-text-tool><input type="checkbox" data-gepc-property="bold_first_line"> Bold first line</label>
        <button class="btn btn-outline-primary" type="button" data-gepc-edit-text data-gepc-text-tool>Edit Text</button>
        <label class="gepc-editor-content" data-gepc-text-tool>Content<textarea class="form-control" rows="2" maxlength="1000" data-gepc-property="text"></textarea></label>
        <label class="gepc-editor-token" data-gepc-text-tool>Insert Automatic Value<select class="form-select" data-gepc-insert-token><option value="">Choose a value</option>
            @foreach(array_combine(\App\Support\GepCertificateLayout::TOKENS, array_map(fn($key)=>ucwords(str_replace('_',' ',$key)),\App\Support\GepCertificateLayout::TOKENS)) as $token=>$label)<option value="{{ $token }}">{{ $label }}</option>@endforeach
        </select></label>
        <p class="gepc-certificate-note gepc-editor-instructions">Click a block to select it. Drag to move; drag its corner to resize. Double-click text to edit it directly. Arrow keys move the selected block. Keep automatic values in braces for future students.</p>
    </div>
</form>
@else
<div class="gepc-template-editor">
    <p class="gepc-certificate-note">The Edit Template permission is required to customize the GEP certificate template.</p>
</div>
@endif
