<div class="wmi-candidate-export-actions ms-auto" aria-label="Result report exports">
    @foreach(['print'=>['ti-printer','Print'],'excel'=>['ti-file-spreadsheet','Excel'],'pdf'=>['ti-file-type-pdf','PDF']] as $format=>[$icon,$label])
        @if(\App\Support\WmiPermissions::current('preliminary-round.result.'.$format))
        <div class="dropdown">
            <button type="button" class="btn wmi-candidate-export-button dropdown-toggle" id="wmiResultExport-{{ $format }}" data-bs-toggle="dropdown" aria-expanded="false" @disabled($resultRecords->total()===0)><i class="ti {{ $icon }} me-2" aria-hidden="true"></i>{{ $label }}</button>
            <div class="dropdown-menu dropdown-menu-end wmi-candidate-export-menu" aria-labelledby="wmiResultExport-{{ $format }}">
                <div class="wmi-candidate-export-caption">{{ $label }} Report</div>
                @foreach(\App\Support\WmiResultReport::TYPES as $type=>$reportLabel)
                @if($format==='print'&&$type==='grade'&&(!request()->filled('wmi_year_id')||!request()->filled('grade_contest')))
                <span class="dropdown-item disabled" aria-disabled="true" data-result-grade-requirements><i class="ti ti-school" aria-hidden="true"></i><span>{{ $reportLabel }}<small class="d-block text-secondary mt-1">Select WMI Year and Grade Contest first.</small></span></span>
                @else
                <a class="dropdown-item" target="_blank" rel="noopener" href="{{ route('wmi-management.result-reports',['format'=>$format,...request()->only(['wmi_year_id','wmi_exam_center_id','grade_contest','campus_study','room_no','seat_no','candidate_id']),'report'=>$type]) }}"><i class="ti {{ match($type){'grade'=>'ti-school','campus'=>'ti-building',default=>'ti-chart-bar'} }}" aria-hidden="true"></i><span>{{ $reportLabel }}</span></a>
                @endif
                @endforeach
            </div>
        </div>
        @endif
    @endforeach
</div>
