<p class="small text-secondary mt-2 mb-3">Main Menu → Submenu → Tabs &amp; Actions. Cross-campus viewing is read-only. New Referral remains restricted to assigned campuses for campus staff and permitted campuses for Central staff.</p>
@foreach($group['menu_groups'] as $menuKey=>$menu)
    @php
        $menuPermission=$menu['permission'];
        $menuId=$permissionPrefix.'-discipline-menu-'.$menuKey;
        $menuOn=$menuPermission?$assignedPermissions->contains('id',$menuPermission->id):$mainOn;
        $actionParent=$menuPermission?$menuId:$mainId;
        $menuIcon=\App\Support\StudentSupportPermissions::SECTIONS[$menuKey][1]??'ti-folders';
    @endphp
    <div class="permission-submenu mt-2" data-permission-module data-permission-module-label="{{ strtolower($menu['label']) }}" data-parent-permission="{{ $mainId }}">
        <div class="d-flex justify-content-between align-items-center gap-2 py-2 permission-module-header" data-permission-module-toggle>
            <span class="permission-submenu-label"><i class="ti {{ $menuIcon }} me-2" aria-hidden="true"></i>{{ $menu['label'] }} @if($menuPermission) @include('partials.permission-inheritance',['permissionId'=>$menuPermission->id]) @endif</span>
            <i class="ti ti-chevron-up permission-module-chevron" aria-hidden="true"></i>
            @if($menuPermission)
                <button type="button" class="status-toggle {{ $menuOn?'is-active':'' }}" data-permission-toggle data-permission-level="submenu" data-permission-id="{{ $menuId }}" data-permission-code="{{ $menuPermission->code }}" data-parent-permission="{{ $mainId }}" data-status="{{ $menuOn?1:0 }}" aria-label="{{ $menu['label'] }} access" aria-pressed="{{ $menuOn?'true':'false' }}" @if($inheritedPermissionIds->contains($menuPermission->id)) data-permission-inherited="true" disabled @endif>
                    <input type="checkbox" class="d-none" name="permissions[]" value="{{ $menuPermission->id }}" @checked($menuOn) @disabled($inheritedPermissionIds->contains($menuPermission->id))>
                    <span class="status-toggle-label">{{ $menuOn?'ON':'OFF' }}</span><span class="status-toggle-knob"></span>
                </button>
            @else
                <small class="text-secondary">Main access</small>
            @endif
        </div>
        @foreach($menu['tabs'] as $tabKey=>$tab)
            <div class="permission-tab border rounded my-2" data-permission-tab="{{ $tabKey }}">
                <div class="p-2 permission-tab-header"><strong class="small"><i class="ti ti-layout-list me-1" aria-hidden="true"></i>{{ $tab['label'] }}</strong></div>
                @if(isset($tab['note']))<p class="small text-secondary p-2 mb-0">{{ $tab['note'] }}</p>@endif
                @foreach($tab['actions'] as $action)
                    @include('partials.discipline-permission-action')
                @endforeach
            </div>
        @endforeach
    </div>
@endforeach
