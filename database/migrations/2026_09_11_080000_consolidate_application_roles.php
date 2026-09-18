<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $facultyReviewer = DB::table('roles')->where('name', 'faculty_reviewer')->first();
        $faculty = DB::table('roles')->where('name', 'faculty')->first();

        if ($facultyReviewer) {
            if ($faculty) {
                $this->moveUsersToRole($facultyReviewer->id, $faculty->id);
                DB::table('roles')->where('id', $facultyReviewer->id)->delete();
            } else {
                DB::table('roles')
                    ->where('id', $facultyReviewer->id)
                    ->update([
                        'name' => 'faculty',
                        'label' => 'Faculty',
                        'description' => 'Reviews proposals assigned by an administrator.',
                        'updated_at' => now(),
                    ]);
            }
        }

        $curator = DB::table('roles')->where('name', 'repository_curator')->first();
        $administrator = DB::table('roles')->where('name', 'administrator')->first();

        if ($curator && $administrator) {
            $this->moveUsersToRole($curator->id, $administrator->id);
            DB::table('roles')->where('id', $curator->id)->delete();
        }
    }

    public function down(): void
    {
        // This access-policy consolidation intentionally does not remove
        // administrator access that was granted to former curator accounts.
    }

    private function moveUsersToRole(int $sourceRoleId, int $targetRoleId): void
    {
        $now = now();
        $userIds = DB::table('role_user')
            ->where('role_id', $sourceRoleId)
            ->pluck('user_id');

        foreach ($userIds as $userId) {
            DB::table('role_user')->updateOrInsert(
                ['role_id' => $targetRoleId, 'user_id' => $userId],
                ['updated_at' => $now, 'created_at' => $now],
            );
        }
    }
};
