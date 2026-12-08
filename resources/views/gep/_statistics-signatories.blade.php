<style>{!! file_get_contents(resource_path('css/pages/gep-statistics-signatories.css')) !!}</style>
@php($signatureBlocks=\App\Support\GepStatisticsSignatories::blocks(get_defined_vars()))
@foreach($signatureBlocks as $signature)
<section class="gep-statistics-signoff">
@if(count($signatureBlocks)>1)<h2>{{ $signature['campus'] }}</h2>@endif
<table class="gep-statistics-signature-table"><tbody>
<tr><td>{{ $signature['date_line'] }}</td><td>{{ $signature['date_line'] }}</td></tr>
<tr><td>Prepared By</td><td>Approved By</td></tr>
<tr><td class="signature-space">&nbsp;</td><td class="signature-space">&nbsp;</td></tr>
<tr><td><strong>{{ $signature['prepared_name'] }}</strong></td><td><strong>{{ $signature['approved_name'] }}</strong></td></tr>
<tr><td>{{ $signature['prepared_position'] }}</td><td>{{ $signature['approved_position'] }}</td></tr>
</tbody></table>
</section>
@endforeach
