<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Collection;

/** Reuse grants within one HTTP request, never across requests or users. */
class RequestUserAccess
{
    private ?Collection $roles = null;
    private ?array $overrides = null;
    private ?array $department = null;
    private ?Collection $rolePermissions = null;
    private array $campuses = [];

    public function __construct(private User $user) {}

    private function roles(): Collection
    {
        return $this->roles ??= $this->user->roles()->get();
    }

    public function superAdmin(): bool
    {
        return $this->roles()->contains(fn($role) => $role->code === 'super-admin' && (int)$role->status === 1);
    }

    public function globalRole(bool $activeOnly): bool
    {
        return $this->roles()->contains(fn($role) => $role->is_global && (!$activeOnly || (int)$role->status === 1));
    }

    private function overrides(): array
    {
        return $this->overrides ??= array_fill_keys($this->user->permissionOverrides()->wherePivot('allowed', true)->pluck('code')->all(), true);
    }

    private function department(): array
    {
        if ($this->department === null) {
            $department = $this->user->department_id ? $this->user->department()->first() : null;
            $this->department = array_fill_keys($department?->permissions()->pluck('code')->all() ?? [], true);
        }
        return $this->department;
    }

    private function rolePermissions(): Collection
    {
        if ($this->rolePermissions === null) {
            $roles = $this->roles()->filter(fn($role) => (int)$role->status === 1);
            $roles->load('permissions');
            $this->rolePermissions = $roles;
        }
        return $this->rolePermissions;
    }

    public function campus(int $id): bool
    {
        return $this->campuses[$id] ??= ($this->superAdmin() || $this->user->is_global || $this->globalRole(true)
            ? \App\Models\SchoolInfo::query()->whereKey($id)->where('status', 1)->exists()
            : $this->user->campuses()->whereKey($id)->where('tb_school_info.status', 1)->exists());
    }

    public function allows(string $permission, ?int $campus): bool
    {
        if ($this->superAdmin() || isset($this->overrides()[$permission])) return true;
        if (isset($this->department()[$permission]) && ($this->user->is_global || ($campus && $this->campus($campus)))) return true;
        return $this->rolePermissions()->contains(fn($role) =>
            ($role->is_global || ($campus === null ? $role->pivot->campus_id === null : $role->pivot->campus_id !== null && (int)$role->pivot->campus_id === $campus)
                || ($this->user->is_global && $role->pivot->campus_id === null))
            && $role->permissions->contains('code', $permission));
    }

    public function photoEditor(): bool
    {
        $permission = 'photo-editor.view';
        return $this->superAdmin() || isset($this->overrides()[$permission]) || isset($this->department()[$permission])
            || $this->rolePermissions()->contains(fn($role) => $role->permissions->contains('code', $permission));
    }
}
