<?php

namespace App\Policies;

use App\Models\ProposalAssessment;
use App\Models\User;

class ProposalAssessmentPolicy
{
    public function view(User $user, ProposalAssessment $assessment): bool
    {
        $proposal = $assessment->proposal;

        return $user->hasPermission('user.manage')
            || ($proposal && ($proposal->owner_id === $user->id
                || $proposal->reviewAssignments()->where('reviewer_id', $user->id)->exists()));
    }
}
