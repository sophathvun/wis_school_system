<div class="wmi-candidate-export-actions wmi-prereg-export-actions ms-auto" aria-label="Online application reports">
@foreach(['print'=>['ti-printer','Print'],'excel'=>['ti-file-spreadsheet','Excel'],'pdf'=>['ti-file-type-pdf','PDF']] as $format=>[$icon,$label])
@if(\App\Support\WmiPermissions::current('preliminary-round.online-applications.'.$format))
<div class="dropdown"><button type="button" class="btn wmi-candidate-export-button dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><i class="ti {{ $icon }} me-2" aria-hidden="true"></i>{{ $label }}</button><div class="dropdown-menu dropdown-menu-end wmi-candidate-export-menu"><a class="dropdown-item" target="_blank" rel="noopener" href="{{ route('wmi-management.online.export',['format'=>$format,'wmi_year_id'=>$onlineYear?->id,...request()->only(['status','contact_status','q'])]) }}"><i class="ti ti-list-details" aria-hidden="true"></i>Online Application List</a></div></div>
@endif
@endforeach
</div>
