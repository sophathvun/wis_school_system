<div class="wmi-candidate-export-actions ms-auto" aria-label="Candidate report exports">
    @foreach(['print'=>['ti-printer','Print'],'excel'=>['ti-file-spreadsheet','Excel'],'pdf'=>['ti-file-type-pdf','PDF']] as $format=>[$icon,$label])
        @if(\App\Support\WmiPermissions::current('preliminary-round.candidates.'.$format))
            <div class="dropdown">
                <button type="button" class="btn wmi-candidate-export-button dropdown-toggle" id="wmiCandidateExport-{{ $format }}" data-bs-toggle="dropdown" aria-expanded="false" @disabled(!request()->filled('wmi_year_id'))><i class="ti {{ $icon }} me-2" aria-hidden="true"></i>{{ $label }}</button>
                <div class="dropdown-menu dropdown-menu-end wmi-candidate-export-menu" aria-labelledby="wmiCandidateExport-{{ $format }}">
                    <div class="wmi-candidate-export-caption">{{ $label }} Report</div>
                    @foreach(\App\Support\WmiCandidateReport::TYPES as $type=>$reportLabel)
                        <a class="dropdown-item" target="_blank" rel="noopener" href="{{ route('wmi-management.candidate-reports',['format'=>$format,...request()->only(['wmi_year_id','wmi_exam_center_id','room_no','seat_no','candidate_id','campus_study','campus_registered','grade_contest','registered_by','registered_date','q']),'report'=>$type]) }}"><i class="ti {{ ['candidates'=>'ti-users','attendance'=>'ti-list-check','attendance-cover'=>'ti-notebook','envelope'=>'ti-mail','room-label'=>'ti-door','exam-card'=>'ti-id-badge','seat-labels'=>'ti-tags','room-plan'=>'ti-layout-grid','room-assignment'=>'ti-building-community'][$type] }}" aria-hidden="true"></i><span>{{ $reportLabel }}</span></a>
                    @endforeach
                </div>
            </div>
        @endif
    @endforeach
</div>
