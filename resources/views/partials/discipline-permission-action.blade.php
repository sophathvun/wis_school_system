@php
    $actionOn=$assignedPermissions->contains('id',$action->id);
    $dependency=\App\Support\StudentSupportPermissions::PARENTS[$action->action]??null;
@endphp
<div class="d-flex justify-content-between align-items-center gap-2 border-top py-2 px-3 permission-action" data-action-parent="{{ $actionParent }}">
    <span class="small text-secondary">{{ $action->name }} <small>({{ $action->code }})</small> @include('partials.permission-inheritance',['permissionId'=>$action->id])</span>
    <button type="button" class="status-toggle {{ $actionOn?'is-active':'' }}" data-permission-toggle data-permission-level="action" data-permission-code="{{ $action->code }}" data-parent-permission="{{ $actionParent }}" @if($dependency) data-requires-permission="student-discipline.{{ $dependency }}" @endif data-status="{{ $actionOn?1:0 }}" aria-label="{{ $action->name }}" aria-pressed="{{ $actionOn?'true':'false' }}" @if($inheritedPermissionIds->contains($action->id)) data-permission-inherited="true" disabled @endif>
        <input type="checkbox" class="d-none" name="permissions[]" value="{{ $action->id }}" @checked($actionOn) @disabled($inheritedPermissionIds->contains($action->id))>
        <span class="status-toggle-label">{{ $actionOn?'ON':'OFF' }}</span><span class="status-toggle-knob"></span>
    </button>
</div>
