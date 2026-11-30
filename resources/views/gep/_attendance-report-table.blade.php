<table class="table table-vcenter card-table gep-report-table"><thead><tr><th>No.</th>
@if($report==='detail')<th>Date</th><th>Study Information</th><th>Status</th><th>Missed Sessions</th><th>Reason</th>
@else<th>Student ID / Name</th><th>Gender</th><th>Study Information</th><th>Present</th><th>Tardy</th><th>Excused</th><th>Unexcused</th><th>Total Absent</th>@endif
</tr></thead><tbody>
@forelse($reportRows as $item)<tr><td class="center"><span class="badge bg-primary-lt text-nowrap">{{ ($rowOffset??1)+$loop->index }}</span></td>
@if($report==='detail')<td class="text-nowrap center">{{ \Carbon\CarbonImmutable::parse($item->attendance_date)->format('d-M-Y') }}</td><td>{{ $item->campus_name_en }}<small class="d-block text-secondary">{{ $item->level_name }} / {{ $item->class_name }} / {{ $item->type_name }} / {{ $item->session_name }}</small></td><td class="center"><span class="att-record-status att-status-{{ $item->status }}">{{ $item->status }} / {{ $statuses[$item->status] }}</span></td><td class="center">{{ $item->missed_sessions }}</td><td class="khmer gep-report-reason">{{ $item->remarks?:'—' }}</td>
@else<td><strong class="text-primary">{{ $item['code'] }}</strong><div class="school-profile-khmer khmer">{{ $item['name_kh'] }}</div><div>{{ $item['name_en'] }}</div></td><td class="center">{{ $item['gender']?:'—' }}</td><td>{{ $item['campus'] }}<small class="d-block text-secondary">{{ $item['level'] }} / {{ $item['class'] }} / {{ $item['class_type'] }} / {{ $item['group'] }}</small></td>@foreach(['P','T','E','U','absent'] as $code)<td class="center {{ $code==='absent'?'gep-report-absence-total':'' }}">{{ $item[$code] }}</td>@endforeach
@endif</tr>
@empty<tr><td colspan="{{ $report==='detail'?6:9 }}" class="center"><div class="promotion-empty"><i class="ti ti-file-search"></i><h3>No {{ $report==='detail'?'absent or tardy records':'students' }} found</h3><p>Try another term, class or date range.</p></div></td></tr>@endforelse
</tbody></table>
