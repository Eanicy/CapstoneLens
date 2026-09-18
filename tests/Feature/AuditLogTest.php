<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_administrator_role_changes_are_recorded_and_visible_only_to_auditors(): void
    {
        $administrator = $this->userWithRole('administrator');
        $student = $this->userWithRole('student');
        $facultyRole = Role::query()->where('name', 'faculty')->firstOrFail();

        $this->actingAs($administrator)
            ->put(route('admin.users.update', $student), [
                'is_active' => 1,
                'roles' => [$facultyRole->id],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $administrator->id,
            'event' => 'user.access_updated',
            'auditable_type' => User::class,
            'auditable_id' => $student->id,
        ]);

        $this->actingAs($administrator)
            ->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertSee('User Access Updated');
        $this->actingAs($student)
            ->get(route('admin.audit-logs.index'))
            ->assertForbidden();
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', $role)->firstOrFail());

        return $user;
    }
}
