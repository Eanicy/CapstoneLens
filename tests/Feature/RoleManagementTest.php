<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_administrator_can_update_a_non_administrator_role_and_the_change_is_audited(): void
    {
        $administrator = $this->userWithRole('administrator');
        $faculty = Role::query()->where('name', 'faculty')->firstOrFail();
        $viewManuscript = Permission::query()->where('name', 'manuscript.view')->firstOrFail();

        $this->actingAs($administrator)
            ->put(route('admin.roles.update', $faculty), ['permissions' => [$viewManuscript->id]])
            ->assertRedirect();

        $this->assertTrue($faculty->fresh()->permissions->contains('name', 'manuscript.view'));
        $this->assertFalse($faculty->fresh()->permissions->contains('name', 'proposal.review-assigned'));
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $administrator->id,
            'event' => 'role.permissions_updated',
            'auditable_type' => Role::class,
            'auditable_id' => $faculty->id,
        ]);
    }

    public function test_administrator_role_retains_all_permissions_even_if_an_empty_selection_is_submitted(): void
    {
        $administrator = $this->userWithRole('administrator');
        $administratorRole = Role::query()->where('name', 'administrator')->firstOrFail();

        $this->actingAs($administrator)
            ->put(route('admin.roles.update', $administratorRole), [])
            ->assertRedirect();

        $this->assertSame(Permission::query()->count(), $administratorRole->fresh()->permissions()->count());
    }

    public function test_users_without_role_management_permission_are_forbidden(): void
    {
        $student = $this->userWithRole('student');

        $this->actingAs($student)
            ->get(route('admin.roles.index'))
            ->assertForbidden();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', $role)->firstOrFail());

        return $user;
    }
}
