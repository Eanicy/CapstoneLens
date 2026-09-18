<?php

namespace App\Policies;

use App\Models\ProposalPitch;
use App\Models\User;

class ProposalPitchPolicy
{
    public function view(User $user, ProposalPitch $pitch): bool
    {
        return $user->hasPermission('user.manage')
            || $pitch->proposal->owner_id === $user->id
            || $pitch->proposal->reviewAssignments()->where('reviewer_id', $user->id)->exists();
    }
}
