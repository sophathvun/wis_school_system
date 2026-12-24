@php
    $fieldId='sd-'.($fieldPrefix??'meeting').'-'.str_replace(['[',']','_'],['-','','-'],$name);
    $fieldValue=old('_form')===($fieldPrefix??'meeting')?old($name,$value??''):($value??'');$fieldType=$type??'text';$isMultiple=$multiple??false;
@endphp
<div class="sd-field {{ $wide??false?'sd-wide':'' }}">
    <label class="form-label" for="{{ $fieldId }}">{{ $label }}@if($required??false)<span aria-hidden="true"> *</span>@endif</label>
    @if($fieldType==='select')
    <select id="{{ $fieldId }}" class="form-select" name="{{ $name }}{{ $isMultiple?'[]':'' }}" @if($isMultiple) multiple @endif @required($required??false) data-discipline-select @if(isset($filterKind)) data-discipline-filter="{{ $filterKind }}" @endif>
        @unless($isMultiple)<option value="">{{ $emptyLabel??'Select an option' }}</option>@endunless
        @foreach($options??[] as $key=>$choice)
            @php($optionValue=is_object($choice)?$choice->id:$key)
            @php($optionLabel=is_object($choice)?(($choice->kind??'')==='consequence'?$choice->code.' - ':'').$choice->name_en.($choice->name_kh?' / '.$choice->name_kh:''):$choice)
            <option value="{{ $optionValue }}" @selected($isMultiple?in_array((string)$optionValue,array_map('strval',(array)$fieldValue),true):(string)$fieldValue===(string)$optionValue) @if(is_object($choice)) data-parent="{{ $choice->parent_id??'' }}" data-levels="{{ $choice->level_ids??'[]' }}" data-consequences="{{ $choice->consequence_ids??'null' }}" data-description="{{ $choice->description??'' }}" data-approval="{{ $choice->requires_approval??0 }}" data-document="{{ $choice->requires_document??0 }}" @endif>{{ $optionLabel }}</option>
        @endforeach
    </select>
    @elseif($fieldType==='textarea')<textarea id="{{ $fieldId }}" class="form-control" name="{{ $name }}" rows="{{ $rows??3 }}" maxlength="{{ $max??4000 }}" @required($required??false)>{{ $fieldValue }}</textarea>
    @else<input id="{{ $fieldId }}" class="form-control" name="{{ $name }}" type="{{ $fieldType }}" value="{{ $fieldValue }}" @if(isset($max)) maxlength="{{ $max }}" @endif @if(isset($min)) min="{{ $min }}" @endif @required($required??false) aria-label="{{ $label }}">
    @endif
</div>
