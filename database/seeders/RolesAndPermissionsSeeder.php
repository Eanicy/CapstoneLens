<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            'proposal.create' => ['Create proposals', 'Create a new capstone proposal.'],
            'proposal.view-own' => ['View own proposals', 'View proposals owned by the signed-in student.'],
            'proposal.edit-own' => ['Edit own proposals', 'Edit proposal drafts owned by the signed-in student.'],
            'proposal.submit-own' => ['Submit own proposals', 'Submit an owned proposal for faculty review.'],
            'proposal.view-assessment-own' => ['View own assessments', 'View assessment results for owned proposals.'],
            'proposal.view-similarity-own' => ['View own similarity reports', 'View similarity reports for owned proposals.'],
            'proposal.view-assigned' => ['View assigned proposals', 'View proposals assigned for faculty review.'],
            'proposal.review-assigned' => ['Review assigned proposals', 'Submit a faculty review for an assigned proposal.'],
            'manuscript.view' => ['View manuscripts', 'View repository manuscript metadata and protected pages.'],
            'manuscript.manage' => ['Manage manuscripts', 'Edit manuscript metadata and archive records.'],
            'manuscript.import' => ['Import manuscripts', 'Import repository manuscripts and files.'],
            'manuscript.reindex' => ['Reindex manuscripts', 'Rebuild manuscript search and similarity data.'],
            'manuscript.finalize' => ['Finalize manuscripts', 'Verify, review, and publish final capstone manuscripts.'],
            'user.manage' => ['Manage users', 'Create, activate, deactivate, and manage user accounts.'],
            'role.manage' => ['Manage roles', 'Assign roles and manage role permissions.'],
            'reviewer.assign' => ['Assign reviewers', 'Assign faculty reviewers to submitted proposals.'],
            'audit.view' => ['View audit logs', 'View security and workflow audit records.'],
        ];

        $roles = [
            'student' => [
                'Student',
                'Submits and tracks capstone proposals.',
                [
                    'proposal.create',
                    'proposal.view-own',
                    'proposal.edit-own',
                    'proposal.submit-own',
                    'proposal.view-assessment-own',
                    'proposal.view-similarity-own',
                    'manuscript.view',
                ],
            ],
            'faculty' => [
                'Faculty',
                'Reviews proposals assigned by an administrator.',
                [
                    'proposal.view-assigned',
                    'proposal.review-assigned',
                    'manuscript.view',
                ],
            ],
            'administrator' => [
                'Administrator',
                'Manages accounts, review workflow, repository records, and audit access.',
                array_keys($permissions),
            ],
        ];

        DB::transaction(function () use ($permissions, $roles): void {
            $now = now();

            Permission::query()->upsert(
                array_map(
                    fn (array $permission, string $name): array => [
                        'name' => $name,
                        'label' => $permission[0],
                        'description' => $permission[1],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    $permissions,
                    array_keys($permissions),
                ),
                ['name'],
                ['label', 'description', 'updated_at'],
            );

            Role::query()->upsert(
                array_map(
                    fn (array $role, string $name): array => [
                        'name' => $name,
                        'label' => $role[0],
                        'description' => $role[1],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    $roles,
                    array_keys($roles),
                ),
                ['name'],
                ['label', 'description', 'updated_at'],
            );

            $permissionIds = Permission::query()->pluck('id', 'name');
            $roleIds = Role::query()->pluck('id', 'name');

            foreach ($roles as $name => [, , $rolePermissions]) {
                $roleId = $roleIds[$name];

                DB::table('permission_role')->where('role_id', $roleId)->delete();
                DB::table('permission_role')->insert(array_map(
                    fn (string $permission): array => [
                        'permission_id' => $permissionIds[$permission],
                        'role_id' => $roleId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    $rolePermissions,
                ));
            }
        });
    }
}
