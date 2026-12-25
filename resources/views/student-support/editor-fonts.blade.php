@once
@push('styles')
<style>
@foreach(\App\Support\StudentReferralFonts::bundled() as $font)
@font-face{font-family:"{{ $font['label'] }}";src:url("{{ asset('fonts/'.$font['directory'].'/'.$font['file']) }}") format("{{ str_ends_with($font['file'],'.woff2')?'woff2':'truetype' }}");font-weight:400;font-style:normal;font-display:swap}
@if(isset($font['bold']))
@font-face{font-family:"{{ $font['label'] }}";src:url("{{ asset('fonts/'.$font['directory'].'/'.$font['bold']) }}") format("truetype");font-weight:700;font-style:normal;font-display:swap}
@endif
@endforeach
</style>
@endpush
@endonce
