@php($superAdmin = $listedUser->roles->contains(fn($item) => $item->code === 'super-admin' && (int)$item->status === 1))
<div class="card border shadow-sm my-2">
    <div class="card-header py-2"><span class="fw-semibold">Assign Permissions for {{ $listedUser->username }}</span></div>
    <form method="POST" action="{{ route('access-management.staff.save') }}" data-permission-form>
        @csrf
        <input type="hidden" name="user_id" value="{{ $listedUser->id }}">
        <div class="card-body py-3">
            <div class="text-secondary small mb-3">Role and department permissions appear ON with their source. Change inherited permissions in the role or department; add extra permissions here. Campus restrictions still apply.</div>
            @include('partials.permission-tree', [
                'userPermissionState' => $userPermissionState,
                'permissionUser' => $listedUser,
                'assignedPermissions' => $listedUser->permissionOverrides,
                'permissionPrefix' => 'inline-user-' . $listedUser->id,
                'fullAccess' => $superAdmin,
                'fullAccessLocked' => $superAdmin,
                'showCampusAssignment' => true,
            ])
        </div>
        <div class="card-footer text-end"><button class="btn btn-primary">Save User Permissions</button></div>
    </form>
</div>
