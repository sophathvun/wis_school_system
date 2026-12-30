<section class="support-panel sd-policy sd-policy-{{ in_array($selectedSettingsTab??'',['category','issue','level','consequence'],true)?$selectedSettingsTab:'category' }}" data-discipline-policy data-policy-status-url="{{ route('student-discipline.policy.status') }}" data-policy-program="{{ $program }}" data-policy-campus="{{ $campus }}">
    <div class="support-panel-heading"><div><span class="sd-kicker">School-wide policy</span><h2 data-policy-heading>Discipline configuration</h2></div><div class="sd-policy-heading-actions"><div data-policy-category-actions data-policy-export-kind="category" @if(($selectedSettingsTab??'category')!=='category') hidden @endif>
        @foreach(['print'=>['ti-printer','Print'],'excel'=>['ti-file-spreadsheet','Excel'],'pdf'=>['ti-file-type-pdf','PDF']] as $format=>[$icon,$label])
            @if($permissions[$format==='print'?'print':'export'])<a class="btn btn-sm btn-outline-primary" href="{{ route('student-discipline.categories.export',['program'=>$program,'campus_id'=>$campus,'format'=>$format]) }}" @if($format==='print') target="_blank" rel="noopener" @endif><i class="ti {{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}</a>@endif
        @endforeach
    </div><div data-policy-issue-actions data-policy-export-kind="issue" @if(($selectedSettingsTab??'')!=='issue') hidden @endif>
        @foreach(['print'=>['ti-printer','Print'],'excel'=>['ti-file-spreadsheet','Excel'],'pdf'=>['ti-file-type-pdf','PDF']] as $format=>[$icon,$label])
            @if($permissions[$format==='print'?'print':'export'])<a class="btn btn-sm btn-outline-primary" href="{{ route('student-discipline.issues.export',['program'=>$program,'campus_id'=>$campus,'format'=>$format]) }}" @if($format==='print') target="_blank" rel="noopener" @endif><i class="ti {{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}</a>@endif
        @endforeach
    </div><div data-policy-level-actions data-policy-export-kind="level" @if(($selectedSettingsTab??'')!=='level') hidden @endif>
        @foreach(['print'=>['ti-printer','Print'],'excel'=>['ti-file-spreadsheet','Excel'],'pdf'=>['ti-file-type-pdf','PDF']] as $format=>[$icon,$label])
            @if($permissions[$format==='print'?'print':'export'])<a class="btn btn-sm btn-outline-primary" href="{{ route('student-discipline.levels.export',['program'=>$program,'campus_id'=>$campus,'format'=>$format]) }}" @if($format==='print') target="_blank" rel="noopener" @endif><i class="ti {{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}</a>@endif
        @endforeach
    </div><div data-policy-consequence-actions data-policy-export-kind="consequence" @if(($selectedSettingsTab??'')!=='consequence') hidden @endif>
        @foreach(['print'=>['ti-printer','Print'],'excel'=>['ti-file-spreadsheet','Excel'],'pdf'=>['ti-file-type-pdf','PDF']] as $format=>[$icon,$label])
            @if($permissions[$format==='print'?'print':'export'])<a class="btn btn-sm btn-outline-primary" href="{{ route('student-discipline.consequences.export',['program'=>$program,'campus_id'=>$campus,'format'=>$format]) }}" @if($format==='print') target="_blank" rel="noopener" @endif><i class="ti {{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}</a>@endif
        @endforeach
    </div><span class="badge bg-blue-lt">{{ strtoupper($program) }}</span>@if($canConfigurePolicy)<button type="button" class="btn btn-primary" data-policy-add aria-haspopup="dialog"><i class="ti ti-plus me-1" aria-hidden="true"></i>Add New</button>@endif</div></div>
    <div class="table-responsive"><table class="table sd-policy-table"><thead><tr><th data-policy-number-column scope="col">No.</th><th data-policy-category-column scope="col">Category Name</th><th data-policy-issue-column scope="col" hidden>Category</th><th data-policy-issue-column scope="col" hidden>Issues</th><th data-policy-level-column scope="col" hidden>Level</th><th data-policy-consequence-column scope="col" hidden>Consequence</th><th data-policy-code-heading scope="col">Order</th><th data-policy-level-column scope="col" hidden>Consequences</th><th data-policy-other-column scope="col" hidden>English / Khmer</th><th>Description</th><th>Status</th><th>Action</th></tr></thead><tbody>
    @php
        $categoryNumber=0;
        $issueNumber=0;
        $levelNumber=0;
        $consequenceNumber=0;
        $policyCategories=$disciplineOptions->where('kind','category')->keyBy('id');
        $sortedIssues=$disciplineOptions->where('kind','issue')->sortBy(fn($item)=>[
            $policyCategories->get($item->parent_id)?->sort_order??PHP_INT_MAX,
            $policyCategories->get($item->parent_id)?->id??PHP_INT_MAX,
            $item->sort_order,$item->id,
        ]);
        $issueCategoryColors=$sortedIssues->pluck('parent_id')->unique()->values()->mapWithKeys(fn($id,$index)=>[$id=>$index%2===0?'blue':'teal']);
        $policyList=$disciplineOptions->whereNotIn('kind',['issue','relationship'])->concat($sortedIssues);
    @endphp
    @foreach($policyList as $option)
    @php
        if($option->kind==='level'&&!isset($option->consequence_ids))$option->consequence_ids=json_encode($disciplineOptions->where('kind','consequence')->filter(fn($consequence)=>!json_decode($consequence->level_ids??'[]',true)||in_array($option->id,json_decode($consequence->level_ids??'[]',true),true))->pluck('id')->values()->all());
    @endphp
    <tr data-policy-row="{{ $option->kind }}" @if($option->kind!=='category') hidden @endif>@if($option->kind==='category')<td class="sd-category-number"><span class="sd-number-badge">{{ ++$categoryNumber }}</span></td><td class="sd-category-name"><strong lang="km">{{ $option->name_kh?:'—' }}</strong><small lang="en">{{ $option->name_en }}</small></td>@elseif($option->kind==='issue')
        @php($parentCategory=$policyCategories->get($option->parent_id))
        <td class="sd-category-number"><span class="sd-number-badge">{{ ++$issueNumber }}</span></td>
        <td class="sd-category-name"><strong lang="km">{{ $parentCategory?->name_kh?:'—' }}</strong><small lang="en">{{ $parentCategory?->name_en?:'—' }}</small></td>
        <td class="sd-category-name"><strong lang="km">{{ $option->name_kh?:'—' }}</strong><small lang="en">{{ $option->name_en }}</small></td>
        @elseif($option->kind==='level')
        <td class="sd-category-number"><span class="sd-number-badge">{{ ++$levelNumber }}</span></td><td><strong>{{ $option->name_en }}</strong>@if($option->name_kh)<small lang="km">{{ $option->name_kh }}</small>@endif</td>
        @elseif($option->kind==='consequence')
        <td class="sd-category-number"><span class="sd-number-badge">{{ ++$consequenceNumber }}</span></td><td><strong>{{ $option->name_en }}</strong>@if($option->name_kh)<small lang="km">{{ $option->name_kh }}</small>@endif</td>
        @endif<td><span class="badge bg-{{ $option->kind==='issue'?($issueCategoryColors->get($option->parent_id)??'blue'):'blue' }}-lt">{{ in_array($option->kind,['category','issue','level','consequence'])?$option->sort_order:$option->code }}</span></td>
        @if($option->kind==='level')
        <td><div class="d-flex flex-wrap gap-1">@forelse($disciplineOptions->where('kind','consequence')->whereIn('id',json_decode($option->consequence_ids??'[]',true)) as $assignedConsequence)<span class="badge bg-blue-lt">{{ $assignedConsequence->name_en }}@if($assignedConsequence->name_kh)<span lang="km"> / {{ $assignedConsequence->name_kh }}</span>@endif</span>@empty<span class="text-secondary">None assigned</span>@endforelse</div></td>
        @endif
        @if(!in_array($option->kind,['category','issue','level','consequence']))<td><strong>{{ $option->name_en }}</strong>@if($option->name_kh)<small lang="km">{{ $option->name_kh }}</small>@endif</td>@endif<td>@if(in_array($option->kind,['issue','consequence'],true)&&filled($option->description_kh??null))<div lang="km">{{ $option->description_kh }}</div>@endif{{ $option->description?:'Description not set' }}@if($option->kind==='consequence')<small>{{ $option->requires_approval?'Approval required':'No approval required' }} &middot; {{ $option->requires_document?'Document required':'Document optional' }}</small>@endif</td><td><button type="button" class="status-toggle {{ $option->active?'is-active':'' }}" data-policy-status data-option-id="{{ $option->id }}" data-version="{{ $option->version }}" data-status="{{ $option->active?1:0 }}" data-option-name="{{ $option->name_en }}" aria-pressed="{{ $option->active?'true':'false' }}" aria-label="Set {{ $option->name_en }} status {{ $option->active?'inactive':'active' }}" @disabled(!$canConfigurePolicy) @if(!$canConfigurePolicy) title="Central policy permission required" @endif><span class="status-toggle-label">{{ $option->active?'ON':'OFF' }}</span><span class="status-toggle-knob"></span></button></td><td>@if($canConfigurePolicy)<button type="button" class="btn btn-sm btn-outline-primary" data-policy-edit data-option="{{ json_encode($option,JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) }}">Edit</button>@else<span class="text-secondary small">Central managed</span>@endif</td></tr>@endforeach
    </tbody></table></div>
    <input type="hidden" id="discipline-category-page-size" value="25">
    <div id="discipline-category-pagination" aria-label="Issue category pagination"></div>
    <input type="hidden" id="discipline-issue-page-size" value="25">
    <div id="discipline-issue-pagination" aria-label="Specific issue pagination" hidden></div>
    @if($canConfigurePolicy)
    <div class="modal modal-blur fade sd-policy-modal" id="disciplinePolicyModal" tabindex="-1" aria-labelledby="disciplinePolicyModalTitle" aria-hidden="true" data-policy-modal @if(old('_form')==='policy' && $errors->any()) data-policy-reopen @endif><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
        <div class="modal-header"><div><span class="sd-kicker">School-wide policy</span><h2 class="modal-title" id="disciplinePolicyModalTitle" data-policy-modal-title>Add new option</h2></div><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <form method="post" action="{{ route('student-discipline.policy.save') }}" data-policy-form>@csrf<input type="hidden" name="_form" value="policy"><input type="hidden" name="program" value="{{ $program }}"><input type="hidden" name="campus_id" value="{{ $campus }}"><input type="hidden" name="option_id" value="{{ old('_form')==='policy'?old('option_id'):'' }}"><input type="hidden" name="version" value="{{ old('_form')==='policy'?old('version'):'' }}">
            <div class="modal-body">
                @if(old('_form')==='policy' && $errors->any())<div class="alert alert-danger" role="alert"><strong>Please check the form.</strong><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
            <div class="sd-form-grid">
                <input type="hidden" name="kind" value="{{ old('_form')==='policy'?old('kind','category'):'category' }}">
                @include('student-support.discipline-field',['fieldPrefix'=>'policy','name'=>'code','label'=>'Stable code','required'=>true,'max'=>40])
                @include('student-support.discipline-field',['fieldPrefix'=>'policy','name'=>'name_en','label'=>'English name','required'=>true,'max'=>200])
                @include('student-support.discipline-field',['fieldPrefix'=>'policy','name'=>'name_kh','label'=>'Khmer name','max'=>200])
                @include('student-support.discipline-field',['fieldPrefix'=>'policy','name'=>'parent_id','label'=>'Parent category (specific issues)','type'=>'select','options'=>$disciplineOptions->where('kind','category')])
                @include('student-support.discipline-field',['fieldPrefix'=>'policy','name'=>'consequence_ids','label'=>'Consequences','type'=>'select','multiple'=>true,'options'=>$disciplineOptions->where('kind','consequence')])
                @include('student-support.discipline-field',['fieldPrefix'=>'policy','name'=>'sort_order','label'=>'Display order','type'=>'number','min'=>0,'value'=>1,'required'=>true])
                <div class="sd-wide" data-policy-khmer-description @if(!in_array($selectedSettingsTab??'',['issue','consequence'],true)) hidden @endif>@include('student-support.discipline-field',['fieldPrefix'=>'policy','name'=>'description_kh','label'=>'Description (Khmer)','type'=>'textarea','wide'=>true])</div>
                @include('student-support.discipline-field',['fieldPrefix'=>'policy','name'=>'description','label'=>'Description / school policy','type'=>'textarea','wide'=>true])
                @include('student-support.discipline-field',['fieldPrefix'=>'policy','name'=>'level_ids','label'=>'Allowed levels (consequences)','type'=>'select','multiple'=>true,'options'=>$disciplineOptions->where('kind','level')])
                <div class="sd-policy-form-status"><label id="policy-active-label">Status</label><input type="hidden" name="active" value="{{ old('_form')==='policy'?old('active',1):1 }}"><button type="button" class="status-toggle" data-policy-form-status aria-labelledby="policy-active-label" aria-pressed="false"><span class="status-toggle-label">OFF</span><span class="status-toggle-knob"></span></button></div>
                @include('student-support.discipline-field',['fieldPrefix'=>'policy','name'=>'requires_approval','label'=>'Requires approval','type'=>'select','options'=>[1=>'Yes',0=>'No'],'value'=>0])
                @include('student-support.discipline-field',['fieldPrefix'=>'policy','name'=>'requires_document','label'=>'Requires supporting document','type'=>'select','options'=>[1=>'Yes',0=>'No'],'value'=>0])
            </div>
            <p class="form-hint" data-policy-hint>Leave allowed levels empty to allow any configured level. Existing codes cannot be renamed or deleted.</p>
            </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit" data-policy-submit>Save configuration</button></div>
        </form>
    </div></div></div>
    @else<p class="form-hint mt-3">Policy changes require Central access and the Manage school-wide discipline configuration permission.</p>@endif
</section>
