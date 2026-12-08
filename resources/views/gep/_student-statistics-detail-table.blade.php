@if(($undatedWithdrawals??0)>0)<div class="gep-dropout-date-notice" style="font-size:11px;margin:8px 0">{{ number_format($undatedWithdrawals) }} withdrawn enrollment(s) have no Withdrawn Date. Included in Cumulative Drop-Out; Monthly Drop-Out requires the actual withdrawal date.</div>@endif
<table class="gep-statistics-table">
    <colgroup>@foreach([3,10,5,5.5,5.5,5.5,5.5,5.5,5.5,5.5,5.5,5,5,6,7,4.5,4.5,6] as $width)<col style="width:{{ $width }}%">@endforeach</colgroup>
    <thead><tr><th rowspan="2">No.</th><th rowspan="2">Level</th><th rowspan="2">Class<br>Type</th>
        @foreach(['Group M','Group A','Group E','Grand Total'] as $label)<th colspan="2">{{ $label }}</th>@endforeach
        <th rowspan="2">Old</th><th rowspan="2">New</th><th rowspan="2" style="white-space:nowrap;overflow-wrap:normal">Monthly<br>Drop-Out</th><th rowspan="2" style="white-space:nowrap;overflow-wrap:normal">Cumulative<br>Drop-Out</th><th colspan="2" class="payment">Payment</th><th rowspan="2" class="campus">Campus</th>
    </tr><tr>@foreach(range(1,4) as $group)<th>Total</th><th>Female</th>@endforeach<th class="payment">Paid</th><th class="payment">Unpaid</th></tr></thead>
    <tbody>
    @forelse($campusRows as $campusRow)
        <tr class="campus-heading"><th colspan="18">{{ $campusRow['name'] }}</th></tr>
        @foreach($campusRow['rows'] as $row)
        <tr><td>{{ $loop->iteration }}</td><td class="level">{{ $row['level'] }}</td><td class="level">{{ $row['class_type'] }}</td>
            @foreach($row['counts'] as $key=>$value)<td @class(['payment'=>in_array($key,['paid','unpaid'])])>{{ preg_match('/^[mae]_(total|female)$/',$key)&&$row['counts'][substr($key,0,1).'_total']===0?'':$value }}</td>@endforeach
            <td class="campus">{{ $row['campus'] }}</td>
        </tr>
        @endforeach
        <tr class="subtotal"><th colspan="2">S. Total</th><td></td>@foreach($campusRow['counts'] as $value)<td>{{ $value }}</td>@endforeach<td></td></tr>
    @empty<tr><td colspan="18">No students match this term, month, and campus.</td></tr>@endforelse
    <tr class="grand-total"><th colspan="3">Grand Total</th>@foreach($grand as $value)<td>{{ $value }}</td>@endforeach<td></td></tr>
    </tbody>
</table>
