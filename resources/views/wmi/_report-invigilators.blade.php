<table class="invigilators"><tr><th>Invigilator(s)</th><th>Contact Number</th></tr>
@foreach($page['invigilators']??[['name'=>'','phone'=>'','substitute'=>false],['name'=>'','phone'=>'','substitute'=>false]] as $invigilator)
<tr><td>{{ $invigilator['name']?:' ' }}@if($invigilator['substitute']) <span style="font-size:8pt">(Substitute)</span>@endif</td><td>{{ $invigilator['phone'] }}</td></tr>
@endforeach
</table>
