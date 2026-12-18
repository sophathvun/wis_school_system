<div class="support-settings-list" data-support-list data-list-label="{{ $listLabel }}" data-list-min="{{ $listMin??0 }}" data-list-max="{{ $listMax??30 }}" data-list-type="{{ $listType??'text' }}">
    <div class="support-list-heading"><label for="{{ $listId }}-entry">{{ $listLabel }}</label><span class="support-item-count" data-list-count>{{ count($listValues) }}</span></div>
    <p class="support-field-help" id="{{ $listId }}-help">{{ $listHelp }}</p>
    <textarea class="form-control support-list-fallback" rows="3" data-lines-name="{{ $listName }}" aria-label="{{ $listLabel }} (one per line)">{{ implode("\n",$listValues) }}</textarea>
    <div class="support-list-enhancement" hidden>
        <div class="support-list-entry"><input class="form-control" id="{{ $listId }}-entry" type="{{ $listType??'text' }}" @if(($listType??'text')==='date') min="{{ $date }}" @else maxlength="100" placeholder="{{ $listPlaceholder??'Add an item' }}" @endif aria-describedby="{{ $listId }}-help {{ $listId }}-feedback" data-list-entry><button type="button" class="btn btn-outline-primary" data-list-add><i class="ti ti-plus" aria-hidden="true"></i><span>Add</span></button></div>
        <div class="support-settings-chips" data-list-items aria-label="{{ $listLabel }}"></div>
        <p class="support-list-feedback" id="{{ $listId }}-feedback" data-list-feedback role="status" aria-live="polite"></p>
    </div>
</div>
