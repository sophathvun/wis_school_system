<select id="{{ $paginationId }}-per-page" class="d-none" aria-hidden="true" tabindex="-1">@foreach(['all',15,25,50,75,100] as $size)<option value="{{ $size }}" @selected((string)$selectedSize===(string)$size)>{{ $size==='all'?'All':$size }}</option>@endforeach</select>
<div id="{{ $paginationId }}-pagination" data-reentry-pagination="{{ $paginationId }}">
    {{ $paginator->links() }}
</div>
@php($paginationData=['current_page'=>$paginator->currentPage(),'last_page'=>$paginator->lastPage(),'from'=>$paginator->firstItem(),'to'=>$paginator->lastItem(),'total'=>$paginator->total()])
<script type="application/json" data-pagination-for="{{ $paginationId }}">@json($paginationData)</script>
