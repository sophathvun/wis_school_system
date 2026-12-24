@if($isDiscipline)
<div class="sd-case-output-actions" role="group" aria-label="Case summary output">
    <a class="btn sd-case-print-button" href="{{ route('student-discipline.print',['type'=>'case','id'=>$case->id]) }}" target="_blank" rel="noopener"><i class="ti ti-printer" aria-hidden="true"></i>Print</a>
    <a class="btn sd-case-pdf-button" href="{{ route('student-discipline.print',['type'=>'case','id'=>$case->id,'format'=>'pdf']) }}"><i class="ti ti-file-type-pdf" aria-hidden="true"></i>PDF</a>
</div>
@else
<a class="btn btn-sm btn-outline-primary" href="{{ route('student-discipline.print',['type'=>'case','id'=>$case->id]) }}" target="_blank" rel="noopener">Print summary</a>
@endif
