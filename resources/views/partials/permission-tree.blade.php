@php
    $permissionSources = $userPermissionState['sources'] ?? [];
    $inheritedPermissionIds = collect($userPermissionState['inherited_ids'] ?? []);
    if (isset($userPermissionState)) {
        $assignedPermissions = $userPermissionState['permissions'];
        $fullAccess = $userPermissionState['full_access'];
        $fullAccessLocked = ($fullAccessLocked ?? false) || $userPermissionState['inherited_full_access'];
    }
@endphp
@foreach (array_intersect($userPermissionState['direct_ids'] ?? [], $userPermissionState['inherited_ids'] ?? []) as $directPermissionId)
    <input type="hidden" name="permissions[]" value="{{ $directPermissionId }}">
@endforeach
@if(($permissionPrefix??'')==='department')<div class="permission-department-toolbar">@endif
@include('partials.full-access-toggle', [
    'fullAccess' => $fullAccess ?? false,
    'fullAccessLocked' => $fullAccessLocked ?? false,
])
@php($mainMenuIcons = ['administrator' => 'ti-shield-lock', 'communication' => 'ti-messages', 'settings' => 'ti-settings', 'pr-request' => 'ti-shopping-cart', 'students' => 'ti-user', 'dashboard' => 'ti-dashboard'])
@php($submenuIcons = ['users' => 'ti-users', 'departments' => 'ti-building-community', 'positions' => 'ti-briefcase', 'roles' => 'ti-shield', 'dashboard-templates' => 'ti-layout-dashboard', 'notifications' => 'ti-bell', 'chat' => 'ti-message-circle', 'academic-years' => 'ti-calendar', 'grades' => 'ti-school', 'classes' => 'ti-door', 'sessions' => 'ti-clock', 'education-levels' => 'ti-school', 'programs' => 'ti-books', 'school-info' => 'ti-building-community', 'locations' => 'ti-map-pin', 'occupations' => 'ti-briefcase', 'academic-tracks' => 'ti-route', 'withdrawal-reasons' => 'ti-user-minus', 'student-document-types' => 'ti-file-description', 'branding' => 'ti-palette', 'database-backups' => 'ti-database', 'students.search' => 'ti-search', 'students.enrollment' => 'ti-user-plus', 'families' => 'ti-users-group', 'students.promotion' => 'ti-arrows-transfer-up', 'students.transfer' => 'ti-arrows-left-right', 'students.graduation' => 'ti-certificate', 'student-reentry' => 'ti-user-check', 'student-documents' => 'ti-files', 'student-data-transfer' => 'ti-file-import'])
<div class="row g-3 align-items-start mb-3">
@php($mainMenuIcons['hrm']='ti-users-group')
@php($mainMenuIcons['program-workspaces']='ti-books')
@php($mainMenuIcons['gep-settings']='ti-settings')
@php($mainMenuIcons['gep-students']='ti-users')
@foreach(\App\Support\GepAcademicPermissions::MENUS as $gepAcademicKey=>$gepAcademicMenu)
@php($mainMenuIcons['gep-'.$gepAcademicKey]=$gepAcademicMenu['icon'])
@endforeach
@php($mainMenuIcons['gep-reports']='ti-report-analytics')
@foreach(\App\Support\GepReportPermissions::SECTIONS as $gepReportKey=>$gepReportSection)
@php($submenuIcons['gep-reports.'.$gepReportKey]=$gepReportSection['icon'])
@endforeach
@foreach(\App\Support\GepStudentPermissions::SECTIONS as $gepStudentKey=>$gepStudentSection)
@php($submenuIcons['gep-students.'.$gepStudentKey]=$gepStudentSection['icon'])
@endforeach
@foreach(\App\Support\GepSettingsPermissions::SECTIONS as $gepSettingKey=>$gepSettingSection)
@php($submenuIcons['gep-settings.'.$gepSettingKey]=$gepSettingSection['icon'])
@endforeach
@php($mainMenuIcons['photo-editor']='ti-photo-edit')
@php($mainMenuIcons['registrar-doc']='ti-folders')
@php($mainMenuIcons['wmi-management']='ti-trophy')
@php($mainMenuIcons['financial-management']='ti-building-bank')
@php($mainMenuIcons['student-discipline']='ti-shield-checkered')
@php($submenuIcons=array_merge($submenuIcons,['financial-management.school-fee'=>'ti-cash','financial-management.invoices'=>'ti-file-invoice','financial-management.payments'=>'ti-credit-card-pay','financial-management.expenses'=>'ti-receipt-2','reports.hrm'=>'ti-users-group','reports.financial'=>'ti-report-money']))
@foreach(\App\Http\Controllers\WmiManagementController::SECTIONS as $wmiKey=>$wmiSection)
@php($submenuIcons['wmi-management.'.$wmiKey]=$wmiSection['icon'])
@endforeach
@php($mainMenuIcons['g12-national-exams']='ti-certificate')
@foreach(\App\Support\G12NationalExamPermissions::ICONS as $section=>$icon)
    @php($submenuIcons['g12-national-exams.'.$section]=$icon)
