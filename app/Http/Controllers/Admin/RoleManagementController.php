<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Services\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RoleManagementController extends Controller
{
    public function index(): View
    {
        return view('admin.roles.index', [
            'roles' => Role::query()->with('permissions')->orderBy('label')->get(),
            'permissions' => Permission::query()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Role $role, AuditLogger $audit): RedirectResponse
    {
        $validated = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ]);
        $before = $role->permissions()->pluck('name')->sort()->values()->all();

        // Administrators retain every defined permission. This protects the
        // recovery path for account, role, and audit-log administration.
        $permissionIds = $role->name === 'administrator'
            ? Permission::query()->pluck('id')->all()
            : array_map('intval', $validated['permissions'] ?? []);
        $role->permissions()->sync($permissionIds);
        $after = $role->permissions()->pluck('name')->sort()->values()->all();

        $audit->record($request, 'role.permissions_updated', $role, [
            'role' => $role->name,
            'before' => $before,
            'after' => $after,
        ]);

        $message = $role->name === 'administrator'
            ? 'Administrator permissions remain set to every available permission.'
            : "Updated {$role->label} permissions.";

        return back()->with('success', $message);
    }
}
