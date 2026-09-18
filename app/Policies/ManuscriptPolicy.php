<?php

namespace App\Policies;

use App\Models\Manuscript;
use App\Models\User;

class ManuscriptPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('manuscript.view');
    }

    public function view(User $user, Manuscript $manuscript): bool
    {
        return $user->hasPermission('manuscript.view')
            && ($manuscript->isPublished() || $user->hasPermission('manuscript.finalize'));
    }

    public function manage(User $user, Manuscript $manuscript): bool
    {
        return $user->hasPermission('manuscript.manage');
    }

    public function import(User $user): bool
    {
        return $user->hasPermission('manuscript.import');
    }

    public function reindex(User $user): bool
    {
        return $user->hasPermission('manuscript.reindex');
    }

    public function finalize(User $user): bool
    {
        return $user->hasPermission('manuscript.finalize');
    }
}
