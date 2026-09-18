<?php

namespace Tests\Feature;

use App\Models\Proposal;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RoleDashboardTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_student_dashboard_shows_only_the_students_proposals(): void
    {
        $student = $this->userWithRole('student');
        $otherStudent = $this->userWithRole('student');
        Proposal::create(['owner_id' => $student->id, 'title' => 'My dashboard proposal']);
        Proposal::create(['owner_id' => $otherStudent->id, 'title' => 'Other dashboard proposal']);

        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('My dashboard proposal')
            ->assertDontSee('Other dashboard proposal')
            ->assertDontSee('Administrator dashboard');
    }

    public function test_administrator_can_manage_user_roles_but_students_cannot(): void
    {
        $administrator = $this->userWithRole('administrator');
        $student = $this->userWithRole('student');
        $facultyRole = Role::query()->where('name', 'faculty')->firstOrFail();

        $this->actingAs($student)->get(route('admin.users.index'))->assertForbidden();

        $this->actingAs($administrator)
            ->put(route('admin.users.update', $student), [
                'is_active' => 1,
                'roles' => [$facultyRole->id],
            ])
            ->assertRedirect();

        $this->assertTrue($student->fresh()->hasRole('faculty'));
        $this->assertFalse($student->fresh()->hasRole('student'));
    }

    public function test_administrator_cannot_remove_their_own_administrator_access(): void
    {
        $administrator = $this->userWithRole('administrator');
        $studentRole = Role::query()->where('name', 'student')->firstOrFail();

        $this->actingAs($administrator)
            ->from(route('admin.users.index'))
            ->put(route('admin.users.update', $administrator), [
                'is_active' => 1,
                'roles' => [$studentRole->id],
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasErrors('roles');

        $this->assertTrue($administrator->fresh()->hasRole('administrator'));
    }

    public function test_deactivated_account_is_logged_out_before_accessing_any_protected_page(): void
    {
        $student = $this->userWithRole('student', ['is_active' => false]);

        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_deactivated_account_receives_a_json_forbidden_response_for_async_requests(): void
    {
        $student = $this->userWithRole('student', ['is_active' => false]);

        $this->actingAs($student)
            ->getJson(route('similarity-result'))
            ->assertForbidden()
            ->assertJsonPath('message', 'This account has been deactivated. Please contact an administrator.');

        $this->assertGuest();
    }

    public function test_user_can_update_profile_and_password_with_current_password(): void
    {
        $student = $this->userWithRole('student', ['password' => Hash::make('current-password')]);

        $this->actingAs($student)
            ->put(route('profile.update'), ['name' => 'Updated Student', 'email' => 'updated@example.test'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['id' => $student->id, 'name' => 'Updated Student', 'email' => 'updated@example.test']);

        $this->actingAs($student->fresh())
            ->put(route('profile.password.update'), [
                'current_password' => 'current-password',
                'password' => 'new-secure-password',
                'password_confirmation' => 'new-secure-password',
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('new-secure-password', $student->fresh()->password));
    }

    private function userWithRole(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->roles()->attach(Role::query()->where('name', $role)->firstOrFail());

        return $user;
    }
}
