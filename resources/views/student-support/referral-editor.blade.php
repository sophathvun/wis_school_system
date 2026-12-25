@php
    $editorId='referral-'.$editorName;
    $editorOld=old('_form')==='referral'?old($editorName,''):'';
    if($editorName==='additional_comment_html' && !$editorOld && old('_form')==='referral')$editorOld=e(old('additional_comment',''));
@endphp
@include('student-support.editor-fonts')
<section class="support-span sr-editor-field" data-referral-editor-field>
    <label id="{{ $editorId }}-label" class="sr-editor-heading">{{ $editorLabel }} @if($editorRequired)<span class="text-danger" aria-hidden="true">*</span>@endif</label>
    <div class="sr-editor-toolbar sr-template-tools sr-word-ribbon" role="group" aria-label="{{ $editorLabel }} formatting">
        <div class="sr-ribbon-group sr-ribbon-font">
            <div class="sr-ribbon-row sr-font-row">
                <select data-editor-font aria-label="{{ $editorLabel }} font">@foreach(\App\Support\StudentReferralFonts::groups() as $language=>$fonts)<optgroup label="{{ $language }}">@foreach($fonts as $font)<option value="{{ $font }}" @selected($font==='Arial')>{{ $font }}</option>@endforeach</optgroup>@endforeach</select>
                <input type="number" min="6" max="60" step="0.5" value="10.5" list="{{ $editorId }}-sizes" data-editor-size aria-label="{{ $editorLabel }} font size" title="Font size (pt)">
                <datalist id="{{ $editorId }}-sizes">@foreach([8,9,10,10.5,11,12,14,16,18,20,24,28,32,36,48,60] as $size)<option value="{{ $size }}"></option>@endforeach</datalist>
                <button type="button" data-editor-size-step="1" aria-label="Grow font" title="Grow font"><i class="ti ti-text-increase" aria-hidden="true"></i></button>
                <button type="button" data-editor-size-step="-1" aria-label="Shrink font" title="Shrink font"><i class="ti ti-text-decrease" aria-hidden="true"></i></button>
            </div>
            <div class="sr-ribbon-row">
                @foreach(['bold'=>['ti-bold','Bold'],'italic'=>['ti-italic','Italic'],'underline'=>['ti-underline','Underline']] as $command=>[$icon,$label])<button type="button" data-editor-command="{{ $command }}" aria-label="{{ $label }}" aria-pressed="false" title="{{ $label }}"><i class="ti {{ $icon }}" aria-hidden="true"></i></button>@endforeach
                <span class="sr-ribbon-divider"></span>
                @include('student-support.referral-color-picker',['colorKind'=>'highlight'])
                @include('student-support.referral-color-picker',['colorKind'=>'text'])
            </div>
            <span class="sr-ribbon-caption">Font</span>
        </div>
        <div class="sr-ribbon-group sr-ribbon-paragraph">
            <div class="sr-ribbon-row" role="group" aria-label="Paragraph alignment">
                @foreach(['justifyLeft'=>['ti-align-left','Align left'],'justifyCenter'=>['ti-align-center','Align center'],'justifyRight'=>['ti-align-right','Align right'],'justifyFull'=>['ti-align-justified','Justify']] as $command=>[$icon,$label])<button type="button" data-editor-command="{{ $command }}" aria-label="{{ $label }}" aria-pressed="false" title="{{ $label }}"><i class="ti {{ $icon }}" aria-hidden="true"></i></button>@endforeach
                <span class="sr-ribbon-divider"></span>
                <button type="button" data-editor-command="outdent" aria-label="Decrease indent" title="Decrease indent"><i class="ti ti-indent-decrease" aria-hidden="true"></i></button>
                <button type="button" data-editor-command="indent" aria-label="Increase indent" title="Increase indent"><i class="ti ti-indent-increase" aria-hidden="true"></i></button>
            </div>
            <div class="sr-ribbon-row">
                <select data-editor-list hidden aria-label="{{ $editorLabel }} list style">@foreach([''=>'No list','disc'=>'Bullets','circle'=>'Hollow bullets','square'=>'Square bullets','decimal'=>'Numbers','upper-alpha'=>'Uppercase letters','lower-alpha'=>'Lowercase letters'] as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
                @foreach(['bullets'=>['ti-list','Bullets',['disc'=>'Dots','circle'=>'Hollow circles','square'=>'Squares']],'numbering'=>['ti-list-numbers','Numbering',['decimal'=>'1, 2, 3','upper-alpha'=>'A, B, C','lower-alpha'=>'a, b, c']]] as $listKind=>[$icon,$listLabel,$listStyles])
                <div class="sr-list-split">
                    <button type="button" data-editor-list-apply="{{ $listKind==='bullets'?'disc':'decimal' }}" aria-label="{{ $listLabel }}" title="{{ $listLabel }}"><i class="ti {{ $icon }}" aria-hidden="true"></i></button>
                    <button type="button" class="sr-split-arrow" data-editor-popup="{{ $editorId }}-{{ $listKind }}" aria-label="{{ $listLabel }} options" aria-expanded="false" aria-controls="{{ $editorId }}-{{ $listKind }}"><i class="ti ti-chevron-down" aria-hidden="true"></i></button>
                    <div id="{{ $editorId }}-{{ $listKind }}" class="sr-editor-popup sr-list-gallery" popover="auto" aria-label="{{ $listLabel }} styles"><h4>{{ $listLabel }} Library</h4><div class="sr-list-choices">@foreach($listStyles as $value=>$label)<button type="button" data-editor-list-apply="{{ $value }}" aria-label="{{ $label }}"><span class="sr-list-preview" aria-hidden="true">@foreach(range(1,3) as $n)<span><b>{{ $value==='disc'?'•':($value==='circle'?'○':($value==='square'?'▪':($value==='decimal'?$n.'.':($value==='upper-alpha'?chr(64+$n).'.':chr(96+$n).'.')))) }}</b><i></i></span>@endforeach</span><small>{{ $label }}</small></button>@endforeach</div><button type="button" data-editor-list-apply="" class="sr-list-remove">Remove list</button></div>
                </div>
                @endforeach
                <button type="button" class="sr-outline-toggle" data-editor-popup="{{ $editorId }}-outline" aria-label="Multilevel list options" title="Multilevel list" aria-expanded="false" aria-controls="{{ $editorId }}-outline"><i class="ti ti-list-tree" aria-hidden="true"></i><i class="ti ti-chevron-down" aria-hidden="true"></i></button>
                <div id="{{ $editorId }}-outline" class="sr-editor-popup sr-outline-gallery" popover="auto" aria-label="Multilevel list styles"><h4>Multilevel List</h4><button type="button" data-editor-outline="decimal-alpha"><span>1. First level<br>&nbsp;&nbsp; a. Second level<br>&nbsp;&nbsp;&nbsp;&nbsp; i. Third level</span></button><button type="button" data-editor-outline="alpha-decimal"><span>A. First level<br>&nbsp;&nbsp; 1. Second level<br>&nbsp;&nbsp;&nbsp;&nbsp; a. Third level</span></button><p>Use Increase indent and Decrease indent to change levels.</p></div>
            </div>
            <span class="sr-ribbon-caption">Paragraph</span>
        </div>
        <div class="sr-ribbon-group sr-ribbon-insert">
            <div class="sr-ribbon-row"><button type="button" class="sr-table-toggle" data-editor-table-toggle aria-expanded="false" aria-controls="{{ $editorId }}-table-tools"><i class="ti ti-table" aria-hidden="true"></i><span>Table</span><i class="ti ti-chevron-down" aria-hidden="true"></i></button></div>
            <div class="sr-ribbon-row"><button type="button" data-editor-image-button aria-label="Attach image to {{ $editorLabel }}" title="Attach image"><i class="ti ti-photo-plus" aria-hidden="true"></i><span>Image</span></button></div>
            <span class="sr-ribbon-caption">Insert</span>
        </div>
        <div id="{{ $editorId }}-table-tools" class="sr-editor-table-tools" data-editor-table-tools role="group" aria-label="Table tools" hidden>
            <label>Rows<input type="number" min="1" max="20" value="3" data-editor-table-rows aria-label="Table rows"></label>
            <label>Columns<input type="number" min="1" max="10" value="3" data-editor-table-columns aria-label="Table columns"></label>
            <label>Border color<input type="color" value="#243957" data-editor-table-color aria-label="Table border color"></label>
            <button type="button" data-editor-table-insert><i class="ti ti-table-plus" aria-hidden="true"></i>Insert table</button>
            <div class="sr-table-actions" role="group" aria-label="Selected table">
                @foreach(['row-after'=>['ti-row-insert-bottom','Add row'],'column-after'=>['ti-column-insert-right','Add column'],'delete-row'=>['ti-row-remove','Delete row'],'delete-column'=>['ti-column-remove','Delete column'],'delete-table'=>['ti-table-off','Delete table']] as $action=>[$icon,$label])<button type="button" data-editor-table-action="{{ $action }}" title="{{ $label }}" aria-label="{{ $label }}" disabled><i class="ti {{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span></button>@endforeach
            </div>
            <span class="sr-table-status" data-editor-table-status role="status">Choose rows and columns to insert a table. Select a table cell to edit its rows, columns or border color.</span>
        </div>
    </div>
    <div class="sr-editor" contenteditable="true" role="textbox" aria-multiline="true" aria-required="{{ $editorRequired?'true':'false' }}" aria-labelledby="{{ $editorId }}-label" data-referral-editor data-editor-limit="{{ $editorRequired?8000:4000 }}"></div>
    <input type="hidden" name="{{ $editorName }}" data-referral-html>
    <input type="file" accept="image/jpeg,image/png,image/webp" data-editor-image-picker hidden>
    <template data-referral-editor-initial>{!! app(\App\Services\StudentReferralRichText::class)->clean($editorOld) !!}</template>
    <small class="form-hint">{{ $editorRequired?'Use factual observations. Confidential counselling notes belong in Confidential Notes.':'Optional additional information about the meeting.' }}</small>
</section>
