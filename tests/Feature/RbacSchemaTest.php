<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class RbacSchemaTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_seeder_creates_the_rbac_roles_and_permissions_idempotently(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertDatabaseCount('roles', 3);
        $this->assertDatabaseCount('permissions', 17);
        $this->assertTrue(Role::query()->where('name', 'administrator')->firstOrFail()->permissions()->count() === 17);
    }

    public function test_permissions_are_resolved_through_a_users_roles(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create();
        $user->roles()->attach(Role::query()->where('name', 'faculty')->firstOrFail());

        $this->assertTrue($user->hasRole('faculty'));
        $this->assertTrue($user->hasPermission('proposal.review-assigned'));
        $this->assertFalse($user->hasPermission('user.manage'));
    }

    public function test_role_consolidation_migrates_legacy_faculty_and_curator_accounts(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $legacyFaculty = Role::query()->create([
            'name' => 'faculty_reviewer',
            'label' => 'Faculty Reviewer',
            'description' => 'Legacy faculty role.',
        ]);
        $legacyCurator = Role::query()->create([
            'name' => 'repository_curator',
            'label' => 'Repository Curator',
            'description' => 'Legacy repository role.',
        ]);
        $facultyUser = User::factory()->create();
        $curatorUser = User::factory()->create();
        $facultyUser->roles()->attach($legacyFaculty);
        $curatorUser->roles()->attach($legacyCurator);

        $migration = require database_path('migrations/2026_09_11_080000_consolidate_application_roles.php');
        $migration->up();

        $this->assertDatabaseCount('roles', 3);
        $this->assertTrue($facultyUser->fresh()->hasRole('faculty'));
        $this->assertTrue($curatorUser->fresh()->hasRole('administrator'));
    }
}
