@php
    $pickerId=$editorId.'-'.$colorKind;
    $highlight=$colorKind==='highlight';
    $theme=[
        'White'=>['#ffffff','#f2f2f2','#d9d9d9','#bfbfbf','#a6a6a6','#808080'],
        'Black'=>['#000000','#808080','#595959','#404040','#262626','#0d0d0d'],
        'Gray'=>['#e7e6e6','#dbdbdb','#bfbfbf','#a6a6a6','#808080','#595959'],
        'Navy'=>['#243957','#d6e1f0','#acc3e1','#7398c6','#365f91','#18304e'],
        'Teal'=>['#156082','#cce5ef','#99cbdf','#66b1cf','#11749c','#0b4057'],
        'Orange'=>['#e97132','#fbe2d5','#f7c6ac','#f2a984','#c04f15','#80350e'],
        'Green'=>['#196b24','#d9ead3','#b6d7a8','#93c47d','#38761d','#274e13'],
        'Blue'=>['#0f9ed5','#d9eef7','#b3deef','#79c6e5','#0b76a0','#084f6b'],
        'Purple'=>['#a02b93','#f2ceef','#e59edd','#d66bcb','#78206e','#501649'],
        'Lime'=>['#4ea72e','#d9f2d0','#b2e5a1','#8bd872','#3a7d22','#275317'],
    ];
@endphp
<div class="sr-color-control" style="--sr-chosen-color:{{ $highlight?'#ffff00':'#243957' }}" data-color-control="{{ $colorKind }}">
    <button type="button" class="sr-color-trigger" data-editor-popup="{{ $pickerId }}" aria-expanded="false" aria-controls="{{ $pickerId }}" aria-label="{{ $highlight?'Text highlight color':'Text color' }}" title="{{ $highlight?'Text highlight color':'Text color' }}"><span class="sr-color-symbol">@if($highlight)<i class="ti ti-highlight" aria-hidden="true"></i>@else<span aria-hidden="true">A</span>@endif</span><i class="ti ti-chevron-down" aria-hidden="true"></i></button>
    <div id="{{ $pickerId }}" class="sr-editor-popup sr-color-palette" popover="auto" aria-label="{{ $highlight?'Text highlight colors':'Text colors' }}">
        <button type="button" class="sr-color-automatic" data-editor-swatch="{{ $highlight?'transparent':'#000000' }}" data-color-kind="{{ $colorKind }}"><span class="sr-swatch" style="background:{{ $highlight?'transparent':'#000000' }}"></span>{{ $highlight?'No Color':'Automatic' }}</button>
        <h4>Theme Colors</h4>
        <div class="sr-theme-colors">@foreach($theme as $name=>$shades)<div>@foreach($shades as $index=>$shade)<button type="button" class="sr-swatch" style="background:{{ $shade }}" data-editor-swatch="{{ $shade }}" data-color-kind="{{ $colorKind }}" aria-label="{{ $name }} shade {{ $index+1 }}" title="{{ $name }} {{ $shade }}"></button>@endforeach</div>@endforeach</div>
        <h4>Standard Colors</h4>
        <div class="sr-standard-colors">@foreach(['Dark red'=>'#c00000','Red'=>'#ff0000','Orange'=>'#ffc000','Yellow'=>'#ffff00','Light green'=>'#92d050','Green'=>'#00b050','Cyan'=>'#00b0f0','Blue'=>'#0070c0','Dark blue'=>'#002060','Purple'=>'#7030a0'] as $name=>$shade)<button type="button" class="sr-swatch" style="background:{{ $shade }}" data-editor-swatch="{{ $shade }}" data-color-kind="{{ $colorKind }}" aria-label="{{ $name }}" title="{{ $name }}"></button>@endforeach</div>
        <label class="sr-more-colors"><i class="ti ti-palette" aria-hidden="true"></i>More Colors...<input type="color" value="{{ $highlight?'#ffff00':'#243957' }}" @if($highlight) data-editor-highlight @else data-editor-color @endif aria-label="{{ $highlight?'Custom highlight color':'Custom text color' }}"></label>
    </div>
</div>
