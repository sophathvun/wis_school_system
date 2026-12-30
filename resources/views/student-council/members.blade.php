<section class="council-card council-filters-card" aria-labelledby="council-filter-title">
    <header class="council-card-header"><h3 id="council-filter-title"><i class="ti ti-filter me-2" aria-hidden="true"></i>Search Filters</h3></header>
    <form method="get" class="council-filter-grid" data-council-filters>
        <input type="hidden" name="tab" value="students">
        <div class="staff-form-field"><label class="form-label" for="council-year">Academic Year</label><select id="council-year" name="academic_year_id" class="form-select" data-council-select><option value="">All academic years</option>@foreach($years as $year)<option value="{{ $year->id }}" @selected((string)request('academic_year_id')===(string)$year->id)>{{ $year->academic_year }}</option>@endforeach</select></div>
        <div class="staff-form-field"><label class="form-label" for="council-campus">Campus</label><select id="council-campus" name="campus_id" class="form-select" data-council-select><option value="">All permitted campuses</option>@foreach($campuses as $item)<option value="{{ $item->id }}" @selected((string)request('campus_id')===(string)$item->id)>{{ $item->campus_name_en }}</option>@endforeach</select></div>
        <div class="staff-form-field"><label class="form-label" for="council-position">Leadership Position</label><select id="council-position" name="leadership_position" class="form-select" data-council-select><option value="">All positions</option>@foreach($positions as $position)<option @selected(request('leadership_position')===$position)>{{ $position }}</option>@endforeach</select></div>
        <div class="staff-form-field"><label class="form-label" for="council-student">Student Name</label><select id="council-student" name="student_id" class="form-select" data-council-select><option value="">All students</option>@foreach($students as $student)<option value="{{ $student->id }}" @selected((string)request('student_id')===(string)$student->id)>{{ implode(' | ',array_filter([$student->student_id,$student->full_name_kh,$student->full_name_en])) }}</option>@endforeach</select></div>
    </form>
</section>
<section class="council-card mt-3" aria-labelledby="council-members-title">
    <header class="council-card-header"><div><h3 id="council-members-title">List of Leadership Members</h3><small>{{ number_format($members->total()) }} member(s)</small></div><div class="council-list-toolbar">
        @foreach(['print'=>['Print','ti-printer',$printCampuses],'excel'=>['Excel','ti-file-spreadsheet',$exportCampuses],'pdf'=>['PDF','ti-file-type-pdf',$exportCampuses]] as $format=>[$label,$icon,$allowed])
        @if($allowed)<a class="btn council-header-button" href="{{ route('student-council.index',array_merge(request()->only('academic_year_id','campus_id','leadership_position','student_id'),['tab'=>'students','format'=>$format])) }}" @if($format==='print') target="_blank" rel="noopener" @endif><i class="ti {{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}</a>@endif
        @endforeach
        @if($createCampuses)<button class="btn council-header-button council-add-button" type="button" data-council-add><i class="ti ti-user-plus me-1" aria-hidden="true"></i>Add Member</button>@endif
    </div></header>
    <div class="table-responsive"><table class="table council-member-table"><thead><tr><th>No.</th><th>Student Photo</th><th>Student Information</th><th>Leadership Position</th><th>Period of Service</th><th>Status</th><th>Action</th></tr></thead><tbody>
        @forelse($members as $member)
        @php
            $enrollment=$member->enrollment;$student=$enrollment?->student;
            $grade=trim(preg_replace('/^(?:Grade\s*|G(?=\d))/i','',$enrollment?->grade?->grade_short_name?:$enrollment?->grade?->grade??''));
            $class=trim($enrollment?->schoolClass?->class_name??'');$gradeClass=preg_match('/^\d/',$class)?$class:$grade.$class;
            $placement=implode(' - ',array_filter([$enrollment?->academicYear?->academic_year,$enrollment?->campus?->campus_name_en,$gradeClass,$enrollment?->session?->session_short_name?:$enrollment?->schoolGroup?->group_name]));
            $canEdit=in_array((int)$enrollment?->campus_id,$updateCampuses,true);$canDelete=in_array((int)$enrollment?->campus_id,$deleteCampuses,true);
        @endphp
        <tr>
            <td data-label="No."><span class="council-number">{{ $members->firstItem()+$loop->index }}</span></td>
            <td data-label="Student Photo"><span class="council-member-photo">@if($student?->photo_path)<img src="{{ asset('storage/'.$student->photo_path) }}" alt="{{ $student->full_name_en }}" loading="lazy" data-council-photo>@endif<i class="ti ti-user" aria-hidden="true" @if($student?->photo_path) hidden @endif></i></span></td>
            <td data-label="Student Information" class="council-member-info"><span class="badge bg-blue-lt">{{ $student?->student_id??'Not recorded' }}</span><strong lang="km">{{ $student?->full_name_kh?:'Khmer name not recorded' }}</strong><strong lang="en">{{ $student?->full_name_en?:'Student unavailable' }}</strong><small>{{ $placement }}</small></td>
            @php
                $positionKh=$positionList->firstWhere('name_en',$member->leadership_position)?->name_kh;
                $positionEn=$member->leadership_position;
                if($member->represented_campus){$positionKh='ដំណាងសាខា ('.$member->represented_campus_kh.')';$positionEn='Campus Representative ['.$member->represented_campus.']';}
                elseif($member->monitored_class){$positionKh=($positionKh?:'ប្រធានថ្នាក់').' ['.$member->monitored_class.']';$positionEn='Class Monitor ['.$member->monitored_class.']';}
            @endphp
            <td data-label="Leadership Position" class="council-position-names">@if($positionKh)<div lang="km">{{ $positionKh }}</div>@endif<div lang="en">{{ $positionEn }}</div></td>
            <td data-label="Period of Service"><span class="council-service-date"><i class="ti ti-calendar me-1" aria-hidden="true"></i>{{ $member->service_from->format('d M Y') }}</span><small>to {{ $member->service_to->format('d M Y') }}</small></td>
            <td data-label="Status"><span class="badge {{ $member->status==='active'?'bg-green-lt':'bg-secondary-lt' }}">{{ ucfirst($member->status) }}</span></td>
            <td data-label="Action"><div class="council-member-actions">
                @if($canEdit)<button type="button" class="btn btn-sm btn-outline-primary" data-council-edit="{{ json_encode(['url'=>route('student-council.update',$member),'enrollment_id'=>$member->enrollment_id,'label'=>implode(' | ',array_filter([$student?->student_id,$student?->full_name_kh,$student?->full_name_en])),'academic_year_id'=>$enrollment->academic_year_id,'campus_id'=>$enrollment->campus_id,'leadership_position'=>$member->leadership_position,'service_from'=>$member->service_from->toDateString(),'service_to'=>$member->service_to->toDateString(),'status'=>$member->status,'version'=>$member->version]) }}"><i class="ti ti-edit me-1" aria-hidden="true"></i>Edit</button>@endif
                @if($canDelete)<form method="post" action="{{ route('student-council.destroy',$member) }}" data-council-delete>@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $member->version }}"><button class="btn btn-sm btn-outline-danger"><i class="ti ti-trash me-1" aria-hidden="true"></i>Delete</button></form>@endif
                @if(!$canEdit&&!$canDelete)<small class="text-secondary">View only</small>@endif
            </div></td>
        </tr>
        @empty<tr><td colspan="7" class="text-center text-secondary py-5">No council members match these filters.</td></tr>@endforelse
    </tbody></table></div>
    <div class="p-3">{{ $members->links() }}</div>
</section>
