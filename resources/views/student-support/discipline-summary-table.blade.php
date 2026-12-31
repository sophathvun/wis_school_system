@php($showRemarks=$showRemarks??true)
@php($summaryWidth=($showRemarks?94:66)+12*$report['codes']->count())
<div class="table-responsive"><table class="table sd-summary-table sd-summary-template @unless($showRemarks) sd-summary-no-remarks @endunless"><colgroup><col style="width:{{ 18/($summaryWidth)*100 }}%">@for($i=0;$i<4+$report['codes']->count();$i++)<col style="width:{{ 12/($summaryWidth)*100 }}%">@endfor
@if($showRemarks)<col style="width:{{ 28/($summaryWidth)*100 }}%">@endif
</colgroup><thead><tr><th rowspan="2" style="width:{{ 18/($summaryWidth)*100 }}%">Campus</th><th rowspan="2" style="width:{{ 12/($summaryWidth)*100 }}%">Cases handled</th><th colspan="3" style="width:{{ 36/($summaryWidth)*100 }}%">Students</th>@if($report['codes']->isNotEmpty())<th colspan="{{ $report['codes']->count() }}" style="width:{{ 12*$report['codes']->count()/($summaryWidth)*100 }}%">Consequences</th>@endif

@if($showRemarks)<th rowspan="2" style="width:{{ 28/($summaryWidth)*100 }}%">Remarks</th>@endif
</tr><tr><th>Male</th><th>Female</th><th>Total</th>@foreach($report['codes'] as $code)<th title="{{ $code->name_en }}">{{ $code->code }}</th>@endforeach</tr></thead><tbody>
@foreach($report['rows'] as $row)<tr><td>{{ $row['campus'] }}</td><td>{{ $row['cases'] }}</td><td>{{ $row['male'] }}</td><td>{{ $row['female'] }}</td><td>{{ $row['students'] }}</td>@foreach($report['codes'] as $code)<td>{{ $row['consequences'][$code->code] }}</td>@endforeach
@if($showRemarks)<td>{{ $row['remarks'] }}</td>@endif
</tr>@endforeach
</tbody><tfoot><tr><th>Total</th>@foreach(['cases','male','female','students'] as $key)<th>{{ $report['totals'][$key] }}</th>@endforeach @foreach($report['codes'] as $code)<th>{{ $report['rows']->sum(fn($row)=>$row['consequences'][$code->code]) }}</th>@endforeach
@if($showRemarks)<th class="sd-summary-remarks-total"></th>@endif
</tr></tfoot></table></div>
<p class="sd-report-note">{{ $report['note'] }}</p>
