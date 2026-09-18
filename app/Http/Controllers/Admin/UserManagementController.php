<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class UserManagementController extends Controller
{
    public function index(): View
    {
        return view('admin.users.index', [
            'users' => User::query()->with('roles')->orderBy('name')->paginate(20),
            'roles' => Role::query()->orderBy('label')->get(),
        ]);
    }

    public function update(Request $request, User $user, AuditLogger $audit): RedirectResponse
    {
        $this->authorize('update', $user);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['integer', 'exists:roles,id'],
        ]);

        $roleIds = array_map('intval', $validated['roles']);

        if ($user->is($request->user()) && (! $validated['is_active'] || ! in_array(
            Role::query()->where('name', 'administrator')->value('id'),
            $roleIds,
            true,
        ))) {
            return back()->withErrors(['roles' => 'You cannot deactivate yourself or remove your own Administrator role.']);
        }

        $before = [
            'is_active' => $user->is_active,
            'roles' => $user->roles->pluck('name')->sort()->values()->all(),
        ];
        $user->update(['is_active' => (bool) $validated['is_active']]);
        $user->roles()->sync($roleIds);
        $after = [
            'is_active' => $user->is_active,
            'roles' => $user->roles()->pluck('name')->sort()->values()->all(),
        ];
        $audit->record($request, 'user.access_updated', $user, ['before' => $before, 'after' => $after]);

        return back()->with('success', "Updated {$user->name}'s account access.");
    }
}
