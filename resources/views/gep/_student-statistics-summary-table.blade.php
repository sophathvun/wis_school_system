<table class="gep-summary-table">
@if($fitToPage??false)
<colgroup><col style="width:3%"><col style="width:7%">@foreach($statistics['columns'] as $level)<col style="width:{{ 84/max(1,count($statistics['columns'])) }}%">@endforeach<col style="width:6%"></colgroup>
@endif
<thead><tr><th>No.</th><th>Campus</th>@foreach($statistics['columns'] as $level)<th>{{ $level }}</th>@endforeach<th>Total</th></tr></thead>
<tbody>@forelse($statistics['rows'] as $row)<tr><td>{{ $loop->iteration }}</td><th>{{ $row['campus'] }}</th>
@foreach($row['cells'] as $i=>$count)<td>@if($count!==0)<div>{{ $count }}</div><div class="statistics-new-note">New: {{ $row['newCells'][$i] }}</div>@endif</td>@endforeach
<td><div>{{ $row['total'] }}</div><div class="statistics-new-note">New: {{ $row['new_total'] }}</div></td></tr>
@empty<tr><td colspan="{{ count($statistics['columns'])+3 }}">No students match the selected term and campus.</td></tr>@endforelse</tbody>
<tfoot><tr><th colspan="2">Grand Total</th>@foreach($statistics['columnTotals'] as $i=>$count)<th><div>{{ $count }}</div><div class="statistics-new-note">New: {{ $statistics['columnNewTotals'][$i] }}</div></th>@endforeach
<th><div>{{ $statistics['grandTotal'] }}</div><div class="statistics-new-note">New: {{ $statistics['grandNewTotal'] }}</div></th></tr></tfoot>
</table>