@endforeach
@php($submenuIcons['western-scholarship']='ti-award')
@php($submenuIcons['student-photo-import']='ti-photo-up')
@php($submenuIcons['hrm-staff-data']='ti-file-import')
@php($submenuIcons=array_merge($submenuIcons,['staff'=>'ti-id-badge-2','hrm-settings'=>'ti-settings','hrm-staff-attendance'=>'ti-user-check','hrm-payroll'=>'ti-cash-banknote','hrm-leave-requests'=>'ti-calendar-minus','hrm-performance-reviews'=>'ti-chart-bar','hrm-staff-reports'=>'ti-report-analytics']))
@php($mainMenuIcons['hrm']='ti-users-group')
@php($submenuIcons=array_merge($submenuIcons,['staff'=>'ti-id-badge-2','hrm-settings'=>'ti-settings','hrm-staff-attendance'=>'ti-user-check','hrm-payroll'=>'ti-cash-banknote','hrm-leave-requests'=>'ti-calendar-minus','hrm-performance-reviews'=>'ti-chart-bar','hrm-staff-reports'=>'ti-report-analytics']))
@php($permissionUser = $permissionUser ?? ($listedUser ?? ($selectedUser ?? null)))
@if (($showCampusAssignment ?? false) && $permissionUser)
    <div class="col-md-6">
        @if ($permissionUser->is_global)
            <div class="form-control bg-light">All Campuses (Global Administrator)</div>
        @else
            <div class="permission-campus-picker {{ $permissionUser->campuses->isNotEmpty() ? 'has-value' : '' }}" data-campus-picker>
                <button type="button" class="permission-campus-picker-toggle" data-campus-picker-toggle
                    aria-expanded="false">
                    <span class="permission-campus-picker-field-label">Campus Assignment</span>
                    <span data-campus-picker-label>{{ $permissionUser->campuses->pluck('campus_name_en')->join(', ') }}</span>
                    <i class="ti ti-chevron-down"></i>
                </button>
                <div class="permission-campus-picker-menu d-none" data-campus-picker-menu>
                    <div class="input-icon">
                        <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                        <input type="search" class="form-control" placeholder="Search campuses" data-campus-picker-search>
                    </div>
                    <div class="permission-campus-picker-results" data-campus-picker-results>
                        @foreach ($campuses ?? collect() as $campus)
                            <label class="permission-campus-picker-option" data-campus-name="{{ strtolower($campus->campus_name_en) }}">
                                <input type="checkbox" class="form-check-input me-2" name="campuses[]" value="{{ $campus->id }}"
                                    @checked($permissionUser->campuses->contains($campus->id))>
                                <span>{{ $campus->campus_name_en }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif
    </div>
@endif
<div class="permission-module-search {{ ($showCampusAssignment ?? false) ? 'col-md-6' : 'col-md-12' }}">
    <div class="input-icon"><span class="input-icon-addon"><i class="ti ti-search"></i></span><input type="search"
            class="form-control" data-permission-module-search placeholder="Search main modules or actions..."></div>
</div>
</div>
@if(($permissionPrefix??'')==='department')</div>@endif
@php($gepPermissionGroups = collect($permissionHierarchy)->filter(fn($group,$key)=>$key==='program-workspaces' || str_starts_with($key,'gep-')))
@php($otherPermissionGroups = collect($permissionHierarchy)->except($gepPermissionGroups->keys()->all()))
@foreach (['gep'=>$gepPermissionGroups,'other'=>$otherPermissionGroups] as $permissionSection => $permissionSectionGroups)
@if ($permissionSectionGroups->isNotEmpty())
@if ($permissionSection==='gep')
<section class="card permission-program-card mb-3" data-gep-permission-card aria-label="General English Program (GEP)">
    <div class="card-header permission-program-card-header"><h2 class="card-title mb-0"><i class="ti ti-books me-2" aria-hidden="true"></i>General English Program (GEP)</h2></div>
    <div class="card-body">
        <p class="text-secondary small mb-3">Set program access and GEP permissions here. Program Workspaces also controls access to WIS for staff who manage both programs.</p>
@endif
<div class="permission-modules-layout">
    @foreach ($permissionSectionGroups as $groupKey => $group)
        @php($main = $group['permission'])
        @if ($main)
            @php($mainId = $permissionPrefix . '-main-' . $groupKey)
            @php($mainOn = $assignedPermissions->contains('id', $main->id))
            <div class="col-md-6">
                <div class="border rounded p-3" data-permission-group
                    data-permission-group-label="{{ strtolower($group['label'] . ' ' . ($group['description'] ?? '') . ($permissionSection==='gep' ? ' General English Program GEP' : '')) }}">
                    <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-2 permission-main-box-header">
                        <span class="fw-bold fs-5 permission-main-menu"><i
                                class="ti {{ $mainMenuIcons[$groupKey] ?? 'ti-menu-2' }} me-2"></i>{{ strtoupper($group['label']) }} @include('partials.permission-inheritance', ['permissionId' => $main->id])</span>
                        <button type="button" class="status-toggle {{ $mainOn ? 'is-active' : '' }}"
                            data-permission-toggle data-permission-level="main" data-permission-id="{{ $mainId }}"
                            data-permission-code="{{ $main->code }}"
                            @if($inheritedPermissionIds->contains($main->id)) data-permission-inherited="true" disabled @endif
                            data-status="{{ $mainOn ? 1 : 0 }}" aria-pressed="{{ $mainOn ? 'true' : 'false' }}">
                            <span class="status-toggle-label">{{ $mainOn ? 'ON' : 'OFF' }}</span><span
                                class="status-toggle-knob"></span>
                        </button>
                    </div>
                    @if ($group['description'] ?? null)
                        <p class="small text-secondary mb-0">{{ $group['description'] }}</p>
                    @endif
                    @if($group['modules_label'] ?? null)
                        <div class="fw-bold mt-3 mb-1">{{ $group['modules_label'] }}</div>
                    @endif
                    @if($groupKey==='student-discipline' && isset($group['menu_groups']))
                        @include('partials.discipline-permission-menus')
                    @else
                    @foreach ($group['modules'] as $moduleKey => $module)
                        @php($submenuId = $permissionPrefix . '-submenu-' . str_replace(['.', '-'], '_', $moduleKey))
                        @php($submenuOn = $assignedPermissions->contains('id', $module['permission']->id))
                        <div class="permission-submenu" data-permission-module
                            data-permission-module-label="{{ strtolower($module['label']) }}"
                            data-parent-permission="{{ $mainId }}">
                            <div class="d-flex justify-content-between align-items-center py-2 permission-module-header"
                                data-permission-module-toggle>
                                <span class="permission-submenu-label"><i
                                        class="ti {{ $submenuIcons[$moduleKey] ?? 'ti-point' }} me-2"></i>{{ strtoupper($module['label']) }} @include('partials.permission-inheritance', ['permissionId' => $module['permission']->id])</span>
                                @if ($module['actions']->isNotEmpty())
                                    <i class="ti ti-chevron-up permission-module-chevron" aria-hidden="true"></i>
                                @endif
                                <button type="button" class="status-toggle {{ $submenuOn ? 'is-active' : '' }}"
                                    data-permission-toggle data-permission-level="submenu"
                                    data-permission-id="{{ $submenuId }}"
                                    @if($inheritedPermissionIds->contains($module['permission']->id)) data-permission-inherited="true" disabled @endif
                                    data-permission-code="{{ $module['permission']->code }}"
                                    @if($moduleKey==='student-photo-import') data-requires-permission="students.enrollment.view" @elseif($moduleKey==='hrm-staff-data') data-requires-permissions="hrm-settings.view,staff.view" @elseif(in_array($moduleKey,['departments','positions'],true)) data-requires-permission="hrm-settings.view" @endif
                                    data-permission-code="{{ $module['permission']->code }}"
                                    @if(in_array($moduleKey,['departments','positions'],true)) data-requires-permission="hrm-settings.view" @endif
                                    data-parent-permission="{{ $mainId }}"
                                    data-status="{{ $submenuOn ? 1 : 0 }}"
                                    aria-pressed="{{ $submenuOn ? 'true' : 'false' }}">
                                    <span class="status-toggle-label">{{ $submenuOn ? 'ON' : 'OFF' }}</span><span
                                        class="status-toggle-knob"></span>
                                </button>
                            </div>
                            @if ($moduleKey === 'students.enrollment')
                                <p class="small text-secondary mt-2 mb-1">Campus staff: edit/delete only their campus students. Central/global staff: all campuses, with permission. Bulk Upload Student Photos has its own submenu permission below Import / Export Data. Student documents use the Student Documents permissions below. Enrollment changes use Transfer Student.</p>
                            @endif
                            @if ($moduleKey === 'student-photo-import')
                                <p class="small text-secondary mt-2 mb-1">Upload, preview and confirm student photos, including replacing existing photos. Requires Student Enrollment view access. Campus staff: their campus students; Central/global staff: all campuses, with permission.</p>
                            @endif
                            @if ($moduleKey === 'summer-school')
                                <p class="small text-secondary mt-2 mb-1">Campus staff can filter and register students at all campuses. Edit, delete and Continue at Western require permission for their campus students. Central/global staff can act across campuses with permission.</p>
                            @endif
                            @if ($moduleKey === 'families')
                                <p class="small text-secondary mt-2 mb-1">Families are shared across campuses. Campus staff can edit families with a currently enrolled child in their campus and link/unlink only their campus students. Central/global staff can manage all families with permission. Status and deletion are central only; linked families cannot be deleted.</p>
                            @endif
                            @if($moduleKey==='western-scholarship')
                                @include('partials.scholarship-permission-tabs')
                            @elseif(str_starts_with($moduleKey,'wmi-management.') && isset($module['tabs']))
                                @include('partials.wmi-permission-tabs')
                            @else
                            @foreach ($module['actions'] as $action)
                                @php($actionOn = $assignedPermissions->contains('id', $action->id))
                                @php($skippingParent = $moduleKey==='student-skipping-grade' ? (\App\Support\StudentSkippingGradePermissions::PARENTS[$action->action]??null) : null)
                                @php($scholarshipParent = $moduleKey==='western-scholarship' ? (\App\Support\ScholarshipPermissions::PARENTS[$action->action]??null) : null)
                                <div class="d-flex justify-content-between align-items-center border-top py-2 ps-3 permission-action"
                                    data-action-parent="{{ $submenuId }}">
                                    <span class="small text-secondary">{{ $action->name }}
                                        <small>({{ $action->code }})</small> @include('partials.permission-inheritance', ['permissionId' => $action->id])</span>
                                    <button type="button" class="status-toggle {{ $actionOn ? 'is-active' : '' }}"
                                        data-permission-toggle data-permission-level="action"
                                        data-permission-code="{{ $action->code }}"
                                        @if($inheritedPermissionIds->contains($action->id)) data-permission-inherited="true" disabled @endif
                                        @if($skippingParent) data-requires-permission="student-skipping-grade.{{ $skippingParent }}" @elseif($scholarshipParent) data-requires-permission="western-scholarship.{{ $scholarshipParent }}" @elseif($moduleKey==='hrm-staff-data' && $action->action==='import') data-requires-permission="staff.create" @endif
                                        data-parent-permission="{{ $submenuId }}"
                                        data-status="{{ $actionOn ? 1 : 0 }}"
                                        aria-pressed="{{ $actionOn ? 'true' : 'false' }}">
                                        <input type="checkbox" class="d-none" name="permissions[]"
                                            value="{{ $action->id }}" @checked($actionOn) @disabled($inheritedPermissionIds->contains($action->id))>
                                        <span class="status-toggle-label">{{ $actionOn ? 'ON' : 'OFF' }}</span><span
                                            class="status-toggle-knob"></span>
                                    </button>
                                </div>
                            @endforeach
                            @endif
                            <input type="checkbox" class="d-none" name="permissions[]"
                                value="{{ $module['permission']->id }}" @checked($submenuOn)
                                data-permission-input="{{ $submenuId }}" @disabled($inheritedPermissionIds->contains($module['permission']->id))>
                        </div>
                    @endforeach
                    @endif
                    @foreach (($groupKey==='student-discipline' && isset($group['menu_groups']))?collect():$group['actions'] as $action)
                        @php($actionOn = $assignedPermissions->contains('id', $action->id))
                        <div class="d-flex justify-content-between align-items-center border-top py-2 permission-action"
                            data-action-parent="{{ $mainId }}">
                            <span class="small text-secondary">{{ $action->name }}
                                <small>({{ $action->code }})</small> @include('partials.permission-inheritance', ['permissionId' => $action->id])</span>
                            <button type="button" class="status-toggle {{ $actionOn ? 'is-active' : '' }}"
                                data-permission-toggle data-permission-level="action"
                                data-permission-code="{{ $action->code }}"
                                @if($inheritedPermissionIds->contains($action->id)) data-permission-inherited="true" disabled @endif
                                data-parent-permission="{{ $mainId }}" data-status="{{ $actionOn ? 1 : 0 }}"
                                aria-pressed="{{ $actionOn ? 'true' : 'false' }}">
                                <input type="checkbox" class="d-none" name="permissions[]" value="{{ $action->id }}"
                                    @checked($actionOn) @disabled($inheritedPermissionIds->contains($action->id))>
                                <span class="status-toggle-label">{{ $actionOn ? 'ON' : 'OFF' }}</span><span
                                    class="status-toggle-knob"></span>
                            </button>
                        </div>
                    @endforeach
                    <input type="checkbox" class="d-none" name="permissions[]" value="{{ $main->id }}"
                        @checked($mainOn) data-permission-input="{{ $mainId }}" @disabled($inheritedPermissionIds->contains($main->id))>
                </div>
            </div>
        @endif
    @endforeach
</div>
@if ($permissionSection==='gep')
    </div>
</section>
@endif
@endif
@endforeach
