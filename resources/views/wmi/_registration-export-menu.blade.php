<div class="wmi-candidate-export-actions wmi-prereg-export-actions ms-auto" aria-label="Registration reports">
    @foreach(['print'=>['ti-printer','Print'],'excel'=>['ti-file-spreadsheet','Excel'],'pdf'=>['ti-file-type-pdf','PDF']] as $format=>[$icon,$label])
        @if(\App\Support\WmiPermissions::current('preliminary-round.pre-registration.'.$format))
        <div class="dropdown"><button type="button" class="btn wmi-candidate-export-button dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="ti {{ $icon }} me-2" aria-hidden="true"></i>{{ $label }}</button>
            <div class="dropdown-menu dropdown-menu-end wmi-candidate-export-menu">
                @foreach(\App\Support\WmiRegistrationReport::TYPES as $type=>$title)
                    <a class="dropdown-item" data-registration-report="{{ $type }}" target="_blank" rel="noopener" href="{{ route('wmi-management.registration-reports',['format'=>$format,...request()->only(['wmi_year_id','wmi_exam_center_id','campus_study','campus_registered','grade_contest','registered_by','registered_date','q']),'report'=>$type]) }}"><i class="ti ti-list-details" aria-hidden="true"></i>{{ $title }}</a>
                @endforeach
            </div>
        </div>
        @endif
    @endforeach
    <button type="button" class="btn wmi-candidate-export-button" data-wmi-registration-new @disabled($registrationYears->isEmpty()||$registrationCenters->isEmpty()||!\App\Support\WmiPermissions::current('preliminary-round.pre-registration.create'))><i class="ti ti-plus me-2" aria-hidden="true"></i>Register Candidate</button>
</div>
